<?php

declare(strict_types=1);

namespace News;

/**
 * Paragraphs, lists, **bold**, *italic*, `code` and [links](https://…). Everything else is text.
 * The text is escaped first, so nothing a writer types can become a tag. src/Markdown.tsx reads the same way; tests/markdown.json holds both to it.
 */
final class Markdown
{
    private const string INLINE = '/`([^`\n]+)`|\*\*([^*\n]+)\*\*|\*([^*\s][^*\n]*)\*|\[([^\]\n]+)\]\((https?:\/\/[^\s()<>"]+)\)/u';

    public static function html(string $text): string
    {
        $html = '';
        foreach (self::blocks($text) as [$kind, $lines]) {
            $inner = array_map(self::inline(...), $lines);
            $html .= $kind === 'p' ? '<p>'.implode('<br>', $inner).'</p>' : "<$kind><li>".implode('</li><li>', $inner)."</li></$kind>";
        }

        return $html;
    }

    /** Without any marks, for places that know only plain text. */
    public static function plain(string $text): string
    {
        $parts = array_map(fn (array $block): string => implode("\n", array_map(fn (string $line): string => ($block[0] === 'p' ? '' : '- ').self::strip($line), $block[1])), self::blocks($text));

        return implode("\n\n", $parts);
    }

    /** @return list<array{0: 'p'|'ul'|'ol', 1: list<string>}> */
    private static function blocks(string $text): array
    {
        $blocks = [];
        $open = null;
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $line = trim($line, " \t");
            if ($line === '') {
                $open = null;

                continue;
            }
            [$kind, $line] = match (1) {
                preg_match('/^[-*] +(.+)$/u', $line, $found) => ['ul', $found[1]],
                preg_match('/^\d{1,3}[.)] +(.+)$/u', $line, $found) => ['ol', $found[1]],
                default => ['p', $line],
            };
            if ($open !== $kind) {
                $blocks[] = [$kind, []];
                $open = $kind;
            }
            $blocks[array_key_last($blocks)][1][] = $line;
        }

        return $blocks;
    }

    private static function inline(string $line): string
    {
        $html = '';
        $at = 0;
        preg_match_all(self::INLINE, $line, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        foreach ($all as $one) {
            [$whole, $from] = $one[0];
            $html .= e(substr($line, $at, $from - $at)).match (true) {
                isset($one[1][0]) => '<code>'.e($one[1][0]).'</code>',
                isset($one[2][0]) => '<strong>'.e($one[2][0]).'</strong>',
                isset($one[3][0]) => '<em>'.e($one[3][0]).'</em>',
                default => '<a href="'.e((string) $one[5][0]).'" rel="noopener noreferrer nofollow">'.e((string) $one[4][0]).'</a>',
            };
            $at = $from + strlen((string) $whole);
        }

        return $html.e(substr($line, $at));
    }

    private static function strip(string $line): string
    {
        return (string) preg_replace_callback(self::INLINE, fn (array $one): string => match (true) {
            ($one[1] ?? '') !== '' => $one[1],
            ($one[2] ?? '') !== '' => $one[2],
            ($one[3] ?? '') !== '' => $one[3],
            default => "{$one[4]} ({$one[5]})",
        }, $line);
    }
}
