<?php

namespace App\Filament\Resources\Workstations\Pages;

use App\Filament\Resources\Workstations\WorkstationResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditWorkstation extends EditRecord
{
    protected static string $resource = WorkstationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
            Actions\ForceDeleteAction::make(),
            Actions\RestoreAction::make(),
        ];
    }
}
