<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\VisualBoard\ChecklistBackfillService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class BackfillVisualBoardChecklist extends Command
{
    protected $signature = 'visual-board:backfill-checklist
                            {--from=2026-09-28 : Tanggal mulai rentang pengisian (YYYY-MM-DD)}
                            {--to=2026-11-22 : Tanggal akhir rentang pengisian (YYYY-MM-DD)}
                            {--ratio=80 : Persentase ok_tanpa_5r (0-100), sisanya ok_dengan_5r}
                            {--overwrite : Timpa isian tanggal yang sudah ada}
                            {--no-complete : Jangan otomatis mengubah status jadwal bulan lampau ke completed}
                            {--seed= : Seed acak opsional untuk hasil deterministik}';

    protected $description = 'Mengisi ceklis harian 5R hari kerja (Senin–Jumat) pada jadwal bulanan dengan rasio acak terkendali tanpa status abnormal.';

    public function handle(ChecklistBackfillService $service): int
    {
        $from = Carbon::parse((string) $this->option('from'));
        $to = Carbon::parse((string) $this->option('to'));
        $ratio = (int) $this->option('ratio');
        $overwrite = (bool) $this->option('overwrite');
        $markCompleted = ! (bool) $this->option('no-complete');
        $rawSeed = $this->option('seed');
        $seed = is_numeric($rawSeed) ? (int) $rawSeed : null;

        $summary = $service->backfill(
            from: $from,
            to: $to,
            okTanpaPercentage: $ratio,
            markCompletedPastMonths: $markCompleted,
            overwriteExisting: $overwrite,
            seed: $seed,
        );

        $filled = $summary['cells_filled'];
        $okTanpaPct = $filled > 0 ? round(($summary['ok_tanpa_5r_count'] / $filled) * 100, 1) : 0.0;
        $okDenganPct = $filled > 0 ? round(($summary['ok_dengan_5r_count'] / $filled) * 100, 1) : 0.0;

        $this->info('Backfill ceklis harian 5R berhasil diselesaikan.');
        $this->table(
            ['Metrik', 'Nilai'],
            [
                ['Rentang Tanggal', "{$from->toDateString()} s/d {$to->toDateString()} (Senin–Jumat)"],
                ['Jadwal Bulanan Diproses', (string) $summary['schedules_processed']],
                ['Baris Kriteria Diperbarui', (string) $summary['records_updated']],
                ['Sel Baru Diisi', (string) $filled],
                ['Sel Lama Dipertahankan', (string) $summary['cells_preserved']],
                ['OK Tanpa 5R', "{$summary['ok_tanpa_5r_count']} ({$okTanpaPct}%)"],
                ['OK Dengan 5R', "{$summary['ok_dengan_5r_count']} ({$okDenganPct}%)"],
                ['Status Abnormal', '0 (0%)'],
                ['Jadwal Ditandai Completed', (string) $summary['schedules_marked_completed']],
            ]
        );

        return self::SUCCESS;
    }
}
