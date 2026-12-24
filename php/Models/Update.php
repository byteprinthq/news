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
 * @property CarbonImmutable $created_at
 */
final class Update extends Model
{
    public const array STATES = ['looking', 'found', 'watching', 'solved'];

    public const ?string UPDATED_AT = null;

    protected $table = 'newsx_updates';

    protected $guarded = [];

    protected $casts = ['texts' => 'array', 'created_at' => Moment::class];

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
