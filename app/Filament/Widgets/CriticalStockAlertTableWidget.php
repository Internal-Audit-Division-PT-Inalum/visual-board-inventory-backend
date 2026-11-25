<?php

namespace App\Filament\Widgets;

use App\Domains\Core\Models\User;
use App\Domains\Inventory\Models\Item;
use App\Filament\Resources\Items\ItemResource;
use App\Services\Inventory\InventoryService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class CriticalStockAlertTableWidget extends BaseWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Peringatan Stok Kritis';

    public static function canView(): bool
    {
        return Gate::allows('viewAny', Item::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Item::query()
                    ->where('is_active', true)
                    ->whereColumn('current_stock', '<=', 'minimum_stock')
                    ->with(['location'])
                    ->orderBy('current_stock', 'asc')
                    ->orderBy('name', 'asc')
            )
            ->columns([
                TextColumn::make('name')
                    ->label('Barang')
                    ->weight('semibold')
                    ->description(fn (Item $record): string => $record->sku)
                    ->searchable(['name', 'sku'])
                    ->sortable(),

                TextColumn::make('location.name')
                    ->label('Lemari & Rak')
                    ->icon('heroicon-m-map-pin')
                    ->formatStateUsing(function (?string $state, Item $record): string {
                        $cabinet = $state ?? '-';
                        $rack = is_string($record->rack_code) ? trim($record->rack_code) : '';

                        return $rack !== '' ? "{$cabinet} • Rak {$rack}" : $cabinet;
                    })
                    ->placeholder('-'),

                TextColumn::make('stock_status')
                    ->label('Stok / Min')
                    ->getStateUsing(fn (Item $record): string => "{$record->current_stock} / {$record->minimum_stock} {$record->unit}")
                    ->badge()
                    ->color(fn (Item $record): string => $record->current_stock <= 0 ? 'danger' : 'warning'),
            ])
            ->headerActions([
                Action::make('view_all_critical')
                    ->label('Lihat Semua')
                    ->icon('heroicon-m-arrow-top-right-on-square')
                    ->color('gray')
                    ->size('sm')
                    ->url(ItemResource::getUrl('index', ['tableFilters[critical_stock][value]' => '1'])),
            ])
            ->recordActions([
                Action::make('adjust_stock')
                    ->label('Koreksi Stok')
                    ->icon('heroicon-o-scale')
                    ->color('warning')
                    ->visible(fn (): bool => auth()->user()?->hasRole('super_admin') ?? false)
                    ->form([
                        TextInput::make('current_stock_display')
                            ->label('Stok Tercatat Saat Ini')
                            ->default(fn (Item $record): int => (int) $record->current_stock)
                            ->disabled()
                            ->dehydrated(false),
                        TextInput::make('counted_quantity')
                            ->label('Jumlah Fisik Sebenarnya (Hasil Opname)')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->required()
                            ->helperText('Masukkan jumlah fisik riil barang saat stock opname.'),
                        Textarea::make('reason')
                            ->label('Alasan Koreksi (Audit Trail)')
                            ->required()
                            ->rows(3)
                            ->placeholder('Contoh: Stock Opname Fisik Q4 / Selisih barang rusak / Penyesuaian audit berkala')
                            ->helperText('Wajib diisi untuk transparansi catatan audit trail pada buku besar inventaris.'),
                    ])
                    ->modalHeading(fn (Item $record): string => "Koreksi Stok — {$record->name}")
                    ->modalDescription('Penyesuaian stok akan dicatat dalam Inventory Ledger dengan tipe "adjustment" lengkap dengan audit trail nama admin, tanggal, dan alasan.')
                    ->modalSubmitActionLabel('Simpan Koreksi Stok')
                    ->action(function (Item $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && $user->hasRole('super_admin'), 403, 'Hanya Super Admin yang berwenang melakukan koreksi stok.');

                        try {
                            app(InventoryService::class)->adjustStock(
                                item: $record,
                                countedQuantity: (int) $data['counted_quantity'],
                                reason: (string) $data['reason'],
                                userId: (string) $user->id,
                            );

                            Notification::make()
                                ->title('Stok Berhasil Dikoreksi')
                                ->body("Stok {$record->name} telah disesuaikan menjadi {$data['counted_quantity']} {$record->unit}.")
                                ->success()
                                ->send();
                        } catch (\InvalidArgumentException|NotFoundHttpException $e) {
                            Notification::make()
                                ->title('Koreksi Stok Gagal')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ])
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5);
    }
}
