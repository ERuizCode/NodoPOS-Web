<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AppearanceService
{
    public const ACCENT_HEX = '/^#[0-9a-f]{6}$/i';

    /** Look when neither the business nor the user chose anything. */
    public const DEFAULTS = [
        'theme' => 'system',
        'accent' => 'neutral',
        'tabs_accent' => 'same',
        'radius' => 'soft',
        'text_size' => 'normal',
        'density' => 'normal',
        'sidebar' => 'expanded',
    ];

    /** Allowed values per key; both accents also accept a #rrggbb hex. */
    public const OPTIONS = [
        'theme' => ['light', 'dark', 'system'],
        'accent' => ['neutral', 'blue', 'green', 'violet', 'pink', 'orange', 'red', 'brown'],
        // Inner tabs: "same" follows the main accent.
        'tabs_accent' => ['same', 'neutral', 'blue', 'green', 'violet', 'pink', 'orange', 'red', 'brown'],
        'radius' => ['sharp', 'soft', 'round'],
        'text_size' => ['small', 'normal', 'large', 'xlarge'],
        'density' => ['compact', 'normal', 'comfortable'],
        'sidebar' => ['expanded', 'icons'],
    ];

    /**
     * The $settings arguments let a request read the settings table once and reuse the values.
     *
     * @param  array<string, string|null>|null  $settings
     * @return array<string, string>
     */
    public function businessDefault(?array $settings = null): array
    {
        $stored = json_decode((string) ($settings ?? Setting::values())['appearance'], true);

        return array_merge(self::DEFAULTS, $this->known(is_array($stored) ? $stored : []));
    }

    /**
     * @param  array<string, string|null>|null  $settings
     * @return array<string, string>
     */
    public function forUser(?User $user, ?array $settings = null): array
    {
        return array_merge($this->businessDefault($settings), $this->known($user->appearance ?? []));
    }

    /** @param  array<string, string>  $values */
    public function update(User $user, array $values): void
    {
        $user->appearance = array_merge($this->known($user->appearance ?? []), $this->known($values));
        $user->save();
    }

    /** Back to the factory look, stored explicitly so it also wins over the business default. */
    public function reset(User $user): void
    {
        $user->appearance = self::DEFAULTS;
        $user->save();
    }

    public function saveAsDefault(User $user): void
    {
        Setting::store(['appearance' => json_encode($this->forUser($user), JSON_THROW_ON_ERROR)]);
    }

    /**
     * @param  array<string, string|null>|null  $settings
     * @return array{name: string, logo_type: string, logo_url: string|null, initials: string}
     */
    public function branding(?array $settings = null): array
    {
        $values = $settings ?? Setting::values();
        $name = $values['business_name'] ?: (string) config('app.name');

        return [
            'name' => $name,
            'logo_type' => (string) $values['logo_type'],
            'logo_url' => $values['logo_path'] ? Storage::disk('public')->url($values['logo_path']) : null,
            'initials' => $this->initials($name),
        ];
    }

    /**
     * Changes whenever the name or logo does, so browsers refetch the tab icon.
     *
     * @param  array<string, string|null>|null  $settings
     */
    public function brandVersion(?array $settings = null): string
    {
        $values = $settings ?? Setting::values();

        return substr(md5(implode('|', [$values['business_name'], $values['logo_type'], $values['logo_path']])), 0, 8);
    }

    private function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return mb_strtoupper(collect($words)->take(2)->map(fn (string $word) => Str::substr($word, 0, 1))->implode(''));
    }

    /**
     * Keeps only known keys with valid values.
     *
     * @param  array<mixed>  $values
     * @return array<string, string>
     */
    private function known(array $values): array
    {
        $valid = [];

        foreach ($values as $key => $value) {
            if (! is_string($value) || ! isset(self::OPTIONS[$key])) {
                continue;
            }

            if (in_array($value, self::OPTIONS[$key], true) || (in_array($key, ['accent', 'tabs_accent'], true) && preg_match(self::ACCENT_HEX, $value))) {
                $valid[$key] = strtolower($value);
            }
        }

        return $valid;
    }
}
