<?php

namespace App\Http\Controllers\Api\HR;

use App\Domains\HR\Models\Employee;
use App\Http\Controllers\Controller;
use App\Http\Requests\HR\StoreEmployeeRequest;
use App\Http\Resources\Api\HR\EmployeeResource;
use App\Repositories\Contracts\EmployeeRepositoryInterface;
use App\Services\HR\OrganizationService;
use App\Shared\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * @group HR Domain
 *
 * @subgroup Pegawai (Admin)
 */
class EmployeeController extends Controller
{
    public function __construct(
        private EmployeeRepositoryInterface $repository,
        private OrganizationService $service
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Employee::class);

        $employees = $this->repository->getAllPaginated(
            $request->only(['search', 'department_id']),
            $request->input('per_page', 15)
        );

        return EmployeeResource::collection($employees);
    }

    public function store(StoreEmployeeRequest $request): JsonResponse
    {
        Gate::authorize('create', Employee::class);

        $employee = $this->service->createEmployee($request->validated());

        return ApiResponse::success(
            new EmployeeResource($employee),
            'Pegawai berhasil ditambahkan.',
            [],
            201
        );
    }

    public function show(string $id): JsonResponse
    {
        $employee = $this->repository->findById($id);

        if (! $employee) {
            return ApiResponse::error('Pegawai tidak ditemukan.', [], 404);
        }

        Gate::authorize('view', $employee);

        return ApiResponse::success(new EmployeeResource($employee));
    }

    public function update(StoreEmployeeRequest $request, string $id): JsonResponse
    {
        $employee = $this->repository->findById($id);

        if (! $employee) {
            return ApiResponse::error('Pegawai tidak ditemukan.', [], 404);
        }

        Gate::authorize('update', $employee);

        $updated = $this->service->updateEmployee($id, $request->validated());

        return ApiResponse::success(new EmployeeResource($updated), 'Pegawai diperbarui.');
    }

    public function destroy(string $id): JsonResponse
    {
        $employee = $this->repository->findById($id);

        if (! $employee) {
            return ApiResponse::error('Pegawai tidak ditemukan.', [], 404);
        }

        Gate::authorize('delete', $employee);

        $this->service->deleteEmployee($id);

        return ApiResponse::success(null, 'Pegawai dihapus.');
    }
}
