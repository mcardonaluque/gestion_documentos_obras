<?php

namespace App\Filament\Resources\Planes\Pages;

use App\Filament\Resources\Planes\PlanesResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListPlanes extends ListRecords
{
    protected static string $resource = PlanesResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
