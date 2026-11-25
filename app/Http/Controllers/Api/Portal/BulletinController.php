<?php

namespace App\Http\Controllers\Api\Portal;

use App\Domains\Portal\Models\Bulletin;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Portal\BulletinResource;
use App\Services\Portal\PortalService;
use App\Shared\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * @group Portal Domain
 *
 * @subgroup Mading Kiosk (Tanpa Auth)
 *
 * Endpoint API Read-Only untuk mengambil pengumuman mading pada TV Kiosk.
 */
class BulletinController extends Controller
{
    public function __construct(
        private PortalService $portalService
    ) {}

    /**
     * Daftar Pengumuman Aktif
     *
     * Mengambil daftar pengumuman (bulletins) yang berstatus aktif dan sudah dipublikasi.
     * Endpoint ini ditujukan untuk layar TV dan tidak memerlukan login.
     * Hasilnya otomatis di-cache selama 5 menit.
     *
     * @queryParam limit integer Batas jumlah pengumuman yang dikembalikan. Default: 10. Example: 5
     */
    public function kioskIndex(Request $request): JsonResponse
    {
        $limit = max(1, min(50, (int) $request->input('limit', 10)));
        $type = $request->input('type');
        $bulletins = $this->portalService->getKioskBulletins($limit, $type);

        return ApiResponse::success(
            BulletinResource::collection($bulletins),
            'Berhasil memuat pengumuman mading.'
        );
    }

    /**
     * Get Bulletin Document
     */
    public function kioskDocument(Bulletin $bulletin): BinaryFileResponse
    {
        $now = now();

        if (
            ! $bulletin->is_active
            || ($bulletin->published_at !== null && $bulletin->published_at->isAfter($now))
            || ($bulletin->expired_at !== null && $bulletin->expired_at->isBefore($now))
        ) {
            abort(404, 'Dokumen pengumuman tidak tersedia.');
        }

        $relativePath = is_string($bulletin->document_url) ? ltrim(trim($bulletin->document_url), '/') : '';
        if ($relativePath === '' || str_contains($relativePath, '..')) {
            abort(404, 'Dokumen tidak ditemukan.');
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($relativePath)) {
            abort(404, 'Dokumen fisik tidak ditemukan.');
        }

        $publicRoot = realpath($disk->path(''));
        $resolvedPath = realpath($disk->path($relativePath));

        if ($publicRoot === false || $resolvedPath === false || ! str_starts_with($resolvedPath, $publicRoot)) {
            abort(404, 'Dokumen fisik tidak ditemukan.');
        }

        return response()->file($resolvedPath, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . basename($resolvedPath) . '"',
        ]);
    }
}
