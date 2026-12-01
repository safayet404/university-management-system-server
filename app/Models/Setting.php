<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    use \App\Models\Concerns\BelongsToInstitution;
    protected $fillable = ['group', 'key', 'value', 'type', 'label', 'description', 'is_public'];

    protected $casts = ['is_public' => 'boolean'];

    // Get a setting value by key
    public static function get(string $key, mixed $default = null): mixed
    {
        $setting = Cache::remember(static::cacheKey($key), 3600, fn() => static::where('key', $key)->first());
        if (!$setting) return $default;
        return static::castValue($setting->value, $setting->type);
    }

    // Set a setting value
    public static function set(string $key, mixed $value): void
    {
        static::where('key', $key)->update(['value' => $value]);
        static::forget($key);
    }

    /** Drop the cached value after changing a setting of the current institution */
    public static function forget(string $key): void
    {
        Cache::forget(static::cacheKey($key));
    }

    private static function cacheKey(string $key): string
    {
        return 'setting:' . (\App\Support\Institution::id() ?? 0) . ':' . $key;
    }

    // Get all settings for a group as key=>value
    public static function getGroup(string $group): array
    {
        return static::where('group', $group)->get()->mapWithKeys(fn($s) => [
            $s->key => static::castValue($s->value, $s->type)
        ])->toArray();
    }

    private static function castValue(mixed $value, string $type): mixed
    {
        return match($type) {
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'integer' => (int) $value,
            'json'    => json_decode($value, true),
            default   => $value,
        };
    }
}
