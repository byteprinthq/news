<?php

declare(strict_types=1);

namespace News;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use News\Models\Note;
use Pterodactyl\Models\User;

/** One note to the people it is about, through Zrzur Bot, as many a minute as letters go out. */
final class RingNote implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $note, public bool $back, public int $after) {}

    public function handle(): void
    {
        $note = Note::query()->find($this->note);
        // Taken back, or solved before everybody was told: what is left of the first round is not sent.
        if ($note === null || ! $note->published || ($this->back !== ($note->solved_at !== null))) {
            return;
        }
        $pace = max(1, (int) Options::get('pace'));
        // Somebody who switched the letters of News off gets none of them; what is not mailed is chosen under Notifications alone.
        $ids = Letters::people($note, $note->wantsMail())->where('users.id', '>', $this->after)->orderBy('users.id')->limit($pace)->pluck('users.id');
        foreach (User::query()->whereKey($ids)->orderBy('id')->get() as $user) {
            Ring::person($user, $note, $this->back);
        }
        if ($ids->count() === $pace) {
            self::dispatch($this->note, $this->back, (int) $ids->last())->delay(60);
        }
    }
}
