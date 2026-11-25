<?php

namespace App\Filament\Resources\MonthlySchedules\Schemas;

use App\Domains\VisualBoard\Models\MonthlySchedule;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;

class MonthlyScheduleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('zone_id')
                    ->label('Zona')
                    ->relationship('zone', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                DatePicker::make('period_month')
                    ->label('Periode (Bulan)')
                    ->native(false)
                    ->displayFormat('F Y')
                    ->required()
                    ->dehydrateStateUsing(fn (mixed $state): ?string => filled($state) ? Carbon::parse((string) $state)->startOfMonth()->toDateString() : null)
                    ->rule(static fn (Get $get, ?MonthlySchedule $record): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                        $zoneId = $get('zone_id');
                        if (blank($zoneId) || blank($value)) {
                            return;
                        }

                        $normalizedMonth = Carbon::parse((string) $value)->startOfMonth()->toDateString();

                        $duplicateExists = MonthlySchedule::withTrashed()
                            ->where('zone_id', $zoneId)
                            ->whereDate('period_month', $normalizedMonth)
                            ->when($record !== null, static fn ($query) => $query->whereKeyNot($record->getKey()))
                            ->exists();

                        if ($duplicateExists) {
                            $fail('Jadwal bulanan untuk zona dan periode bulan tersebut sudah terdaftar (termasuk di arsip/trash).');
                        }
                    }),
                Select::make('status')
                    ->label('Status Approval')
                    ->options([
                        'draft' => 'Draft',
                        'in_progress' => 'Sedang Berjalan',
                        'completed' => 'Selesai',
                    ])
                    ->required()
                    ->default('draft'),
                Select::make('created_by')
                    ->label('Dibuat Oleh')
                    ->relationship('creator', 'name', fn ($query) => $query->whereRaw('LOWER(email) NOT LIKE ?', ['%@synthetic.inalum.id']))
                    ->searchable()
                    ->preload()
                    ->default(fn () => auth()->id())
                    ->disabled()
                    ->dehydrated(false),
            ]);
    }
}
