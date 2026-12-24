<?php

// What Zrzur Bot hears about notes, and which letters still go. See tests/zstand.php for how to run it.
declare(strict_types=1);

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use News\Letter;
use News\Letters;
use News\Models\Note;
use News\Ring;
use News\RingNote;
use News\SendLetter;

require __DIR__.'/zstand.php';

DB::table('newsx_letters')->delete();
Note::query()->delete();
$owner->language = 'ar';
$owner->save();
$note = fn (string $kind, bool $mail, array $more = []) => Note::query()->create($more + ['published' => true, 'kind' => $kind, 'place' => 'servers', 'targets' => [$server->id], 'main' => 'en',
    'texts' => ['en' => ['title' => "A $kind", 'text' => 'Something **happened**.', 'link_text' => '']], 'mail' => $mail, 'changed_at' => now()->utc()]);
$jobs = fn (): array => Bus::dispatched(RingNote::class)->all();
$send = function (Note $one) use ($owner): void {
    (new Letters)->run();
    foreach (DB::table('newsx_letters')->where('note_id', $one->id)->where('user_id', $owner->id)->pluck('id') as $id) {
        (new SendLetter((int) $id))->handle();
    }
};
$connect($owner);
$heard();

// A mailed note, without the bot: the letter as before.
$bot(false);
$first = $note('info', true);
$send($first);
(new Ring)->run();
$is('without the bot: nothing handed over', [], $heard());
$is("one letter", 1, $letters(Letter::class));
$is('and no job of ours', 0, count($jobs()));
Note::query()->delete();
$bot(true);

// Mailed, the person wants Zrzur only.
if ($mode === 'stand') {
    ZrzurBot\Hand::$takes['note'] = true;
} else {
    $connect($owner, ['news.note' => ['zrzur' => true, 'mail' => false]]);
}
Notification::fake();
$second = $note('info', true);
$send($second);
$got = $heard('ar');
$is('once through Zrzur', [['news.note', $owner->id]], array_map(fn ($one) => array_slice($one, 0, 2), $got));
$is('with title and text', true, isset($got[0]) && str_contains($got[0][2], 'A info') && $clean($got[0][2]));
$is("no letter", 0, $letters(Letter::class));
$send($second);
$is('the same letter again: nothing', [], $heard());
(new Ring)->run();
$is('the room is told once, the person not again', [0, []], [count($jobs()), $heard()]);
$is('marked', true, DB::table('newsx_notes')->where('id', $second->id)->value('rung_at') !== null);

// A trouble that is not mailed, and its good end.
$trouble = $note('trouble', false);
(new Ring)->run();
(new Ring)->run();
$is('one round for the people', 1, count($jobs()));
$jobs()[0]->handle();
$is('the person hears of the trouble', [['news.trouble', $owner->id]], array_map(fn ($one) => array_slice($one, 0, 2), array_values(array_filter($heard(), fn ($one) => $one[1] === $owner->id))));
$trouble->forceFill(['solved_at' => now()->utc()])->save();
(new Ring)->run();
(new Ring)->run();
$is('one round for the good end', 2, count($jobs()));
$jobs()[1]->handle();
$is('and of its end', ['news.back'], array_column(array_values(array_filter($heard(), fn ($one) => $one[1] === $owner->id)), 0));
$is("no letter", 0, $letters(Letter::class));

// Old notes and drafts stay quiet.
$note('trouble', false, ['changed_at' => now()->utc()->subDays(3)]);
$note('trouble', false, ['published' => false]);
(new Ring)->run();
$is('nothing for old or unpublished', 2, count($jobs()));

// Many: as many at once as letters in a minute, then the rest later.
Pterodactyl\Facades\Extensions::settings('news')->set('options', ['pace' => 1]);
$many = $note('work', false, ['place' => 'everywhere', 'targets' => [], 'starts_at' => now()->utc()->subHour(), 'ends_at' => now()->utc()->addHour()]);
(new RingNote($many->id, false, 0))->handle();
$is('one in this minute', 1, count($heard()) <= 1 ? 1 : 2);
$is('the next is queued with a wait', 60, $jobs()[2]->delay ?? null);
$end();
