<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Domains\Inventory\Models\AssetLoan;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Inventory\AssetLoanResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LoanController extends Controller
{
    public function mine(Request $request): JsonResponse|AnonymousResourceCollection
    {
        $user = $request->user();
        $user->loadMissing('employee');

        if (! $user->employee) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki profil pegawai yang terhubung.',
            ], 403);
        }

        $query = AssetLoan::with(['item.media', 'returns'])
            ->where('employee_id', $user->employee->id)
            ->latest('borrowed_at');

        if ($request->query('status') !== 'all') {
            $query->whereNull('fully_returned_at');
        }

        $loans = $query->paginate($request->integer('per_page', 100));

        return AssetLoanResource::collection($loans)->additional([
            'success' => true,
        ]);
    }
}
