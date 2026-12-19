<?php

namespace App\Filament\Resources\Ministries\Schemas;

use App\Models\Ministry;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class MinistryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->required()->unique(ignoreRecord: true)->maxLength(255),
                Select::make('category')
                    ->helperText('Groups ministries on the kiosk, for example "Food pantry" or "Office". Use + to add a new category.')
                    ->options(fn () => Ministry::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category', 'category')->all())
                    ->searchable()
                    // Categories are free text; a new one exists once a ministry uses it.
                    ->getOptionLabelUsing(fn (?string $value) => $value)
                    ->createOptionForm([
                        TextInput::make('category')->label('New category')->required()->maxLength(255),
                    ])
                    ->createOptionUsing(fn (array $data) => trim($data['category']))
                    ->createOptionAction(fn ($action) => $action->modalHeading('Add a category')->modalWidth('md')),
                TextInput::make('sort_order')->numeric()->default(0),
                Toggle::make('active')->default(true)->inline(false),
            ]);
    }
}
