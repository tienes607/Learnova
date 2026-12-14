@php
    $reportError = $errors->getBag('review-'.$review->id)->first('reason');
@endphp

@can('deleteOwn', $review)
    <details class="mt-2">
        <summary class="w-fit cursor-pointer rounded py-2 text-sm font-medium text-danger focus-visible:outline-danger">
            Xóa đánh giá của tôi
        </summary>
        <form method="post" action="{{ route('reviews.destroy', $review) }}"
              class="mt-1 flex flex-col gap-3 rounded-xl border border-line bg-canvas p-4">
            @csrf
            @method('DELETE')
            <p class="text-sm text-ink">Bạn có chắc muốn xóa đánh giá này? Bạn không thể hoàn tác sau khi xóa.</p>
            <button type="submit" class="btn min-h-11 self-start rounded-lg border-0 bg-danger px-5 text-sm font-semibold text-white">
                Xác nhận xóa
            </button>
        </form>
    </details>
@endcan

@if (session('reported_review_id') === $review->id)
    <p role="status" class="mt-3 text-sm font-medium text-success">Đã gửi báo cáo.</p>
@else
    <details class="mt-2" @if ($reportError) open @endif>
        <summary class="w-fit cursor-pointer rounded py-2 text-sm font-medium text-muted hover:text-brand focus-visible:outline-brand">
            Báo cáo đánh giá
        </summary>
        <form method="post" action="{{ route('reviews.reports.store', $review) }}"
              class="mt-1 flex flex-col gap-3 rounded-xl border border-line bg-canvas p-4">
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
