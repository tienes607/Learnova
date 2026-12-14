<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Support\HandlesMissingTableRecords;
use App\Filament\Support\HandlesTableLoadFailures;
use App\Filament\Support\HasTableWidthToggle;
use App\Filament\Widgets\CourseManagementOverview;
use App\Models\CourseSubmission;
use App\Services\AdminDashboardNavigationMetrics;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

#[On('refresh-sidebar')]
class ListCourses extends ListRecords
{
    use HandlesMissingTableRecords;
    use HandlesTableLoadFailures;
    use HasTableWidthToggle;

    protected const MISSING_RECORD_MESSAGE = 'Khóa học không còn tồn tại hoặc đã thay đổi.';

    protected static string $resource = CourseResource::class;

    #[Locked]
    public ?CourseSubmission $previewSubmission = null;

    protected Width|string|null $maxContentWidth = Width::Full;

    protected function getHeaderWidgets(): array
    {
        return [
            CourseManagementOverview::class,
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Tất cả'),
            'pending' => Tab::make('Chờ duyệt')
                ->badge(fn (): ?string => app(AdminDashboardNavigationMetrics::class)->navigationBadge(auth()->id(), 'course'))
                ->badgeColor('notification')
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
