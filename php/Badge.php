<?php

declare(strict_types=1);

namespace News;

/** The state of everything as a small picture for another website: the name of the panel, a dot and a few words. */
final class Badge
{
    private const array LIGHT = ['box' => '#ffffff', 'line' => '#d9dde3', 'ink' => '#1b2027', 'quiet' => '#59626f', 'good' => '#2f8f62', 'trouble' => '#cc4433', 'work' => '#b87708', 'unknown' => '#8a94a1'];

    private const array DARK = ['box' => '#1d2128', 'line' => '#323843', 'ink' => '#e8ebef', 'quiet' => '#a3adba', 'good' => '#4bb283', 'trouble' => '#ec6a56', 'work' => '#dfa032', 'unknown' => '#6d7886'];

    public static function make(string $name, string $state, string $language, string $theme): string
    {
        $name = mb_strlen($name) > 30 ? mb_substr($name, 0, 29).'…' : $name;
        $words = Words::say('status', "all.$state", $language);
        [$first, $second] = [self::wide($name) * 13.5, self::wide($words) * 13];
        $wide = (int) ceil(12 + $first + 12 + 8 + 7 + $second + 14);
        $rtl = $language === 'ar';
        // Everything is counted from the side reading starts on.
        $at = fn (float $x): string => number_format($rtl ? $wide - $x : $x, 1, '.', '');
        $side = $rtl ? 'rtl' : 'ltr';
        $colours = fn (array $set): string => ".b{fill:{$set['box']};stroke:{$set['line']}}.n{fill:{$set['ink']}}.w{fill:{$set['quiet']}}.d{fill:{$set[$state]}}";
        $style = match ($theme) {
            'light' => $colours(self::LIGHT),
            'dark' => $colours(self::DARK),
            default => $colours(self::LIGHT).'@media (prefers-color-scheme:dark){'.$colours(self::DARK).'}',
        };
        $said = e("$name: $words");
        $font = "font-family=\"system-ui,'Segoe UI','Noto Sans','Noto Sans Arabic','Noto Sans SC',sans-serif\"";

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"$wide\" height=\"32\" viewBox=\"0 0 $wide 32\" role=\"img\" aria-label=\"$said\"><title>$said</title><style>$style</style>"
            .'<rect class="b" x=".5" y=".5" width="'.($wide - 1).'" height="31" rx="7.5"/>'
            ."<g $font direction=\"$side\" text-anchor=\"start\">".'<text class="n" x="'.$at(12).'" y="20.5" font-size="13.5" font-weight="600">'.e($name).'</text>'
            .'<circle class="d" cx="'.$at(12 + $first + 12 + 4).'" cy="16" r="4"/><text class="w" x="'.$at(12 + $first + 12 + 8 + 7).'" y="20.5" font-size="13">'.e($words).'</text></g></svg>';
    }

    /** How wide a text is, in heights of its letters. A picture cannot measure, so this is a little more than most fonts need. */
    public static function wide(string $text): float
    {
        $wide = 0.0;
        foreach (mb_str_split($text) as $one) {
            $wide += match (1) {
                preg_match('/[\p{Mn}\p{Cf}]/u', $one) => 0,
                preg_match('/[\p{Han}\p{Hangul}\p{Hiragana}\p{Katakana}]|[\x{3000}-\x{303f}\x{ff00}-\x{ff60}]|\p{So}/u', $one) => 1.02,
                preg_match('/[iljtfrI1.,:;!|\'()\[\] ]/u', $one) => 0.36,
                preg_match('/[mwMW@%…]/u', $one) => 0.92,
                preg_match('/\p{Arabic}/u', $one) => 0.5,
                preg_match('/\p{Lu}/u', $one) => 0.7,
                default => 0.585,
            };
        }

        return $wide;
    }
}
