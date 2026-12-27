<?php

declare(strict_types=1);

namespace News\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * What became of a trouble.
 *
 * @property int $id
 * @property int $note_id
 * @property string $state
 * @property array<string, string> $texts
 * @property array<string, string>|null $own
 * @property CarbonImmutable $created_at
 */
final class Update extends Model
{
    public const array STATES = ['looking', 'found', 'watching', 'solved'];

    public const ?string UPDATED_AT = null;

    protected $table = 'newsx_updates';

    protected $guarded = [];

    protected $casts = ['texts' => 'array', 'own' => 'array', 'created_at' => Moment::class];

    /** What belongs to a note for chosen people lies in "own", as it does there. */
    protected static function booted(): void
    {
        self::retrieved(function (Update $one): void {
            if (is_array($one->own)) {
                $one->setAttribute('texts', $one->own);
            }
        });
    }

    /** @param array<string, string> $texts @return array{texts: array<string, string>, own: array<string, string>|null} what is written to the table */
    public static function folded(array $texts, Note $note): array
    {
        return $note->isForPeople() ? ['texts' => [$note->main => '…'], 'own' => $texts] : ['texts' => $texts, 'own' => null];
    }

    /** @return array{text: string, language: string} */
    public function words(string $language, string $main): array
    {
        foreach ([$language, $main, ...array_keys($this->texts)] as $one) {
            if (trim($this->texts[$one] ?? '') !== '') {
                return ['text' => $this->texts[$one], 'language' => $one];
            }
        }

        return ['text' => '', 'language' => $language];
    }

    /** @return array<string, mixed> */
    public function show(string $language, string $main): array
    {
        return ['id' => $this->id, 'state' => $this->state, 'at' => $this->created_at->toAtomString()] + $this->words($language, $main);
    }
}
