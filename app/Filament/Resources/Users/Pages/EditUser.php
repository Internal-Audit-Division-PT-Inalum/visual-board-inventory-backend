<?php

namespace App\Filament\Resources\Users\Pages;

use App\Domains\Core\Models\User;
use App\Filament\Resources\Users\UserResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Spatie\Permission\Models\Role;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->hidden(fn (User $record): bool => $record->id === auth()->id() || $record->isLastStandingSuperAdmin()),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (array_key_exists('email_verified_at', $data)) {
            $emailVerifiedAt = Arr::pull($data, 'email_verified_at');
            $record->forceFill(['email_verified_at' => $emailVerifiedAt]);
        }

        $record->update($data);

        return $record;
    }

    protected function beforeValidate(): void
    {
        /** @var User $record */
        $record = $this->getRecord();

        if ($record->id === auth()->id()) {
            $this->data['roles'] = $record->roles()->pluck('id')->map(fn ($id): string => (string) $id)->all();
        }
    }

    protected function beforeSave(): void
    {
        /** @var User $record */
        $record = $this->getRecord();

        if ($record->id === auth()->id()) {
            return;
        }

        if ($record->isLastStandingSuperAdmin()) {
            $selectedRoleIds = array_map('strval', (array) ($this->data['roles'] ?? []));
            $superAdminRoleId = (string) Role::where('name', 'super_admin')->value('id');

            if (! in_array($superAdminRoleId, $selectedRoleIds, true)) {
                Notification::make()
                    ->title('Operasi ditolak. Sistem wajib memiliki minimal satu akun Super Admin aktif.')
                    ->danger()
                    ->send();

                $this->halt();
            }
        }
    }
}
