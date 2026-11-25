<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Domains\Core\Models\User;
use App\Domains\Inventory\Data\IiaActualCatalog;
use App\Domains\Inventory\Models\AssetLoan;
use App\Domains\Inventory\Models\AssetLoanReturn;
use App\Domains\Inventory\Models\InventoryLedger;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\Location;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Atomic, idempotent cutover service that synchronizes the canonical IIA actual
 * inventory catalog into the database without affecting HR, RBAC, or 5R Visual Board tables.
 *
 * @phpstan-type SyncSummary array{
 *     locations_synced: int,
 *     items_synced: int,
 *     legacy_items_removed: int,
 *     legacy_locations_removed: int,
 *     opening_ledgers_created: int,
 * }
 */
class ActualInventorySyncService
{
    /**
     * Synchronize canonical IIA rack locations and actual inventory items from `IiaActualCatalog`.
     *
     * Behavior:
     * 1. Guards against cascading deletion of any legacy item linked to Visual Board `workstation_items`.
     * 2. Removes legacy/dummy items and locations outside the canonical IIA catalog in strict FK order.
     * 3. Upserts/restores all canonical IIA rack locations and items atomically.
     * 4. Preserves live operational stock and ledger history on subsequent re-runs unless `$resetCanonicalStock` is true.
     * 5. Records an immutable `'in'` opening ledger entry only for items with initial `current_stock > 0`.
     *
     * @return SyncSummary
     */
    public function sync(bool $resetCanonicalStock = false, ?string $actorUserId = null): array
    {
        $locationSpecs = IiaActualCatalog::locations();
        $itemSpecs = IiaActualCatalog::items();

        $canonicalLocationCodes = array_map(
            static fn (array $spec): string => $spec['code'],
            $locationSpecs
        );
        $canonicalSkus = array_map(
            static fn (array $spec): string => $spec['sku'],
            $itemSpecs
        );

        /** @var SyncSummary $summary */
        $summary = DB::transaction(function () use (
            $locationSpecs,
            $itemSpecs,
            $canonicalLocationCodes,
            $canonicalSkus,
            $resetCanonicalStock,
            $actorUserId
        ): array {
            $resolvedActorId = $this->resolveActorUserId($actorUserId);

            // 1. Identify legacy (non-canonical) items and guard Visual Board workstation references.
            /** @var list<string> $legacyItemIds */
            $legacyItemIds = Item::withTrashed()
                ->whereNotIn('sku', $canonicalSkus)
                ->pluck('id')
                ->map(static fn (mixed $id): string => (string) $id)
                ->all();

            if ($legacyItemIds !== []) {
                $protectedCount = DB::table('workstation_items')
                    ->whereIn('item_id', $legacyItemIds)
                    ->count();

                if ($protectedCount > 0) {
                    throw new DomainException(
                        "Ditemukan {$protectedCount} relasi workstation_items pada barang inventaris lama. Pembersihan dibatalkan demi menjaga integritas data Visual Board 5R."
                    );
                }
            }

            // 2. Upsert or restore canonical IIA locations first so canonical items can bind safely.
            /** @var array<string, Location> $locationMap */
            $locationMap = [];
            foreach ($locationSpecs as $locSpec) {
                /** @var Location|null $location */
                $location = Location::withTrashed()
                    ->where('code', $locSpec['code'])
                    ->first();

                if ($location !== null) {
                    if ($location->trashed()) {
                        $location->restore();
                    }

                    $location->update([
                        'name' => $locSpec['name'],
                        'description' => $locSpec['description'],
                        'is_active' => true,
                    ]);
                } else {
                    $location = Location::create([
                        'code' => $locSpec['code'],
                        'name' => $locSpec['name'],
                        'description' => $locSpec['description'],
                        'is_active' => true,
                    ]);
                }

                $locationMap[$locSpec['code']] = $location;
            }

            // 3. Purge legacy/dummy items in strict foreign-key order (returns -> loans -> ledgers -> items).
            $legacyItemsRemoved = 0;
            if ($legacyItemIds !== []) {
                $this->purgeItemHistory($legacyItemIds);
                Item::withTrashed()->whereIn('id', $legacyItemIds)->forceDelete();
                $legacyItemsRemoved = count($legacyItemIds);
            }

            // 4. Upsert or restore all 72 canonical IIA items.
            $openingLedgersCreated = 0;

            foreach ($itemSpecs as $itemSpec) {
                $location = $locationMap[$itemSpec['location_code']];

                /** @var Item|null $item */
                $item = Item::withTrashed()
                    ->where('sku', $itemSpec['sku'])
                    ->first();

                if ($item !== null) {
                    if ($item->trashed()) {
                        $item->restore();
                    }

                    $hasExistingLedgers = $item->ledgers()->exists();

                    if ($resetCanonicalStock) {
                        $this->purgeItemHistory([$item->id]);
                        $hasExistingLedgers = false;
                    }

                    $attributes = [
                        'location_id' => $location->id,
                        'rack_code' => $itemSpec['rack_code'],
                        'name' => $itemSpec['name'],
                        'type' => $itemSpec['type'],
                        'unit' => $itemSpec['unit'],
                        'minimum_stock' => $itemSpec['minimum_stock'],
                        'description' => $itemSpec['description'],
                        'is_active' => true,
                    ];

                    if (! $hasExistingLedgers) {
                        $attributes['current_stock'] = $itemSpec['current_stock'];
                    }

                    $item->update($attributes);

                    if (! $hasExistingLedgers && $itemSpec['current_stock'] > 0 && $resolvedActorId !== null) {
                        $this->createOpeningLedger($item, $itemSpec['current_stock'], $resolvedActorId);
                        $openingLedgersCreated++;
                    }
                } else {
                    $item = Item::create([
                        'location_id' => $location->id,
                        'rack_code' => $itemSpec['rack_code'],
                        'sku' => $itemSpec['sku'],
                        'name' => $itemSpec['name'],
                        'type' => $itemSpec['type'],
                        'unit' => $itemSpec['unit'],
                        'current_stock' => $itemSpec['current_stock'],
                        'minimum_stock' => $itemSpec['minimum_stock'],
                        'description' => $itemSpec['description'],
                        'is_active' => true,
                    ]);

                    if ($itemSpec['current_stock'] > 0 && $resolvedActorId !== null) {
                        $this->createOpeningLedger($item, $itemSpec['current_stock'], $resolvedActorId);
                        $openingLedgersCreated++;
                    }
                }
            }

            // 5. Purge legacy/dummy locations now that no canonical items point to them.
            /** @var list<string> $legacyLocationIds */
            $legacyLocationIds = Location::withTrashed()
                ->whereNotIn('code', $canonicalLocationCodes)
                ->pluck('id')
                ->map(static fn (mixed $id): string => (string) $id)
                ->all();

            $legacyLocationsRemoved = 0;
            if ($legacyLocationIds !== []) {
                Location::withTrashed()->whereIn('id', $legacyLocationIds)->forceDelete();
                $legacyLocationsRemoved = count($legacyLocationIds);
            }

            return [
                'locations_synced' => count($locationSpecs),
                'items_synced' => count($itemSpecs),
                'legacy_items_removed' => $legacyItemsRemoved,
                'legacy_locations_removed' => $legacyLocationsRemoved,
                'opening_ledgers_created' => $openingLedgersCreated,
            ];
        });

        Cache::forget('inventory:kiosk:locations');

        return $summary;
    }

    /**
     * Delete dependent loan returns, asset loans, and ledgers for the given item IDs in FK-safe order.
     *
     * @param  list<string>  $itemIds
     */
    private function purgeItemHistory(array $itemIds): void
    {
        /** @var list<string> $loanIds */
        $loanIds = AssetLoan::query()
            ->whereIn('item_id', $itemIds)
            ->pluck('id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all();

        if ($loanIds !== []) {
            AssetLoanReturn::query()->whereIn('asset_loan_id', $loanIds)->delete();
            AssetLoan::query()->whereIn('id', $loanIds)->delete();
        }

        /** @var list<string> $ledgerIds */
        $ledgerIds = InventoryLedger::query()
            ->whereIn('item_id', $itemIds)
            ->pluck('id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all();

        if ($ledgerIds !== []) {
            AssetLoanReturn::query()->whereIn('ledger_id', $ledgerIds)->delete();
            InventoryLedger::query()->whereIn('id', $ledgerIds)->delete();
        }
    }

    private function createOpeningLedger(Item $item, int $openingQuantity, string $actorUserId): void
    {
        InventoryLedger::create([
            'item_id' => $item->id,
            'user_id' => $actorUserId,
            'client_uuid' => (string) Str::uuid(),
            'type' => 'in',
            'quantity' => $openingQuantity,
            'stock_before' => 0,
            'stock_after' => $openingQuantity,
            'notes' => 'Saldo awal inventaris aktual Divisi Internal Audit PT INALUM',
            'reference_number' => 'INIT-IIA-' . $item->sku,
            'occurred_at' => now(),
        ]);
    }

    private function resolveActorUserId(?string $actorUserId): ?string
    {
        if ($actorUserId !== null && $actorUserId !== '') {
            return $actorUserId;
        }

        /** @var string|null $superAdminId */
        $superAdminId = User::query()
            ->whereHas('roles', static function ($query): void {
                $query->where('name', 'super_admin');
            })
            ->value('id');

        if ($superAdminId !== null) {
            return $superAdminId;
        }

        /** @var string|null $fallbackId */
        $fallbackId = User::query()->where('email', 'admin@admin.com')->value('id')
            ?? User::query()->value('id');

        return $fallbackId;
    }
}
