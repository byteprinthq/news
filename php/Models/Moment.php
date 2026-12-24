<?php

declare(strict_types=1);

namespace News\Models;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A moment, kept in UTC whatever the zone of the panel is. The panel writes its own times by its local clock: then one hour each autumn exists twice, and
 * everything moves when the owner changes the zone. Whoever asks the database about such a column gives it a time in UTC too.
 *
 * @implements CastsAttributes<CarbonImmutable, DateTimeInterface|string>
 */
final class Moment implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse((string) $value, 'UTC')->setTimezone(config()->string('app.timezone', 'UTC'));
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value)->utc()->format('Y-m-d H:i:s');
    }
}
