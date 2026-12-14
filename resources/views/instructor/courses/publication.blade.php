@php
    $course = $publication['course'];
    $displayState = $publication['display_state'];
    $preflight = $publication['preflight'];
    $pendingSubmission = $publication['pending_submission'];
    $latestSubmission = $publication['latest_submission'];
    $submissions = $publication['submissions'];
    $publishedRevision = $publication['published_revision'];
    $canSubmit = $publication['can_submit'];
    $firstPreviewLessonId = $publication['first_preview_lesson_id'];

    $canEditDraft = auth('web')->user()?->can('updateAsInstructor', $course) ?? false;

    $activeStep = match ($displayState) {
        'published' => 4,
        'pending' => 2,
        'unpublished' => 4,
        default => 1,
    };

    $steps = [
        ['num' => '01', 'label' => 'Bản nháp', 'step' => 1],
        ['num' => '02', 'label' => 'Chờ duyệt', 'step' => 2],
        ['num' => '03', 'label' => 'Đã duyệt', 'step' => 3],
        ['num' => '04', 'label' => 'Đã xuất bản', 'step' => 4],
    ];
@endphp

@extends('layouts.instructor', [
    'title' => 'Kiểm tra & xuất bản',
    'heading' => 'Kiểm tra & xuất bản',
    'activeNav' => 'courses',
    'breadcrumbs' => [
        ['label' => 'Không gian giảng viên'],
        ['label' => 'Khóa học của tôi', 'href' => route('instructor.courses.index')],
        ['label' => 'Kiểm tra & xuất bản'],
    ],
])

@section('content')
    <div class="mb-6">
        <h1 class="font-heading text-heading-2 tracking-tight text-ink">
            Kiểm tra &amp; xuất bản
        </h1>
        <p class="mt-1 text-xs leading-5 text-muted">
            {{ $course->title }}
        </p>
    </div>

    {{-- Thanh 3 bước xây dựng khóa học --}}
    <x-course.editor-tabs :course="$course" active="publication" />

    {{-- Flash status / Validation errors --}}
    @if (session('status'))
        <div role="status" class="mb-6 rounded-[10px] border border-success/25 bg-success-bg px-4 py-3.5 text-xs leading-5 font-medium text-success">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div role="alert" class="mb-6 rounded-[10px] border border-danger/25 bg-danger-bg px-4 py-3.5 text-xs leading-5 font-medium text-danger">
            {{ $errors->first() }}
        </div>
    @endif

    {{-- Banner trạng thái theo Figma instructor-09 / 10 / 12 / 13 --}}
    @if ($displayState === 'blocked')
        <div role="alert" class="mb-6 rounded-[10px] bg-danger-bg px-4 py-3.5 text-xs leading-5 font-medium text-danger">
            Khóa học hiện đang bị quản trị viên tạm khóa.
            @if (filled($course->block_reason))
                Lý do: {{ $course->block_reason }}
            @endif
        </div>
    @elseif ($displayState === 'pending')
        <div role="status" class="mb-6 rounded-[10px] bg-amber-50 px-4 py-3.5 text-xs leading-5 font-medium text-amber-900">
            Khóa học đang được quản trị viên xét duyệt (phiên bản v{{ $pendingSubmission?->revision?->version_no ?? '?' }}). Không thể rút hồ sơ hay gửi trùng bản duyệt trong khi chờ kết quả.
            @if ($publishedRevision !== null)
                Bản đã xuất bản trước đó (v{{ $publishedRevision->version_no }}) vẫn tiếp tục hiển thị bình thường cho học viên.
            @endif
        </div>
    @elseif ($displayState === 'rejected')
        <div role="alert" class="mb-6 rounded-[10px] bg-danger-bg px-4 py-3.5 text-xs leading-5 font-medium text-danger">
            <span class="font-semibold">Bản gửi gần nhất bị từ chối:</span>
            {{ $latestSubmission?->reason ?? 'Vui lòng rà soát lại nội dung khóa học trước khi gửi duyệt lại.' }}
        </div>
    @elseif ($displayState === 'published')
        <div role="status" class="mb-6 rounded-[10px] bg-success-bg px-4 py-3.5 text-xs leading-5 font-medium text-success">
            Khóa học đang hiển thị công khai trên hệ thống (phiên bản xuất bản v{{ $publishedRevision?->version_no ?? 1 }}). Việc gỡ xuất bản thuộc quyền kiểm soát quản trị có ghi nhận nhật ký hệ thống.
        </div>
    @elseif ($displayState === 'unpublished')
        <div role="status" class="mb-6 rounded-[10px] bg-canvas px-4 py-3.5 text-xs leading-5 font-medium text-muted">
            Khóa học hiện đã ngừng phát hành mới. Học viên đã đăng ký vẫn giữ toàn quyền tiếp tục học trên phiên bản đã xuất bản trước đó.
        </div>
    @elseif ($preflight['can_submit'])
        <div role="status" class="mb-6 rounded-[10px] bg-tint px-4 py-3.5 text-xs leading-5 font-medium text-brand">
            Nội dung đã sẵn sàng. Kiểm tra lần cuối trước khi gửi quản trị viên xét duyệt.
        </div>
    @else
        <div role="alert" class="mb-6 rounded-[10px] bg-amber-50 px-4 py-3.5 text-xs leading-5 font-medium text-amber-900">
            Khóa học vẫn còn hạng mục bắt buộc chưa hoàn thiện. Vui lòng hoàn tất các mục bên dưới trước khi gửi xét duyệt.
        </div>
    @endif

    {{-- Bố cục 2 cột bám sát Figma --}}
    <div class="grid gap-6 lg:grid-cols-12 lg:items-start">
        {{-- Cột trái: Checklist Preflight & Nút hành động --}}
        <section aria-label="Danh sách kiểm tra trước khi gửi duyệt" class="rounded-panel border border-line bg-surface p-6 lg:col-span-8">
            <h2 class="font-heading text-lg font-bold text-ink">
                Sẵn sàng chia sẻ kiến thức?
            </h2>

            <ul class="mt-5 flex flex-col gap-4">
                @foreach ($preflight['items'] as $item)
                    <li class="flex items-start gap-3">
                        @if ($item['passed'])
                            <span class="mt-0.5 inline-flex size-5 shrink-0 items-center justify-center text-success" aria-hidden="true">
                                <svg class="size-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M20 6 9 17l-5-5" />
                                </svg>
                            </span>
                        @elseif ($item['required'])
                            <span class="mt-0.5 inline-flex size-5 shrink-0 items-center justify-center text-danger" aria-hidden="true">
                                <svg class="size-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="10" />
                                    <line x1="15" x2="9" y1="9" y2="15" />
                                    <line x1="9" x2="15" y1="9" y2="15" />
                                </svg>
                            </span>
                        @else
                            <span class="mt-0.5 inline-flex size-5 shrink-0 items-center justify-center text-amber-600" aria-hidden="true">
                                <svg class="size-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="10" />
                                    <line x1="12" x2="12" y1="8" y2="12" />
                                    <line x1="12" x2="12.01" y1="16" y2="16" />
                                </svg>
                            </span>
                        @endif

                        <div class="min-w-0 flex-1">
                            <p class="text-sm leading-5 font-semibold text-ink">
                                {{ $item['label'] }}
                                @if (! $item['required'])
                                    <span class="ml-1.5 text-[11px] font-medium text-muted">(Khuyến nghị)</span>
                                @endif
                            </p>
                            <p class="mt-0.5 text-xs leading-5 {{ $item['passed'] ? 'text-muted' : ($item['required'] ? 'text-danger' : 'text-muted') }}">
                                {{ $item['detail'] }}
                            </p>
                        </div>
                    </li>
                @endforeach
            </ul>

            {{-- Hành động chính --}}
            <div class="mt-7 flex flex-wrap items-center gap-3">
                @if ($displayState === 'pending')
                    <a
                        href="{{ route('instructor.courses.index') }}"
                        class="btn btn-primary min-h-[46px] min-w-[160px] rounded-lg border-0 bg-brand px-6 text-[13px] font-semibold text-white shadow-none hover:bg-brand-hover"
                    >
                        Về danh sách
                    </a>
                @elseif ($displayState === 'published')
                    <a
                        href="{{ route('catalog.courses.show', $course) }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="btn btn-primary min-h-[46px] min-w-[160px] rounded-lg border-0 bg-brand px-6 text-[13px] font-semibold text-white shadow-none hover:bg-brand-hover"
                    >
                        Xem trang công khai
                    </a>
                    <a
                        href="{{ route('instructor.courses.index') }}"
                        class="btn min-h-[46px] rounded-lg border border-line bg-surface px-5 text-[13px] font-semibold text-ink shadow-none hover:bg-canvas"
                    >
                        Về danh sách
                    </a>
                @elseif ($displayState === 'blocked')
                    <a
                        href="{{ route('instructor.courses.index') }}"
                        class="btn min-h-[46px] rounded-lg border border-line bg-surface px-5 text-[13px] font-semibold text-ink shadow-none hover:bg-canvas"
                    >
                        Về danh sách
                    </a>
                @else
                    <form method="POST" action="{{ route('instructor.courses.submit', $course) }}">
                        @csrf
                        <input type="hidden" name="content_version" value="{{ $course->content_version }}">

                        <button
                            type="submit"
                            @disabled(! $canSubmit)
                            class="btn btn-primary min-h-[46px] min-w-[160px] rounded-lg border-0 bg-brand px-6 text-[13px] font-semibold text-white shadow-none hover:bg-brand-hover disabled:cursor-not-allowed disabled:bg-canvas disabled:text-muted"
                        >
                            {{ $displayState === 'rejected' ? 'Gửi duyệt lại' : 'Gửi duyệt' }}
                        </button>
                    </form>
                @endif

                {{-- Nút Xem trước --}}
                @if ($course->status === 'published' && $course->published_revision_id !== null && $displayState !== 'published')
                    <a
                        href="{{ route('catalog.courses.show', $course) }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="btn min-h-[46px] rounded-lg border border-line bg-surface px-5 text-[13px] font-semibold text-ink shadow-none hover:bg-canvas"
                    >
                        Xem trang công khai
                    </a>
                @elseif ($canEditDraft && $firstPreviewLessonId !== null)
                    <a
                        href="{{ route('instructor.courses.lessons.preview', [$course, $firstPreviewLessonId]) }}"
                        class="btn min-h-[46px] rounded-lg border border-line bg-surface px-5 text-[13px] font-semibold text-ink shadow-none hover:bg-canvas"
                    >
                        Xem trước bài học
                    </a>
                @elseif ($canEditDraft)
                    <a
                        href="{{ route('instructor.courses.curriculum', $course) }}"
                        class="btn min-h-[46px] rounded-lg border border-line bg-surface px-5 text-[13px] font-semibold text-ink shadow-none hover:bg-canvas"
                    >
                        Về nội dung &amp; bài học
                    </a>
                @endif
            </div>
        </section>

        {{-- Cột phải: Trạng thái hiện tại & 4 bước vòng đời --}}
        <aside aria-label="Trạng thái hiện tại" class="rounded-panel border border-line bg-surface p-6 lg:col-span-4">
            <h2 class="font-heading text-base font-bold text-ink">
                Trạng thái hiện tại
            </h2>

            <div class="mt-3">
                <x-course.status-badge :course="$course" />
            </div>

            <ol class="mt-5 flex flex-col gap-2.5 text-sm">
                @foreach ($steps as $item)
                    @php
                        $isReached = $item['step'] <= $activeStep;
                        $isCurrent = $item['step'] === $activeStep;
                    @endphp
                    <li class="flex items-center gap-2.5 {{ $isCurrent ? 'font-bold text-brand' : ($isReached ? 'font-semibold text-ink' : 'text-muted') }}">
                        <span class="tabular-nums">{{ $item['num'] }}</span>
                        <span>{{ $item['label'] }}</span>
                    </li>
                @endforeach
            </ol>

            <p class="mt-5 border-t border-line pt-4 text-xs leading-5 text-muted">
                Chỉ khóa học đã được quản trị viên phê duyệt mới được xuất bản công khai. Nếu bị từ chối, xem lý do phản hồi ở phía trên trước khi gửi duyệt lại.
            </p>
        </aside>
    </div>

    {{-- Lịch sử các lần gửi xét duyệt --}}
    @if ($submissions->isNotEmpty())
        <section aria-label="Lịch sử gửi xét duyệt" class="mt-6 overflow-hidden rounded-panel border border-line bg-surface">
            <div class="border-b border-line px-6 py-4">
                <h2 class="font-heading text-base font-bold text-ink">Lịch sử gửi xét duyệt</h2>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] border-collapse text-left text-xs">
                    <thead class="border-b border-line bg-canvas font-semibold text-muted uppercase">
                        <tr>
                            <th scope="col" class="px-6 py-3">Phiên bản</th>
                            <th scope="col" class="px-4 py-3">Thời gian gửi</th>
                            <th scope="col" class="px-4 py-3">Trạng thái</th>
                            <th scope="col" class="px-4 py-3">Kết quả / Phản hồi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($submissions as $submission)
                            @php
                                $badgeClass = match ($submission->status) {
                                    'approved' => 'bg-success-bg text-success',
                                    'rejected' => 'bg-danger-bg text-danger',
                                    default => 'bg-amber-50 text-amber-800',
                                };
                                $badgeLabel = match ($submission->status) {
                                    'approved' => 'Đã duyệt',
                                    'rejected' => 'Bị từ chối',
                                    default => 'Chờ duyệt',
                                };
                            @endphp
                            <tr>
                                <td class="px-6 py-3.5 font-semibold text-ink tabular-nums">
                                    v{{ $submission->revision?->version_no ?? '?' }}
                                </td>
                                <td class="px-4 py-3.5 text-muted tabular-nums">
                                    {{ $submission->submitted_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}
                                </td>
                                <td class="px-4 py-3.5">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $badgeClass }}">
                                        {{ $badgeLabel }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 text-ink">
                                    @if ($submission->status === 'rejected')
                                        <span class="text-danger">{{ $submission->reason }}</span>
                                    @elseif ($submission->status === 'approved')
                                        <span class="text-muted">
                                            Đã duyệt lúc {{ $submission->reviewed_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}
                                        </span>
                                    @else
                                        <span class="text-muted">Đang chờ quản trị viên kiểm duyệt</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
@endsection
