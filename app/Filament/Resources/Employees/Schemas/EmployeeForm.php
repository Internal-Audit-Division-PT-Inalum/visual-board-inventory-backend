<?php

namespace App\Filament\Resources\Employees\Schemas;

use App\Domains\HR\Models\Employee;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class EmployeeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                SpatieMediaLibraryFileUpload::make('avatar')
                    ->collection('avatar')
                    ->label('Foto Profil (Opsional)')
                    ->image()
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(2048)
                    ->avatar()
                    ->columnSpanFull(),

                Select::make('user_id')
                    ->label('Akun Pengguna (Opsional)')
                    ->relationship('user', 'name')
                    ->unique(table: 'employees', column: 'user_id', ignoreRecord: true)
                    ->searchable()
                    ->preload(),

                Select::make('department_id')
                    ->label('Departemen')
                    ->relationship('department', 'name')
                    ->required()
                    ->searchable()
                    ->preload(),

                TextInput::make('namecode')
                    ->label('Namecode')
                    ->required()
                    ->numeric()
                    ->rule('regex:/^[0-9]+$/')
                    ->unique(ignoreRecord: true)
                    ->maxLength(20)
                    ->helperText('Nomor identitas unik pegawai berupa angka murni PT INALUM (tanpa huruf, contoh: 39014148).'),

                TextInput::make('name')
                    ->label('Nama Lengkap Pegawai')
                    ->required()
                    ->maxLength(255),

                Select::make('position_id')
                    ->label('Jabatan Resmi')
                    ->relationship(
                        name: 'position',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn (Builder $query, ?Employee $record): Builder => $query
                            ->where(function (Builder $sub) use ($record): void {
                                $sub->where('is_active', true);

                                if ($record?->position_id !== null) {
                                    $sub->orWhere('id', $record->position_id);
                                }
                            })
                            ->orderBy('hierarchy_level')
                    )
                    ->required()
                    ->searchable()
                    ->preload()
                    ->helperText('Pilih nomenklatur jabatan resmi PT INALUM.'),

                Toggle::make('provision_pwa_account')
                    ->label('Otomatis Buat Akun PWA & Set PIN Default (123456)')
                    ->default(true)
                    ->helperText('Jika dicentang, akun login PWA ({namecode}@synthetic.inalum.id) otomatis dibuat dan siap digunakan.')
                    ->dehydrated(false)
                    ->visibleOn('create'),

                Toggle::make('is_active')
                    ->label('Status Aktif')
                    ->default(true)
                    ->required(),
            ]);
    }
}
