<?php

namespace App\Repositories\Eloquent;

use App\Domains\VisualBoard\Models\MasterWorkstationCriteria;
use App\Domains\VisualBoard\Models\Workstation;
use App\Repositories\Contracts\WorkstationRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * @extends BaseRepository<Workstation>
 */
class WorkstationRepository extends BaseRepository implements WorkstationRepositoryInterface
{
    public function __construct(Workstation $model)
    {
        parent::__construct($model);
    }

    /**
     * @return Builder<Workstation>
     */
    protected function newQuery(): Builder
    {
        return $this->model->newQuery();
    }

    /**
     * @return Collection<int, Workstation>
     */
    public function all(): Collection
    {
        return $this->newQuery()->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Workstation>
     */
    public function getAllPaginated(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = $this->model->newQuery();

        if (isset($filters['search'])) {
            $query->whereRaw('LOWER(name) LIKE ?', ['%' . strtolower((string) $filters['search']) . '%']);
        }

        if (isset($filters['zone_id'])) {
            $query->where('zone_id', $filters['zone_id']);
        }

        return $query->with(['zone:id,name', 'media', 'employee:id,name,namecode,user_id,position_title', 'employee.user:id,name', 'employee.media'])
            ->latest()
            ->paginate($perPage);
    }

    public function findWithItems(string $id): ?Workstation
    {
        $workstation = $this->model->newQuery()
            ->with(['items', 'zone', 'zone.media', 'media', 'employee', 'employee.media', 'employee.user'])
            ->find($id);

        if ($workstation) {
            $workstation->master_criterias = MasterWorkstationCriteria::where('is_active', true)->orderBy('criteria_code')->get();
        }

        return $workstation;
    }

    public function findByEmployeeWithItems(string $employeeId): ?Workstation
    {
        $workstation = $this->model->newQuery()
            ->with(['items', 'zone', 'zone.media', 'media', 'employee', 'employee.media', 'employee.user'])
            ->where('employee_id', $employeeId)
            ->first();

        if ($workstation) {
            $workstation->master_criterias = MasterWorkstationCriteria::where('is_active', true)->orderBy('criteria_code')->get();
        }

        return $workstation;
    }
}
