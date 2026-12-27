<?php

declare(strict_types=1);

namespace News;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Event;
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
                'html' => view('ext-news::status', ['page' => StatusPage::data($language), 'language' => $language, 'style' => $style, 'intro' => self::intro($language), 'name' => config()->string('app.name'), 'guests' => Guests::on()])->render(),
                'hash' => base64_encode(hash('sha256', $style, true)),
            ];
        });
        // The one form there is goes to the panel, and only when guests may ask for letters.
        $form = Guests::on() ? "'self' ".Address::origin(Address::to()) : "'none'";

        return $this->answer($request, $html['html'], 'text/html; charset=UTF-8', [
            'Content-Language' => $language,
            // No scripts at all: the page has none, and a note could not bring one along.
            'Content-Security-Policy' => "default-src 'none'; style-src 'sha256-{$html['hash']}'; base-uri 'none'; form-action $form; frame-ancestors 'none'",
        ]);
    }

    /** One line for a website of the owner, as a picture. */
    public function badge(Request $request): Response
    {
        abort_unless(Options::get('page'), 404);
        [$language, $theme] = [Words::from($request), self::theme($request)];
        $svg = Desk::remember("badge:$language:$theme", self::KEEP, fn (): array => ['svg' => Badge::make(config()->string('app.name'), StatusPage::data($language)['state'], $language, $theme)]);

        return $this->answer($request, $svg['svg'], 'image/svg+xml; charset=UTF-8', [
            // Opened by itself a picture is a page. This one may do nothing.
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'; sandbox", 'Cross-Origin-Resource-Policy' => 'cross-origin', 'Access-Control-Allow-Origin' => '*',
        ]);
    }

    /**
     * The small box for a website of the owner. The only page of the panel that another website may show in a frame: it holds what guests
     * may read anyway, takes nothing in, and has neither scripts nor cookies.
     */
    public function box(Request $request): Response
    {
        abort_unless(Options::get('page'), 404);
        [$language, $theme] = [Words::from($request), self::theme($request)];
        $html = Desk::remember("box:$language:$theme", self::KEEP, function () use ($language, $theme): array {
            $style = (string) file_get_contents(dirname(__DIR__).'/resources/box.css');

            return ['html' => view('ext-news::box', ['page' => StatusPage::data($language), 'language' => $language, 'look' => $theme, 'style' => $style, 'name' => config()->string('app.name')])->render(), 'hash' => base64_encode(hash('sha256', $style, true))];
        });
        $sites = Options::get('sites');
        $answer = $this->answer($request, $html['html'], 'text/html; charset=UTF-8', [
            'Content-Language' => $language,
            'Content-Security-Policy' => "default-src 'none'; style-src 'sha256-{$html['hash']}'; base-uri 'none'; form-action 'none'; frame-ancestors ".($sites === [] ? '*' : implode(' ', ["'self'", ...$sites])),
        ]);
        // The panel puts X-Frame-Options: DENY on every answer that has none, as the very last step. It is taken off again, for this answer alone.
        Event::listen(function (RequestHandled $handled) use ($answer): void {
            if ($handled->response === $answer) {
                $answer->headers->remove('X-Frame-Options');
            }
        });

        return $answer;
    }

    private static function theme(Request $request): string
    {
        $asked = $request->query('theme');

        return in_array($asked, ['light', 'dark'], true) ? $asked : 'auto';
    }

    public function json(Request $request): Response
    {
        abort_unless(Options::get('page'), 404);
        $body = ['name' => config()->string('app.name'), 'page' => Address::page()] + StatusPage::plain(StatusPage::data(Words::from($request)));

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
            'page' => Options::get('page') ? Address::page() : null,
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
