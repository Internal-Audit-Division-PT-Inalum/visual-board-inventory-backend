<?php

namespace App\Services\VisualBoard;

use App\Domains\Core\Models\User;
use App\Domains\HR\Models\Employee;
use App\Domains\VisualBoard\Models\MonthlySchedule;
use App\Filament\Resources\MonthlySchedules\MonthlyScheduleResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MonthlyScheduleService
{
    /**
     * Proses approval bertingkat secara berurutan pada jadwal bulanan.
     * Urutan ketat: PIC -> Staff Penyelia (zona PIC) -> Managerial Staff (lintas zona) -> VP.
     *
     * @return array{success: bool, message: string, level: string|null}
     */
    public function approveSchedule(string $id, User $user): array
    {
        /** @var array{success: bool, message: string, level: string|null, record: MonthlySchedule|null} $outcome */
        $outcome = DB::transaction(function () use ($id, $user): array {
            $record = MonthlySchedule::with(['zone'])
                ->whereKey($id)
                ->lockForUpdate()
                ->first();

            if (! $record) {
                Log::warning('MonthlySchedule: approval attempted on non-existent record', [
                    'schedule_id' => $id,
                    'user_id' => $user->id,
                ]);

                return [
                    'success' => false,
                    'message' => 'Jadwal bulanan tidak ditemukan.',
                    'level' => null,
                    'record' => null,
                ];
            }

            $roles = $user->getRoleNames();
            $data = $record->approval_data ?? [];
            $now = Carbon::now()->toIso8601String();
            $approvedLevel = null;

            $hasPic = isset($data['pic_signed']);
            $hasStaff = isset($data['staff_signed']);
            $hasManager = isset($data['manager_signed']);
            $hasVp = isset($data['vp_signed']);

            if ($roles->contains('super_admin')) {
                if (! $hasPic) {
                    $data['pic_signed'] = ['user_id' => $user->id, 'signed_at' => $now];
                    $approvedLevel = 'pic';
                } elseif (! $hasStaff) {
                    $data['staff_signed'] = ['user_id' => $user->id, 'signed_at' => $now];
                    $approvedLevel = 'staff';
                } elseif (! $hasManager) {
                    $data['manager_signed'] = ['user_id' => $user->id, 'signed_at' => $now];
                    $approvedLevel = 'manager';
                } elseif (! $hasVp) {
                    $data['vp_signed'] = ['user_id' => $user->id, 'signed_at' => $now];
                    $approvedLevel = 'vp';
                }
            } elseif ($roles->contains('pelaksana_5r')) {
                if (! $hasPic) {
                    $data['pic_signed'] = ['user_id' => $user->id, 'signed_at' => $now];
                    $approvedLevel = 'pic';
                }
            } elseif ($roles->contains('staff_penyelia')) {
                if (! $hasPic) {
                    return [
                        'success' => false,
                        'message' => 'Approval harus berurutan: menunggu tanda tangan PIC terlebih dahulu.',
                        'level' => null,
                        'record' => null,
                    ];
                }

                if (! $this->canStaffAccessScheduleZone($record, $user)) {
                    return [
                        'success' => false,
                        'message' => 'Anda hanya dapat meng-approve jadwal pada zona tanggung jawab PIC Anda.',
                        'level' => null,
                        'record' => null,
                    ];
                }

                if (! $hasStaff) {
                    $data['staff_signed'] = ['user_id' => $user->id, 'signed_at' => $now];
                    $approvedLevel = 'staff';
                }
            } elseif ($roles->contains('managerial_staff')) {
                if (! $hasPic || ! $hasStaff) {
                    return [
                        'success' => false,
                        'message' => 'Approval harus berurutan: menunggu tanda tangan PIC dan Staff Penyelia terlebih dahulu.',
                        'level' => null,
                        'record' => null,
                    ];
                }

                if (! $hasManager) {
                    $data['manager_signed'] = ['user_id' => $user->id, 'signed_at' => $now];
                    $approvedLevel = 'manager';
                }
            } elseif ($roles->contains('vp')) {
                if (! $hasPic || ! $hasStaff || ! $hasManager) {
                    return [
                        'success' => false,
                        'message' => 'Approval harus berurutan: menunggu tanda tangan PIC, Staff Penyelia, dan Managerial Staff terlebih dahulu.',
                        'level' => null,
                        'record' => null,
                    ];
                }

                if (! $hasVp) {
                    $data['vp_signed'] = ['user_id' => $user->id, 'signed_at' => $now];
                    $approvedLevel = 'vp';
                }
            }

            if ($approvedLevel === null) {
                return [
                    'success' => false,
                    'message' => 'Anda tidak memiliki akses untuk meng-approve jadwal ini, atau approval sudah dilakukan.',
                    'level' => null,
                    'record' => null,
                ];
            }

            $record->approval_data = $data;

            if (isset($data['manager_signed']) || isset($data['vp_signed'])) {
                if ($record->status === 'draft') {
                    $record->status = 'in_progress';
                }
            }

            $record->save();

            return [
                'success' => true,
                'message' => 'Jadwal berhasil di-approve pada level: ' . strtoupper($approvedLevel),
                'level' => $approvedLevel,
                'record' => $record,
            ];
        });

        if (! $outcome['success'] || $outcome['record'] === null) {
            return [
                'success' => $outcome['success'],
                'message' => $outcome['message'],
                'level' => $outcome['level'],
            ];
        }

        $record = $outcome['record'];
        $approvedLevel = $outcome['level'];

        Log::info('MonthlySchedule: approved', [
            'schedule_id' => $record->id,
            'user_id' => $user->id,
            'level' => $approvedLevel,
            'zone_id' => $record->zone_id,
        ]);

        if ($approvedLevel === 'manager' || $approvedLevel === 'vp') {
            $record->loadMissing(['creator', 'zone.picUtama.user', 'zone.picPengganti.user']);

            $recipients = collect();

            if ($record->creator) {
                $recipients->push($record->creator);
            }

            $schedulePicUsers = User::whereIn('id', $record->schedulePics()->pluck('pic_id'))->get();
            $recipients = $recipients->merge($schedulePicUsers);

            if ($record->zone) {
                $zone = $record->zone;
                if ($zone->picUtama?->user) {
                    $recipients->push($zone->picUtama->user);
                }
                if ($zone->picPengganti?->user) {
                    $recipients->push($zone->picPengganti->user);
                }
            }

            $uniqueRecipients = $recipients->unique('id');

            if ($uniqueRecipients->isNotEmpty()) {
                Notification::make()
                    ->title('Jadwal Bulanan Telah Di-Approve')
                    ->body("Jadwal untuk zona {$record->zone?->name} sudah di-approve dan siap dieksekusi.")
                    ->actions([
                        Action::make('view')
                            ->label('Lihat Jadwal')
                            ->button()
                            ->url(MonthlyScheduleResource::getUrl('edit', ['record' => $record->id])),
                    ])
                    ->success()
                    ->sendToDatabase($uniqueRecipients);
            }
        }

        return [
            'success' => true,
            'message' => $outcome['message'],
            'level' => $approvedLevel,
        ];
    }

    private function canStaffAccessScheduleZone(MonthlySchedule $schedule, User $user): bool
    {
        if ($schedule->created_by === $user->id) {
            return true;
        }

        if ($schedule->schedulePics()->where('pic_id', $user->id)->exists()) {
            return true;
        }

        $zone = $schedule->zone;
        if ($zone === null || ($zone->pic_utama_id === null && $zone->pic_pengganti_id === null)) {
            return true;
        }

        $employeeId = Employee::where('user_id', $user->id)->value('id');
        if (! is_string($employeeId) || $employeeId === '') {
            return false;
        }

        return $zone->pic_utama_id === $employeeId || $zone->pic_pengganti_id === $employeeId;
    }
}
