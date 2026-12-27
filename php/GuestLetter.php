<?php

declare(strict_types=1);

namespace News;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use News\Models\Note;
use Symfony\Component\Mime\Email;

/** A letter to a guest: the question whether the address wants them, or one note of the status page. */
final class GuestLetter extends Notification
{
    public function __construct(public int $guest, public ?int $note, public string $language) {}

    /** @return list<string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        $guest = DB::table('newsx_guests')->where('id', $this->guest)->firstOrFail();
        $say = fn (string $key, array $names = []): string => Words::say('mail', $key, $this->language, $names + ['app' => config()->string('app.name')]);
        if ($this->note === null) {
            return Letter::message($this->language, $say('guest.title'), [$say('guest.text')], '', $say('guest.yes'), Guests::link('confirm', $guest), $say('guest.no'));
        }
        $note = Note::query()->findOrFail($this->note);
        $words = $note->words($this->language);
        $end = Guests::link('end', $guest);

        return Letter::message($this->language, $words['title'], [$say("kind.{$note->kind}"), Letter::when($note, $this->language)], $words['text'], $say('guest.open'), Address::page($this->language)."#note-{$note->id}", $say('guest.why', ['url' => $end]))
            // The button of the mail program itself: one press, without opening a page.
            ->withSymfonyMessage(function (Email $mail) use ($end): void {
                $mail->getHeaders()->addTextHeader('List-Unsubscribe', "<$end>")->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
    }
}
