<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Support\AccessActions;
use App\Filament\Support\CourseCurriculumPreview;
use App\Filament\Support\CourseManagementActions;
use App\Filament\Support\CourseRevisionComparison;
use App\Models\Course;
use App\Models\CourseSubmission;
use App\Services\CourseGovernance;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Livewire\Attributes\Locked;

class ViewCourse extends ViewRecord
{
    protected static string $resource = CourseResource::class;

    #[Locked]
    public ?CourseSubmission $previewSubmission = null;

    public function mount(int|string $record): void
    {
        try {
            parent::mount($record);
            $this->selectPreview($this->getRecord());
        } catch (ModelNotFoundException) {
            Notification::make()
                ->title('Không tìm thấy thông tin khóa học.')
                ->danger()
                ->send();

            throw new HttpResponseException(redirect(static::getResource()::getUrl('index')));
        }
    }

    private function selectPreview(Course $course): void
    {
        $this->previewSections = null;
        $published = $course->publishedRevision?->submission;
        $this->previewSubmission = $course->pendingSubmission ?? ($published?->status === 'approved' ? $published : null);
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Group::make([
                Section::make(fn (): string => match ($this->previewSubmission?->status) {
                    'pending' => 'Thông tin phiên bản gửi duyệt',
                    'approved' => 'Thông tin phiên bản đã duyệt',
                    default => 'Thông tin khóa học',
                })
                    ->columns(2)
                    ->schema([
                        ImageEntry::make('thumbnail')
                            ->state(fn (Course $record): ?string => $this->previewSubmission ? $this->previewSubmission->revision->thumbnail : $record->thumbnail)
                            ->disk(config('course-basic.thumbnail_disk'))
                            ->visibility('private')
                            ->label('Ảnh bìa')
                            ->columnSpanFull()
                            ->placeholder('Chưa có ảnh bìa'),

                        TextEntry::make('title')
                            ->state(fn (Course $record): ?string => $this->previewSubmission ? $this->previewSubmission->revision->title : $record->title)
                            ->label('Tên khóa học')
                            ->columnSpanFull(),

                        TextEntry::make('slug')
                            ->label('Slug')
                            ->copyable(),

                        TextEntry::make('category.name')
                            ->state(fn (Course $record): ?string => $this->previewSubmission ? $this->previewSubmission->revision->category?->name : $record->category?->name)
                            ->label('Danh mục')
                            ->placeholder('Chưa phân loại'),

                        TextEntry::make('instructor.name')
                            ->label('Giảng viên'),

                        TextEntry::make('level')
                            ->state(fn (Course $record): ?string => $this->previewSubmission ? $this->previewSubmission->revision->level : $record->level)
                            ->label('Cấp độ')
                            ->badge()
                            ->color('gray')
                            ->formatStateUsing(fn (?string $state): string => match ($state) {
                                'beginner' => 'Cơ bản',
                                'intermediate' => 'Trung cấp',
                                'advanced' => 'Nâng cao',
                                default => $state ?? 'Chưa rõ',
                            }),

                        TextEntry::make('price')
                            ->label('Giá niêm yết')
                            ->money('VND'),

                        TextEntry::make('sale_price')
                            ->label('Giá khuyến mãi')
                            ->money('VND')
                            ->placeholder('Không có'),
                    ]),

                Section::make('Mô tả & Yêu cầu')
                    ->columns(1)
                    ->schema([
                        TextEntry::make('short_description')
                            ->state(fn (Course $record): ?string => $this->previewSubmission ? ($this->previewSubmission->revision->content_snapshot['short_description'] ?? null) : $record->short_description)
                            ->label('Mô tả ngắn')
                            ->placeholder('Chưa cập nhật'),

                        TextEntry::make('description')
                            ->state(fn (Course $record): ?string => $this->previewSubmission ? ($this->previewSubmission->revision->content_snapshot['description'] ?? null) : $record->description)
                            ->label('Mô tả chi tiết')
                            ->placeholder('Chưa cập nhật'),

                        TextEntry::make('objectives')
                            ->state(fn (Course $record): ?string => $this->previewSubmission ? ($this->previewSubmission->revision->content_snapshot['objectives'] ?? null) : $record->objectives)
                            ->label('Mục tiêu học tập')
                            ->placeholder('Chưa cập nhật'),

                        TextEntry::make('prerequisites')
                            ->state(fn (Course $record): ?string => $this->previewSubmission ? ($this->previewSubmission->revision->content_snapshot['prerequisites'] ?? null) : $record->prerequisites)
                            ->label('Yêu cầu đầu vào')
                            ->placeholder('Chưa cập nhật'),
                    ]),
            ])->columnSpan(1),

            Group::make([
                Section::make('Trạng thái & Kiểm duyệt')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('status')
                            ->label('Trạng thái khóa học')
                            ->badge()
                            ->color(fn (string $state): string => match ($state) {
                                'draft' => 'gray',
                                'published' => 'success',
                                'unpublished' => 'danger',
                                default => 'gray',
                            })
                            ->formatStateUsing(fn (string $state): string => match ($state) {
                                'draft' => 'Nháp',
                                'published' => 'Đã xuất bản',
                                'unpublished' => 'Đã gỡ',
                                default => $state,
                            }),

                        TextEntry::make('latestSubmission.status')
                            ->label('Trạng thái kiểm duyệt gần nhất')
                            ->badge()
                            ->placeholder('Chưa gửi duyệt')
                            ->color(fn (?string $state): string => match ($state) {
                                'pending' => 'warning',
                                'approved' => 'success',
                                'rejected' => 'danger',
                                default => 'gray',
                            })
                            ->formatStateUsing(fn (?string $state): string => match ($state) {
                                'pending' => 'Chờ duyệt',
                                'approved' => 'Đã duyệt',
                                'rejected' => 'Từ chối',
                                default => 'Chưa gửi duyệt',
                            }),

                        TextEntry::make('block_reason')->label('Đã chặn truy cập · Lý do')->color('danger')->visible(fn (Course $record): bool => $record->blocked_at !== null),
                        TextEntry::make('publishedRevision.version_no')
                            ->label('Phiên bản đang xuất bản')
                            ->placeholder('Chưa xuất bản')
                            ->formatStateUsing(fn (int $state): string => 'v'.$state),

                        TextEntry::make('content_version')
                            ->label('Phiên bản nội dung hiện tại')
                            ->formatStateUsing(fn (int $state): string => 'v'.$state),

                        TextEntry::make('published_at')
                            ->label('Xuất bản lần đầu')
                            ->dateTime('d/m/Y H:i')
                            ->placeholder('Chưa xuất bản'),

                        TextEntry::make('created_at')
                            ->label('Ngày tạo')
                            ->dateTime('d/m/Y H:i'),
                    ]),

                Section::make('Thống kê khóa học')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('sections_count')
                            ->label('Số chương')
                            ->state(fn (Course $record): int => count($this->previewSections($record))),

                        TextEntry::make('lessons_count')
                            ->label('Số bài học')
                            ->state(fn (Course $record): int => collect($this->previewSections($record))->sum(fn (array $section): int => count($section['lessons']))),

                        TextEntry::make('enrollments_count')
                            ->label('Học viên đã ghi danh')
                            ->state(fn (Course $record): int => $record->enrollments()->count()),

                        TextEntry::make('orders_count')
                            ->label('Tổng đơn hàng')
                            ->state(fn (Course $record): int => $record->orders()->count()),
                    ]),
            ])->columnSpan(1),

            Section::make('Yêu cầu kiểm duyệt đang chờ')
                ->columnSpanFull()
                ->columns(3)
                ->visible(fn (): bool => $this->previewSubmission?->status === 'pending')
                ->schema([
                    TextEntry::make('pendingSubmission.revision.version_no')
                        ->state(fn () => $this->previewSubmission?->revision?->version_no)
                        ->label('Phiên bản gửi duyệt')
                        ->badge()
                        ->color('warning')
                        ->formatStateUsing(fn (?int $state): string => $state !== null ? 'v'.$state : '—'),

                    TextEntry::make('pendingSubmission.submitter.name')
                        ->state(fn () => $this->previewSubmission?->submitter?->name)
                        ->label('Người gửi duyệt')
                        ->placeholder('—'),

                    TextEntry::make('pendingSubmission.submitted_at')
                        ->state(fn () => $this->previewSubmission?->submitted_at)
                        ->label('Thời gian gửi')
                        ->dateTime('d/m/Y H:i')
                        ->placeholder('—'),
                    View::make('filament.components.course-revision-comparison')
                        ->columnSpanFull()
                        ->viewData(fn (): array => ['comparison' => CourseRevisionComparison::forSubmission($this->previewSubmission)]),
                ]),

            Section::make('Xem trước nội dung chương trình học')
                ->columnSpanFull()
                ->schema([
                    RepeatableEntry::make('sections')
                        ->hiddenLabel()
                        ->state(fn (Course $record): array => $this->previewSections($record))
                        ->schema([
                            TextEntry::make('title')
                                ->label('Chương'),

                            TextEntry::make('description')
                                ->label('Mô tả chương')
                                ->placeholder('Không có mô tả'),

                            RepeatableEntry::make('lessons')
                                ->label('Danh sách bài học')
                                ->table([
                                    TableColumn::make('STT'),
                                    TableColumn::make('Tên bài học'),
                                    TableColumn::make('Loại'),
                                    TableColumn::make('Thời lượng'),
                                    TableColumn::make('Tài nguyên / Nội dung'),
                                ])
                                ->schema([
                                    TextEntry::make('order_index'),

                                    TextEntry::make('title'),

                                    TextEntry::make('media_type')
                                        ->badge()
                                        ->color(fn (string $state): string => $state === 'video' ? 'info' : 'gray')
                                        ->formatStateUsing(fn (string $state): string => $state === 'video' ? 'Video' : 'Văn bản'),

                                    TextEntry::make('duration')
                                        ->formatStateUsing(fn (int $state): string => $state > 0 ? gmdate('i:s', $state) : '—'),

                                    TextEntry::make('content_summary'),
                                ])
                                ->placeholder('Chương này chưa có bài học nào.'),
                        ])
                        ->placeholder('Khóa học chưa có chương hoặc bài học nào.'),
                ]),

            Section::make('Lịch sử kiểm duyệt (Submissions)')
                ->columnSpanFull()
                ->schema([
                    RepeatableEntry::make('submissions')
                        ->hiddenLabel()
                        ->state(fn (Course $record): Collection => $record->submissions()
                            ->with(['revision', 'submitter', 'reviewer'])
                            ->orderByDesc('id')
                            ->get())
                        ->table([
                            TableColumn::make('Phiên bản'),
                            TableColumn::make('Người gửi'),
                            TableColumn::make('Thời gian gửi'),
                            TableColumn::make('Trạng thái'),
                            TableColumn::make('Người duyệt'),
                            TableColumn::make('Thời gian duyệt'),
                            TableColumn::make('Lý do / Ghi chú'),
                        ])
                        ->schema([
                            TextEntry::make('revision.version_no')
                                ->formatStateUsing(fn (?int $state): string => $state !== null ? 'v'.$state : '—'),

                            TextEntry::make('submitter.name')
                                ->placeholder('—'),

                            TextEntry::make('submitted_at')
                                ->dateTime('d/m/Y H:i'),

                            TextEntry::make('status')
                                ->badge()
                                ->color(fn (string $state): string => match ($state) {
                                    'pending' => 'warning',
                                    'approved' => 'success',
                                    'rejected' => 'danger',
                                    default => 'gray',
                                })
                                ->formatStateUsing(fn (string $state): string => match ($state) {
                                    'pending' => 'Chờ duyệt',
                                    'approved' => 'Đã duyệt',
                                    'rejected' => 'Từ chối',
                                    default => $state,
                                }),

                            TextEntry::make('reviewer.name')
                                ->placeholder('—'),

                            TextEntry::make('reviewed_at')
                                ->dateTime('d/m/Y H:i')
                                ->placeholder('—'),

                            TextEntry::make('reason')
                                ->state(fn (CourseSubmission $record): string => filled($record->reason) ? $record->reason : '—'),
                        ])
                        ->placeholder('Khóa học chưa có yêu cầu kiểm duyệt nào.'),
                ]),
        ]);
    }

    /** @var list<array<string, mixed>>|null */
    private ?array $previewSections = null;

    /** @return list<array<string, mixed>> */
    private function previewSections(Course $course): array
    {
        if ($this->previewSections !== null) {
            return $this->previewSections;
        }

        $snapshot = $this->previewSubmission
            ? $this->previewSubmission->revision->content_snapshot
            : app(CourseGovernance::class)->buildContentSnapshot($course);

        return $this->previewSections = CourseCurriculumPreview::sections($snapshot);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('previewLessons')
                ->label('Xem bài học và tài liệu')
                ->visible(fn (): bool => $this->previewSubmission !== null)
                ->url(fn (): ?string => $this->previewSubmission ? route('revisions.preview', $this->previewSubmission->revision_id) : null)
                ->openUrlInNewTab(),
            EditAction::make()->label('Chỉnh sửa'),
            CourseManagementActions::approveAction(
                name: 'approveCourse',
                afterAction: fn () => $this->selectPreview($this->record->refresh()),
            ),
            CourseManagementActions::rejectAction(
                name: 'rejectCourse',
                afterAction: fn () => $this->selectPreview($this->record->refresh()),
            ),
            CourseManagementActions::publishAction(
                name: 'publishCourse',
                afterAction: fn () => $this->record->refresh(),
            ),
            CourseManagementActions::unpublishAction(
                name: 'unpublishCourse',
                afterAction: fn () => $this->record->refresh(),
            ),
            AccessActions::course(true),
            AccessActions::course(false),
            CourseManagementActions::deleteAction(label: 'Xóa khóa học'),
        ];
    }
}
