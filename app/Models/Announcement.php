<?php

namespace App\Models;

use App\Support\Branding;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Forms\Components\RichEditor\TextColor;
use Filament\Support\Colors\Color;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['title', 'body', 'active'])]
class Announcement extends Model
{
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public static function current(): ?self
    {
        return self::where('active', true)->latest('updated_at')->first();
    }

    /**
     * Text colors offered in the announcement editor. Dark (700) shades so
     * text stays readable on the kiosk's white announcement box.
     *
     * @return array<string, TextColor>
     */
    public static function textColors(): array
    {
        $colors = ['theme' => TextColor::make('Theme color', app(Branding::class)->color())];

        foreach (['red' => Color::Red, 'orange' => Color::Orange, 'amber' => Color::Amber, 'green' => Color::Green,
            'teal' => Color::Teal, 'blue' => Color::Blue, 'indigo' => Color::Indigo, 'purple' => Color::Purple,
            'pink' => Color::Pink, 'gray' => Color::Gray] as $name => $shades) {
            $colors[$name] = TextColor::make(ucfirst($name), $shades[700]);
        }

        return $colors;
    }

    /** Sanitized HTML for the kiosk, with text colors applied. */
    public function bodyHtml(): string
    {
        return RichContentRenderer::make($this->body)
            ->textColors(self::textColors())
            ->toHtml();
    }
}
