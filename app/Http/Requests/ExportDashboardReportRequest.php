<?php

namespace App\Http\Requests;

use App\Services\AdminDashboardMetrics;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExportDashboardReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('export-dashboard-report') ?? false;
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'period' => ['nullable', Rule::in(['all_time'])],
            'startDate' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'endDate' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', Rule::when($this->filled('startDate'), 'after_or_equal:startDate')],
            'orderStatus' => ['nullable', 'string', Rule::in(array_keys(AdminDashboardMetrics::ORDER_STATUSES))],
            'categoryId' => ['bail', 'nullable', 'integer', 'exists:categories,id'],
        ];
    }
}
