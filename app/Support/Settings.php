<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Request-scoped access to the settings table. Large values (the logo image)
 * are only loaded when asked for, not with the rest.
 */
class Settings
{
    /** Keys that hold large values and are loaded on demand. */
    public const LARGE = ['logo_data'];

    /** @var array<string, string|null>|null */
    private ?array $values = null;

    public function get(string $key, ?string $default = null): ?string
    {
        if (in_array($key, self::LARGE, true)) {
            return Setting::find($key)?->value ?? $default;
        }

        $this->values ??= Setting::whereNotIn('key', self::LARGE)->pluck('value', 'key')->all();

        return $this->values[$key] ?? $default;
    }

    public function set(string $key, ?string $value): void
    {
        if ($value === null) {
            Setting::whereKey($key)->delete();
        } else {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        $this->values = null;
    }
}
