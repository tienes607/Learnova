@props([
    'course',
])

@php
    use App\Models\Course;
    use App\Services\CourseThumbnailStorage;

    $publicTitle = (string) ($course->public_title ?? $course->publishedRevision?->title ?? $course->title);
    $publicCategory = (string) ($course->public_category_name ?? $course->publishedRevision?->category?->name ?? 'Chưa phân loại');
    $publicThumbnail = $course->public_thumbnail ?? $course->publishedRevision?->thumbnail;
    $hasManagedThumbnail = is_string($publicThumbnail) && CourseThumbnailStorage::isManagedPath($publicThumbnail);

    $reviewsCount = (int) ($course->published_reviews_count ?? 0);
    $averageRating = $course->average_rating;
    $lessonsCount = (int) ($course->public_lessons_count ?? 0);
    $durationMinutes = (int) ($course->public_duration_minutes ?? 0);

    $durationLabel = match (true) {
        $durationMinutes >= 60 => intdiv($durationMinutes, 60).' giờ'.($durationMinutes % 60 > 0 ? ' '.($durationMinutes % 60).' phút' : ''),
        $durationMinutes > 0 => $durationMinutes.' phút',
        default => $lessonsCount.' bài học',
    };

    $themes = [
        [
            'bg' => 'bg-[#151C38]',
            'label' => 'text-white/80',
            'badgeBg' => 'bg-surface text-brand',
            'bar' => 'bg-white/85',
            'barMuted' => 'bg-white/45',
        ],
        [
            'bg' => 'bg-success-bg',
            'label' => 'text-success',
            'badgeBg' => 'bg-surface text-brand',
            'bar' => 'bg-success',
            'barMuted' => 'bg-success/55',
        ],
        [
            'bg' => 'bg-tint',
            'label' => 'text-brand',
            'badgeBg' => 'bg-surface text-brand',
            'bar' => 'bg-brand',
            'barMuted' => 'bg-brand/45',
        ],
        [
            'bg' => 'bg-[#E7F0FF]',
            'label' => 'text-[#245CB5]',
            'badgeBg' => 'bg-surface text-[#245CB5]',
            'bar' => 'bg-[#245CB5]',
            'barMuted' => 'bg-[#245CB5]/50',
        ],
    ];
    $theme = $themes[((int) $course->id) % count($themes)];

    $words = preg_split('/\s+/u', trim($publicCategory), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $shortTag = count($words) >= 2
        ? mb_strtoupper(mb_substr($words[0], 0, 1, 'UTF-8').mb_substr($words[1], 0, 1, 'UTF-8'), 'UTF-8')
        : mb_strtoupper(mb_substr($publicCategory, 0, 4, 'UTF-8'), 'UTF-8');
@endphp

<article class="group flex h-full flex-col overflow-hidden rounded-2xl border border-line bg-surface transition-shadow hover:shadow-md">
    <a href="{{ route('catalog.courses.show', $course) }}" class="block focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-brand">
        @if ($hasManagedThumbnail)
            <div class="h-[156px] w-full overflow-hidden border-b border-line bg-canvas">
                <img
                    src="{{ route('catalog.courses.thumbnail', $course) }}"
                    alt="Ảnh đại diện khóa học {{ $publicTitle }}"
                    class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-[1.02]"
                >
            </div>
        @else
            <div class="flex h-[156px] flex-col justify-between p-4 {{ $theme['bg'] }}" aria-hidden="true">
                <div class="flex items-center justify-between text-[11px] font-semibold tracking-wider uppercase {{ $theme['label'] }}">
                    <span>Learnova Lab</span>
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m8 18-6-6 6-6M16 6l6 6-6 6M14 4l-4 16" />
                    </svg>
                </div>
                <div class="flex items-center gap-4">
                    <div class="flex size-14 shrink-0 items-center justify-center rounded-xl font-heading text-base font-bold {{ $theme['badgeBg'] }}">
                        {{ $shortTag }}
                    </div>
                    <div class="flex flex-1 flex-col gap-2">
                        <div class="h-1.5 w-full rounded-full {{ $theme['bar'] }}"></div>
                        <div class="h-1.5 w-4/5 rounded-full {{ $theme['bar'] }}"></div>
                        <div class="h-1.5 w-3/5 rounded-full {{ $theme['barMuted'] }}"></div>
                    </div>
                </div>
            </div>
        @endif
    </a>

    <div class="flex flex-1 flex-col p-5">
        <h3 class="line-clamp-2 font-heading text-[17px] leading-[25px] font-bold text-ink" title="{{ $publicTitle }}">
            <a
                href="{{ route('catalog.courses.show', $course) }}"
                class="transition-colors hover:text-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            >
                {{ $publicTitle }}
            </a>
        </h3>

        <p class="mt-2 text-xs leading-5 text-muted">
            {{ $course->instructor?->name ?? 'Giảng viên Learnova' }}
        </p>

        <p class="mt-0.5 text-[11px] leading-[18px] font-semibold tracking-wider text-muted uppercase">
            {{ $publicCategory }}
        </p>

        <div class="mt-3.5 flex items-center justify-between gap-2 text-xs text-muted">
            <div class="flex items-center gap-1">
                <svg class="size-3.5 shrink-0 text-amber-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 0 0 .95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 0 0-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 0 0-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 0 0-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 0 0 .951-.69l1.07-3.292Z" />
                </svg>
                @if ($reviewsCount > 0 && $averageRating !== null)
                    <span class="font-semibold text-ink">{{ number_format((float) $averageRating, 1) }}</span>
                    <span>({{ $reviewsCount }})</span>
                @else
                    <span>Mới ra mắt</span>
                @endif
            </div>

            <span class="shrink-0">{{ $durationLabel }}</span>
        </div>

        <div class="mt-auto pt-4">
            <div class="flex items-center justify-between gap-2 border-t border-line pt-3.5">
                <div class="min-w-0 tabular-nums">
                    <p class="font-heading text-[17px] leading-6 font-bold text-ink">
                        {{ Course::formatVnd($course->sale_price ?? $course->price) }}
                    </p>
                    @if ($course->sale_price !== null)
                        <p class="text-[11px] leading-4 text-muted line-through">
                            {{ Course::formatVnd($course->price) }}
                        </p>
                    @endif
                </div>

                <a
                    href="{{ route('catalog.courses.show', $course) }}"
                    aria-label="Xem chi tiết khóa học {{ $publicTitle }}"
                    class="inline-flex size-11 items-center justify-center rounded-lg text-brand transition-colors hover:bg-tint focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                    <svg class="size-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M4 10h12m0 0-4.5-4.5M16 10l-4.5 4.5" />
                    </svg>
                </a>
            </div>
        </div>
    </div>
</article>
