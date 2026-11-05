<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $fillable = [
        'key',
        'value',
    ];

    public static function get(string $key, ?string $default = null): ?string
    {
        $memo = self::requestMemo();

        if (! $memo->offsetExists($key)) {
            $memo[$key] = Cache::rememberForever(
                "setting.{$key}",
                fn () => static::query()->where('key', $key)->value('value'),
            );
        }

        return $memo[$key] ?? $default;
    }

    public static function set(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);

        Cache::forget("setting.{$key}");
        self::requestMemo()->offsetUnset($key);
    }

    /**
     * Per-request copy of the settings already read, so a key read several
     * times in one request hits the cache store only once.
     *
     * @return \ArrayObject<string, string|null>
     */
    private static function requestMemo(): \ArrayObject
    {
        if (! app()->bound('settings.request-memo')) {
            app()->instance('settings.request-memo', new \ArrayObject);
        }

        return app('settings.request-memo');
    }
}
