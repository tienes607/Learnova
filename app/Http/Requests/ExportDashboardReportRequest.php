<?php

namespace App\Http\Requests;

use App\Filament\Pages\AdminDashboard;
use App\Services\AdminDashboardMetrics;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExportDashboardReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return AdminDashboard::canAccess();
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'startDate' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'endDate' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', Rule::when($this->filled('startDate'), 'after_or_equal:startDate')],
            'orderStatus' => ['nullable', 'string', Rule::in(array_keys(AdminDashboardMetrics::ORDER_STATUSES))],
            'categoryId' => ['bail', 'nullable', 'integer', 'exists:categories,id'],
        ];
    }
}
