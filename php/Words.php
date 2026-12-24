<?php

declare(strict_types=1);

namespace News;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;

final class Words
{
    public const array LANGUAGES = ['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans'];

    /** Our name for a language. "zh", "zh-CN" and "zh-Hans" are the same to us. */
    public static function known(?string $language): string
    {
        return self::match($language) ?? 'en';
    }

    /** What a visitor asked for, else the language of the browser, else the panel's. */
    public static function from(Request $request): string
    {
        $asked = $request->query('lang');
        foreach ([is_string($asked) ? $asked : null, ...$request->getLanguages()] as $one) {
            if (($known = self::match($one)) !== null) {
                return $known;
            }
        }

        return self::known(config()->string('app.locale', 'en'));
    }

    /** @param array<string, string|int> $names */
    public static function say(string $group, string $key, string $language, array $names = []): string
    {
        return (string) trans("ext-news::$group.$key", $names, self::known($language));
    }

    /** @return array<string, string> the words of our pages, flat: "kind.work". English fills what is missing. */
    public static function ui(string $language): array
    {
        return Arr::dot((array) trans('ext-news::ui', [], self::known($language))) + Arr::dot((array) trans('ext-news::ui', [], 'en'));
    }

    private static function match(?string $language): ?string
    {
        return array_find(self::LANGUAGES, fn (string $one): bool => substr($one, 0, 2) === strtolower(substr((string) $language, 0, 2)));
    }
}
