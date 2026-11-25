<?php

declare(strict_types=1);

namespace App\Observers;

use App\Services\VisualBoard\VisualBoardService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Invalidates the versioned TV Kiosk Visual Board cache whenever any underlying
 * 5R, Schedule, Abnormality, Document, Evaluation, or HR PIC model changes.
 * Runs inside DB::afterCommit() so concurrent kiosk polls never re-cache uncommitted data.
 */
class VisualBoardKioskCacheObserver
{
    public function saved(Model $model): void
    {
        $this->invalidate();
    }

    public function deleted(Model $model): void
    {
        $this->invalidate();
    }

    public function restored(Model $model): void
    {
        $this->invalidate();
    }

    private function invalidate(): void
    {
        DB::afterCommit(static function (): void {
            VisualBoardService::flushKioskCache();
        });
    }
}
