<div>
    @if ($statusMessage || session('status'))
        <div role="status" class="alert mb-6 rounded-[10px] border-0 bg-success-bg px-4 py-3.5 text-xs leading-5 font-medium text-success shadow-none">
            <span>{{ $statusMessage ?? session('status') }}</span>
        </div>
    @endif

    @if ($conflictMessage)
        <div role="alert" class="alert mb-6 flex flex-wrap items-center justify-between gap-3 rounded-[10px] border-0 bg-danger-bg px-4 py-3.5 text-xs leading-5 text-danger shadow-none">
            <span>{{ $conflictMessage }}</span>
            <a
                href="{{ $lesson !== null ? route('instructor.courses.lessons.edit', [$course, $lesson]) : route('instructor.courses.curriculum', $course) }}"
                class="btn btn-sm min-h-9 rounded-lg border border-danger/30 bg-surface px-3 text-xs font-semibold text-danger shadow-none hover:bg-danger-bg"
            >
                Tải lại trang
            </a>
        </div>
    @endif

    <form wire:submit="save" class="rounded-panel border border-line bg-surface p-5 sm:p-7">
        <div class="flex flex-col gap-5">
            {{-- Tiêu đề bài học --}}
            <div>
                <label for="lesson-title" class="block text-[13px] leading-[22px] font-semibold text-ink">
                    Tiêu đề bài học <span class="text-danger">*</span>
                </label>
                <input
                    id="lesson-title"
                    type="text"
                    wire:model="title"
                    maxlength="255"
                    required
                    placeholder="Ví dụ: Tư duy thiết kế lấy người dùng làm trung tâm"
                    aria-invalid="{{ $errors->has('title') ? 'true' : 'false' }}"
                    @error('title') aria-describedby="lesson-title-error" @enderror
                    class="input mt-1.5 min-h-[48px] w-full rounded-lg border border-line bg-surface px-3.5 text-sm text-ink placeholder:text-muted focus:border-brand focus:outline-2 focus:outline-offset-2 focus:outline-brand"
                >
                @error('title')
                    <p id="lesson-title-error" role="alert" class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
            </div>

            {{-- Thời lượng + Thuộc chương --}}
            <div class="grid gap-5 sm:grid-cols-[220px_minmax(0,1fr)]">
                <div>
                    <label for="lesson-duration" class="block text-[13px] leading-[22px] font-semibold text-ink">
                        Thời lượng (phút) <span class="text-danger">*</span>
                    </label>
                    <input
                        id="lesson-duration"
                        type="number"
                        min="0"
                        max="1440"
                        step="1"
                        wire:model="duration"
                        required
                        aria-invalid="{{ $errors->has('duration') ? 'true' : 'false' }}"
                        @error('duration') aria-describedby="lesson-duration-error" @enderror
                        class="input mt-1.5 min-h-[48px] w-full rounded-lg border border-line bg-surface px-3.5 text-sm text-ink placeholder:text-muted focus:border-brand focus:outline-2 focus:outline-offset-2 focus:outline-brand"
                    >
                    @error('duration')
                        <p id="lesson-duration-error" role="alert" class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="lesson-section" class="block text-[13px] leading-[22px] font-semibold text-ink">
                        Thuộc chương
                    </label>
                    <select
                        id="lesson-section"
                        wire:model="sectionId"
                        aria-invalid="{{ $errors->has('sectionId') ? 'true' : 'false' }}"
                        @error('sectionId') aria-describedby="lesson-section-error" @enderror
                        class="select mt-1.5 min-h-[48px] w-full rounded-lg border border-line bg-surface px-3.5 text-sm text-ink focus:border-brand focus:outline-2 focus:outline-offset-2 focus:outline-brand"
                    >
                        @foreach ($sections as $item)
                            <option value="{{ $item->id }}">{{ $item->title }}</option>
                        @endforeach
                    </select>
                    @error('sectionId')
                        <p id="lesson-section-error" role="alert" class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- Nội dung bài học --}}
            <div>
                <label for="lesson-content" class="block text-[13px] leading-[22px] font-semibold text-ink">
                    Nội dung bài học
                </label>
                <textarea
                    id="lesson-content"
                    rows="5"
                    wire:model="content"
                    placeholder="Các nguyên tắc nền tảng và phương pháp tiếp cận vấn đề từ nhu cầu của người dùng."
                    class="textarea mt-1.5 w-full rounded-lg border border-line bg-surface p-3.5 text-sm leading-6 text-ink placeholder:text-muted focus:border-brand focus:outline-2 focus:outline-offset-2 focus:outline-brand"
                ></textarea>
                @error('content')
                    <p role="alert" class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
            </div>

            {{-- 2 khung Upload Video & PDF (Figma instructor-07, 08, 31) --}}
            <div class="grid gap-5 md:grid-cols-2">
                {{-- Khung Video --}}
                <div
                    x-data="{
                        uploading: false,
                        progress: 0,
                        uploadError: false,
                        detectedDurationText: '',
                        detectVideoDuration(event) {
                            const file = event.target?.files?.[0];
                            this.detectedDurationText = '';
                            if (!file) {
                                return;
                            }

                            const objectUrl = URL.createObjectURL(file);
                            const probe = document.createElement('video');
                            probe.preload = 'metadata';

                            const cleanup = () => {
                                URL.revokeObjectURL(objectUrl);
                                probe.removeAttribute('src');
                                probe.load();
                            };

                            probe.onloadedmetadata = () => {
                                const rawSeconds = probe.duration;
                                cleanup();

                                if (!Number.isFinite(rawSeconds) || rawSeconds <= 0) {
                                    return;
                                }

                                const totalSeconds = Math.round(rawSeconds);
                                const hours = Math.floor(totalSeconds / 3600);
                                const minutes = Math.floor((totalSeconds % 3600) / 60);
                                const seconds = totalSeconds % 60;

                                const parts = [];
                                if (hours > 0) parts.push(`${hours} giờ`);
                                if (minutes > 0) parts.push(`${minutes} phút`);
                                if (seconds > 0 || parts.length === 0) parts.push(`${seconds} giây`);

                                this.detectedDurationText = parts.join(' ');

                                const roundedMinutes = Math.min(1440, Math.max(1, Math.round(totalSeconds / 60)));
                                $wire.duration = String(roundedMinutes);
                            };

                            probe.onerror = () => {
                                cleanup();
                                this.detectedDurationText = '';
                            };

                            probe.src = objectUrl;
                        },
                    }"
                    x-on:livewire-upload-start="uploading = true; uploadError = false; progress = 0"
                    x-on:livewire-upload-finish="uploading = false; progress = 100"
                    x-on:livewire-upload-cancel="uploading = false; progress = 0; detectedDurationText = ''"
                    x-on:livewire-upload-error="uploading = false; uploadError = true"
                    x-on:livewire-upload-progress="progress = $event.detail.progress"
                    class="flex flex-col justify-between rounded-panel border border-line bg-canvas p-5"
                >
                    <div>
                        <svg class="size-5 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 16V3m0 0L7 8m5-5 5 5M4 14v6h16v-6" />
                        </svg>
                        <h2 class="mt-3 text-[13px] leading-[22px] font-semibold text-ink">
                            Video · MP4/WebM · ≤{{ $videoMaxMb }} MB
                        </h2>
                        <p class="mt-1 text-xs leading-5 text-muted">Chọn tệp hoặc kéo thả vào đây</p>
                        <p class="mt-1 text-[11px] leading-[18px] text-muted">Lưu trữ riêng tư · Liên kết an toàn</p>

                        <input
                            id="video-upload-input"
                            x-ref="videoInput"
                            type="file"
                            wire:model="videoUpload"
                            x-on:change="detectVideoDuration($event)"
                            accept="video/mp4,video/webm"
                            aria-label="Chọn tệp video bài giảng MP4 hoặc WebM"
                            class="mt-3 block w-full min-w-0 text-xs text-muted file:mr-3 file:cursor-pointer file:rounded-lg file:border file:border-line file:bg-surface file:px-3.5 file:py-2 file:font-semibold file:text-ink hover:file:bg-canvas"
                        >

                        {{-- Thời lượng thực đọc tự động từ metadata video --}}
                        <p
                            x-show="detectedDurationText !== ''"
                            x-cloak
                            role="status"
                            aria-live="polite"
                            class="mt-2.5 rounded-lg bg-tint px-3 py-2 text-xs text-brand"
                        >
                            Thời lượng video: <strong x-text="detectedDurationText"></strong> · Đã tự điền vào ô Thời lượng (phút).
                        </p>

                        {{-- Tiến trình tải thực tế --}}
                        <div x-show="uploading" x-cloak class="mt-3">
                            <progress class="progress progress-primary h-1.5 w-full" max="100" x-bind:value="progress"></progress>
                            <div class="mt-1.5 flex items-center justify-between text-xs font-medium text-brand">
                                <span>Đang tải lên · <span x-text="progress"></span>%</span>
                                <button
                                    type="button"
                                    x-on:click="$wire.cancelUpload('videoUpload')"
                                    class="underline hover:text-brand-hover"
                                >
                                    Hủy
                                </button>
                            </div>
                        </div>

                        {{-- Lỗi tải lên (mạng / server) --}}
                        <div x-show="uploadError" x-cloak class="mt-3">
                            <p role="alert" class="text-xs font-medium text-danger">
                                Tải lên thất bại. Tệp cũ vẫn được giữ.
                            </p>
                            <button
                                type="button"
                                x-on:click="uploadError = false; detectedDurationText = ''; $refs.videoInput.value = ''; $refs.videoInput.click()"
                                class="btn mt-2 min-h-11 w-full rounded-lg border border-line bg-surface text-xs font-semibold text-ink shadow-none hover:bg-canvas"
                            >
                                Thử tải lại
                            </button>
                        </div>

                        @error('videoUpload')
                            <p role="alert" class="mt-2.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror

                        @if ($videoUpload)
                            <div class="mt-3 flex items-center justify-between gap-2 rounded-lg bg-surface px-3 py-2 text-xs">
                                <div class="min-w-0">
                                    <p class="truncate font-semibold text-ink">{{ $videoUpload->getClientOriginalName() }}</p>
                                    <p class="text-[11px] text-success">Tệp mới sẵn sàng — nhấn Lưu bài học để áp dụng</p>
                                </div>
                                <button
                                    type="button"
                                    x-on:click="detectedDurationText = ''"
                                    wire:click="clearVideoUpload"
                                    class="shrink-0 text-xs font-medium text-muted hover:text-danger"
                                >
                                    Bỏ chọn
                                </button>
                            </div>
                        @elseif ($activeVideoAsset && ! $removeExistingVideo)
                            <div class="mt-3 flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="truncate text-xs font-semibold text-ink" title="{{ $activeVideoAsset->original_name }}">
                                        {{ $activeVideoAsset->original_name }}
                                    </p>
                                    <p class="mt-0.5 text-[11px] text-muted">Tải lên thành công</p>
                                </div>
                                <button
                                    type="button"
                                    wire:click="markRemoveExistingVideo"
                                    class="shrink-0 text-xs font-medium text-muted hover:text-danger"
                                >
                                    Gỡ tệp
                                </button>
                            </div>
                        @elseif ($removeExistingVideo)
                            <p class="mt-3 text-xs text-warning">Video hiện tại sẽ được gỡ khỏi bản nháp khi bạn lưu bài học.</p>
                        @endif
                    </div>

                    @if ($lesson && $activeVideoAsset && ! $removeExistingVideo)
                        <div class="mt-4">
                            <a
                                href="{{ route('instructor.courses.lessons.preview', [$course, $lesson]) }}"
                                class="btn min-h-[44px] w-full rounded-lg border border-line bg-surface text-[13px] font-semibold text-ink shadow-none hover:border-line hover:bg-canvas"
                            >
                                Xem trước
                            </a>
                        </div>
                    @endif
                </div>

                {{-- Khung PDF --}}
                <div
                    x-data="{ uploading: false, progress: 0, uploadError: false }"
                    x-on:livewire-upload-start="uploading = true; uploadError = false; progress = 0"
                    x-on:livewire-upload-finish="uploading = false; progress = 100"
                    x-on:livewire-upload-cancel="uploading = false; progress = 0"
                    x-on:livewire-upload-error="uploading = false; uploadError = true"
                    x-on:livewire-upload-progress="progress = $event.detail.progress"
                    class="flex flex-col justify-between rounded-panel border border-line bg-canvas p-5"
                >
                    <div>
                        <svg class="size-5 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 16V3m0 0L7 8m5-5 5 5M4 14v6h16v-6" />
                        </svg>
                        <h2 class="mt-3 text-[13px] leading-[22px] font-semibold text-ink">
                            PDF · ≤{{ $documentMaxMb }} MB
                        </h2>
                        <p class="mt-1 text-xs leading-5 text-muted">Chọn tệp hoặc kéo thả vào đây</p>
                        <p class="mt-1 text-[11px] leading-[18px] text-muted">Lưu trữ riêng tư · Liên kết an toàn</p>

                        <input
                            id="document-upload-input"
                            x-ref="documentInput"
                            type="file"
                            wire:model="documentUpload"
                            accept="application/pdf"
                            aria-label="Chọn tài liệu đính kèm PDF"
                            class="mt-3 block w-full min-w-0 text-xs text-muted file:mr-3 file:cursor-pointer file:rounded-lg file:border file:border-line file:bg-surface file:px-3.5 file:py-2 file:font-semibold file:text-ink hover:file:bg-canvas"
                        >

                        <div x-show="uploading" x-cloak class="mt-3">
                            <progress class="progress progress-primary h-1.5 w-full" max="100" x-bind:value="progress"></progress>
                            <div class="mt-1.5 flex items-center justify-between text-xs font-medium text-brand">
                                <span>Đang tải lên · <span x-text="progress"></span>%</span>
                                <button
                                    type="button"
                                    x-on:click="$wire.cancelUpload('documentUpload')"
                                    class="underline hover:text-brand-hover"
                                >
                                    Hủy
                                </button>
                            </div>
                        </div>

                        <div x-show="uploadError" x-cloak class="mt-3">
                            <p role="alert" class="text-xs font-medium text-danger">
                                Tải lên thất bại. Tệp cũ vẫn được giữ.
                            </p>
                            <button
                                type="button"
                                x-on:click="uploadError = false; $refs.documentInput.value = ''; $refs.documentInput.click()"
                                class="btn mt-2 min-h-11 w-full rounded-lg border border-line bg-surface text-xs font-semibold text-ink shadow-none hover:bg-canvas"
                            >
                                Thử tải lại
                            </button>
                        </div>

                        @error('documentUpload')
                            <p role="alert" class="mt-2.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror

                        @if ($documentUpload)
                            <div class="mt-3 flex items-center justify-between gap-2 rounded-lg bg-surface px-3 py-2 text-xs">
                                <div class="min-w-0">
                                    <p class="truncate font-semibold text-ink">{{ $documentUpload->getClientOriginalName() }}</p>
                                    <p class="text-[11px] text-success">Tệp mới sẵn sàng — nhấn Lưu bài học để áp dụng</p>
                                </div>
                                <button
                                    type="button"
                                    wire:click="clearDocumentUpload"
                                    class="shrink-0 text-xs font-medium text-muted hover:text-danger"
                                >
                                    Bỏ chọn
                                </button>
                            </div>
                        @elseif ($activeDocumentAsset && ! $removeExistingDocument)
                            <div class="mt-3 flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="truncate text-xs font-semibold text-ink" title="{{ $activeDocumentAsset->original_name }}">
                                        {{ $activeDocumentAsset->original_name }}
                                    </p>
                                    <p class="mt-0.5 text-[11px] text-muted">Tải lên thành công</p>
                                </div>
                                <button
                                    type="button"
                                    wire:click="markRemoveExistingDocument"
                                    class="shrink-0 text-xs font-medium text-muted hover:text-danger"
                                >
                                    Gỡ tệp
                                </button>
                            </div>
                        @elseif ($removeExistingDocument)
                            <p class="mt-3 text-xs text-warning">Tài liệu hiện tại sẽ được gỡ khỏi bản nháp khi bạn lưu bài học.</p>
                        @endif
                    </div>

                    @if ($lesson && $activeDocumentAsset && ! $removeExistingDocument)
                        <div class="mt-4">
                            <a
                                href="{{ route('instructor.courses.lessons.preview', [$course, $lesson]) }}"
                                class="btn min-h-[44px] w-full rounded-lg border border-line bg-surface text-[13px] font-semibold text-ink shadow-none hover:border-line hover:bg-canvas"
                            >
                                Xem trước
                            </a>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Thanh nút hành động cuối form --}}
            <div class="flex flex-wrap items-center gap-3 pt-1">
                <a
                    href="{{ route('instructor.courses.curriculum', $course) }}"
                    class="btn min-h-[46px] min-w-[110px] rounded-lg border border-line bg-surface px-5 text-[13px] font-semibold text-ink shadow-none hover:border-line hover:bg-canvas"
                >
                    Hủy
                </a>

                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="save,videoUpload,documentUpload"
                    class="btn btn-primary min-h-[46px] min-w-[160px] rounded-lg border-0 bg-brand px-6 text-[13px] font-semibold text-white shadow-none hover:bg-brand-hover"
                >
                    <span wire:loading.remove wire:target="save">Lưu bài học</span>
                    <span wire:loading wire:target="save">Đang lưu…</span>
                </button>

                @if ($lesson !== null)
                    <button
                        type="button"
                        wire:click="openArchiveModal"
                        class="btn min-h-[46px] min-w-[130px] rounded-lg border border-line bg-surface px-5 text-[13px] font-semibold text-ink shadow-none hover:border-danger/30 hover:bg-danger-bg hover:text-danger"
                    >
                        Xóa bài học
                    </button>
                @endif
            </div>
        </div>
    </form>

    {{-- Modal xác nhận Xóa (Archive) bài học (Figma instructor-25b-delete-lesson) --}}
    @if ($showArchiveModal && $lesson !== null)
        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="archive-lesson-modal-title"
            x-on:keydown.escape.window="$wire.closeArchiveModal()"
            class="modal modal-open bg-ink/40"
        >
            <div class="modal-box max-w-[576px] rounded-panel border border-line bg-surface p-6 shadow-xl sm:p-8">
                <h2 id="archive-lesson-modal-title" class="font-heading text-[22px] leading-8 font-bold text-ink">
                    Xóa bài học này?
                </h2>

                <div class="mt-4 rounded-[10px] bg-danger-bg p-4 text-xs leading-5 text-danger">
                    Bài học “{{ $lesson->title }}” và liên kết tài liệu sẽ bị gỡ khỏi chương hiện tại. Dữ liệu thuộc phiên bản lịch sử vẫn được bảo toàn.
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
                        wire:click="confirmArchiveLesson"
                        wire:loading.attr="disabled"
                        wire:target="confirmArchiveLesson"
                        class="btn min-h-[46px] rounded-lg border-0 bg-danger text-[13px] font-semibold text-white shadow-none hover:bg-danger/90"
                    >
                        <span wire:loading.remove wire:target="confirmArchiveLesson">Xóa bài học</span>
                        <span wire:loading wire:target="confirmArchiveLesson">Đang xử lý…</span>
                    </button>
                </div>
            </div>
            <button type="button" wire:click="closeArchiveModal" class="modal-backdrop cursor-default" aria-label="Đóng hộp thoại">
                Đóng
            </button>
        </div>
    @endif
</div>
