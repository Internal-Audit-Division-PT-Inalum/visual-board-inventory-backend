<?php

namespace App\Filament\Resources\Locations\Pages;

use App\Domains\Inventory\Models\Location;
use App\Filament\Resources\Locations\LocationResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditLocation extends EditRecord
{
    protected static string $resource = LocationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action, Location $record): void {
                    if ($record->items()->exists()) {
                        Notification::make()
                            ->title('Lokasi Tidak Dapat Dihapus')
                            ->body('Masih terdapat barang aktif di lokasi ini. Pindahkan atau hapus barang terlebih dahulu.')
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                }),
            ForceDeleteAction::make()
                ->before(function (ForceDeleteAction $action, Location $record): void {
                    if ($record->items()->withTrashed()->exists()) {
                        Notification::make()
                            ->title('Lokasi Tidak Dapat Dihapus Permanen')
                            ->body('Masih terdapat riwayat barang yang terhubung dengan lokasi ini.')
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                }),
            RestoreAction::make(),
        ];
    }
}
