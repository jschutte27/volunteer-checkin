<?php

namespace App\Support;

/**
 * Organisation name, tagline and logo shown on the kiosk and admin panel.
 * Edited under Admin → Settings → Branding.
 */
class Branding
{
    public const DEFAULT_TAGLINE = 'Love. Serve. Connect.';

    /** Raster formats only: SVG can carry script, so it isn't accepted. */
    public const LOGO_MIME_TYPES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];

    public const LOGO_MAX_KB = 1024;

    /** Default theme colour (header, buttons) for the kiosk and admin panel. */
    public const DEFAULT_COLOR = '#8a1c2b';

    public const COLOR_PATTERN = '/^#[0-9a-fA-F]{6}$/';

    public function __construct(private Settings $settings) {}

    public function title(): string
    {
        return $this->settings->get('brand_title') ?: 'Volunteer Check-In';
    }

    public function tagline(): ?string
    {
        return $this->settings->get('brand_tagline', self::DEFAULT_TAGLINE) ?: null;
    }

    public function color(): string
    {
        $color = $this->settings->get('brand_color');

        return $color && preg_match(self::COLOR_PATTERN, $color) ? strtolower($color) : self::DEFAULT_COLOR;
    }

    /** Store a #rrggbb colour, or null to go back to the default. */
    public function setColor(?string $color): void
    {
        if ($color !== null && ! preg_match(self::COLOR_PATTERN, $color)) {
            throw new \InvalidArgumentException('Colour must look like #1a2b3c.');
        }

        $this->settings->set('brand_color', $color ? strtolower($color) : null);
    }

    /**
     * CSS custom properties for the kiosk: the theme colour, readable text on
     * top of it, and a light tint for highlights.
     */
    public function cssVariables(): string
    {
        $hex = $this->color();
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

        // WCAG relative luminance: pick whichever text colour contrasts more.
        $lin = fn (int $c) => ($c /= 255) <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        $luminance = 0.2126 * $lin($r) + 0.7152 * $lin($g) + 0.0722 * $lin($b);
        $ink = (1.05 / ($luminance + 0.05)) >= (($luminance + 0.05) / 0.05) ? '#ffffff' : '#1f2933';

        $tint = fn (int $c) => (int) round($c + (255 - $c) * 0.85);
        $accent = sprintf('#%02x%02x%02x', $tint($r), $tint($g), $tint($b));

        return "--primary: {$hex}; --primary-ink: {$ink}; --accent: {$accent};";
    }

    public function hasLogo(): bool
    {
        return (bool) $this->settings->get('logo_version');
    }

    public function logoUrl(): ?string
    {
        $version = $this->settings->get('logo_version');

        return $version ? route('branding.logo', ['v' => $version]) : null;
    }

    /** @return array{mime: string, data: string}|null */
    public function logo(): ?array
    {
        $mime = $this->settings->get('logo_mime');
        $data = $this->settings->get('logo_data');

        return $mime && $data ? ['mime' => $mime, 'data' => base64_decode($data)] : null;
    }

    /**
     * Store a new logo from raw bytes. Returns false if it isn't a supported image.
     */
    public function storeLogo(string $bytes): bool
    {
        if (strlen($bytes) > self::LOGO_MAX_KB * 1024) {
            return false;
        }

        $info = @getimagesizefromstring($bytes);
        if (! $info || ! in_array($info['mime'], self::LOGO_MIME_TYPES, true)) {
            return false;
        }

        $this->settings->set('logo_data', base64_encode($bytes));
        $this->settings->set('logo_mime', $info['mime']);
        $this->settings->set('logo_version', substr(sha1($bytes), 0, 12));

        return true;
    }

    public function removeLogo(): void
    {
        foreach (['logo_data', 'logo_mime', 'logo_version'] as $key) {
            $this->settings->set($key, null);
        }
    }

    public function update(string $title, ?string $tagline): void
    {
        $this->settings->set('brand_title', $title);
        // An empty string (not null) means "no tagline", so the default doesn't come back.
        $this->settings->set('brand_tagline', $tagline ?? '');
    }
}
