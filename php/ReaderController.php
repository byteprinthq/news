<?php

declare(strict_types=1);

namespace News;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use News\Models\Note;

/** What people read, close and choose. Everything here is about the person who asks. */
final class ReaderController
{
    public function now(Request $request): JsonResponse
    {
        $server = $request->query('server');
        $user = $request->user();

        return new JsonResponse($this->feed($request)->now(is_string($server) && preg_match('/^[a-f0-9]{8}$/', $server) ? $server : null) + [
            'line' => Options::get('line'),
            'writer' => Desk::mayWrite($user),
        ]);
    }

    public function all(Request $request): JsonResponse
    {
        return new JsonResponse($this->feed($request)->all(max(1, min(500, $request->integer('page', 1)))) + [
            'mail' => ! DB::table('newsx_people')->where('user_id', $request->user()->id)->where('no_mail', true)->exists(),
            'page' => Options::get('page') ? Address::page() : null,
        ]);
    }

    public function seen(Request $request): Response
    {
        $this->feed($request)->markSeen();

        return response()->noContent();
    }

    public function close(Request $request, int $note): Response
    {
        $note = Note::query()->findOrFail($note);
        $feed = $this->feed($request);
        abort_unless($feed->canSee($note), 404);
        abort_unless($note->closable, 409, Words::say('ui', 'wrong.not_closable', $request->user()->language));
        $feed->markSeen([$note->id], true);

        return response()->noContent();
    }

    /** The louder kind was read. Whoever may hide the note has hidden it with that; else it goes on as the quiet line. */
    public function heard(Request $request, int $note): Response
    {
        $note = Note::query()->findOrFail($note);
        $feed = $this->feed($request);
        abort_unless($feed->canSee($note), 404);
        $feed->markSeen([$note->id], $note->closable, true);

        return response()->noContent();
    }

    public function mail(Request $request): Response
    {
        $clean = $request->validate(['mail' => ['required', 'boolean']]);
        DB::table('newsx_people')->upsert([['user_id' => $request->user()->id, 'no_mail' => ! $clean['mail']]], ['user_id'], ['no_mail']);

        return response()->noContent();
    }

    private function feed(Request $request): Feed
    {
        $asked = $request->query('language');

        return new Feed($request->user(), Words::known(is_string($asked) ? $asked : $request->user()->language));
    }
}
