<?php

declare(strict_types=1);

namespace News;

/**
 * Our own addresses. Always from the settings of the panel and never from the question: what is kept for the next visitor must not
 * hold a name that somebody else made up in theirs.
 */
final class Address
{
    public static function to(string $path = ''): string
    {
        return rtrim(config()->string('app.url'), '/').$path;
    }

    /** Where people are sent to for the status page: the address of its own, if the owner has one. */
    public static function page(string $language = ''): string
    {
        return (Options::get('home') ?: self::to('/status')).($language === '' ? '' : "?lang=$language");
    }

    /** Scheme, name and port, the way a security header wants it. */
    public static function origin(string $url): string
    {
        $parts = (array) parse_url($url);

        return ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ":{$parts['port']}" : '');
    }
}
