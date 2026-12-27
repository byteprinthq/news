<?php

declare(strict_types=1);

namespace News;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use News\Models\Note;
use Pterodactyl\Models\User;

/** Texts to use again: planned work is nearly the same every month. A writer has the own ones and those that were shared. */
final class SavedTexts
{
    private const int MOST = 100;

    public function all(Request $request): JsonResponse
    {
        $user = $this->need($request);
        $names = fn (object $row): array => (array) json_decode((string) $row->body, true);
        $rows = DB::table('newsx_texts')->where(fn ($query) => $query->where('user_id', $user->id)->orWhere('shared', true))->orderBy('name')->orderBy('id')->limit(500)->get();

        return new JsonResponse(['texts' => $rows->map(fn (object $row): array => ['id' => $row->id, 'name' => $row->name, 'shared' => (bool) $row->shared, 'mine' => $this->owns($user, $row)] + $names($row))->all()]);
    }

    /** The same name again takes the place of the own text with that name. */
    public function save(Request $request): JsonResponse
    {
        $user = $this->need($request);
        $languages = implode(',', Words::LANGUAGES);
        $clean = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:80'], 'shared' => ['required', 'boolean'],
            'kind' => ['required', Rule::in(Note::KINDS)], 'main' => ['required', Rule::in(Words::LANGUAGES)],
            'texts' => ['required', "array:$languages"], 'texts.*' => ['array:title,text,link_text'],
            'texts.*.title' => ['nullable', 'string', 'max:120'], 'texts.*.text' => ['nullable', 'string', 'max:5000'], 'texts.*.link_text' => ['nullable', 'string', 'max:60'],
            'link' => ['nullable', 'string', 'max:500', 'regex:/^https?:\/\/[^\s<>"]+$/i', 'url:http,https'],
            'tags' => ['present', 'array', 'max:3'], 'tags.*' => ['string', 'max:30'],
            'minutes' => ['nullable', 'integer', 'between:1,525600'], 'ahead' => ['required', 'integer', 'between:0,720'],
        ])->validate();
        $name = Checks::line($clean['name']);
        throw_if($name === '', ValidationException::withMessages(['name' => 'required']));
        $body = array_intersect_key($clean, array_flip(['kind', 'main', 'link', 'tags', 'minutes', 'ahead']));
        $body['texts'] = (object) array_map(fn (array $words): array => array_map(fn (?string $text): string => trim((string) $text), $words), $clean['texts']);
        $row = ['shared' => $clean['shared'], 'body' => json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'updated_at' => now()];
        $own = DB::table('newsx_texts')->where('user_id', $user->id)->where('name', $name);
        if ($own->exists()) {
            $own->update($row);
        } else {
            throw_if(DB::table('newsx_texts')->where('user_id', $user->id)->count() >= self::MOST, ValidationException::withMessages(['name' => 'full']));
            DB::table('newsx_texts')->insert($row + ['user_id' => $user->id, 'name' => $name, 'created_at' => now()]);
        }

        return $this->all($request);
    }

    public function remove(Request $request, int $text): Response
    {
        $user = $this->need($request);
        $row = DB::table('newsx_texts')->where('id', $text)->first();
        abort_unless($row !== null && $this->owns($user, $row), 404);
        DB::table('newsx_texts')->where('id', $text)->delete();

        return response()->noContent();
    }

    /** Administrators also tidy up what is shared. What somebody keeps for themselves is nobody else's business. */
    private function owns(User $user, object $row): bool
    {
        return (int) $row->user_id === (int) $user->id || ($user->root_admin && $row->shared);
    }

    private function need(Request $request): User
    {
        abort_unless(Desk::mayWrite($request->user()), 404);

        return $request->user();
    }

    public static function tidy(): void
    {
        DB::table('newsx_texts')->where('shared', false)->whereNotIn('user_id', User::query()->select('id'))->delete();
    }
}
