<?php

declare(strict_types=1);

namespace News;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use News\Models\Note;

/**
 * Guests who want what stands on the status page by email. Nobody gets anything before the address itself said yes, and one press ends it.
 * Nobody learns from our answers whether an address is in the list.
 */
final class Guests
{
    /** Hours a letter with the question is good for. */
    private const int HOURS = 48;

    /** So many letters with the question go to one address in that time, one an hour. */
    private const int LETTERS = 3;

    /** So many questions leave in an hour, whoever asks for them. */
    private const int HOURLY = 60;

    /** So many times an hour one visitor may ask. */
    private const int VISITOR = 5;

    public static function on(): bool
    {
        $options = Options::all();

        return $options['page'] && $options['guests'];
    }

    public static function count(): int
    {
        return DB::table('newsx_guests')->whereNotNull('confirmed_at')->count();
    }

    /** Whether there was room for the wish. Whether the address was new is not said. */
    public static function ask(string $email, string $language, string $visitor): bool
    {
        // One home with IPv6 has more addresses than there are people.
        $visitor = (string) preg_replace('/^::ffff:(?=\d+\.)/i', '', $visitor);
        $visitor = str_contains($visitor, ':') ? bin2hex(substr((string) @inet_pton($visitor), 0, 8)) : $visitor;
        if (! RateLimiter::attempt('newsx:guest:'.hash('sha256', $visitor), self::VISITOR, fn (): bool => true, 3600)) {
            return false;
        }
        // Before we look: the same answer for an address that is in the list and one that is not.
        if (RateLimiter::tooManyAttempts('newsx:guests', self::HOURLY)) {
            return false;
        }
        $now = CarbonImmutable::now()->utc();
        $email = mb_strtolower(trim($email));
        $mark = self::mark($email);
        $row = DB::table('newsx_guests')->where('mark', $mark)->first();
        $late = $row !== null && $row->confirmed_at === null && CarbonImmutable::parse($row->asked_at, 'UTC') < $now->subHours(self::HOURS);
        if ($late) {
            DB::table('newsx_guests')->where('id', $row->id)->whereNull('confirmed_at')->delete();
            $row = null;
        }
        if ($row !== null && ($row->confirmed_at !== null || $row->letters >= self::LETTERS || CarbonImmutable::parse($row->asked_at, 'UTC') > $now->subHour())) {
            return true;
        }
        if (! RateLimiter::attempt('newsx:guests', self::HOURLY, fn (): bool => true, 3600)) {
            return false;
        }
        if ($row === null) {
            // Two at the same moment are one.
            if (DB::table('newsx_guests')->insertOrIgnore(['mark' => $mark, 'email' => Crypt::encryptString($email), 'language' => $language, 'asked_at' => $now, 'letters' => 1]) === 1) {
                SendGuest::dispatch('confirm', (int) DB::table('newsx_guests')->where('mark', $mark)->value('id'));
            }
        } elseif (DB::table('newsx_guests')->where('id', $row->id)->where('letters', $row->letters)->update(['asked_at' => $now, 'language' => $language, 'letters' => $row->letters + 1]) === 1) {
            SendGuest::dispatch('confirm', (int) $row->id);
        }

        return true;
    }

    /** The row a link in a letter belongs to; null when the link is wrong, too old or used up. */
    public static function row(string $what, int $id, string $sign): ?object
    {
        $row = DB::table('newsx_guests')->where('id', $id)->first();
        if ($row === null || ! hash_equals(self::sign($what, $row), $sign)) {
            return null;
        }

        return $what === 'confirm' && $row->confirmed_at === null && CarbonImmutable::parse($row->asked_at, 'UTC') < CarbonImmutable::now()->subHours(self::HOURS) ? null : $row;
    }

    public static function confirm(object $row): void
    {
        DB::table('newsx_guests')->where('id', $row->id)->whereNull('confirmed_at')->update(['confirmed_at' => CarbonImmutable::now()->utc()]);
    }

    public static function end(object $row): void
    {
        DB::table('newsx_guests')->where('id', $row->id)->delete();
    }

    public static function forget(string $email): bool
    {
        return DB::table('newsx_guests')->where('mark', self::mark(mb_strtolower(trim($email))))->delete() > 0;
    }

    public static function link(string $what, object $row): string
    {
        return Address::to("/status/mail/$what/$row->id/".self::sign($what, $row));
    }

    /** First the list for each new note, then as many letters as there is room for in this minute. */
    public static function letters(CarbonImmutable $now, int $room): void
    {
        if (! self::on()) {
            return;
        }
        $fresh = $now->subDay();
        $notes = Note::query()->where('published', true)->where('status', true)->whereIn('place', Note::PUBLIC)->whereNull('guests_at')->whereNull('solved_at')->get();
        foreach ($notes as $note) {
            $seen = $note->visibleFrom($note->turn($now));
            // Only what is news: whoever switches this on does not send around what stood there for weeks.
            if ($note->state($now) !== 'live' || max($note->changed_at, $seen) < $fresh) {
                continue;
            }
            DB::transaction(function () use ($note, $now): void {
                if (DB::table('newsx_notes')->where('id', $note->id)->whereNull('guests_at')->update(['guests_at' => $now]) === 1) {
                    DB::table('newsx_guest_letters')->insertOrIgnoreUsing(['note_id', 'guest_id'], DB::table('newsx_guests')->whereNotNull('confirmed_at')->selectRaw('?, id', [$note->id]));
                }
            });
        }
        if ($room < 1) {
            return;
        }
        $due = DB::table('newsx_guest_letters')->whereNull('sent_at')->whereNull('failed_at')->where(fn ($query) => $query->whereNull('next_at')->orWhere('next_at', '<=', $now))->orderBy('id')->limit($room)->pluck('id');
        foreach ($due as $id) {
            DB::table('newsx_guest_letters')->where('id', $id)->update(['next_at' => $now->addHour()]);
            SendGuest::dispatch('note', (int) $id);
        }
    }

    public static function tidy(): void
    {
        $now = CarbonImmutable::now()->utc();
        DB::table('newsx_guests')->whereNull('confirmed_at')->where('asked_at', '<', $now->subHours(self::HOURS))->delete();
        foreach (['sent_at', 'failed_at'] as $key) {
            DB::table('newsx_guest_letters')->where($key, '<', $now->subDays(30))->delete();
        }
    }

    private static function mark(string $email): string
    {
        return hash_hmac('sha256', "news-guest|$email", config()->string('app.key'));
    }

    private static function sign(string $what, object $row): string
    {
        return substr(hash_hmac('sha256', "news-guest-$what|$row->id|$row->mark", config()->string('app.key')), 0, 40);
    }
}
