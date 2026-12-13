@extends('layouts.instructor', ['title' => 'Bản nháp đã thay đổi', 'heading' => 'Chưa thể lưu bản nháp', 'activeNav' => 'courses'])

@section('content')
    <section class="max-w-2xl rounded-panel border border-line bg-surface p-6 sm:p-8" aria-labelledby="conflict-heading">
        <p class="text-xs font-semibold tracking-wider text-brand">409 · XUNG ĐỘT PHIÊN BẢN</p>
        <h2 id="conflict-heading" class="mt-3 font-heading text-heading-3">Bản nháp đã thay đổi</h2>
        <p class="mt-4 leading-7 text-muted">Thay đổi của bạn chưa được lưu. Hãy sao chép nội dung cần giữ từ tab đang soạn, sau đó tải lại bản nháp mới nhất và kiểm tra trước khi lưu lại.</p>
        @if (request()->route('course') instanceof \App\Models\Course)
            <a href="{{ route('instructor.courses.edit', request()->route('course')) }}" class="learnova-primary mt-6">Tải lại bản nháp</a>
        @else
            <a href="{{ route('home') }}" class="learnova-primary mt-6">Về trang chủ</a>
        @endif
    </section>
@endsection
