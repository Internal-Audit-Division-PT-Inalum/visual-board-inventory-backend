<?php

declare(strict_types=1);

namespace App\Services\VisualBoard;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

class FiveREvaluationService
{
    /**
     * Parses the uploaded 5R evaluation Excel workbook from the configured local disk
     * and extracts the numeric score adjacent to the "nilai total" label.
     *
     * Clamps the extracted score to [0.00, 99.99] to prevent decimal(4,2) overflow.
     */
    public function extractTotalScoreFromStorage(?string $relativePath, string $disk = 'local'): ?float
    {
        $normalizedPath = is_string($relativePath) ? ltrim(trim($relativePath), '/\\') : '';
        if ($normalizedPath === '' || str_contains($normalizedPath, '..')) {
            return null;
        }

        $storage = Storage::disk($disk);
        if (! $storage->exists($normalizedPath)) {
            Log::warning('FiveREvaluation: file evaluasi tidak ditemukan pada disk', [
                'disk' => $disk,
                'path' => $normalizedPath,
            ]);

            return null;
        }

        $filePath = $storage->path($normalizedPath);

        try {
            $spreadsheet = IOFactory::load($filePath);
            $worksheet = $spreadsheet->getActiveSheet();

            foreach ($worksheet->getRowIterator() as $row) {
                $rowIndex = $row->getRowIndex();
                $foundLabel = false;

                foreach (['A', 'B', 'C', 'D'] as $col) {
                    $cellValue = $worksheet->getCell($col . $rowIndex)->getCalculatedValue();
                    if (str_contains(strtolower((string) $cellValue), 'nilai total')) {
                        $foundLabel = true;
                        break;
                    }
                }

                if ($foundLabel) {
                    foreach (['B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'] as $valCol) {
                        $val = $worksheet->getCell($valCol . $rowIndex)->getCalculatedValue();
                        if (is_numeric($val) && (float) $val > 0) {
                            $score = round((float) $val, 2);

                            return min(99.99, max(0.0, $score));
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            Log::warning('FiveREvaluation: gagal membaca nilai total dari berkas Excel', [
                'path' => $normalizedPath,
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }
}
