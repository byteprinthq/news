<?php

declare(strict_types=1);

namespace News;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use News\Models\Note;

/** The pages for guests. Nothing in here knows who is asking. */
final class StatusController
{
    private const int KEEP = 30;

    public function page(Request $request): Response
    {
        abort_unless(Options::get('page'), 404);
        $language = Words::from($request);
        $html = Desk::remember("html:$language", self::KEEP, function () use ($language): array {
            $style = (string) file_get_contents(dirname(__DIR__).'/resources/status.css');

            return [
                'html' => view('ext-news::status', ['page' => StatusPage::data($language), 'language' => $language, 'style' => $style, 'intro' => self::intro($language), 'name' => config()->string('app.name')])->render(),
                'hash' => base64_encode(hash('sha256', $style, true)),
            ];
        });

        return $this->answer($request, $html['html'], 'text/html; charset=UTF-8', [
            'Content-Language' => $language,
            // No scripts at all: the page has none, and a note could not bring one along.
            'Content-Security-Policy' => "default-src 'none'; style-src 'sha256-{$html['hash']}'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
        ]);
    }

    public function json(Request $request): Response
    {
        abort_unless(Options::get('page'), 404);
        $body = ['name' => config()->string('app.name'), 'page' => url('/status')] + StatusPage::data(Words::from($request));

        return $this->answer($request, json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'application/json', ['Access-Control-Allow-Origin' => '*']);
    }

    public function feed(Request $request): Response
    {
        abort_unless(Options::get('page'), 404);
        $language = Words::from($request);
        $body = Desk::remember("feed:$language", self::KEEP, fn (): array => ['xml' => Atom::make(StatusPage::data($language), $language)]);

        return $this->answer($request, $body['xml'], 'application/atom+xml; charset=UTF-8', ['Access-Control-Allow-Origin' => '*']);
    }

    /** For the sign-in page: only what is marked for it. */
    public function signin(Request $request): Response
    {
        $language = Words::from($request);
        $body = Desk::remember("signin:$language", self::KEEP, fn (): array => [
            'notes' => Feed::live()->filter(fn (Note $note): bool => $note->signin && $note->isPublic() && $note->state() === 'live')
                ->map(fn (Note $note): array => array_diff_key(Feed::card($note, $language), ['place' => 0]) + ['at' => ($note->changed_at ?? $note->created_at)->toAtomString()])->values()->all(),
            'page' => Options::get('page') ? url('/status') : null,
        ]);

        return $this->answer($request, json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'application/json');
    }

    private static function intro(string $language): string
    {
        $intro = Options::get('intro');

        return $intro[$language] ?? $intro[Words::known(config()->string('app.locale', 'en'))] ?? $intro['en'] ?? '';
    }

    /** @param array<string, string> $headers */
    private function answer(Request $request, string $body, string $type, array $headers = []): Response
    {
        $answer = new Response($body, 200, ['Content-Type' => $type, 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer'] + $headers);
        $answer->setPublic()->setMaxAge(self::KEEP)->setVary('Accept-Language')->setEtag(hash('sha256', $body));
        $answer->isNotModified($request);

        return $answer;
    }

    public function words(string $language): JsonResponse
    {
        return (new JsonResponse(['words' => Words::ui($language)]))->setPublic()->setMaxAge(300);
    }
}
