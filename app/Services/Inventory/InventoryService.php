<?php

namespace App\Services\Inventory;

use App\Domains\Core\Models\User;
use App\Domains\Inventory\Exceptions\IdempotencyConflictException;
use App\Domains\Inventory\Exceptions\InsufficientStockException;
use App\Domains\Inventory\Exceptions\InvalidItemOperationException;
use App\Domains\Inventory\Exceptions\LoanExceedsOutstandingException;
use App\Domains\Inventory\Models\AssetLoan;
use App\Domains\Inventory\Models\AssetLoanReturn;
use App\Domains\Inventory\Models\InventoryLedger;
use App\Domains\Inventory\Models\Item;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class InventoryService
{
    /**
     * Ambil barang consumable dari stok.
     * WAJIB DB::transaction + lockForUpdate (GEMINI.md §2).
     */
    public function takeItem(string $identifier, int $quantity, string $userId, ?string $notes = null, ?string $referenceNumber = null, ?string $clientUuid = null, ?string $occurredAt = null): InventoryLedger
    {
        return $this->processTransaction('out', 'consumable', $identifier, $quantity, $userId, $notes, $referenceNumber, $clientUuid, $occurredAt);
    }

    /**
     * Tambah stok barang consumable.
     * WAJIB DB::transaction + lockForUpdate (GEMINI.md §2).
     */
    public function addItem(string $identifier, int $quantity, string $userId, ?string $notes = null, ?string $referenceNumber = null, ?string $clientUuid = null, ?string $occurredAt = null): InventoryLedger
    {
        return $this->processTransaction('in', 'consumable', $identifier, $quantity, $userId, $notes, $referenceNumber, $clientUuid, $occurredAt);
    }

    /**
     * Pinjam barang asset.
     * WAJIB DB::transaction + lockForUpdate (GEMINI.md §2).
     */
    public function borrowItem(string $identifier, int $quantity, string $userId, ?string $notes = null, ?string $referenceNumber = null, ?string $clientUuid = null, ?string $occurredAt = null): InventoryLedger
    {
        return $this->processTransaction('borrow', 'asset', $identifier, $quantity, $userId, $notes, $referenceNumber, $clientUuid, $occurredAt);
    }

    /**
     * Kembalikan barang asset.
     * WAJIB DB::transaction + lockForUpdate (GEMINI.md §2).
     * Bila $assetLoanId diisi (misal dari tombol Kembalikan pada baris pinjaman spesifik di Admin Panel),
     * pengembalian menargetkan tepat pinjaman tersebut alih-alih FIFO lintas pinjaman.
     */
    public function returnItem(string $identifier, int $quantity, string $userId, ?string $notes = null, ?string $referenceNumber = null, ?string $clientUuid = null, ?string $occurredAt = null, ?string $employeeId = null, ?string $assetLoanId = null): InventoryLedger
    {
        return $this->processTransaction('return', 'asset', $identifier, $quantity, $userId, $notes, $referenceNumber, $clientUuid, $occurredAt, $employeeId, $assetLoanId);
    }

    /**
     * Helper to process transaction logic cleanly with idempotency check
     */
    private function processTransaction(string $type, string $expectedItemType, string $identifier, int $quantity, string $userId, ?string $notes, ?string $referenceNumber, ?string $clientUuid, ?string $occurredAt, ?string $employeeId = null, ?string $assetLoanId = null): InventoryLedger
    {
        Log::info('processTransaction', ['clientUuid' => $clientUuid]);

        if ($quantity <= 0) {
            throw new InvalidItemOperationException('Jumlah kuantitas transaksi harus bernilai lebih dari 0.');
        }

        return DB::transaction(function () use ($type, $expectedItemType, $identifier, $quantity, $userId, $notes, $referenceNumber, $clientUuid, $occurredAt, $employeeId, $assetLoanId) {
            if ($clientUuid) {
                $existing = InventoryLedger::where('client_uuid', $clientUuid)->first();
                if ($existing) {
                    if ($existing->user_id === $userId) {
                        $existing->setAttribute('is_replayed', true);

                        return $existing;
                    }

                    throw new IdempotencyConflictException;
                }
            }

            $itemQuery = Item::where(function ($q) use ($identifier) {
                $q->where('id', $identifier)->orWhere('sku', $identifier);
            });

            if ($type === 'return') {
                $itemQuery->withTrashed();
            }

            $item = $itemQuery->lockForUpdate()->first();

            if (! $item) {
                throw new NotFoundHttpException('Item tidak ditemukan.');
            }

            if ($type !== 'return' && ! $item->is_active) {
                throw new InvalidItemOperationException(
                    "Item \"{$item->name}\" berstatus non-aktif dan tidak dapat ditransaksikan."
                );
            }

            if ($item->type !== $expectedItemType) {
                throw new InvalidItemOperationException(
                    "Item \"{$item->name}\" bertipe {$item->type}. Operasi {$type} hanya untuk {$expectedItemType}."
                );
            }

            $user = null;
            if (in_array($type, ['borrow', 'return'])) {
                $user = User::with('employee')->find($userId);
                if (! $user) {
                    throw new InvalidItemOperationException('User tidak ditemukan.');
                }
                if (! $employeeId && ! $user->employee) {
                    throw new InvalidItemOperationException('Hanya pegawai yang dapat melakukan peminjaman/pengembalian.');
                }
            }

            $openLoans = null;
            if ($type === 'return') {
                $targetEmployeeId = $employeeId ?? $user?->employee?->id;
                if (! $targetEmployeeId) {
                    throw new InvalidItemOperationException('Hanya pegawai yang dapat melakukan peminjaman/pengembalian.');
                }

                $openLoansQuery = AssetLoan::where('item_id', $item->id)
                    ->where('employee_id', $targetEmployeeId)
                    ->whereNull('fully_returned_at');

                if ($assetLoanId !== null) {
                    $openLoansQuery->whereKey($assetLoanId);
                }

                $openLoans = $openLoansQuery
                    ->lockForUpdate()
                    ->orderBy('borrowed_at', 'asc')
                    ->get();

                $totalOutstanding = $openLoans->sum(fn ($loan) => $loan->quantity - $loan->returned_quantity);
                if ($quantity > $totalOutstanding) {
                    throw new LoanExceedsOutstandingException(
                        "Jumlah pengembalian ({$quantity}) melebihi sisa pinjaman ({$totalOutstanding})."
                    );
                }
            }

            $stockBefore = $item->current_stock;
            $stockAfter = $stockBefore;

            if (in_array($type, ['out', 'borrow'])) {
                if ($item->current_stock < $quantity) {
                    throw new InsufficientStockException(
                        "Stok {$item->name} tidak mencukupi (tersedia: {$item->current_stock}, diminta: {$quantity})."
                    );
                }
                $stockAfter = $stockBefore - $quantity;
            } elseif (in_array($type, ['in', 'return'])) {
                $stockAfter = $stockBefore + $quantity;
            }

            $effectiveOccurredAt = $occurredAt ? Carbon::parse($occurredAt) : now();

            // Insert ledger inside a nested SAVEPOINT transaction BEFORE mutating item stock.
            // On concurrent duplicate client_uuid, SAVEPOINT rollback keeps PostgreSQL's outer
            // transaction healthy (avoiding SQLSTATE 25P02) and prevents stock double-mutation
            // on MySQL/SQLite.
            try {
                $ledger = DB::transaction(fn (): InventoryLedger => InventoryLedger::create([
                    'item_id' => $item->id,
                    'user_id' => $userId,
                    'type' => $type,
                    'quantity' => $quantity,
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockAfter,
                    'notes' => $notes,
                    'reference_number' => $referenceNumber,
                    'client_uuid' => $clientUuid,
                    'occurred_at' => $effectiveOccurredAt,
                ]));
            } catch (QueryException $e) {
                $sqlState = (string) $e->getCode();
                $isUniqueViolation = in_array($sqlState, ['23505', '23000'], true)
                    && (str_contains($e->getMessage(), 'inventory_ledgers_client_uuid_unique')
                        || str_contains($e->getMessage(), 'client_uuid'));

                if ($clientUuid && $isUniqueViolation) {
                    $existing = InventoryLedger::where('client_uuid', $clientUuid)->first();
                    if ($existing && $existing->user_id === $userId) {
                        $existing->setAttribute('is_replayed', true);

                        return $existing;
                    }

                    throw new IdempotencyConflictException;
                }

                throw $e;
            }

            $item->update(['current_stock' => $stockAfter]);

            if ($type === 'borrow') {
                $targetEmployeeId = $employeeId ?? $user?->employee?->id;
                if (! $targetEmployeeId) {
                    throw new InvalidItemOperationException('Hanya pegawai yang dapat melakukan peminjaman/pengembalian.');
                }

                AssetLoan::create([
                    'item_id' => $item->id,
                    'employee_id' => $targetEmployeeId,
                    'quantity' => $quantity,
                    'borrowed_at' => $occurredAt ? Carbon::parse($occurredAt) : now(),
                    'borrow_ledger_id' => $ledger->id,
                ]);
            } elseif ($type === 'return') {
                $remainingToReturn = $quantity;
                foreach ($openLoans as $loan) {
                    if ($remainingToReturn <= 0) {
                        break;
                    }

                    $loanOutstanding = $loan->quantity - $loan->returned_quantity;
                    $returningForThisLoan = min($remainingToReturn, $loanOutstanding);

                    $loan->returned_quantity += $returningForThisLoan;
                    if ($loan->returned_quantity >= $loan->quantity) {
                        $loan->fully_returned_at = $occurredAt ? Carbon::parse($occurredAt) : now();
                    }
                    $loan->save();

                    AssetLoanReturn::create([
                        'asset_loan_id' => $loan->id,
                        'ledger_id' => $ledger->id,
                        'quantity' => $returningForThisLoan,
                        'returned_at' => $occurredAt ? Carbon::parse($occurredAt) : now(),
                    ]);

                    $remainingToReturn -= $returningForThisLoan;
                }
            }

            $actionWord = match ($type) {
                'out' => 'taken',
                'in' => 'restocked',
                'borrow' => 'borrowed',
                'return' => 'returned',
                default => 'processed'
            };

            Log::info("Inventory: {$expectedItemType} {$actionWord}", [
                'item_id' => $item->id,
                'item_name' => $item->name,
                'user_id' => $userId,
                'quantity' => $quantity,
                'stock_after' => $stockAfter,
                'client_uuid' => $clientUuid,
            ]);

            if (in_array($type, ['out', 'borrow']) && $stockAfter <= $item->minimum_stock) {
                Log::warning("Inventory: low {$expectedItemType} stock warning", [
                    'item_id' => $item->id,
                    'item_name' => $item->name,
                    'current_stock' => $stockAfter,
                    'minimum_stock' => $item->minimum_stock,
                ]);
            }

            return $ledger;
        });
    }

    /**
     * Riwayat transaksi per item (paginated, terbaru di atas).
     *
     * @return LengthAwarePaginator<int, InventoryLedger>
     */
    public function getLedgerHistory(string $identifier, int $perPage = 15): LengthAwarePaginator
    {
        $item = Item::where('id', $identifier)->orWhere('sku', $identifier)->firstOrFail();

        return InventoryLedger::where('item_id', $item->id)
            ->with(['user.employee'])
            ->latest('occurred_at')
            ->latest('id')
            ->paginate($perPage);
    }

    /**
     * Hitung total kuantitas aset yang sedang dipinjam (belum dikembalikan penuh) per item ID.
     *
     * @param  array<int, string>  $itemIds
     * @return array<string, int>
     */
    public function getActiveBorrowedQuantitiesByItemIds(array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        $totals = [];

        $rows = AssetLoan::query()
            ->whereIn('item_id', $itemIds)
            ->whereNull('fully_returned_at')
            ->selectRaw('item_id, SUM(quantity - returned_quantity) as total_borrowed')
            ->groupBy('item_id')
            ->get();

        foreach ($rows as $row) {
            $totals[$row->item_id] = (int) $row->getAttribute('total_borrowed');
        }

        return $totals;
    }

    /**
     * Buat barang baru secara atomik beserta catatan saldo awal di InventoryLedger bila current_stock > 0.
     *
     * @param  array<string, mixed>  $data
     */
    public function createItemWithOpeningStock(array $data, string $userId): Item
    {
        return DB::transaction(function () use ($data, $userId): Item {
            $item = Item::create($data);
            $initialStock = (int) ($item->current_stock ?? 0);

            if ($initialStock > 0) {
                InventoryLedger::create([
                    'item_id' => $item->id,
                    'user_id' => $userId,
                    'type' => 'in',
                    'quantity' => $initialStock,
                    'stock_before' => 0,
                    'stock_after' => $initialStock,
                    'notes' => 'Stok awal pendaftaran barang baru',
                    'reference_number' => 'INIT-' . strtoupper(Str::random(6)),
                    'occurred_at' => now(),
                ]);
            }

            DB::afterCommit(static function (): void {
                Cache::forget('inventory:kiosk:locations');
            });

            return $item->load(['location', 'media']);
        });
    }

    /**
     * Koreksi stok fisik barang (Stock Opname) — B0.11
     * WAJIB DB::transaction + lockForUpdate + alasan wajib + invalidasi cache kiosk.
     */
    public function adjustStock(Item|string $item, int $countedQuantity, string $reason, string $userId): InventoryLedger
    {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new InvalidArgumentException('Alasan koreksi stok wajib diisi.');
        }

        if ($countedQuantity < 0) {
            throw new InvalidArgumentException('Jumlah fisik stok tidak boleh bernilai negatif.');
        }

        $itemId = $item instanceof Item ? $item->id : $item;

        return DB::transaction(function () use ($itemId, $countedQuantity, $trimmedReason, $userId) {
            $lockedItem = Item::where(function ($q) use ($itemId) {
                $q->where('id', $itemId)->orWhere('sku', $itemId);
            })->lockForUpdate()->first();

            if (! $lockedItem) {
                throw new NotFoundHttpException('Item tidak ditemukan.');
            }

            $stockBefore = (int) $lockedItem->current_stock;
            $stockAfter = $countedQuantity;
            $diff = $stockAfter - $stockBefore;

            $lockedItem->update([
                'current_stock' => $stockAfter,
            ]);

            $ledger = InventoryLedger::create([
                'item_id' => $lockedItem->id,
                'user_id' => $userId,
                'type' => 'adjustment',
                'quantity' => abs($diff),
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'notes' => $trimmedReason,
                'reference_number' => 'OPNAME-' . strtoupper(Str::random(6)),
                'occurred_at' => now(),
            ]);

            // Invalidate kiosk cache strictly after transaction commit to prevent stale re-caching
            DB::afterCommit(static function (): void {
                Cache::forget('inventory:kiosk:locations');
            });

            Log::info('Inventory: stock adjusted', [
                'item_id' => $lockedItem->id,
                'item_name' => $lockedItem->name,
                'user_id' => $userId,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'diff' => $diff,
                'reason' => $trimmedReason,
            ]);

            return $ledger;
        });
    }
}
