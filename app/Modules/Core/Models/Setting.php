<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $guarded = ['id'];

    public static function get(string $key, ?string $default = null): ?string
    {
        $setting = static::where('key', $key)->first();

        return $setting ? $setting->value : $default;
    }

    public static function set(string $key, ?string $value, string $group = 'general'): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value, 'group' => $group]);
    }

    /**
     * Every stored setting in one query, falling back to $defaults for keys never saved.
     *
     * @param  array<string, string>  $defaults
     * @return array<string, string|null>
     */
    public static function many(array $defaults): array
    {
        $stored = static::whereIn('key', array_keys($defaults))->pluck('value', 'key');

        $settings = [];

        foreach ($defaults as $key => $default) {
            $settings[$key] = $stored->has($key) ? $stored->get($key) : $default;
        }

        return $settings;
    }
}
