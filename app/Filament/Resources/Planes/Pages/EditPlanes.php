<?php

namespace App\Filament\Resources\Planes\Pages;

use App\Filament\Resources\Planes\PlanesResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditPlanes extends EditRecord
{
    protected static string $resource = PlanesResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
