<?php

namespace App\Services\VisualBoard;

use App\Domains\HR\Models\Employee;
use App\Domains\HR\Models\Position;
use App\Domains\VisualBoard\Models\Abnormality;
use App\Domains\VisualBoard\Models\FiveREvaluation;
use App\Domains\VisualBoard\Models\GeneralDocument;
use App\Domains\VisualBoard\Models\Zone;
use App\Repositories\Contracts\AbnormalityRepositoryInterface;
use App\Repositories\Contracts\MonthlyScheduleRepositoryInterface;
use App\Repositories\Contracts\ZoneRepositoryInterface;
use App\Services\Telemetry\ExternalTelemetryService;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class VisualBoardService
{
    public const KIOSK_CACHE_VERSION_KEY = 'visual_board:kiosk:version';

    public const KIOSK_CACHE_TTL_SECONDS = 60;

    public function __construct(
        private ZoneRepositoryInterface $zoneRepository,
        private AbnormalityRepositoryInterface $abnormalityRepository,
        private MonthlyScheduleRepositoryInterface $scheduleRepository,
        private ExternalTelemetryService $telemetryService
    ) {}

    /**
     * Rotate the cache namespace version so all cached month/year kiosk snapshots
     * expire instantaneously across every cache store (database, file, redis, array).
     */
    public static function flushKioskCache(): void
    {
        Cache::forever(self::KIOSK_CACHE_VERSION_KEY, (string) Str::ulid());
    }

    /**
     * Get aggregated data for the TV Kiosk Dashboard.
     * Cached for 60 seconds per (version, YYYY-MM) to protect PostgreSQL from
     * multi-screen TV kiosk polling while immediately reflecting admin mutations.
     *
     * @return array<string, mixed>
     */
    public function getKioskData(?int $month = null, ?int $year = null): array
    {
        $now = Carbon::now();

        $targetYear = ($year !== null && $year >= 2000 && $year <= 2100) ? $year : $now->year;
        $targetMonth = ($month !== null && $month >= 1 && $month <= 12) ? $month : $now->month;
        $targetDate = Carbon::createFromDate($targetYear, $targetMonth, 1);

        $version = (string) Cache::rememberForever(
            self::KIOSK_CACHE_VERSION_KEY,
            static fn (): string => 'v1'
        );

        $cacheKey = sprintf('visual_board:kiosk:%s:%s', $version, $targetDate->format('Y-m'));

        /** @var array<string, mixed> $payload */
        $payload = Cache::remember(
            $cacheKey,
            now()->addSeconds(self::KIOSK_CACHE_TTL_SECONDS),
            fn (): array => $this->buildKioskPayload($targetDate)
        );

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildKioskPayload(Carbon $targetDate): array
    {

        $abnormalitySummary = $this->abnormalityRepository->getSummaryByMonth($targetDate->month, $targetDate->year);
        $latestUnresolved = $this->abnormalityRepository->getLatestUnresolved(10);

        $resolvedToday = $this->abnormalityRepository->getResolvedTodayCount();
        $champions = $this->abnormalityRepository->getKaizenChampions();
        $weeklyTrend = $this->abnormalityRepository->getAbnormalityTrend(7);

        $periodMonth = $targetDate->copy()->startOfMonth()->format('Y-m-d');
        $schedules = $this->scheduleRepository->getAllByPeriod($periodMonth);

        $scheduleMatrix = [];
        $uniqueZoneIds = [];
        foreach ($schedules as $schedule) {
            if ($schedule->zone === null) {
                continue;
            }

            $uniqueZoneIds[] = $schedule->zone->id;
            foreach ($schedule->scheduleRecords as $record) {
                if ($record->criteria) {
                    $itemGroup = $record->criteria->item_group;
                    $criteriaCode = $record->criteria->criteria_code;
                    $description = $record->criteria->description;
                } elseif ($record->workstation && $record->masterWorkstationCriteria) {
                    $itemGroup = 'Meja Kerja: ' . $record->workstation->name;
                    $criteriaCode = $record->masterWorkstationCriteria->criteria_code;
                    $description = $record->masterWorkstationCriteria->standard_criteria;
                } else {
                    continue;
                }

                $scheduleMatrix[] = [
                    'record_id' => (string) $record->id,
                    'zone_id' => $schedule->zone->id,
                    'zone_name' => $schedule->zone->name,
                    'item_group' => $itemGroup,
                    'criteria_code' => $criteriaCode,
                    'criteria_description' => $description,
                    'days' => $record->days_data ?? [],
                ];
            }
        }

        usort($scheduleMatrix, function ($a, $b) {
            $orderMap = [
                'Tidak ada barang yang tidak digunakan' => 1,
                'Barang / Peralatan terletak di area label' => 2,
                'Isi dalam rak bersih dari debu' => 4,
                'Kursi memiliki identitas' => 5,
                'Setiap kursi memiliki identitas' => 5,
                'Kursi diposisi layout jika tidak digunakan' => 6,
                'Setiap kursi diposisi layout jika tidak digunakan' => 6,
                'Bersih dari debu / kotoran' => 7,
                'Barang mudah bergerak terletak didalam line' => 8,
                'Line pembatas dalam keadaan baik' => 9,
                'Bersih dari debu / kotoran / genangan air' => 10,
                'Kondisi papan bersih dari debu dan kotoran' => 11,
                'Lampu dapat berfungsi semua' => 12,
                'Tidak ada sarang laba-laba' => 13,
                'Kabel tertata rapi' => 14,
                'Tembok tidak kotor dan tidak bebercak' => 15,
                'Tembok tidak ada sarang laba-laba' => 16,
                'Poster / Informasi dalam kondisi update dan bersih' => 17,
                'Air tersedia' => 18,
                'Body lemari Bersih dari debu / kotoran' => 19,
                'Terdapat standar isi lemari' => 20,
                'Terdapat label isi lemari' => 21,
                'Label dalam keadaan baik' => 22,
                'Isi kulkas, galon dan air dispenser tersedia' => 23,
                'APAR dalam Kondisi standby (garis hijau)/ P3K Stand By' => 24,
                'Tidak ada barang dibawah Apar/ P3K ada ditempatnya' => 25,
            ];

            $zoneCompare = strcmp($a['zone_name'], $b['zone_name']);
            if ($zoneCompare !== 0) {
                return $zoneCompare;
            }
            $groupCompare = strcmp($a['item_group'], $b['item_group']);
            if ($groupCompare !== 0) {
                return $groupCompare;
            }
            $codeCompare = strcmp($a['criteria_code'], $b['criteria_code']);
            if ($codeCompare !== 0) {
                return $codeCompare;
            }

            $orderA = $orderMap[$a['criteria_description']] ?? 99;
            $orderB = $orderMap[$b['criteria_description']] ?? 99;

            return $orderA <=> $orderB;
        });

        $trendMatrix = $this->abnormalityRepository->getMonthlyTrendMatrix($targetDate->year);
        $referenceDocs = GeneralDocument::visualBoard()
            ->with('media')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $assessmentDocs = GeneralDocument::assessment()
            ->with('media')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $zones = $this->zoneRepository->getAllActive();

        $totalEvaluated = 0;
        $totalPassed = 0;
        foreach ($scheduleMatrix as $matrixRow) {
            foreach ($matrixRow['days'] as $status) {
                if (in_array($status, ['ok_tanpa_5r', 'ok_dengan_5r', 'abnormal'])) {
                    $totalEvaluated++;
                    if (in_array($status, ['ok_tanpa_5r', 'ok_dengan_5r'])) {
                        $totalPassed++;
                    }
                }
            }
        }
        $compliancePercentage = $totalEvaluated > 0 ? round(($totalPassed / $totalEvaluated) * 100, 1) : 0;

        $open = $abnormalitySummary['open'];
        $inProgress = $abnormalitySummary['in_progress'];
        $resolved = $abnormalitySummary['resolved'];
        $totalAbnormalities = $open + $inProgress + $resolved;
        $resolutionRate = $totalAbnormalities > 0 ? round(($resolved / $totalAbnormalities) * 100, 1) : 0;

        if ($resolutionRate >= 90) {
            $resolutionGrade = 'A';
        } elseif ($resolutionRate >= 75) {
            $resolutionGrade = 'B';
        } elseif ($resolutionRate >= 50) {
            $resolutionGrade = 'C';
        } else {
            $resolutionGrade = 'D';
        }

        Log::info('VisualBoard: Mengambil data kiosk', [
            'month' => $targetDate->format('Y-m'),
        ]);

        $picData = $this->resolvePenanggungJawab();
        $kaizenImplementedCount = GeneralDocument::where('category', 'kaizen_report')
            ->where('is_active', true)
            ->where('implementation_year', $targetDate->year)
            ->count();

        $serializedAbnormalities = $latestUnresolved->map(static fn (Abnormality $abnormality): array => [
            'id' => (string) $abnormality->id,
            'zone_name' => $abnormality->zone !== null ? $abnormality->zone->name : 'Unknown Zone',
            'finder_name' => $abnormality->finder_name,
            'group_name' => $abnormality->group_name,
            'description' => $abnormality->problem_description ?? '',
            'countermeasure_plan' => $abnormality->countermeasure_plan,
            'countermeasure_actual' => $abnormality->countermeasure_actual,
            'date_found' => $abnormality->date_found->format('Y-m-d'),
            'planned_date' => $abnormality->planned_date?->format('Y-m-d'),
            'actual_date' => $abnormality->actual_date?->format('Y-m-d'),
            'status' => $abnormality->status,
            'progress_percentage' => $abnormality->progress_percentage,
            'pic_name' => $abnormality->pic !== null ? $abnormality->pic->name : null,
            'is_kaizen' => (bool) $abnormality->is_kaizen,
            'signed_by_staff' => $abnormality->signed_by_staff,
            'signed_by_ms' => $abnormality->signed_by_ms,
            'evidence_photos' => $abnormality->serializePhotosForCollection('evidence_photos'),
            'resolution_photos' => $abnormality->serializePhotosForCollection('resolution_photos'),
            'created_at' => $abnormality->created_at !== null ? $abnormality->created_at->toISOString() : now()->toISOString(),
            'resolved_at' => $abnormality->status === 'resolved' && $abnormality->updated_at !== null ? $abnormality->updated_at->toISOString() : null,
        ])->values()->all();

        $serializedZones = $zones->map(static fn (Zone $zone): array => [
            'id' => $zone->id,
            'name' => $zone->name,
            'area' => $zone->area,
            'standard_image_url' => $zone->getFirstMediaUrl('standard_images') ?: null,
            'pic_utama' => $zone->picUtama !== null ? ($zone->picUtama->name ?? $zone->picUtama->namecode ?? ($zone->picUtama->user !== null ? $zone->picUtama->user->name : null)) : null,
            'pic_pengganti' => $zone->picPengganti !== null ? ($zone->picPengganti->name ?? $zone->picPengganti->namecode ?? ($zone->picPengganti->user !== null ? $zone->picPengganti->user->name : null)) : null,
        ])->values()->all();

        $serializeDocument = static fn (GeneralDocument $doc): array => [
            'id' => $doc->id,
            'title' => $doc->title,
            'description' => $doc->description,
            'category' => $doc->category,
            'document_url' => $doc->getFirstMediaUrl('document'),
            'mime_type' => $doc->getFirstMedia('document')?->mime_type,
        ];

        $serializedEvaluations = FiveREvaluation::where('year', $targetDate->year)
            ->orderBy('month')
            ->get()
            ->map(static fn (FiveREvaluation $eval): array => [
                'id' => $eval->id,
                'month' => (int) $eval->month,
                'year' => (int) $eval->year,
                'type' => $eval->type,
                'total_score' => (float) $eval->total_score,
            ])
            ->values()
            ->all();

        return [
            'pic' => $picData,
            'open_abnormality_count' => $open + $inProgress,
            'abnormality_resolved_today' => $resolvedToday,
            'abnormality_in_progress' => $inProgress,
            'compliance_percentage' => $compliancePercentage,
            'compliance_mom_trend' => 'up',
            'resolution_rate' => $resolutionRate,
            'resolution_grade' => $resolutionGrade,
            'audit_pass_percentage' => $resolutionRate,
            'audit_pass_grade' => $resolutionGrade,
            'safety_streak_days' => $this->telemetryService->getSafetyStreakDays(),
            'safety_safe_shifts' => $this->telemetryService->getSafetySafeShifts(),
            'resolution_speed_avg_mins' => $this->telemetryService->getResolutionSpeedAvgMins(),
            'oee_percentage' => $this->telemetryService->getOeePercentage(),
            'oee_target' => $this->telemetryService->getOeeTarget(),
            'kaizen_implemented_count' => $kaizenImplementedCount,
            'kaizen_cost_saving' => $kaizenImplementedCount * 1000000,
            'abnormalities' => $serializedAbnormalities,
            'kaizen_champions' => $champions,
            'schedule_matrix' => $scheduleMatrix,
            'weekly_trend' => $weeklyTrend,
            'zones' => $serializedZones,
            'trend_matrix' => $trendMatrix,
            'reference_docs' => $referenceDocs->map($serializeDocument)->values()->all(),
            'assessment_docs' => $assessmentDocs->map($serializeDocument)->values()->all(),
            'five_r_evaluations' => $serializedEvaluations,
        ];
    }

    /**
     * Resolve the active Person-in-Charge (Penanggung Jawab) for the TV Kiosk header.
     *
     * Selects the highest-ranking active structural leader under the 7-level PT INALUM hierarchy
     * (Levels 1..5: Direksi -> Kepala Divisi -> Kepala Departemen -> Kepala Seksi),
     * falling back gracefully to the highest-ranking active employee if no structural leader exists yet.
     *
     * @return array{name: string, position_title: string|null, hierarchy_level: int|null, avatar_url: string|null}|null
     */
    private function resolvePenanggungJawab(): ?array
    {
        $pic = Employee::with(['media', 'position'])
            ->where('is_active', true)
            ->where('hierarchy_level', '<=', Position::LEVEL_LEADERSHIP_MAX)
            ->orderBy('hierarchy_level', 'asc')
            ->orderBy('namecode', 'asc')
            ->first()
            ?? Employee::with(['media', 'position'])
                ->where('is_active', true)
                ->orderBy('hierarchy_level', 'asc')
                ->orderBy('namecode', 'asc')
                ->first();

        if ($pic === null) {
            return null;
        }

        $position = $pic->position;

        return [
            'name' => $pic->name ?? $pic->namecode ?? 'Admin',
            'position_title' => $position !== null ? $position->name : $pic->position_title,
            'hierarchy_level' => $position !== null ? $position->hierarchy_level : $pic->hierarchy_level,
            'avatar_url' => $pic->getFirstMediaUrl('avatar') ?: null,
        ];
    }

    /**
     * Get Check Sheet (Schedule Records) for a specific Zone for today.
     * Digunakan oleh endpoint Barcode Scanner.
     *
     * @return array<string, mixed>
     */
    public function getZoneTodayCheckSheet(string $zonaId): array
    {
        $zone = $this->zoneRepository->findById($zonaId);

        if (! $zone) {
            throw new DomainException('Zona tidak ditemukan.');
        }

        $now = Carbon::now();
        $startOfMonth = $now->copy()->startOfMonth()->format('Y-m-d');

        $schedule = $this->scheduleRepository->findByZoneAndPeriod($zonaId, $startOfMonth);

        if (! $schedule) {
            throw new DomainException("Jadwal 5R untuk Zona {$zone->name} pada bulan ini belum dibuat.");
        }

        $scheduleWithRecords = $this->scheduleRepository->getScheduleWithRecords($schedule->id);

        return [
            'zone' => $zone,
            'today' => $now->format('Y-m-d'),
            'day_of_month' => $now->day,
            'schedule' => $scheduleWithRecords,
        ];
    }
}
