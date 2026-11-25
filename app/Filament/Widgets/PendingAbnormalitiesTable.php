<?php

namespace App\Filament\Widgets;

use App\Domains\Core\Models\User;
use App\Domains\VisualBoard\Exceptions\UnauthorizedVerificationException;
use App\Domains\VisualBoard\Models\Abnormality;
use App\Filament\Pages\ApprovalCenter;
use App\Services\VisualBoard\AbnormalityService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Facades\Log;
use Throwable;

class PendingAbnormalitiesTable extends BaseWidget
{
    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Temuan 5R (Menunggu Verifikasi)';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ApprovalCenter::isApproverOrZonePic($user);
    }

    public function table(Table $table): Table
    {
        $user = auth()->user();

        return $table
            ->query(
                Abnormality::query()
                    ->pendingVerification()
                    ->when(
                        $user instanceof User,
                        static fn ($query) => $query->visibleForVerificationQueue($user)
                    )
            )
            ->columns([
                Tables\Columns\TextColumn::make('zone.name')
                    ->label('Zona')
                    ->searchable(),
                Tables\Columns\TextColumn::make('date_found')
                    ->label('Tgl Ditemukan')
                    ->date('d M Y'),
                Tables\Columns\TextColumn::make('problem_description')
                    ->label('Deskripsi')
                    ->limit(50),
                Tables\Columns\TextColumn::make('reportedBy.name')
                    ->label('Ditemukan Oleh'),
                Tables\Columns\TextColumn::make('verification_status')
                    ->label('Status Verifikasi')
                    ->getStateUsing(function (Abnormality $record) {
                        if ($record->verified_by_ms_id) {
                            return 'Verified by MS';
                        }
                        if ($record->verified_by_staff_id) {
                            return 'Verified by Staff';
                        }

                        return 'Menunggu Verifikasi';
                    })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Verified by MS' => 'success',
                        'Verified by Staff' => 'info',
                        default => 'warning',
                    }),
            ])
            ->recordActions([
                Action::make('verify')
                    ->label('Verifikasi')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(function (Abnormality $record): bool {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return false;
                        }

                        if ($user->hasRole('super_admin')) {
                            return $record->verified_by_staff_id === null || $record->verified_by_ms_id === null;
                        }

                        if ($user->hasRole('staff_penyelia')) {
                            return $record->verified_by_staff_id === null;
                        }

                        if ($user->hasRole('managerial_staff')) {
                            return $record->verified_by_staff_id !== null && $record->verified_by_ms_id === null;
                        }

                        return false;
                    })
                    ->action(function (Abnormality $record): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        try {
                            $result = app(AbnormalityService::class)->verifyAbnormality($record->id, $user);
                            Notification::make()
                                ->title($result['message'])
                                ->success()
                                ->send();
                        } catch (UnauthorizedVerificationException $e) {
                            Notification::make()
                                ->title($e->getMessage())
                                ->danger()
                                ->send();
                        } catch (Throwable $e) {
                            Log::error('Abnormality verification failed unexpectedly', [
                                'abnormality_id' => $record->id,
                                'user_id' => $user->id,
                                'error' => $e->getMessage(),
                            ]);

                            Notification::make()
                                ->title('Gagal memproses verifikasi temuan. Silakan coba lagi.')
                                ->danger()
                                ->send();
                        }
                    }),
            ]);
    }
}
