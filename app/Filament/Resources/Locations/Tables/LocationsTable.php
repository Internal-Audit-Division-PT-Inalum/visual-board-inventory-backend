<?php

namespace App\Filament\Resources\Locations\Tables;

use App\Domains\Inventory\Models\Location;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Component;

class LocationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('name')
                    ->label('Nama Lokasi')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('code')
                    ->label('Kode Lokasi')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('items_count')
                    ->counts('items')
                    ->label('Jumlah Barang'),
                IconColumn::make('is_active')
                    ->label('Status Aktif')
                    ->boolean(),
                TextColumn::make('created_at')
                    ->label('Dibuat Pada')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('Diperbarui Pada')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deleted_at')
                    ->label('Dihapus Pada')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('print_sticker')
                    ->label('Cetak Plakat QR')
                    ->icon('heroicon-o-printer')
                    ->color('info')
                    ->url(fn (Location $record): string => route('filament.admin.print.locations', ['ids' => $record->id]))
                    ->openUrlInNewTab(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('print_selected_stickers')
                        ->label('Cetak Plakat QR Terpilih')
                        ->icon('heroicon-o-printer')
                        ->color('info')
                        ->action(function (Collection $records, Component $livewire): void {
                            $ids = $records->pluck('id')->join(',');
                            $url = route('filament.admin.print.locations', ['ids' => $ids]);
                            $livewire->js("window.open('{$url}', '_blank')");
                        }),
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, Collection $records): void {
                            $blocked = $records->filter(
                                static fn (mixed $record): bool => $record instanceof Location && $record->items()->exists()
                            );

                            if ($blocked->isNotEmpty()) {
                                Notification::make()
                                    ->title('Sebagian Lokasi Tidak Dapat Dihapus')
                                    ->body('Lokasi yang masih berisi barang tidak dapat dihapus. Pindahkan barang terlebih dahulu.')
                                    ->danger()
                                    ->send();

                                $action->halt();
                            }
                        }),
                    ForceDeleteBulkAction::make()
                        ->before(function (ForceDeleteBulkAction $action, Collection $records): void {
                            $blocked = $records->filter(
                                static fn (mixed $record): bool => $record instanceof Location && $record->items()->withTrashed()->exists()
                            );

                            if ($blocked->isNotEmpty()) {
                                Notification::make()
                                    ->title('Sebagian Lokasi Tidak Dapat Dihapus Permanen')
                                    ->body('Masih terdapat riwayat barang yang terhubung pada lokasi terpilih.')
                                    ->danger()
                                    ->send();

                                $action->halt();
                            }
                        }),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
