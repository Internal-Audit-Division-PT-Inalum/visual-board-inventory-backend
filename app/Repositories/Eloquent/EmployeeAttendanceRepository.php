<?php

namespace App\Repositories\Eloquent;

use App\Domains\HR\Models\Employee;
use App\Domains\HR\Models\EmployeeAttendance;
use App\Repositories\Contracts\EmployeeAttendanceRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends BaseRepository<EmployeeAttendance>
 */
class EmployeeAttendanceRepository extends BaseRepository implements EmployeeAttendanceRepositoryInterface
{
    public function __construct(EmployeeAttendance $model)
    {
        parent::__construct($model);
    }

    /**
     * @return Builder<EmployeeAttendance>
     */
    protected function newQuery(): Builder
    {
        return $this->model->newQuery();
    }

    /**
     * @return Collection<int, EmployeeAttendance>
     */
    public function all(): Collection
    {
        return $this->newQuery()->get();
    }

    /**
     * @return array<string, mixed>
     */
    public function getTodaySummary(string $date): array
    {
        $totalEmployees = Employee::where('is_active', true)->count();

        $presentCount = $this->model->newQuery()
            ->whereDate('date', $date)
            ->where('status', 'present')
            ->whereHas('employee', static fn (Builder $query): Builder => $query->where('is_active', true))
            ->count();

        $absences = $this->model->newQuery()
            ->whereDate('date', $date)
            ->where('status', '!=', 'present')
            ->whereHas('employee', static fn (Builder $query): Builder => $query->where('is_active', true))
            ->with(['employee:id,name,namecode,user_id,position_title', 'employee.media'])
            ->get();

        $sickCount = $absences->where('status', 'sick')->count();
        $leaveCount = $absences->where('status', 'leave')->count();
        $businessTripCount = $absences->where('status', 'business_trip')->count();

        $unavailableToday = $absences
            ->map(function (EmployeeAttendance $attendance): ?array {
                $employee = $attendance->employee;
                if ($employee === null) {
                    return null;
                }

                $leaveType = 'special_leave';
                if ($attendance->status === 'sick') {
                    $leaveType = 'sick_leave';
                } elseif ($attendance->status === 'leave') {
                    $leaveType = 'annual_leave';
                } elseif ($attendance->status === 'business_trip') {
                    $leaveType = 'business_trip';
                }

                return [
                    'user_id' => $employee->user_id,
                    'name' => $employee->name ?? $employee->namecode,
                    'position' => $employee->position_title ?? 'Staff',
                    'leave_type' => $leaveType,
                    'avatar_url' => $employee->getFirstMediaUrl('avatar') ?: null,
                ];
            })
            ->filter()
            ->values()
            ->all();

        $employees = Employee::with(['user:id,name', 'department:id,name', 'position:id,name,hierarchy_level', 'media'])
            ->where('is_active', true)
            ->orderBy('hierarchy_level', 'asc')
            ->orderBy('namecode', 'asc')
            ->get();

        $attendancesToday = $this->model->newQuery()->whereDate('date', $date)->get()->keyBy('employee_id');

        $divisionEmployees = $employees->map(function (Employee $emp) use ($attendancesToday): array {
            $attendance = $attendancesToday->get($emp->id);
            $position = $emp->position;

            return [
                'user_id' => $emp->id,
                'namecode' => $emp->namecode,
                'name' => $emp->name ?? $emp->namecode,
                'role_label' => ($position !== null ? $position->name : $emp->position_title) ?? 'Staff',
                'unit' => $emp->department->name ?? 'Divisi IIA',
                'hierarchy_level' => $position !== null ? $position->hierarchy_level : $emp->hierarchy_level,
                'avatar_url' => $emp->getFirstMediaUrl('avatar') ?: null,
                'today_status' => $attendance ? $attendance->status : null,
            ];
        })->values()->all();

        return [
            'total_employees' => $totalEmployees,
            'present_count' => $presentCount,
            'on_leave_count' => $leaveCount,
            'sick_count' => $sickCount,
            'business_trip_count' => $businessTripCount,
            'unavailable_today' => $unavailableToday,
            'division_employees' => $divisionEmployees,
        ];
    }
}
