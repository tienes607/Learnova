@php
    $reportError = $errors->getBag('review-'.$review->id)->first('reason');
@endphp

@can('deleteOwn', $review)
    <details class="mt-2">
        <summary class="w-fit cursor-pointer rounded-lg px-2 py-2 text-sm font-semibold text-danger transition-colors hover:bg-danger-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-danger">
            Xóa đánh giá của tôi
        </summary>
        <form method="post" action="{{ route('reviews.destroy', $review) }}"
              class="mt-2 flex flex-col gap-3 rounded-xl border border-danger/20 bg-danger-bg/50 p-4">
            @csrf
            @method('DELETE')
            <p class="text-sm text-ink">Bạn có chắc muốn xóa đánh giá này? Bạn không thể hoàn tác sau khi xóa.</p>
            <button type="submit" class="inline-flex min-h-11 self-start items-center justify-center rounded-lg border-0 bg-danger px-5 text-sm font-semibold text-white transition-colors hover:bg-danger/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-danger">
                Xác nhận xóa
            </button>
        </form>
    </details>
@endcan

@if (session('reported_review_id') === $review->id)
    <p role="status" class="mt-3 text-sm font-medium text-success">Đã gửi báo cáo.</p>
@else
    <details class="mt-2" @if ($reportError) open @endif>
        <summary class="w-fit cursor-pointer rounded-lg px-2 py-2 text-sm font-semibold text-muted transition-colors hover:bg-tint hover:text-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
            Báo cáo đánh giá
        </summary>
        <form method="post" action="{{ route('reviews.reports.store', $review) }}"
              class="mt-2 flex flex-col gap-3 rounded-xl border border-line bg-canvas p-4">
            @csrf
            <label for="reason-{{ $review->id }}" class="text-sm font-semibold text-ink">Lý do báo cáo</label>
            <textarea id="reason-{{ $review->id }}" name="reason" rows="3" required
                      placeholder="Mô tả nội dung bạn cho là vi phạm"
                      class="learnova-control"
                      @if ($reportError) aria-invalid="true" aria-describedby="reason-{{ $review->id }}-error" @endif
            >{{ $reportError && is_string(old('reason')) ? old('reason') : '' }}</textarea>
            @if ($reportError)
                <p id="reason-{{ $review->id }}-error" role="alert" class="text-sm text-danger">{{ $reportError }}</p>
            @endif
            <button type="submit" class="learnova-primary self-start">Gửi báo cáo</button>
        </form>
    </details>
@endif
