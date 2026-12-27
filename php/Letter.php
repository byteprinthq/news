<?php

declare(strict_types=1);

namespace News;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use News\Models\Note;

/**
 * One note as a letter, in the panel's own look and the language of the person. The panel's template has a few English words of its own;
 * they are put into the language too. If an owner changed the template and they are not there any more, nothing happens.
 */
final class Letter extends Notification
{
    public function __construct(public int $note, public string $language) {}

    /** @return list<string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        $note = Note::query()->findOrFail($this->note);
        $words = $note->words($this->language);
        $say = fn (string $key, array $names = []): string => Words::say('mail', $key, $this->language, $names + ['app' => config()->string('app.name')]);
        $url = $note->link ?? url('/account/news');
        $button = $note->link === null ? $say('open') : ($words['link_text'] !== '' ? $words['link_text'] : $say('more'));

        return self::message($this->language, $words['title'], [$say("kind.{$note->kind}"), self::when($note, $this->language)], $words['text'], $button, $url, $say('why', ['url' => url('/account/news')]));
    }

    /** From when to when, for planned work. */
    public static function when(Note $note, string $language): ?string
    {
        $turn = $note->turn();

        return $note->kind === 'work' && isset($turn['start'], $turn['end'])
            ? Words::say('mail', 'when', $language, ['from' => $turn['start']->setTimezone($note->zone)->format('Y-m-d H:i'), 'to' => $turn['end']->setTimezone($note->zone)->format('Y-m-d H:i'), 'zone' => $note->zone])
            : null;
    }

    /** @param list<string|null> $first the lines before the text */
    public static function message(string $language, string $title, array $first, string $text, string $button, string $url, string $why): MailMessage
    {
        $say = fn (string $key): string => Words::say('mail', $key, $language);
        $first = array_values(array_filter($first));
        $html = view('notifications::email', [
            'level' => 'info', 'greeting' => $title,
            'introLines' => [...$first, ...($text === '' ? [] : [new HtmlString(Markdown::html($text))])],
            // An address in it may break anywhere: a long one would make the whole letter wider than a phone.
            'outroLines' => [new HtmlString((string) preg_replace('#https?://[^\s<]+#', '<a href="$0" style="word-break: break-all">$0</a>', e($why)))], 'actionText' => $button, 'actionUrl' => $url,
        ])->render();
        $html = str_replace(['Regards,', 'All rights reserved.'], [e($say('bye')), e($say('rights'))], $html);
        $html = (string) preg_replace_callback('/If you[’\']re having trouble clicking the ".*?" button,\s+copy and paste the URL below into your web browser:/us', fn (): string => e($say('link')), $html);
        if ($language === 'ar') {
            $html = str_replace(['<html>', 'text-align: left'], ['<html dir="rtl" lang="ar">', 'text-align: right'], $html);
        }
        $plain = implode("\n\n", array_filter([$title, ...$first, Markdown::plain($text), "$button:\n$url", $why, $say('bye')."\n".config()->string('app.name')]));

        return (new MailMessage)->subject($title)->view(['html' => new HtmlString($html), 'raw' => $plain]);
    }
}
