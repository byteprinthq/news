<?php

declare(strict_types=1);

namespace News;

use DOMDocument;
use DOMElement;

/** The status page as a feed: one entry for each note, new when something was added to it. */
final class Atom
{
    /** @param array<string, mixed> $page */
    public static function make(array $page, string $language): string
    {
        $xml = new DOMDocument('1.0', 'UTF-8');
        $feed = $xml->appendChild($xml->createElementNS('http://www.w3.org/2005/Atom', 'feed'));
        $feed->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:lang', $language);
        $name = config()->string('app.name');
        $home = Address::to('/status');
        $notes = [...$page['troubles'], ...$page['work'], ...$page['news']];
        usort($notes, fn (array $a, array $b): int => strcmp($b['at'], $a['at']));
        self::put($feed, 'title', Words::say('status', 'title', $language, ['name' => $name]));
        self::put($feed, 'id', $home);
        self::put($feed, 'updated', $notes[0]['at'] ?? '2026-01-01T00:00:00+00:00');
        self::put($feed, 'link', '', ['rel' => 'alternate', 'type' => 'text/html', 'href' => Address::page($language)]);
        self::put($feed, 'link', '', ['rel' => 'self', 'type' => 'application/atom+xml', 'href' => "$home/feed.atom?lang=$language"]);
        self::put(self::put($feed, 'author', ''), 'name', $name);
        foreach ($notes as $note) {
            $entry = self::put($feed, 'entry', '');
            self::put($entry, 'title', $note['title']);
            self::put($entry, 'id', "$home#note-{$note['id']}");
            self::put($entry, 'updated', $note['at']);
            self::put($entry, 'published', $note['began']);
            self::put($entry, 'link', '', ['rel' => 'alternate', 'type' => 'text/html', 'href' => "$home?lang=$language#note-{$note['id']}"]);
            self::put($entry, 'category', '', ['term' => $note['kind'], 'label' => Words::say('status', "kind.{$note['kind']}", $language)]);
            $html = '';
            foreach ($note['updates'] as $one) {
                $html .= '<p><strong>'.e(StatusPage::time($one['at'], $language).': '.Words::say('status', "step.{$one['state']}", $language)).'</strong></p>'.Markdown::html($one['text']);
            }
            self::put($entry, 'content', $html.Markdown::html($note['text']), ['type' => 'html']);
        }

        return (string) $xml->saveXML();
    }

    /** @param array<string, string> $marks */
    private static function put(DOMElement $in, string $name, string $text, array $marks = []): DOMElement
    {
        $one = $in->ownerDocument->createElementNS('http://www.w3.org/2005/Atom', $name);
        // Signs XML does not know would make the whole feed unreadable.
        $one->appendChild($in->ownerDocument->createTextNode((string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text)));
        foreach ($marks as $key => $value) {
            $one->setAttribute($key, $value);
        }
        $in->appendChild($one);

        return $one;
    }
}
