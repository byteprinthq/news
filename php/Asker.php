<?php

declare(strict_types=1);

namespace News;

use Carbon\CarbonImmutable;
use CurlHandle;

/**
 * Asks many places at the same time and stops when the time is over. A name is looked up once, the address found is looked at, and exactly
 * that one is asked. The same again for every place a website sends us on to.
 *
 * A question: kind (web, tcp, java, bedrock), trust (see Outside), and url, expect, word for a website or host, port for the others.
 */
final class Asker
{
    /** Seconds a website has for one answer, and everything else has altogether. */
    private const float WEB = 8.0;

    private const float LINE = 5.0;

    private const float NAMES = 3.0;

    private const int AT_ONCE = 50;

    /** So often a website may send us on. */
    private const int HOPS = 3;

    /** Only so much of a website is read to look for the word. */
    private const int LONGEST = 524_288;

    private const string MAGIC = "\x00\xFF\xFF\x00\xFE\xFE\xFE\xFE\xFD\xFD\xFD\xFD\x12\x34\x56\x78";

    /**
     * @param  array<int|string, array<string, mixed>>  $questions
     * @return array<int|string, Answer> without those there was no time for
     */
    public static function ask(array $questions, float $until = INF): array
    {
        $found = [];
        $web = array_filter($questions, fn (array $one): bool => $one['kind'] === 'web');
        foreach (array_chunk(array_diff_key($questions, $web), 200, true) as $some) {
            if (microtime(true) + 2 * self::NAMES + self::LINE > $until) {
                break;
            }
            $found += self::lines($some);
        }
        foreach (array_chunk($web, self::AT_ONCE, true) as $some) {
            for ($hop = 0; $some !== []; $hop++) {
                if (microtime(true) + self::NAMES + self::WEB > $until) {
                    break 2;
                }
                [$done, $some] = self::webs($some, $hop < self::HOPS);
                $found += $done;
            }
        }

        return $found;
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $questions
     * @return array{array<int|string, Answer>, array<int|string, array<string, mixed>>} what is answered, and what is to be asked at another address
     */
    private static function webs(array $questions, bool $further): array
    {
        $done = $next = $open = $heard = $pins = [];
        $hosts = array_map(fn (array $one): string => trim((string) parse_url($one['url'], PHP_URL_HOST), '[]'), $questions);
        $names = self::names($hosts);
        $all = curl_multi_init();
        foreach ($questions as $id => $one) {
            $host = $hosts[$id];
            try {
                $ip = Outside::pick($host, $names[$host] ?? null, $one['trust']);
            } catch (Refused $no) {
                $done[$id] = new Answer(false, $no->getMessage());

                continue;
            }
            $port = parse_url($one['url'], PHP_URL_PORT) ?? (str_starts_with($one['url'], 'https:') ? 443 : 80);
            $heard[$id] = '';
            $pins[$id] = $ip;
            $line = curl_init($one['url']);
            curl_setopt_array($line, [
                CURLOPT_RESOLVE => $host === $ip ? [] : ["$host:$port:".Outside::written($ip)], CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS_STR => 'http,https',
                CURLOPT_TIMEOUT_MS => (int) (self::WEB * 1000), CURLOPT_CONNECTTIMEOUT_MS => 5000, CURLOPT_NOSIGNAL => true, CURLOPT_CERTINFO => true, CURLOPT_FRESH_CONNECT => true, CURLOPT_FORBID_REUSE => true,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_USERAGENT => 'News status check (Pterodactyl panel)', CURLOPT_HTTPHEADER => ['Accept: */*', 'Cache-Control: no-cache'],
                CURLOPT_WRITEFUNCTION => function (CurlHandle $line, string $part) use (&$heard, $id, $one): int {
                    $heard[$id] .= $part;

                    // Enough read, or nothing in it that matters: letting go here is no fault, the code of the answer is there already.
                    return ($one['word'] ?? '') === '' || strlen($heard[$id]) > self::LONGEST ? 0 : strlen($part);
                },
            ]);
            curl_multi_add_handle($all, $line);
            $open[$id] = $line;
        }
        do {
            curl_multi_exec($all, $running);
            $running > 0 && curl_multi_select($all, 0.2);
        } while ($running > 0);
        while (($said = curl_multi_info_read($all)) !== false) {
            $id = array_search($said['handle'], $open, true);
            $one = $questions[$id];
            $answer = self::web($open[$id], $said['result'], $one, $heard[$id], $pins[$id]);
            $to = (string) curl_getinfo($open[$id], CURLINFO_REDIRECT_URL);
            if ($answer->reason === 'further' && $to !== '') {
                try {
                    throw_unless($further, new Refused('hops'));
                    $url = Outside::url(strtok($to, '#') ?: '');
                    // "It is in my own network" was said about this host and no other.
                    $same = parse_url($url, PHP_URL_HOST) === parse_url($one['url'], PHP_URL_HOST);
                    $next[$id] = ['url' => $url, 'trust' => $same ? $one['trust'] : Outside::OPEN, 'until' => $answer->until, 'since' => ($one['since'] ?? 0) + $answer->milliseconds] + $one;
                } catch (Refused $no) {
                    $done[$id] = new Answer(false, $no->getMessage(), until: $answer->until);
                }
            } else {
                $done[$id] = $answer;
            }
        }
        foreach ($open as $line) {
            curl_multi_remove_handle($all, $line);
        }
        curl_multi_close($all);

        return [$done, $next];
    }

    /** @param array<string, mixed> $one */
    private static function web(CurlHandle $line, int $trouble, array $one, string $heard, string $pin): Answer
    {
        $code = (int) curl_getinfo($line, CURLINFO_RESPONSE_CODE);
        $took = ($one['since'] ?? 0) + (int) round(curl_getinfo($line, CURLINFO_TOTAL_TIME) * 1000);
        $until = self::ends($line);
        // Of several certificates on the way the one that ends first counts.
        $until = isset($one['until']) && ($until === null || $one['until'] < $until) ? $one['until'] : $until;
        $bad = fn (string $why): Answer => new Answer(false, $why, $took, $until);
        if ($trouble !== CURLE_OK && ! ($trouble === CURLE_WRITE_ERROR && $code > 0)) {
            return $bad(match ($trouble) {
                CURLE_OPERATION_TIMEOUTED => 'late',
                CURLE_COULDNT_CONNECT => 'refused',
                CURLE_SSL_PEER_CERTIFICATE, CURLE_SSL_CACERT => 'certificate',
                CURLE_SSL_CONNECT_ERROR => 'secure',
                default => 'broken',
            });
        }
        // Whatever happened to the pin: an answer from anywhere else is none.
        if (@inet_pton((string) curl_getinfo($line, CURLINFO_PRIMARY_IP)) !== inet_pton($pin)) {
            return $bad('broken');
        }
        $expect = (int) ($one['expect'] ?? 0);
        if ($expect === 0 && $code >= 300 && $code < 400 && $code !== 304) {
            return $bad(curl_getinfo($line, CURLINFO_REDIRECT_URL) ? 'further' : "code:$code");
        }
        if ($expect === 0 ? $code < 200 || $code > 299 : $code !== $expect) {
            return $bad("code:$code");
        }
        if (($one['word'] ?? '') !== '' && mb_stripos(mb_scrub($heard), $one['word']) === false) {
            return $bad('word');
        }

        return new Answer(true, null, $took, $until);
    }

    private static function ends(CurlHandle $line): ?CarbonImmutable
    {
        $when = curl_getinfo($line, CURLINFO_CERTINFO)[0]['Expire date'] ?? null;

        return is_string($when) ? rescue(fn (): CarbonImmutable => CarbonImmutable::parse($when)->utc(), null, false) : null;
    }

    /**
     * Everything that is no website: one short talk over TCP or UDP each.
     *
     * @param  array<int|string, array<string, mixed>>  $questions
     * @return array<int|string, Answer>
     */
    private static function lines(array $questions): array
    {
        $done = $lines = $told = $heard = [];
        // A Minecraft server without a port may keep it with its name.
        $asked = array_filter($questions, fn (array $one): bool => $one['kind'] === 'java' && ($one['port'] ?? 0) === 0 && filter_var($one['host'], FILTER_VALIDATE_IP) === false);
        $services = $asked === [] ? [] : Names::ask(array_map(fn (array $one): string => "_minecraft._tcp.{$one['host']}", array_values($asked)), self::NAMES, true);
        foreach ($questions as $id => $one) {
            [$port, $host] = isset($asked[$id]) ? explode(' ', $services["_minecraft._tcp.{$one['host']}"][0] ?? "0 {$one['host']}", 2) : [$one['port'] ?? 0, $one['host']];
            try {
                $questions[$id] = ['at' => Outside::host($host), 'port' => (int) $port ?: ['java' => 25565, 'bedrock' => 19132][$one['kind']] ?? 0] + $one;
            } catch (Refused $no) {
                $done[$id] = new Answer(false, $no->getMessage());
            }
        }
        $names = self::names(array_column(array_diff_key($questions, $done), 'at'));
        $began = microtime(true);
        foreach (array_diff_key($questions, $done) as $id => $one) {
            try {
                $ip = Outside::pick($one['at'], $names[$one['at']] ?? null, $one['trust']);
                $line = @stream_socket_client(($one['kind'] === 'bedrock' ? 'udp' : 'tcp').'://'.Outside::written($ip).":{$one['port']}", $code, $text, 1, STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT);
                throw_if($line === false, new Refused('refused'));
                stream_set_blocking($line, false);
                [$lines[$id], $heard[$id]] = [$line, ''];
            } catch (Refused $no) {
                $done[$id] = new Answer(false, $no->getMessage());
            }
        }
        $end = $began + self::LINE;
        $close = function (int|string $id, ?string $why) use (&$lines, &$done, $began): void {
            fclose($lines[$id]);
            unset($lines[$id]);
            $done[$id] = new Answer($why === null, $why, (int) round((microtime(true) - $began) * 1000));
        };
        while ($lines !== [] && ($left = $end - microtime(true)) > 0) {
            foreach ($lines as $id => $line) {
                // A packet of Bedrock may get lost, so it is sent three times.
                if ($questions[$id]['kind'] === 'bedrock' && ($told[$id] ?? 0) < 3 && microtime(true) >= $began + ($told[$id] ?? 0) * 1.2) {
                    $told[$id] = ($told[$id] ?? 0) + 1;
                    @fwrite($line, "\x01".pack('J', (int) (microtime(true) * 1000)).self::MAGIC.pack('J', 2));
                }
            }
            $write = array_filter($lines, fn (mixed $line, int|string $id): bool => ! isset($told[$id]), ARRAY_FILTER_USE_BOTH);
            $read = array_diff_key($lines, $write);
            $none = null;
            if (@stream_select($read, $write, $none, 0, (int) (min($left, 0.2) * 1e6)) === false) {
                break;
            }
            foreach (array_keys($write) as $id) {
                $one = $questions[$id];
                if (@stream_socket_get_name($lines[$id], true) === false) {
                    $close($id, 'refused');
                } elseif ($one['kind'] === 'tcp') {
                    $close($id, null);
                } else {
                    $told[$id] = 1;
                    @fwrite($lines[$id], self::hello($one['host'], $one['port']));
                }
            }
            foreach (array_keys($read) as $id) {
                $part = @fread($lines[$id], 65_536);
                if ($questions[$id]['kind'] === 'bedrock') {
                    if ($part === false || $part === '') {
                        // Nobody at this port, and the machine says so.
                        $close($id, 'refused');
                    } elseif (self::isBedrock($part)) {
                        $close($id, null);
                    }

                    continue;
                }
                $heard[$id] .= (string) $part;
                $java = self::isJava($heard[$id]);
                if ($java !== null || $part === false || $part === '') {
                    $close($id, $java === true ? null : 'answer');
                }
            }
        }
        foreach (array_keys($lines) as $id) {
            $close($id, 'late');
        }

        return $done;
    }

    /** The question every Minecraft shows its server list with. */
    private static function hello(string $host, int $port): string
    {
        $hello = "\0".self::number(767).self::number(strlen($host)).$host.pack('n', $port)."\1";

        return self::number(strlen($hello)).$hello."\1\0";
    }

    /** null: not all of it is here yet */
    public static function isJava(string $heard): ?bool
    {
        $at = 0;
        $length = self::next($heard, $at);
        if ($length === null) {
            return strlen($heard) >= 5 ? false : null;
        }
        if ($length < 3 || $length > self::LONGEST) {
            return false;
        }
        if (strlen($heard) < $at + $length) {
            return null;
        }
        if (self::next($heard, $at) !== 0 || ($size = self::next($heard, $at)) === null) {
            return false;
        }
        $said = json_decode(substr($heard, $at, $size), true, 64);

        return is_array($said) && (isset($said['version']) || isset($said['players']) || isset($said['description']));
    }

    public static function isBedrock(string $heard): bool
    {
        return ($heard[0] ?? '') === "\x1c" && substr($heard, 17, 16) === self::MAGIC;
    }

    private static function number(int $value): string
    {
        $out = '';
        do {
            $low = $value & 127;
            $value >>= 7;
            $out .= chr($low | ($value > 0 ? 128 : 0));
        } while ($value > 0);

        return $out;
    }

    private static function next(string $heard, int &$at): ?int
    {
        for ($value = $n = 0; $n < 5; $n++) {
            if (! isset($heard[$at])) {
                return null;
            }
            $one = ord($heard[$at++]);
            $value |= ($one & 127) << 7 * $n;
            if ($one < 128) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  array<int|string, string>  $hosts
     * @return array<string, list<string>|null>
     */
    private static function names(array $hosts): array
    {
        $names = array_filter($hosts, fn (string $host): bool => filter_var($host, FILTER_VALIDATE_IP) === false);

        return $names === [] ? [] : Names::ask(array_values($names), self::NAMES);
    }
}
