<?php

namespace App\Http\Resources\Api\VisualBoard;

use App\Domains\VisualBoard\Models\Abnormality;
use App\Domains\VisualBoard\Models\FiveREvaluation;
use App\Domains\VisualBoard\Models\GeneralDocument;
use App\Domains\VisualBoard\Models\Zone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VisualBoardResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $scheduleMatrix = collect(is_iterable($this->resource['schedule_matrix'] ?? null) ? $this->resource['schedule_matrix'] : [])
            ->map(static function (mixed $row): mixed {
                if (is_array($row) && array_key_exists('days', $row) && is_array($row['days'])) {
                    $row['days'] = (object) $row['days'];
                }

                return $row;
            })
            ->values()
            ->all();

        return [
            'pic' => $this->resource['pic'] ?? null,
            'open_abnormality_count' => $this->resource['open_abnormality_count'],
            'abnormality_resolved_today' => $this->resource['abnormality_resolved_today'] ?? 0,
            'abnormality_in_progress' => $this->resource['abnormality_in_progress'] ?? 0,
            'compliance_percentage' => $this->resource['compliance_percentage'],
            'compliance_mom_trend' => $this->resource['compliance_mom_trend'] ?? 'steady',
            'resolution_rate' => $this->resource['resolution_rate'] ?? 0,
            'resolution_grade' => $this->resource['resolution_grade'] ?? '',
            'audit_pass_percentage' => $this->resource['audit_pass_percentage'] ?? 0,
            'audit_pass_grade' => $this->resource['audit_pass_grade'] ?? '',
            'safety_streak_days' => $this->resource['safety_streak_days'],
            'safety_safe_shifts' => $this->resource['safety_safe_shifts'] ?? 0,
            'kaizen_implemented_count' => $this->resource['kaizen_implemented_count'],
            'kaizen_cost_saving' => $this->resource['kaizen_cost_saving'] ?? 0,
            'resolution_speed_avg_mins' => $this->resource['resolution_speed_avg_mins'] ?? 0,
            'oee_percentage' => $this->resource['oee_percentage'] ?? 0,
            'oee_target' => $this->resource['oee_target'] ?? 0,
            'abnormalities' => collect(is_iterable($this->resource['abnormalities'] ?? null) ? $this->resource['abnormalities'] : [])
                ->map(static function (mixed $abnormality): ?array {
                    if (is_array($abnormality)) {
                        return $abnormality;
                    }

                    if (! $abnormality instanceof Abnormality) {
                        return null;
                    }

                    return [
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
                    ];
                })
                ->filter()
                ->values()
                ->all(),
            'kaizen_champions' => $this->resource['kaizen_champions'],
            'schedule_matrix' => $scheduleMatrix,
            'weekly_trend' => $this->resource['weekly_trend'],
            'zones' => collect(is_iterable($this->resource['zones'] ?? null) ? $this->resource['zones'] : [])
                ->map(static function (mixed $zone): ?array {
                    if (is_array($zone)) {
                        return $zone;
                    }

                    if (! $zone instanceof Zone) {
                        return null;
                    }

                    return [
                        'id' => $zone->id,
                        'name' => $zone->name,
                        'area' => $zone->area,
                        'standard_image_url' => $zone->getFirstMediaUrl('standard_images') ?: null,
                        'pic_utama' => $zone->picUtama !== null ? ($zone->picUtama->name ?? $zone->picUtama->namecode ?? ($zone->picUtama->user !== null ? $zone->picUtama->user->name : null)) : null,
                        'pic_pengganti' => $zone->picPengganti !== null ? ($zone->picPengganti->name ?? $zone->picPengganti->namecode ?? ($zone->picPengganti->user !== null ? $zone->picPengganti->user->name : null)) : null,
                    ];
                })
                ->filter()
                ->values()
                ->all(),
            'trend_matrix' => collect(is_iterable($this->resource['trend_matrix'] ?? null) ? $this->resource['trend_matrix'] : [])
                ->map(static function (mixed $row): mixed {
                    if (is_array($row) && array_key_exists('months', $row) && is_array($row['months'])) {
                        // Cast 1..12 month map to stdClass so Laravel JsonResource::filter()
                        // never calls array_values() and shifts month keys to 0..11!
                        $row['months'] = (object) $row['months'];
                    }

                    return $row;
                })
                ->values()
                ->all(),
            'reference_docs' => collect(is_iterable($this->resource['reference_docs'] ?? null) ? $this->resource['reference_docs'] : [])
                ->map(static function (mixed $doc): ?array {
                    if (is_array($doc)) {
                        return $doc;
                    }

                    if (! $doc instanceof GeneralDocument) {
                        return null;
                    }

                    return [
                        'id' => $doc->id,
                        'title' => $doc->title,
                        'description' => $doc->description,
                        'category' => $doc->category,
                        'document_url' => $doc->getFirstMediaUrl('document'),
                        'mime_type' => $doc->getFirstMedia('document')?->mime_type,
                    ];
                })
                ->filter()
                ->values()
                ->all(),
            'assessment_docs' => collect(is_iterable($this->resource['assessment_docs'] ?? null) ? $this->resource['assessment_docs'] : [])
                ->map(static function (mixed $doc): ?array {
                    if (is_array($doc)) {
                        return $doc;
                    }

                    if (! $doc instanceof GeneralDocument) {
                        return null;
                    }

                    return [
                        'id' => $doc->id,
                        'title' => $doc->title,
                        'description' => $doc->description,
                        'category' => $doc->category,
                        'document_url' => $doc->getFirstMediaUrl('document'),
                        'mime_type' => $doc->getFirstMedia('document')?->mime_type,
                    ];
                })
                ->filter()
                ->values()
                ->all(),
            'five_r_evaluations' => collect(is_iterable($this->resource['five_r_evaluations'] ?? null) ? $this->resource['five_r_evaluations'] : [])
                ->map(static function (mixed $eval): ?array {
                    if (is_array($eval)) {
                        return [
                            'id' => $eval['id'] ?? null,
                            'month' => (int) ($eval['month'] ?? 0),
                            'year' => (int) ($eval['year'] ?? 0),
                            'type' => $eval['type'] ?? null,
                            'total_score' => (float) ($eval['total_score'] ?? 0),
                        ];
                    }

                    if (! $eval instanceof FiveREvaluation) {
                        return null;
                    }

                    return [
                        'id' => $eval->id,
                        'month' => (int) $eval->month,
                        'year' => (int) $eval->year,
                        'type' => $eval->type,
                        'total_score' => (float) $eval->total_score,
                    ];
                })
                ->filter()
                ->values()
                ->all(),
        ];
    }
}
