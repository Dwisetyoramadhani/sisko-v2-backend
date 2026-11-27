<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Schedule;
use Illuminate\Foundation\Http\FormRequest;

class CreateScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Schedule::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'class_id' => ['required', 'uuid', 'exists:classes,id'],
            'teacher_id' => ['required', 'uuid', 'exists:teachers,id'],
            'subject_id' => ['required', 'uuid', 'exists:subjects,id'],
            'academic_year_id' => ['required', 'uuid', 'exists:academic_years,id'],
            'weekday' => ['required', 'integer', 'between:1,7'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'room' => ['nullable', 'string', 'max:100'],
        ];
    }
}
