<?php

namespace App\Filament\Resources\Kiosks\Pages;

use App\Filament\Concerns\RemembersRowsPerPage;
use App\Filament\Resources\Kiosks\KioskResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\HtmlString;

class ListKiosks extends ListRecords
{
    use RemembersRowsPerPage;

    protected static string $resource = KioskResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pairHelp')
                ->label('Add a kiosk')
                ->modalHeading('Add a kiosk')
                ->modalContent(new HtmlString(
                    '<ol style="list-style:decimal;padding-left:1.25rem;line-height:1.8">'
                    .'<li>On the kiosk device, open <strong>'.e(route('kiosk')).'</strong> in the browser.</li>'
                    .'<li>It shows a QR code and a 6-character code.</li>'
                    .'<li>Scan the QR code with your phone, sign in, enter the code and name the kiosk.</li>'
                    .'</ol>'
                ))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Close'),
        ];
    }
}
