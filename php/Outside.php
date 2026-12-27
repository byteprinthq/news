<?php

declare(strict_types=1);

namespace News;

/**
 * Where a check may go. An address somebody typed does not lead into the owner's own network, unless the administrator said for this very
 * check that it is meant to. The machine of the panel itself, and the places where rented machines give out their keys, are never asked.
 */
final class Outside
{
    /** Only what is on the open internet. */
    public const string OPEN = 'open';

    /** The administrator said: this is in my own network. */
    public const string INSIDE = 'inside';

    /** The address of a node or a game server, which stands in the panel already. */
    public const string NODE = 'node';

    /** Everything of IPv4 that is not the open internet. Of IPv6 only 2000::/3 is given out; in it Teredo and others for protocols, examples, and 6to4, which hides an IPv4 address. */
    private const array CLOSED = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24',
        '224.0.0.0/4', '240.0.0.0/4', '168.63.129.16/32', '2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20',
    ];

    private const array PRIVATE = ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10', 'fc00::/7'];

    /** There the keys of a rented machine are given out. */
    private const array NEVER = ['169.254.0.0/16', 'fe80::/10', 'fd00:ec2::/32', 'fd20:ce::/32', 'fd00:c1::/32', 'fd00:42::/32', '168.63.129.16/32', '100.100.100.200/32'];

    /** One spelling of a host for everything: the question to the name service, the pin and the address. @throws Refused */
    public static function host(string $host): string
    {
        $host = strtolower(trim($host));
        $bare = trim($host, '[]');
        if (filter_var($bare, FILTER_VALIDATE_IP) !== false) {
            return (string) inet_ntop((string) inet_pton($bare));
        }
        $host = rtrim($host, '.');
        throw_unless(preg_match('/^(?=.{1,190}$)[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?(?:\.[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?)*$/D', $host) === 1, new Refused('host'));
        // 127.1, 2130706433 and 0x7f.1 are names for a name service, but curl takes them for 127.0.0.1 and goes there, whatever it was told.
        throw_if(preg_match('/(?:^|\.)(?:\d+|0x[0-9a-f]*)$/', $host) === 1, new Refused('host'));

        return $host;
    }

    /** An address of a website, whole and in one spelling. @throws Refused */
    public static function url(string $url): string
    {
        $url = trim($url);
        // What browsers and curl understand differently is not taken at all.
        if ($url === '' || strlen($url) > 500 || preg_match('/[\x00-\x20\x7f-\xff"<>\\\\^`{|}]/', $url) === 1 || ($parts = parse_url($url)) === false || ! isset($parts['host'], $parts['scheme'])) {
            throw new Refused('host');
        }
        $scheme = strtolower($parts['scheme']);
        throw_if(! in_array($scheme, ['https', 'http'], true) || isset($parts['user']) || isset($parts['pass']) || ($parts['port'] ?? 1) < 1, new Refused('host'));

        return "$scheme://".self::written(self::host($parts['host'])).(isset($parts['port']) ? ":{$parts['port']}" : '').($parts['path'] ?? '/').(isset($parts['query']) ? "?{$parts['query']}" : '');
    }

    /** An IPv6 address needs brackets wherever a port may follow. */
    public static function written(string $host): string
    {
        return str_contains($host, ':') ? "[$host]" : $host;
    }

    /**
     * The one address that is asked now. One closed address among several is enough to refuse: which one is taken would be up to somebody else.
     *
     * @param  list<string>|null  $found  what the name service said; null: nothing in time
     *
     * @throws Refused
     */
    public static function pick(string $host, ?array $found, string $trust): string
    {
        $all = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : ($found ?? throw new Refused('silent'));
        throw_if($all === [], new Refused('name'));
        foreach ($all as $ip) {
            throw_unless(self::fits($ip, $trust), new Refused('inside'));
        }
        // IPv4 first: many panels run where there is no way out with IPv6.
        usort($all, fn (string $a, string $b): int => str_contains($a, ':') <=> str_contains($b, ':'));

        return $all[0];
    }

    public static function fits(string $ip, string $trust): bool
    {
        if (@inet_pton($ip) === false || self::in($ip, self::NEVER)) {
            return false;
        }

        return $trust === self::NODE || self::open($ip) || ($trust === self::INSIDE && self::in($ip, self::PRIVATE));
    }

    public static function open(string $ip): bool
    {
        $raw = (string) @inet_pton($ip);

        // The other coats of an IPv4 address (::ffff:, 64:ff9b::, ::a.b.c.d) are outside 2000::/3.
        return (strlen($raw) === 4 || (strlen($raw) === 16 && (ord($raw[0]) & 0xE0) === 0x20)) && ! self::in($ip, self::CLOSED);
    }

    /** @param list<string> $ranges */
    private static function in(string $ip, array $ranges): bool
    {
        $raw = (string) @inet_pton($ip);
        // ::ffff:169.254.169.254 is 169.254.169.254.
        if (strlen($raw) === 16 && str_starts_with($raw, str_repeat("\0", 10)."\xff\xff")) {
            $raw = substr($raw, 12);
        }
        foreach ($ranges as $range) {
            [$net, $bits] = explode('/', $range);
            $net = (string) inet_pton($net);
            if (strlen($net) !== strlen($raw)) {
                continue;
            }
            $whole = intdiv((int) $bits, 8);
            $mask = 0xFF << (8 - (int) $bits % 8) & 0xFF;
            if (substr($net, 0, $whole) === substr($raw, 0, $whole) && ((int) $bits % 8 === 0 || (ord($net[$whole]) & $mask) === (ord($raw[$whole]) & $mask))) {
                return true;
            }
        }

        return false;
    }
}
