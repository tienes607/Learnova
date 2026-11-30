<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Widgets\CourseManagementOverview;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListCourses extends ListRecords
{
    protected static string $resource = CourseResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            CourseManagementOverview::class,
        ];
    }

    public function getTabs(): array
    {
        $pendingCount = CourseResource::getPendingSubmissionCount();

        return [
            'all' => Tab::make('Tất cả'),
            'pending' => Tab::make('Chờ duyệt')
                ->badge($pendingCount > 0 ? $pendingCount : null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereHas(
                    'submissions',
                    fn (Builder $submissionQuery): Builder => $submissionQuery->where('status', 'pending'),
                )),
            'published' => Tab::make('Đã xuất bản')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'published')),
            'draft' => Tab::make('Nháp')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'draft')),
            'unpublished' => Tab::make('Đã gỡ')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'unpublished')),
            'rejected' => Tab::make('Từ chối')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereHas(
                    'latestSubmission',
                    fn (Builder $submissionQuery): Builder => $submissionQuery->where('status', 'rejected'),
                )),
        ];
    }
}
