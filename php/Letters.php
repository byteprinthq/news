<?php

declare(strict_types=1);

namespace News;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use News\Models\Note;
use Throwable;

/** Mail to the people a note is about: first the list, then so many a minute as the owner allows. */
final class Letters
{
    public function run(?CarbonImmutable $now = null): void
    {
        $now = ($now ?? CarbonImmutable::now())->utc();
        foreach (Note::query()->where('published', true)->where(fn ($query) => $query->where('mail', true)->orWhere('mail_people', true))->whereNull('mailed_at')->get() as $note) {
            if ($note->state($now) !== 'live' || $note->solved_at !== null) {
                continue;
            }
            DB::transaction(function () use ($note, $now): void {
                DB::table('newsx_letters')->insertOrIgnoreUsing(['note_id', 'user_id'], self::people($note)->selectRaw('?, users.id', [$note->id]));
                $note->forceFill(['mailed_at' => $now])->save();
            });
        }

        $due = DB::table('newsx_letters')->whereNull('sent_at')->whereNull('failed_at')
            ->where(fn (Builder $query) => $query->whereNull('next_at')->orWhere('next_at', '<=', $now))->orderBy('id')->limit(Options::get('pace'))->pluck('id');
        Guests::letters($now, Options::get('pace') - $due->count());
        foreach ($due as $id) {
            // A letter the queue lost is handed over again after an hour. The letter itself takes care that it is sent only once.
            DB::table('newsx_letters')->where('id', $id)->update(['next_at' => $now->addHour()]);
            try {
                SendLetter::dispatch($id);
            } catch (Throwable $problem) {
                DB::table('newsx_letters')->where('id', $id)->whereNull('sent_at')->update(['next_at' => $now->addMinute()]);
                report($problem);
            }
        }
    }

    /** Everybody a note is about. For letters without those who want no mail. */
    public static function people(Note $note, bool $forMail = true): Builder
    {
        $servers = DB::table('servers')->whereIn(['nodes' => 'node_id', 'eggs' => 'egg_id', 'servers' => 'id'][$note->place] ?? 'id', $note->targets);

        return DB::table('users')
            ->when($forMail, fn (Builder $query) => $query->whereNotIn('users.id', DB::table('newsx_people')->select('user_id')->where('no_mail', true)))
            ->when($note->place === 'admins', fn (Builder $query) => $query->where('root_admin', true))
            ->when($note->isForPeople(), fn (Builder $query) => $query->whereIn('users.id', $note->targets))
            // The sign-in page is for guests, and a place this version does not know is for nobody.
            ->when($note->place === 'signin' || ! in_array($note->place, Note::PLACES, true), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when(in_array($note->place, ['nodes', 'eggs', 'servers'], true), fn (Builder $query) => $query->where(fn (Builder $some) => $some
                ->whereIn('users.id', (clone $servers)->select('owner_id'))
                ->orWhereIn('users.id', DB::table('subusers')->select('user_id')->whereIn('server_id', (clone $servers)->select('id')))));
    }
}
