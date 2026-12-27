<?php

declare(strict_types=1);

namespace News;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use News\Models\Note;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionRepository;

/**
 * What Zrzur Bot hears about a note: the rules of the administrator once, and the people. Those who get a letter anyway hear of it
 * where the letter is sent (SendLetter); planned work and troubles that are not mailed, and the good end of a trouble, go out from here.
 */
final class Ring
{
    public function run(?CarbonImmutable $now = null): void
    {
        if (! class_exists(\ZrzurBot\Hand::class) || ! app(ExtensionRepository::class)->enabled()->has('zrzurbot')) {
            return;
        }
        $now = ($now ?? CarbonImmutable::now())->utc();
        $fresh = $now->subDay();
        // Notes to chosen people have columns of their own, see the migration.
        $due = fn (string $its) => Note::query()->where('published', true)->where(fn ($query) => $query
            ->where(fn ($new) => $new->whereNull("{$its}rung_at")->whereNull('solved_at'))
            ->orWhere(fn ($over) => $over->where('kind', 'trouble')->whereNotNull("{$its}rung_at")->whereNull("{$its}rung_back_at")->where('solved_at', '>=', $fresh)));
        $notes = $due('')->whereNotIn('place', ['signin', 'people'])->get()->concat($due('people_')->where('place', 'people')->get());
        foreach ($notes as $note) {
            $back = $note->solved_at !== null;
            if (! $back) {
                // Only what is news: written, or become visible, within the last day.
                $seen = $note->visibleFrom($note->turn($now)) ?? $note->turn($now)['start'] ?? null;
                if ($note->state($now) !== 'live' || max($note->changed_at, $seen) < $fresh) {
                    continue;
                }
            }
            $column = ($note->isForPeople() ? 'people_' : '').($back ? 'rung_back_at' : 'rung_at');
            // Once per happening, also when two run at the same moment.
            if (DB::table('newsx_notes')->where('id', $note->id)->whereNull($column)->update([$column => $now]) !== 1) {
                continue;
            }
            $kind = $back ? 'back' : self::kind($note);
            // What is for administrators or single servers is not said in a room of the team.
            if ($note->isPublic() || $note->place === 'nodes') {
                Zrzur::event($kind, null, self::words($note, Words::known($note->main)), url('/account/news'));
            }
            if ($back || (! $note->wantsMail() && $note->kind !== 'info' && $note->kind !== 'good')) {
                RingNote::dispatch($note->id, $back, 0);
            }
        }
    }

    /** True: Zrzur Bot tells this person (or they want to hear nothing), so no letter is written. */
    public static function person(User $user, Note $note, bool $back = false): bool
    {
        return Zrzur::person($user, $back ? 'back' : self::kind($note), self::words($note, Words::known($user->language)), url('/account/news'));
    }

    private static function kind(Note $note): string
    {
        return in_array($note->kind, ['work', 'trouble'], true) ? $note->kind : 'note';
    }

    /** @return array{title: string, text: string} */
    private static function words(Note $note, string $language): array
    {
        $words = $note->words($language);
        $turn = $note->turn();
        $when = $note->kind === 'work' && isset($turn['start'], $turn['end'])
            ? Words::say('mail', 'when', $language, ['from' => $turn['start']->setTimezone($note->zone)->format('Y-m-d H:i'), 'to' => $turn['end']->setTimezone($note->zone)->format('Y-m-d H:i'), 'zone' => $note->zone]).'. '
            : '';

        return ['title' => $words['title'], 'text' => mb_substr($when.Markdown::plain($words['text']), 0, 190)];
    }
}
