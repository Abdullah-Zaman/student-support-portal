<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Uses a ULID as the public route key while the integer id stays the primary
 * key and the target of every foreign key. Old integer URLs no longer resolve.
 *
 * @mixin Model
 */
trait HasUlid
{
    public static function bootHasUlid(): void
    {
        static::creating(function (Model $model): void {
            if (blank($model->getAttribute('ulid'))) {
                $model->setAttribute('ulid', Str::lower((string) Str::ulid()));
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }
}
