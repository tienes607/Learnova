<div
    x-data="{
        draggingId: null,
        handleDrop(targetId) {
            if (!this.draggingId || this.draggingId === targetId) {
                this.draggingId = null;
                return;
            }
            const items = Array.from(this.$refs.sectionList.querySelectorAll('[data-section-id]'))
                .map((el) => Number(el.dataset.sectionId));
            const fromIndex = items.indexOf(this.draggingId);
            const toIndex = items.indexOf(targetId);
            if (fromIndex === -1 || toIndex === -1) {
                this.draggingId = null;
                return;
            }
            items.splice(toIndex, 0, items.splice(fromIndex, 1)[0]);
            this.draggingId = null;
            this.$wire.applyDragOrder(items);
        }
    }"
>
    {{-- Tiêu đề trang & nút Lưu thứ tự --}}
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="font-heading text-heading-2 tracking-tight text-ink">
                Nội dung &amp; bài học
            </h1>
            <p class="mt-1 text-xs leading-5 text-muted">
                {{ $course->title }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <button
                type="button"
                wire:click="submitForReview"
                wire:confirm="Gửi phiên bản đã lưu để kiểm duyệt? Khóa học sẽ tự động xuất bản khi được duyệt."
                wire:loading.attr="disabled"
                wire:target="submitForReview"
                class="btn min-h-[46px] rounded-lg border border-brand bg-tint px-5 text-[13px] leading-[22px] font-semibold text-brand shadow-none transition-colors hover:bg-brand hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-wait"
            >
                <span wire:loading.remove wire:target="submitForReview">Gửi duyệt</span>
                <span wire:loading wire:target="submitForReview">Đang kiểm tra nội dung…</span>
            </button>

            <button
                type="button"
                wire:click="saveOrder"
                wire:loading.attr="disabled"
                wire:target="saveOrder"
                @disabled($sections->isEmpty())
                class="btn btn-primary min-h-[46px] rounded-lg border-0 bg-brand px-5 text-[13px] leading-[22px] font-semibold text-white shadow-none transition-colors hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-not-allowed disabled:bg-canvas disabled:text-muted"
            >
                <span wire:loading.remove wire:target="saveOrder">
                    {{ $orderDirty ? 'Lưu thứ tự *' : 'Lưu thứ tự' }}
                </span>
                <span wire:loading wire:target="saveOrder">Đang lưu…</span>
            </button>
        </div>
    </div>

    {{-- Thanh 3 bước xây dựng khóa học --}}
    <x-course.editor-tabs :course="$course" active="curriculum" />

    @error('submission')
        <div role="alert" class="alert mb-6 rounded-[10px] border-0 bg-danger-bg px-4 py-3.5 text-sm text-danger shadow-none">
            <span>{{ $message }}</span>
        </div>
    @enderror

    {{-- Cảnh báo xung đột phiên bản (409) --}}
    @if ($conflictMessage)
        <div role="alert" class="alert mb-6 flex flex-wrap items-center justify-between gap-3 rounded-[10px] border-0 bg-danger-bg px-4 py-3.5 text-xs leading-5 text-danger shadow-none">
            <span>{{ $conflictMessage }}</span>
            <a
                href="{{ route('instructor.courses.curriculum', $course) }}"
                class="btn btn-sm min-h-9 rounded-lg border border-danger/30 bg-surface px-3 text-xs font-semibold text-danger shadow-none hover:bg-danger-bg"
            >
                Tải lại trang
            </a>
        </div>
    @endif

    {{-- Lỗi validation thứ tự nếu có --}}
    @error('sectionOrder')
        <div role="alert" class="alert mb-6 rounded-[10px] border-0 bg-danger-bg px-4 py-3.5 text-xs leading-5 text-danger shadow-none">
            <span>{{ $message }}</span>
        </div>
    @enderror

    {{-- Banner trạng thái / hướng dẫn sắp xếp --}}
    @if ($statusMessage || session('status'))
        <div role="status" class="alert mb-6 rounded-[10px] border-0 bg-success-bg px-4 py-3.5 text-xs leading-5 font-medium text-success shadow-none">
            <span>{{ $statusMessage ?? session('status') }}</span>
        </div>
    @else
        <div class="mb-6 rounded-[10px] bg-tint px-4 py-3.5 text-xs leading-5 text-brand">
            Kéo thả chương hoặc dùng nút ↑ ↓ để sắp xếp chương và bài học trong cùng chương. Sau khi đổi vị trí, nhấn <strong>Lưu thứ tự</strong> để xác nhận.
        </div>
    @endif

    {{-- Danh sách chương hoặc trạng thái rỗng --}}
    @if ($sections->isEmpty())
        <section class="flex flex-col items-center justify-center rounded-panel border border-line bg-surface px-6 py-16 text-center">
            <svg
                class="size-12 text-brand"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.7"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="M4 6h16M4 12h16M4 18h10" />
            </svg>
            <h2 class="mt-5 font-heading text-[20px] leading-[30px] font-bold text-ink">
                Chưa có chương học nào
            </h2>
            <p class="mt-2 max-w-md text-sm leading-[22px] text-muted">
                Tạo chương đầu tiên để bắt đầu sắp xếp lộ trình bài học cho khóa học của bạn.
            </p>
            <button
                type="button"
                wire:click="openCreateSectionModal"
                class="btn btn-primary mt-6 min-h-[46px] rounded-lg border-0 bg-brand px-6 text-[13px] font-semibold text-white shadow-none hover:bg-brand-hover"
            >
                + Thêm chương đầu tiên
            </button>
        </section>
    @else
        <div x-ref="sectionList" class="flex flex-col gap-5">
            @foreach ($sections as $section)
                @php
                    $isFirst = $loop->first;
                    $isLast = $loop->last;
                    $sectionNumber = sprintf('%02d', $loop->iteration);
                @endphp
                <section
                    wire:key="section-{{ $section->id }}"
                    data-section-id="{{ $section->id }}"
                    draggable="true"
                    x-on:dragstart="draggingId = {{ $section->id }}"
                    x-on:dragover.prevent
                    x-on:drop.prevent="handleDrop({{ $section->id }})"
                    x-on:dragend="draggingId = null"
                    :class="draggingId === {{ $section->id }} ? 'opacity-60 ring-2 ring-brand/40' : ''"
                    aria-label="Chương {{ $sectionNumber }}: {{ $section->title }}"
                    class="rounded-panel border border-line bg-surface p-5 transition-opacity"
                >
                    {{-- Header chương --}}
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex w-full min-w-0 items-center gap-3 sm:w-auto sm:flex-1">
                            <span
                                class="inline-flex size-8 shrink-0 cursor-grab items-center justify-center rounded-md text-muted hover:bg-canvas active:cursor-grabbing"
                                title="Kéo để thay đổi thứ tự chương"
                                aria-hidden="true"
                            >
                                <svg class="size-4" viewBox="0 0 16 16" fill="currentColor">
                                    <circle cx="5.5" cy="3.5" r="1.2" />
                                    <circle cx="10.5" cy="3.5" r="1.2" />
                                    <circle cx="5.5" cy="8" r="1.2" />
                                    <circle cx="10.5" cy="8" r="1.2" />
                                    <circle cx="5.5" cy="12.5" r="1.2" />
                                    <circle cx="10.5" cy="12.5" r="1.2" />
                                </svg>
                            </span>

                            <h2 class="min-w-0 wrap-anywhere sm:truncate font-heading text-[17px] leading-[26px] font-bold text-ink" title="{{ $section->title }}">
                                {{ $sectionNumber }}. {{ $section->title }}
                            </h2>
                        </div>

                        <div class="flex flex-wrap items-center gap-2.5">
                            <div class="inline-flex items-center overflow-hidden rounded-lg border border-line bg-surface">
                                <button
                                    type="button"
                                    wire:click="moveSection({{ $section->id }}, 'up')"
                                    @disabled($isFirst)
                                    aria-label="Di chuyển chương {{ $section->title }} lên"
                                    title="Di chuyển lên"
                                    class="inline-flex min-h-[44px] min-w-[40px] items-center justify-center px-2.5 text-sm font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-brand disabled:cursor-not-allowed disabled:text-muted/40"
                                >
                                    ↑
                                </button>
                                <span class="h-6 w-px bg-line" aria-hidden="true"></span>
                                <button
                                    type="button"
                                    wire:click="moveSection({{ $section->id }}, 'down')"
                                    @disabled($isLast)
                                    aria-label="Di chuyển chương {{ $section->title }} xuống"
                                    title="Di chuyển xuống"
                                    class="inline-flex min-h-[44px] min-w-[40px] items-center justify-center px-2.5 text-sm font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-brand disabled:cursor-not-allowed disabled:text-muted/40"
                                >
                                    ↓
                                </button>
                            </div>

                            <button
                                type="button"
                                wire:click="openEditSectionModal({{ $section->id }})"
                                class="btn min-h-[46px] min-w-[92px] rounded-lg border border-line bg-surface px-4 text-[13px] leading-[22px] font-semibold text-ink shadow-none transition-colors hover:border-line hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                            >
                                Sửa tên
                            </button>

                            <button
                                type="button"
                                wire:click="openArchiveModal({{ $section->id }})"
                                class="btn min-h-[46px] min-w-[74px] rounded-lg border border-line bg-surface px-4 text-[13px] leading-[22px] font-semibold text-ink shadow-none transition-colors hover:border-danger/30 hover:bg-danger-bg hover:text-danger focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                            >
                                Xóa
                            </button>
                        </div>
                    </div>

                    {{-- Danh sách bài học trong chương --}}
                    @if ($section->lessons->isNotEmpty())
                        <ul class="mt-4 divide-y divide-line border-t border-line">
                            @foreach ($section->lessons as $lesson)
                                @php
                                    $isFirstLesson = $loop->first;
                                    $isLastLesson = $loop->last;
                                    $metaParts = [
                                        $lesson->media_type === 'video' ? 'Video' : 'Bài viết',
                                    ];
                                    if (($lesson->active_documents_count ?? 0) > 0) {
                                        $metaParts[] = 'PDF đính kèm';
                                    }
                                    if ($lesson->duration > 0) {
                                        $metaParts[] = $lesson->duration.' phút';
                                    }
                                @endphp
                                <li wire:key="lesson-{{ $lesson->id }}" class="flex flex-wrap items-center justify-between gap-3 py-4">
                                    <div class="flex w-full min-w-0 items-center gap-3 sm:w-auto sm:flex-1">
                                        <span class="inline-flex size-6 shrink-0 items-center justify-center text-muted/60" aria-hidden="true">
                                            <svg class="size-3.5" viewBox="0 0 16 16" fill="currentColor">
                                                <circle cx="5.5" cy="3.5" r="1.2" />
                                                <circle cx="10.5" cy="3.5" r="1.2" />
                                                <circle cx="5.5" cy="8" r="1.2" />
                                                <circle cx="10.5" cy="8" r="1.2" />
                                                <circle cx="5.5" cy="12.5" r="1.2" />
                                                <circle cx="10.5" cy="12.5" r="1.2" />
                                            </svg>
                                        </span>

                                        <span class="inline-flex size-6 shrink-0 items-center justify-center text-brand" aria-hidden="true">
                                            @if ($lesson->media_type === 'video')
                                                <svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round">
                                                    <path d="M6.5 4.5 15.5 10l-9 5.5v-11Z" />
                                                </svg>
                                            @else
                                                <svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                                    <path d="M6 3.5h6l3 3v10a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1v-12a1 1 0 0 1 1-1Z" />
                                                    <path d="M8 9.5h4M8 12.5h4" />
                                                </svg>
                                            @endif
                                        </span>

                                        <div class="min-w-0">
                                            <p class="text-[13px] leading-[22px] font-semibold wrap-anywhere text-ink sm:truncate">
                                                {{ $lesson->title }}
                                            </p>
                                            <p class="text-[11px] leading-[18px] text-muted">
                                                {{ implode(' · ', $metaParts) }}
                                            </p>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-2.5">
                                        <div class="inline-flex items-center overflow-hidden rounded-lg border border-line bg-surface">
                                            <button
                                                type="button"
                                                wire:click="moveLesson({{ $section->id }}, {{ $lesson->id }}, 'up')"
                                                @disabled($isFirstLesson)
                                                aria-label="Di chuyển bài học {{ $lesson->title }} lên"
                                                title="Di chuyển bài học lên"
                                                class="inline-flex min-h-[44px] min-w-[36px] items-center justify-center px-2 text-sm font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-brand disabled:cursor-not-allowed disabled:text-muted/40"
                                            >
                                                ↑
                                            </button>
                                            <span class="h-6 w-px bg-line" aria-hidden="true"></span>
                                            <button
                                                type="button"
                                                wire:click="moveLesson({{ $section->id }}, {{ $lesson->id }}, 'down')"
                                                @disabled($isLastLesson)
                                                aria-label="Di chuyển bài học {{ $lesson->title }} xuống"
                                                title="Di chuyển bài học xuống"
                                                class="inline-flex min-h-[44px] min-w-[36px] items-center justify-center px-2 text-sm font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-brand disabled:cursor-not-allowed disabled:text-muted/40"
                                            >
                                                ↓
                                            </button>
                                        </div>

                                        <a
                                            href="{{ route('instructor.courses.lessons.edit', [$course, $lesson]) }}"
                                            class="btn min-h-[46px] min-w-[104px] rounded-lg border border-line bg-surface px-4 text-[13px] leading-[22px] font-semibold text-ink shadow-none transition-colors hover:border-line hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                        >
                                            Chỉnh sửa
                                        </a>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="mt-4 border-t border-line pt-4 text-xs leading-5 text-muted">
                            Chưa có bài học nào trong chương này.
                        </p>
                    @endif

                    {{-- Nút + Thêm bài học --}}
                    <div class="mt-4">
                        <a
                            href="{{ route('instructor.courses.lessons.create', [$course, $section]) }}"
                            class="btn min-h-[46px] min-w-[190px] rounded-lg border border-line bg-surface px-5 text-[13px] leading-[22px] font-semibold text-ink shadow-none transition-colors hover:border-line hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                        >
                            + Thêm bài học
                        </a>
                    </div>
                </section>
            @endforeach
        </div>

        {{-- Nút + Thêm chương ở cuối danh sách --}}
        <div class="mt-6">
            <button
                type="button"
                wire:click="openCreateSectionModal"
                class="btn min-h-[46px] rounded-lg border border-line bg-surface px-5 text-[13px] leading-[22px] font-semibold text-ink shadow-none transition-colors hover:border-line hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            >
                + Thêm chương
            </button>
        </div>
    @endif

    {{-- Modal Thêm / Chỉnh sửa chương (Figma instructor-26-section-edit) --}}
    @if ($showSectionModal)
        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="section-modal-title"
            x-on:keydown.escape.window="$wire.closeSectionModal()"
            class="modal modal-open bg-ink/40"
        >
            <div class="modal-box max-w-[576px] rounded-panel border border-line bg-surface p-6 shadow-xl sm:p-8">
                <h2 id="section-modal-title" class="font-heading text-[22px] leading-8 font-bold text-ink">
                    {{ $editingSectionId === null ? 'Thêm chương mới' : 'Chỉnh sửa chương' }}
                </h2>

                <div class="mt-4 rounded-[10px] bg-tint p-4 text-xs leading-5 text-brand">
                    Đặt tên chương rõ ràng để học viên dễ theo dõi lộ trình.
                </div>

                <form wire:submit="saveSection" class="mt-5">
                    <div>
                        <label for="section-title-input" class="block text-[13px] leading-[22px] font-semibold text-ink">
                            Tên chương <span class="text-danger">*</span>
                        </label>
                        <input
                            id="section-title-input"
                            type="text"
                            wire:model="sectionTitle"
                            maxlength="255"
                            required
                            autofocus
                            placeholder="Ví dụ: Bắt đầu hành trình thiết kế"
                            aria-invalid="{{ $errors->has('sectionTitle') ? 'true' : 'false' }}"
                            @error('sectionTitle') aria-describedby="section-title-error" @enderror
                            class="input mt-1.5 min-h-[50px] w-full rounded-lg border border-line bg-surface px-3.5 text-sm text-ink placeholder:text-muted focus:border-brand focus:outline-2 focus:outline-offset-2 focus:outline-brand"
                        >
                        @error('sectionTitle')
                            <p id="section-title-error" role="alert" class="mt-2 text-xs font-medium text-danger">
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                    <div class="mt-6 grid gap-3 sm:grid-cols-[172px_1fr] sm:gap-4">
                        <button
                            type="button"
                            wire:click="closeSectionModal"
                            class="btn min-h-[46px] rounded-lg border border-line bg-surface text-[13px] font-semibold text-ink shadow-none hover:border-line hover:bg-canvas"
                        >
                            Hủy
                        </button>
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="saveSection"
                            class="btn btn-primary min-h-[46px] rounded-lg border-0 bg-brand text-[13px] font-semibold text-white shadow-none hover:bg-brand-hover"
                        >
                            <span wire:loading.remove wire:target="saveSection">Lưu chương</span>
                            <span wire:loading wire:target="saveSection">Đang lưu…</span>
                        </button>
                    </div>
                </form>
            </div>
            <button type="button" wire:click="closeSectionModal" class="modal-backdrop cursor-default" aria-label="Đóng hộp thoại">
                Đóng
            </button>
        </div>
    @endif

    {{-- Modal Xác nhận Xóa (Archive) chương (Figma instructor-25-delete-section) --}}
    @if ($showArchiveModal)
        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="archive-modal-title"
            x-on:keydown.escape.window="$wire.closeArchiveModal()"
            class="modal modal-open bg-ink/40"
        >
            <div class="modal-box max-w-[576px] rounded-panel border border-line bg-surface p-6 shadow-xl sm:p-8">
                <h2 id="archive-modal-title" class="font-heading text-[22px] leading-8 font-bold text-ink">
                    @if ($archivingLessonCount > 0)
                        Xóa chương và {{ $archivingLessonCount }} bài học?
                    @else
                        Xóa chương này?
                    @endif
                </h2>

                <div class="mt-4 rounded-[10px] bg-danger-bg p-4 text-xs leading-5 text-danger">
                    @if ($archivingLessonCount > 0)
                        Chương “{{ $archivingSectionTitle }}” và toàn bộ {{ $archivingLessonCount }} bài học bên trong sẽ bị gỡ khỏi bản nháp hiện tại. Dữ liệu thuộc các phiên bản lịch sử vẫn được bảo toàn.
                    @else
                        Chương “{{ $archivingSectionTitle }}” sẽ bị gỡ khỏi bản nháp hiện tại.
                    @endif
                </div>

                <div class="mt-6 grid gap-3 sm:grid-cols-[172px_1fr] sm:gap-4">
                    <button
                        type="button"
                        wire:click="closeArchiveModal"
                        class="btn min-h-[46px] rounded-lg border border-line bg-surface text-[13px] font-semibold text-ink shadow-none hover:border-line hover:bg-canvas"
                    >
                        Hủy
                    </button>
                    <button
                        type="button"
                        wire:click="confirmArchiveSection"
                        wire:loading.attr="disabled"
                        wire:target="confirmArchiveSection"
                        class="btn min-h-[46px] rounded-lg border-0 bg-danger text-[13px] font-semibold text-white shadow-none hover:bg-danger/90"
                    >
                        <span wire:loading.remove wire:target="confirmArchiveSection">Xóa chương</span>
                        <span wire:loading wire:target="confirmArchiveSection">Đang xử lý…</span>
                    </button>
                </div>
            </div>
            <button type="button" wire:click="closeArchiveModal" class="modal-backdrop cursor-default" aria-label="Đóng hộp thoại">
                Đóng
            </button>
        </div>
    @endif
</div>
