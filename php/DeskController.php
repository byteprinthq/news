<?php

declare(strict_types=1);

namespace News;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use News\Models\Note;
use News\Models\Update;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** For writers. Every action asks for the right first; whoever has it not does not learn that there is something here. */
final class DeskController
{
    private const int SIZE = 25;

    public function notes(Request $request): JsonResponse
    {
        $user = $this->need($request);
        $reach = Desk::reach($user);
        $view = $request->query('view') === 'over' ? 'over' : 'open';
        $page = max(1, $request->integer('page', 1));
        $now = CarbonImmutable::now();
        // What is over by its end is found in the database; repeated work ends by its own rule and is asked one by one.
        $over = fn ($query) => $query->where('published', true)->where('repeat', 'none')->whereNotNull('ends_at')->where('ends_at', '<=', $now->utc());
        $notes = Note::query()->withCount(['updates'])
            ->when($view === 'over', fn ($query) => $query->where(fn ($some) => $some->where($over)->orWhere('repeat', '!=', 'none')), fn ($query) => $query->whereNot($over))
            ->orderByDesc('id')->get()
            ->filter(fn (Note $note): bool => Desk::maySee($user, $reach, $note) && ($note->state($now) === 'over') === ($view === 'over'))->values();
        $order = ['draft' => 0, 'live' => 1, 'planned' => 2, 'over' => 3];
        $sorted = $notes->sortBy(fn (Note $note): int => $order[$note->state($now)])->values()->forPage($page, self::SIZE);
        $letters = DB::table('newsx_letters')->whereIn('note_id', $sorted->pluck('id'))->groupBy('note_id')->selectRaw('note_id, count(*) as everybody, count(sent_at) as sent, count(failed_at) as failed')->get()->keyBy('note_id');
        // A writer does not learn the sign-in names of administrators.
        $authors = User::query()->whereKey($sorted->pluck('author_id')->filter())->when($reach !== null, fn ($query) => $query->where('root_admin', false))->pluck('username', 'id');

        return new JsonResponse([
            'notes' => $sorted->map(fn (Note $note): array => $this->row($note, $request) + [
                'unused' => $note->auto && ! $note->published && $note->author_id === null,
                'author' => $authors[$note->author_id] ?? null,
                'letters' => isset($letters[$note->id]) ? ['sent' => (int) $letters[$note->id]->sent, 'all' => (int) $letters[$note->id]->everybody, 'failed' => (int) $letters[$note->id]->failed] : null,
            ])->values()->all(),
            'total' => $notes->count(), 'page' => $page, 'per_page' => self::SIZE,
        ]);
    }

    public function one(Request $request, int $note): JsonResponse
    {
        $this->need($request);

        return new JsonResponse($this->full($this->note($request, $note)));
    }

    public function add(Request $request): JsonResponse
    {
        $user = $this->need($request);
        $note = Desk::save(new Note, $request->all(), $user);
        $this->log($note->published ? 'publish' : 'draft', $note);

        return new JsonResponse($this->full($note), 201);
    }

    public function save(Request $request, int $note): JsonResponse
    {
        $user = $this->need($request);
        $note = $this->note($request, $note);
        $was = $note->published;
        Desk::save($note, $request->all(), $user);
        $this->log(! $was && $note->published ? 'publish' : ($was && ! $note->published ? 'withdraw' : 'edit'), $note);

        return new JsonResponse($this->full($note));
    }

    public function remove(Request $request, int $note): Response
    {
        $this->need($request);
        $note = $this->note($request, $note);
        $note->delete();
        Desk::changed();
        $this->log('remove', $note);

        return response()->noContent();
    }

    /** Not shown any more from now on. It stays among what was. */
    public function end(Request $request, int $note): Response
    {
        $this->need($request);
        $note = $this->note($request, $note);
        abort_unless($note->published && $note->state() !== 'over', 409);
        $now = CarbonImmutable::now();
        // Work that never began has no time it took. It ends where it would have begun.
        $note->update(['ends_at' => $now, 'starts_at' => $note->starts_at !== null && $note->starts_at > $now ? $now : $note->starts_at, 'repeat' => 'none', 'repeat_until' => null]);
        Desk::changed();
        $this->log('end', $note);

        return response()->noContent();
    }

    public function update(Request $request, int $note): JsonResponse
    {
        $this->need($request);
        $note = $this->note($request, $note);
        abort_unless($note->kind === 'trouble', 409);
        $update = Desk::update($note, $request->all());
        $this->log('update', $note, ['state' => $update->state]);

        return new JsonResponse($this->full($note->refresh()), 201);
    }

    public function removeUpdate(Request $request, int $note, int $update): JsonResponse
    {
        $this->need($request);
        $note = $this->note($request, $note);
        Update::query()->where('note_id', $note->id)->findOrFail($update)->delete();
        Desk::changed();
        $this->log('update-remove', $note);

        return new JsonResponse($this->full($note->refresh()));
    }

    /** How many people a letter would reach. */
    public function people(Request $request): JsonResponse
    {
        $user = $this->need($request);
        $clean = $request->validate(['place' => ['required', 'string', 'in:'.implode(',', Note::PLACES)], 'targets' => ['array', 'max:500'], 'targets.*' => ['integer']]);
        $note = new Note(['place' => $clean['place'], 'targets' => array_map(intval(...), $clean['targets'] ?? [])]);
        abort_unless(Desk::inReach(Desk::reach($user), $note->place, $note->targets), 404);

        return new JsonResponse(['people' => Letters::people($note)->count(), 'guests' => $request->boolean('status') && $note->isPublic() && Guests::on() ? Guests::count() : null]);
    }

    /** Nodes, eggs or servers to choose from: names and numbers, nothing else about them. A writer finds only those of the own servers, from two letters on. */
    public function targets(Request $request, string $kind): JsonResponse
    {
        $reach = Desk::reach($this->need($request));
        $clean = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'ids' => ['nullable', 'array', 'max:500'], 'ids.*' => ['integer']]);
        if ($kind === 'people') {
            return $this->names($reach, $clean);
        }
        $model = ['nodes' => Node::class, 'eggs' => Egg::class, 'servers' => Server::class][$kind];
        if ($reach !== null && ! isset($clean['ids']) && mb_strlen(trim((string) ($clean['search'] ?? ''))) < 2) {
            return new JsonResponse(['targets' => [], 'short' => true]);
        }
        $like = '%'.addcslashes((string) ($clean['search'] ?? ''), '%_\\').'%';
        $found = $model::query()->toBase()->select(['id', 'name'])
            ->when($reach !== null, fn ($query) => $query->whereIn('id', $reach[$kind]))
            ->when(isset($clean['ids']), fn ($query) => $query->whereIn('id', $clean['ids']), fn ($query) => $query->where('name', 'like', $like)->limit(50))
            ->orderBy('name')->get();

        return new JsonResponse(['targets' => $found->all(), 'short' => false]);
    }

    /** People to write to. Only administrators, who find them in the list of users anyway. @param array{nodes: list<int>, eggs: list<int>, servers: list<int>}|null $reach @param array{search?: string|null, ids?: list<int>} $clean */
    private function names(?array $reach, array $clean): JsonResponse
    {
        abort_unless($reach === null, 404);
        $like = '%'.addcslashes((string) ($clean['search'] ?? ''), '%_\\').'%';
        $found = User::query()->toBase()->select(['id', 'username', 'email'])
            ->when(isset($clean['ids']), fn ($query) => $query->whereIn('id', $clean['ids']), fn ($query) => $query->where(fn ($some) => $some->where('username', 'like', $like)->orWhere('email', 'like', $like))->limit(50))
            ->orderBy('username')->get();

        return new JsonResponse(['targets' => $found->map(fn (object $one): array => ['id' => $one->id, 'name' => "$one->username ($one->email)"])->all(), 'short' => false]);
    }

    /** Whatever a writer may not write to is not there for this writer: neither to read nor to change. */
    private function note(Request $request, int $id): Note
    {
        $note = Note::query()->findOrFail($id);
        abort_unless(Desk::maySee($request->user(), Desk::reach($request->user()), $note), 404);

        return $note;
    }

    private function need(Request $request): User
    {
        $user = $request->user();
        abort_unless(Desk::mayWrite($user), 404);

        return $user;
    }

    /** @param array<string, string> $more */
    private function log(string $what, Note $note, array $more = []): void
    {
        Activity::event("admin:news.$what")->withRequestMetadata()->property(['title' => $note->isForPeople() ? '…' : $note->words('en')['title']] + $more)->log();
    }

    /** @return array<string, mixed> */
    private function row(Note $note, Request $request): array
    {
        $turn = $note->turn();
        $language = Words::known(is_string($request->query('language')) ? $request->query('language') : $request->user()->language);
        $words = $note->words($language);

        return [
            'id' => $note->id, 'state' => $note->state(), 'kind' => $note->kind, 'title' => $words['title'], 'language' => $words['language'], 'place' => $note->place, 'targets' => count($note->targets),
            'signin' => $note->signin, 'status' => $note->status, 'pinned' => $note->pinned, 'auto' => $note->auto, 'repeat' => $note->repeat, 'solved' => $note->solved_at !== null,
            'start' => ($turn['start'] ?? $note->starts_at)?->toAtomString(), 'end' => ($turn['end'] ?? $note->ends_at)?->toAtomString(), 'from' => $note->visibleFrom($turn)?->toAtomString(),
            'loud' => $note->loud, 'tags' => $note->labels($language),
            'mail' => $note->wantsMail(), 'mailed' => $note->mailed_at !== null, 'updates' => $note->updates_count ?? 0, 'at' => ($note->changed_at ?? $note->updated_at)?->toAtomString(),
        ];
    }

    /** @return array<string, mixed> */
    private function full(Note $note): array
    {
        return [
            'id' => $note->id, 'state' => $note->state(), 'published' => $note->published, 'kind' => $note->kind, 'place' => $note->place, 'targets' => $note->targets,
            'texts' => (object) $note->texts, 'main' => $note->main, 'link' => $note->link, 'signin' => $note->signin, 'status' => $note->status, 'closable' => $note->closable, 'pinned' => $note->pinned,
            'starts_at' => $note->starts_at?->toAtomString(), 'ends_at' => $note->ends_at?->toAtomString(), 'ahead' => $note->ahead, 'repeat' => $note->repeat,
            'repeat_until' => $note->repeat_until?->toAtomString(), 'zone' => $note->zone, 'loud' => $note->loud, 'tags' => $note->tags ?? [], 'checks' => $note->checks ?? [], 'mail' => $note->wantsMail(), 'mailed' => $note->mailed_at !== null, 'auto' => $note->auto, 'solved' => $note->solved_at !== null,
            'updates' => $note->updates()->get()->map(fn (Update $one): array => ['id' => $one->id, 'state' => $one->state, 'texts' => (object) $one->texts, 'at' => $one->created_at->toAtomString()])->all(),
        ];
    }
}
