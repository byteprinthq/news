<?php

declare(strict_types=1);

namespace News;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use News\Models\Note;
use Pterodactyl\Models\User;
use Throwable;

/** One letter to one person. Everything is asked again right before it leaves, because hours may lie between the list and the letter. */
final class SendLetter implements ShouldQueue
{
    use Queueable;

    private const int TRIES = 3;

    public int $tries = 1;

    public function __construct(public int $letter) {}

    public function handle(): void
    {
        $now = CarbonImmutable::now()->utc();
        $row = DB::table('newsx_letters')->where('id', $this->letter)->whereNull('sent_at')->whereNull('failed_at')->first();
        if ($row === null) {
            return;
        }
        $note = Note::query()->find($row->note_id);
        $user = User::query()->find($row->user_id);
        $state = $note?->state($now);
        if ($state === 'planned') {
            DB::table('newsx_letters')->where('id', $row->id)->update(['next_at' => $now->addMinutes(5)]);

            return;
        }
        // Over, solved, taken back, no longer about this person, or this person wants no mail any more: there is no letter.
        if ($user === null || $state !== 'live' || $note->solved_at !== null || ! Letters::people($note)->where('users.id', $user->id)->exists()) {
            DB::table('newsx_letters')->where('id', $row->id)->delete();

            return;
        }
        // Whoever sets the time sends it. The same letter twice in the queue is sent once.
        if (DB::table('newsx_letters')->where('id', $row->id)->whereNull('sent_at')->update(['sent_at' => $now]) !== 1) {
            return;
        }
        // Through Zrzur instead of the letter, or with it: the person chose. A letter that is tried again does not tell them twice.
        if ((int) $row->tries === 0 && Ring::person($user, $note)) {
            return;
        }
        try {
            $user->notifyNow(new Letter($note->id, Words::known($user->language)));
        } catch (Throwable $problem) {
            $tries = $row->tries + 1;
            DB::table('newsx_letters')->where('id', $row->id)->update([
                'sent_at' => null, 'tries' => $tries, 'next_at' => $now->addMinutes(5 * $tries), 'failed_at' => $tries >= self::TRIES ? $now : null,
            ]);
            report($problem);
        }
    }
}
