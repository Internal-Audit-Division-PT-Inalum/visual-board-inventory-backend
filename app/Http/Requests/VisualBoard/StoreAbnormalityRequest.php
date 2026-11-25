<?php

namespace App\Http\Requests\VisualBoard;

use Illuminate\Foundation\Http\FormRequest;

class StoreAbnormalityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'zone_id' => ['required', 'exists:zones,id'],
            'monthly_schedule_id' => ['nullable', 'exists:monthly_schedules,id'],
            'inspection_criteria_id' => ['nullable', 'exists:inspection_criterias,id'],
            'date_found' => ['required', 'date'],
            'problem_description' => ['required', 'string', 'max:1000'],
            'countermeasure_plan' => ['nullable', 'string', 'max:1000'],
            'is_kaizen' => ['nullable', 'boolean'],
        ];
    }
}
