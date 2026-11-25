<?php

namespace App\Filament\Resources\EmployeeAttendances\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class EmployeeAttendanceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('employee_id')
                    ->label('Pegawai')
                    ->relationship(
                        name: 'employee',
                        titleAttribute: 'name'
                    )
                    ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->name} ({$record->namecode})")
                    ->required()
                    ->searchable(['name', 'namecode'])
                    ->preload(),
                DatePicker::make('date')
                    ->label('Tanggal')
                    ->required()
                    ->unique(
                        table: 'employee_attendances',
                        column: 'date',
                        ignoreRecord: true,
                        modifyRuleUsing: function (Unique $rule, Get $get): Unique {
                            return $rule->where('employee_id', $get('employee_id'));
                        }
                    )
                    ->validationMessages([
                        'unique' => 'Data kehadiran untuk pegawai dan tanggal tersebut sudah tercatat.',
                    ]),
                Select::make('status')
                    ->label('Status Kehadiran')
                    ->options([
                        'present' => 'Hadir',
                        'leave' => 'Cuti',
                        'sick' => 'Sakit',
                        'business_trip' => 'Perjalanan Dinas',
                    ])
                    ->required()
                    ->searchable(),
            ]);
    }
}
