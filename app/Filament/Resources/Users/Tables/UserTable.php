<?php

namespace App\Filament\Resources\Users\Tables;

use App\Domains\Core\Models\User;
use DomainException;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Throwable;

class UserTable
{
    public static function configure(Table $table): Table
    {
        $superAdminCount = null;
        $isLastStandingSuperAdmin = static function (User $record) use (&$superAdminCount): bool {
            if (! $record->hasRole('super_admin')) {
                return false;
            }

            $superAdminCount ??= User::role('super_admin')->count();

            return $superAdminCount <= 1;
        };

        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nama Lengkap')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('email')
                    ->label('Alamat Email')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('roles.name')
                    ->label('Peran (Role)')
                    ->badge()
                    ->separator(',')
                    ->searchable(),

                TextColumn::make('email_verified_at')
                    ->label('Verifikasi Email')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: false),

                TextColumn::make('created_at')
                    ->label('Dibuat Pada')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->hidden(fn (User $record): bool => $record->id === auth()->id() || $isLastStandingSuperAdmin($record)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->action(function (Collection $records): void {
                            $deletedCount = 0;
                            $skippedCount = 0;

                            foreach ($records as $record) {
                                if (! $record instanceof User) {
                                    continue;
                                }

                                if ($record->id === auth()->id() || $record->isLastStandingSuperAdmin()) {
                                    $skippedCount++;

                                    continue;
                                }

                                try {
                                    $record->delete();
                                    $deletedCount++;
                                } catch (Throwable $e) {
                                    if (! $e instanceof DomainException && ! $e instanceof QueryException) {
                                        throw $e;
                                    }

                                    $skippedCount++;
                                }
                            }

                            if ($deletedCount > 0 && $skippedCount === 0) {
                                Notification::make()
                                    ->title("{$deletedCount} pengguna berhasil dihapus.")
                                    ->success()
                                    ->send();
                            } elseif ($skippedCount > 0) {
                                Notification::make()
                                    ->title('Sebagian atau seluruh pengguna tidak dapat dihapus')
                                    ->body("{$deletedCount} dihapus, {$skippedCount} dilewati karena merupakan akun aktif, Super Admin terakhir, atau masih terhubung dengan riwayat audit/transaksi.")
                                    ->warning()
                                    ->send();
                            }
                        }),
                ]),
            ]);
    }
}
