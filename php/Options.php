<?php

declare(strict_types=1);

namespace News;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/** The owner's choices. Read anew each time: the queue and the schedule live longer than a setting. */
final class Options
{
    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return ['line' => 'top', 'page' => false, 'intro' => [], 'auto' => 'draft', 'after' => 5, 'pace' => 30];
    }

    /** @return array<string, mixed> */
    public static function all(): array
    {
        $kept = (new ExtensionSettings('news'))->get('options', []);

        return array_intersect_key(is_array($kept) ? $kept : [], self::defaults()) + self::defaults();
    }

    /** Whether somebody ever pressed Save in the settings. */
    public static function saved(): bool
    {
        return is_array((new ExtensionSettings('news'))->get('options'));
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key];
    }

    /** @param array<string, mixed> $input */
    public static function save(array $input): void
    {
        $clean = Validator::make($input, [
            'line' => ['required', Rule::in(['top', 'bottom'])],
            'page' => ['required', 'boolean'],
            'intro' => ['present', 'array:'.implode(',', Words::LANGUAGES)],
            'intro.*' => ['nullable', 'string', 'max:500'],
            // off: nothing happens by itself. draft: a writer decides. publish: people read it at once.
            'auto' => ['required', Rule::in(['off', 'draft', 'publish'])],
            'after' => ['required', 'integer', 'between:2,60'],
            'pace' => ['required', 'integer', 'between:1,500'],
        ])->validate();
        $clean['page'] = (bool) $clean['page'];
        $clean['after'] = (int) $clean['after'];
        $clean['pace'] = (int) $clean['pace'];
        $clean['intro'] = array_filter(array_map(fn (?string $text): string => trim((string) $text), $clean['intro']));
        (new ExtensionSettings('news'))->set('options', $clean);
    }
}
