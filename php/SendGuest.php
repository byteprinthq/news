<?php

declare(strict_types=1);

namespace News;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use News\Models\Note;
use Throwable;

/** One letter to one guest: the question whether they want them, or a note. Everything is asked again right before it leaves. */
final class SendGuest implements ShouldQueue
{
    use Queueable;

    private const int TRIES = 3;

    public int $tries = 1;

    public function __construct(public string $what, public int $id) {}

    public function handle(): void
    {
        if (! Guests::on()) {
            return;
        }
        $this->what === 'confirm' ? $this->question() : $this->note();
    }

    private function question(): void
    {
        $guest = DB::table('newsx_guests')->where('id', $this->id)->whereNull('confirmed_at')->first();
        if ($guest !== null) {
            $this->send($guest, null);
        }
    }

    private function note(): void
    {
        $now = CarbonImmutable::now()->utc();
        $letters = DB::table('newsx_guest_letters')->where('id', $this->id);
        $row = (clone $letters)->whereNull('sent_at')->whereNull('failed_at')->first();
        if ($row === null) {
            return;
        }
        $note = Note::query()->find($row->note_id);
        $guest = DB::table('newsx_guests')->where('id', $row->guest_id)->whereNotNull('confirmed_at')->first();
        // Over, solved, taken back or no longer for guests: there is no letter.
        if ($guest === null || $note === null || $note->state($now) !== 'live' || $note->solved_at !== null || ! $note->status || ! $note->isPublic()) {
            $letters->delete();

            return;
        }
        // Whoever sets the time sends it. The same letter twice in the queue is sent once.
        if ((clone $letters)->whereNull('sent_at')->update(['sent_at' => $now]) !== 1) {
            return;
        }
        try {
            $this->send($guest, $note);
        } catch (Throwable $problem) {
            $tries = $row->tries + 1;
            $letters->update(['sent_at' => null, 'tries' => $tries, 'next_at' => $now->addMinutes(5 * $tries), 'failed_at' => $tries >= self::TRIES ? $now : null]);
            report($problem);
        }
    }

    private function send(object $guest, ?Note $note): void
    {
        Notification::route('mail', Crypt::decryptString($guest->email))->notifyNow(new GuestLetter($guest->id, $note?->id, Words::known($guest->language)));
    }
}
