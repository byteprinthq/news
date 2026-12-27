<?php

declare(strict_types=1);

namespace News;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Letters for guests: asking for them, saying yes, and ending them. Nobody is signed in here; the link in a letter is the key. */
final class GuestController
{
    /** The same answer whether the address was new, known or refused by our limits for one address. */
    public function ask(Request $request): Response
    {
        abort_unless(Guests::on(), 404);
        $language = Words::from($request);
        $email = $request->input('email');
        $email = is_string($email) ? trim($email) : '';
        if (strlen($email) > 191 || filter_var($email, FILTER_VALIDATE_EMAIL) === false || preg_match('/[\x00-\x20\x7f-\xff]/', $email) === 1) {
            return $this->page($language, 'guest.wrong', 422);
        }
        // A field people do not see. Whoever fills it in is a program, and is told what everybody is told.
        if ((string) (is_string($request->input('website')) ? $request->input('website') : '') === '' && ! Guests::ask($email, $language, (string) $request->ip())) {
            return $this->page($language, 'guest.busy', 429);
        }

        return $this->page($language, 'guest.sent');
    }

    /** Only shows the button. Programs that look through mail follow every link in it. */
    public function look(Request $request, string $what, string $guest, string $sign): Response
    {
        $row = $this->row($what, $guest, $sign);
        $language = $row === null ? Words::from($request) : Words::known($row->language);
        if ($row === null || ($what === 'confirm' && $row->confirmed_at !== null)) {
            return $this->page($language, $row === null ? 'guest.gone' : 'guest.confirmed');
        }

        return $this->page($language, "guest.$what", 200, Guests::link($what, $row));
    }

    /** The button, and the one press inside a mail program. */
    public function press(Request $request, string $what, string $guest, string $sign): Response
    {
        $row = $this->row($what, $guest, $sign);
        if ($row === null) {
            return $this->page(Words::from($request), 'guest.gone');
        }
        $what === 'confirm' ? Guests::confirm($row) : Guests::end($row);

        return $this->page(Words::known($row->language), $what === 'confirm' ? 'guest.confirmed' : 'guest.ended');
    }

    /** Ending works for as long as there is somebody in the list, also when the owner switched the letters off. */
    private function row(string $what, string $guest, string $sign): ?object
    {
        abort_unless($what === 'end' || Guests::on(), 404);

        return Guests::row($what, (int) $guest, $sign);
    }

    private function page(string $language, string $say, int $code = 200, ?string $button = null): Response
    {
        $style = (string) file_get_contents(dirname(__DIR__).'/resources/status.css');
        $form = $button === null ? "'none'" : "'self' ".Address::origin(Address::to());

        return new Response(view('ext-news::guest', ['language' => $language, 'say' => $say, 'button' => $button, 'style' => $style, 'name' => config()->string('app.name')])->render(), $code, [
            'Content-Type' => 'text/html; charset=UTF-8', 'Content-Language' => $language, 'Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => "default-src 'none'; style-src 'sha256-".base64_encode(hash('sha256', $style, true))."'; base-uri 'none'; form-action $form; frame-ancestors 'none'",
        ]);
    }
}
