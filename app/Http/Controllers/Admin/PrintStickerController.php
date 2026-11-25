<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Core\Models\User;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\Location;
use App\Http\Controllers\Controller;
use App\Services\Inventory\QrCodeService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PrintStickerController extends Controller
{
    private const MAX_STICKERS_PER_REQUEST = 100;

    public function printLocations(Request $request, QrCodeService $qrCodeService): View
    {
        $this->authorizePrintAccess($request, Location::class);

        $ids = $this->extractIds($request);

        $locations = Location::whereIn('id', $ids)
            ->with([
                'items' => static function ($query): void {
                    $query->where('is_active', true)
                        ->select(['id', 'location_id', 'rack_code']);
                },
            ])
            ->orderBy('code')
            ->get();

        if ($locations->isEmpty()) {
            abort(404, 'Data lemari atau lokasi penyimpanan tidak ditemukan untuk dicetak.');
        }

        $requestedFormat = strtolower(trim((string) $request->query('format', 'plakat')));
        $format = in_array($requestedFormat, ['plakat', 'thermal'], true) ? $requestedFormat : 'plakat';
        $qrSize = $format === 'plakat' ? 320 : 240;

        $logoBase64 = $qrCodeService->getInalumLogoBase64();
        $frontendBaseUrl = $qrCodeService->getInventoryFrontendUrl();
        $isLocalhostTarget = $this->isLocalhostUrl($frontendBaseUrl);

        $stickers = $locations->map(function (Location $location) use ($qrCodeService, $qrSize): array {
            /** @var array<int, string> $racks */
            $racks = $location->items
                ->pluck('rack_code')
                ->filter(static fn (mixed $code): bool => is_string($code) && trim($code) !== '')
                ->map(static fn (string $code): string => trim($code))
                ->unique()
                ->values()
                ->all();

            usort($racks, [self::class, 'compareRackCodes']);

            return [
                'id' => $location->id,
                'name' => $location->name,
                'code' => $location->code,
                'description' => $location->description,
                'racks' => $racks,
                'item_count' => $location->items->count(),
                'qr_url' => $qrCodeService->buildLocationQrUrl($location),
                'qr_svg' => $qrCodeService->generateLocationQrSvg($location, $qrSize),
            ];
        });

        return view('filament.print.location-qr-sticker', [
            'stickers' => $stickers,
            'logoBase64' => $logoBase64,
            'format' => $format,
            'frontendBaseUrl' => $frontendBaseUrl,
            'isLocalhostTarget' => $isLocalhostTarget,
            'idsQuery' => $locations->pluck('id')->implode(','),
        ]);
    }

    public function printItems(Request $request, QrCodeService $qrCodeService): View
    {
        $this->authorizePrintAccess($request, Item::class);

        $ids = $this->extractIds($request);

        $items = Item::whereIn('id', $ids)->with('location')->get();

        if ($items->isEmpty()) {
            abort(404, 'Data barang atau aset tidak ditemukan untuk dicetak.');
        }

        $logoBase64 = $qrCodeService->getInalumLogoBase64();

        $stickers = $items->map(function (Item $item) use ($qrCodeService): array {
            return [
                'id' => $item->id,
                'name' => $item->name,
                'sku' => $item->sku,
                'type' => $item->type,
                'location_name' => $item->location->name ?? '-',
                'qr_svg' => $qrCodeService->generateItemQrSvg($item, 180),
            ];
        });

        return view('filament.print.item-qr-sticker', [
            'stickers' => $stickers,
            'logoBase64' => $logoBase64,
        ]);
    }

    /**
     * @param  class-string  $modelClass
     */
    private function authorizePrintAccess(Request $request, string $modelClass): void
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User && $user->canAccessPanel(filament()->getPanel('admin')),
            403,
            'Anda tidak memiliki akses ke panel administrasi.'
        );

        Gate::forUser($user)->authorize('viewAny', $modelClass);
    }

    /**
     * @return array<int, string>
     */
    private function extractIds(Request $request): array
    {
        $rawIds = $request->input('ids');
        $ids = is_array($rawIds) ? $rawIds : explode(',', (string) $rawIds);
        $ids = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): string => trim((string) $id), $ids),
            static fn (string $id): bool => $id !== ''
        )));

        abort_if(
            count($ids) > self::MAX_STICKERS_PER_REQUEST,
            422,
            'Maksimal ' . self::MAX_STICKERS_PER_REQUEST . ' stiker per permintaan cetak.'
        );

        return $ids;
    }

    /**
     * Physical PT INALUM IIA rack comparator matching frontend shelf matrices:
     * A1 < A2-I < A2-A < A3-I < A3-A < A4 < B1-I < B1-A < B2-I < B2-A < B3-I < B3-A < B4.
     */
    private static function compareRackCodes(string $a, string $b): int
    {
        $pattern = '/^([A-Za-z]+)(\d+)(?:-([A-Za-z0-9]+))?$/';

        if (preg_match($pattern, $a, $matchA) === 1 && preg_match($pattern, $b, $matchB) === 1) {
            $prefixCmp = strcasecmp($matchA[1], $matchB[1]);
            if ($prefixCmp !== 0) {
                return $prefixCmp;
            }

            $numDiff = (int) $matchA[2] <=> (int) $matchB[2];
            if ($numDiff !== 0) {
                return $numDiff;
            }

            $sufA = strtoupper($matchA[3] ?? '');
            $sufB = strtoupper($matchB[3] ?? '');
            $rankDiff = self::suffixRank($sufA) <=> self::suffixRank($sufB);
            if ($rankDiff !== 0) {
                return $rankDiff;
            }

            return strnatcasecmp($sufA, $sufB);
        }

        return strnatcasecmp($a, $b);
    }

    private static function suffixRank(string $suffix): int
    {
        return match ($suffix) {
            '' => 0,
            'I' => 1,
            'A' => 2,
            default => 3,
        };
    }

    private function isLocalhostUrl(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }
}
