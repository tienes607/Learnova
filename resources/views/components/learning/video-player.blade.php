@props([
    'videoSource' => null,
    'videoError' => null,
    'lessonTitle' => '',
    'revisionId' => 0,
    'initialPosition' => 0,
    'heartbeatSeconds' => 15,
    'progressUrl' => '',
    'mediaUrl' => '',
    'isCompleted' => false,
    'watchThreshold' => 0.9,
])

<div
    wire:ignore
    class="overflow-hidden rounded-2xl bg-[#151C38] text-white shadow-sm"
>
    @if ($videoSource !== null)
        <div
            data-learnova-video-player
            data-revision-id="{{ $revisionId }}"
            data-initial-position="{{ max(0, (int) $initialPosition) }}"
            data-heartbeat-seconds="{{ max(5, (int) $heartbeatSeconds) }}"
            data-progress-url="{{ $progressUrl }}"
            data-media-url="{{ $mediaUrl }}"
            data-expires-at="{{ $videoSource['expires_at'] }}"
            data-is-completed="{{ $isCompleted ? 'true' : 'false' }}"
            data-watch-threshold="{{ $watchThreshold }}"
            tabindex="0"
            role="region"
            aria-label="Trình phát video bài học: {{ $lessonTitle }}"
            class="group relative flex flex-col bg-[#151C38] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
        >
            {{-- Khu vực hiển thị video --}}
            <div class="relative aspect-video w-full bg-[#0F152B]">
                <video
                    data-vp-video
                    src="{{ $videoSource['url'] }}"
                    preload="metadata"
                    playsinline
                    controlsList="nodownload"
                    class="h-full w-full cursor-pointer bg-[#0F152B] object-contain"
                >
                    Trình duyệt của bạn không hỗ trợ phát video HTML5.
                </video>

                {{-- Nút phát lớn ở giữa khi video đang dừng --}}
                <button
                    type="button"
                    data-vp-center-play
                    aria-label="Phát video"
                    class="absolute top-1/2 left-1/2 inline-flex size-16 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-brand/95 text-white shadow-lg transition hover:scale-105 hover:bg-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                >
                    <svg class="ml-1 size-7" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M8 5.14v14l11-7-11-7Z" />
                    </svg>
                </button>

                {{-- Trạng thái Loading / Buffering --}}
                <div
                    data-vp-loading
                    role="status"
                    aria-live="polite"
                    class="pointer-events-none absolute inset-0 hidden items-center justify-center bg-[#0F152B]/65"
                >
                    <div class="flex flex-col items-center gap-2.5">
                        <span class="loading loading-spinner loading-lg text-white"></span>
                        <span class="text-xs font-medium text-white/90">Đang tải video…</span>
                    </div>
                </div>

                {{-- Trạng thái Lỗi khi phát video / URL hết hạn không làm mới được --}}
                <div
                    data-vp-error
                    role="alert"
                    class="absolute inset-0 hidden flex-col items-center justify-center gap-4 bg-[#0F152B]/92 px-6 text-center"
                >
                    <div class="inline-flex size-12 items-center justify-center rounded-full bg-danger/20 text-red-300">
                        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10" />
                            <line x1="12" x2="12" y1="8" y2="12" />
                            <line x1="12" x2="12.01" y1="16" y2="16" />
                        </svg>
                    </div>
                    <p data-vp-error-message class="max-w-md text-sm leading-6 text-white/90">
                        Không thể phát video bài học lúc này. Vui lòng thử tải lại.
                    </p>
                    <button
                        type="button"
                        data-vp-retry
                        class="btn btn-sm min-h-10 rounded-xl border-0 bg-brand px-5 text-xs font-semibold text-white hover:bg-brand-hover"
                    >
                        Thử tải lại video
                    </button>
                </div>

                {{-- Thông báo Tiếp tục xem từ vị trí đã lưu --}}
                <div
                    data-vp-resume-banner
                    class="absolute top-3 left-3 z-10 hidden flex-wrap items-center gap-2 rounded-xl bg-[#151C38]/92 px-3.5 py-2 text-xs text-white shadow-md backdrop-blur-xs"
                >
                    <span>Tiếp tục từ <strong data-vp-resume-time class="tabular-nums">00:00</strong></span>
                    <button
                        type="button"
                        data-vp-restart
                        class="font-semibold text-indigo-300 underline underline-offset-2 hover:text-white"
                    >
                        Xem từ đầu
                    </button>
                    <button
                        type="button"
                        data-vp-dismiss-resume
                        aria-label="Đóng thông báo tiếp tục xem"
                        class="ml-1 text-white/70 hover:text-white"
                    >
                        ×
                    </button>
                </div>
            </div>

            {{-- Thanh điều khiển tùy chỉnh accessible --}}
            <div class="flex flex-col gap-2.5 bg-[#151C38] px-4 py-3 sm:px-5">
                {{-- Thanh tiến trình + vùng buffer --}}
                <div class="relative flex h-5 items-center">
                    <div class="relative h-1.5 w-full overflow-hidden rounded-full bg-white/20">
                        <div data-vp-buffered class="absolute inset-y-0 left-0 w-0 bg-white/35 transition-all"></div>
                        <div data-vp-played class="absolute inset-y-0 left-0 w-0 bg-indigo-400"></div>
                    </div>
                    <input
                        type="range"
                        data-vp-seek
                        min="0"
                        max="1000"
                        value="0"
                        aria-label="Thanh tua tiến trình video"
                        class="absolute inset-0 h-full w-full cursor-pointer opacity-0 focus-visible:opacity-100"
                    >
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    {{-- Trái: Play/Pause, Thời gian, Âm lượng --}}
                    <div class="flex items-center gap-3">
                        <button
                            type="button"
                            data-vp-play
                            aria-label="Phát video"
                            class="inline-flex size-9 items-center justify-center rounded-lg text-white transition hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                        >
                            <svg data-vp-icon-play class="size-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M8 5.14v14l11-7-11-7Z" />
                            </svg>
                            <svg data-vp-icon-pause class="hidden size-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M6 5h4v14H6V5Zm8 0h4v14h-4V5Z" />
                            </svg>
                        </button>

                        <span class="text-xs font-medium text-white/90 tabular-nums">
                            <span data-vp-current-time>00:00</span>
                            <span class="mx-1 text-white/50">/</span>
                            <span data-vp-duration>00:00</span>
                        </span>

                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                data-vp-mute
                                aria-label="Tắt âm thanh"
                                class="inline-flex size-9 items-center justify-center rounded-lg text-white transition hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                            >
                                <svg data-vp-icon-vol-on class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5" />
                                    <path d="M15.54 8.46a5 5 0 0 1 0 7.07" />
                                    <path d="M19.07 4.93a10 10 0 0 1 0 14.14" />
                                </svg>
                                <svg data-vp-icon-vol-off class="hidden size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5" />
                                    <line x1="22" x2="16" y1="9" y2="15" />
                                    <line x1="16" x2="22" y1="9" y2="15" />
                                </svg>
                            </button>
                            <input
                                type="range"
                                data-vp-volume
                                min="0"
                                max="1"
                                step="0.05"
                                value="1"
                                aria-label="Điều chỉnh âm lượng"
                                class="hidden h-1.5 w-20 cursor-pointer accent-indigo-400 sm:block"
                            >
                        </div>
                    </div>

                    {{-- Phải: Tốc độ phát, Toàn màn hình --}}
                    <div class="flex items-center gap-2.5">
                        <label class="sr-only" for="vp-speed-select">Tốc độ phát video</label>
                        <select
                            id="vp-speed-select"
                            data-vp-speed
                            aria-label="Tốc độ phát"
                            class="rounded-lg border border-white/15 bg-white/10 px-2.5 py-1.5 text-xs font-semibold text-white focus:border-indigo-400 focus:outline-none"
                        >
                            <option value="0.5" class="bg-[#151C38] text-white">0.5×</option>
                            <option value="0.75" class="bg-[#151C38] text-white">0.75×</option>
                            <option value="1" selected class="bg-[#151C38] text-white">1×</option>
                            <option value="1.25" class="bg-[#151C38] text-white">1.25×</option>
                            <option value="1.5" class="bg-[#151C38] text-white">1.5×</option>
                            <option value="2" class="bg-[#151C38] text-white">2×</option>
                        </select>

                        <button
                            type="button"
                            data-vp-fullscreen
                            aria-label="Chế độ toàn màn hình"
                            class="inline-flex size-9 items-center justify-center rounded-lg text-white transition hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                        >
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="15 3 21 3 21 9" />
                                <polyline points="9 21 3 21 3 15" />
                                <line x1="21" x2="14" y1="3" y2="10" />
                                <line x1="3" x2="10" y1="21" y2="14" />
                            </svg>
                        </button>
                    </div>
                </div>

                <p data-vp-sync-status role="status" aria-live="polite" class="hidden text-[11px] text-amber-200"></p>
            </div>
        </div>
    @elseif ($videoError !== null)
        <div role="alert" class="flex aspect-video w-full flex-col items-center justify-center gap-4 px-6 py-10 text-center">
            <div class="inline-flex size-12 items-center justify-center rounded-full bg-danger/20 text-red-300">
                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="10" />
                    <line x1="12" x2="12" y1="8" y2="12" />
                    <line x1="12" x2="12.01" y1="16" y2="16" />
                </svg>
            </div>
            <div>
                <h2 class="font-heading text-base font-semibold text-white">Không thể tải video bài học</h2>
                <p class="mt-1.5 max-w-md text-sm text-white/75">{{ $videoError }}</p>
            </div>
            <a
                href="{{ url()->current() }}"
                class="btn btn-sm min-h-10 rounded-xl border-0 bg-brand px-5 text-xs font-semibold text-white hover:bg-brand-hover"
            >
                Tải lại trang
            </a>
        </div>
    @else
        <div class="flex aspect-video w-full flex-col items-center justify-center gap-2 px-6 py-10 text-center">
            <p class="text-[11px] font-semibold tracking-wider text-white/60 uppercase">Learnova Classroom</p>
            <h2 class="font-heading text-lg font-semibold text-white">{{ $lessonTitle }}</h2>
            <p class="text-sm text-white/75">Bài học này hiện chưa có tệp video đính kèm.</p>
        </div>
    @endif
</div>
