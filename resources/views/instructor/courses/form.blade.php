@extends('layouts.instructor', [
    'title' => $course->exists ? 'Thông tin khóa học' : 'Tạo khóa học mới',
    'heading' => $course->exists ? $course->title : 'Tạo khóa học mới',
    'activeNav' => 'courses',
])

@section('page-actions')
    <button type="submit" form="course-form" class="learnova-primary">Lưu bản nháp</button>
@endsection

@section('content')
    <ol aria-label="Các bước xây dựng khóa học" class="mb-6 grid max-w-4xl gap-3 text-center text-sm font-semibold sm:grid-cols-3">
        <li aria-current="step" class="rounded-xl bg-brand px-4 py-4 text-white">1. Thông tin khóa học</li>
        <li aria-disabled="true" title="Chưa khả dụng" class="rounded-xl border border-line bg-surface px-4 py-4 text-muted">2. Nội dung &amp; bài học</li>
        <li aria-disabled="true" title="Chưa khả dụng" class="rounded-xl border border-line bg-surface px-4 py-4 text-muted">3. Kiểm tra &amp; xuất bản</li>
    </ol>

    @if (session('status'))
        <p role="status" class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm text-emerald-800">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <div role="alert" tabindex="-1" class="mb-6 rounded-xl border border-red-200 bg-red-50 p-5 text-sm text-red-800">
            <p class="font-semibold">Chưa lưu được bản nháp. Vui lòng kiểm tra thông tin bên dưới.</p>
            <ul class="mt-2 list-inside list-disc">
                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif

    <form id="course-form" method="POST" enctype="multipart/form-data" action="{{ $course->exists ? route('instructor.courses.update', $course) : route('instructor.courses.store') }}" class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_340px]">
        @csrf
        @if ($course->exists)
            @method('PUT')
            <input type="hidden" name="content_version" value="{{ old('content_version', $course->content_version) }}">
        @endif

        <section aria-labelledby="course-info-heading" class="min-w-0 rounded-panel border border-line bg-surface p-5 sm:p-6">
            <h2 id="course-info-heading" class="font-heading text-lg font-semibold">Thông tin cơ bản</h2>
            <p class="mt-1 text-xs leading-5 text-muted">Giúp học viên hiểu rõ giá trị khóa học. Các trường có * là bắt buộc.</p>
            <div class="mt-6 space-y-5">
                <x-form-field name="title" label="Tên khóa học" required>
                    <input id="title" name="title" value="{{ old('title', $course->title) }}" required maxlength="255" class="learnova-control" placeholder="Ví dụ: Tư duy thiết kế dành cho người mới" aria-invalid="{{ $errors->has('title') ? 'true' : 'false' }}" @error('title') aria-describedby="title-error" @enderror>
                </x-form-field>
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-form-field name="category_id" label="Danh mục" required>
                        <select id="category_id" name="category_id" required class="learnova-control" aria-invalid="{{ $errors->has('category_id') ? 'true' : 'false' }}" @error('category_id') aria-describedby="category_id-error" @enderror>
                            <option value="">Chọn danh mục</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected((string) old('category_id', $course->category_id) === (string) $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </x-form-field>
                    <x-form-field name="level" label="Cấp độ">
                        <select id="level" name="level" class="learnova-control" aria-invalid="{{ $errors->has('level') ? 'true' : 'false' }}" @error('level') aria-describedby="level-error" @enderror>
                            <option value="">Chưa chọn cấp độ</option>
                            @foreach (['beginner' => 'Cơ bản', 'intermediate' => 'Trung cấp', 'advanced' => 'Nâng cao'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('level', $course->level) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </x-form-field>
                    <x-form-field name="price" label="Giá bán (VNĐ)" required hint="Nhập số nguyên đồng. Nhập 0 cho khóa học miễn phí.">
                        <input id="price" name="price" type="text" inputmode="numeric" pattern="(?:0|[1-9][0-9]{0,16})" maxlength="17" required value="{{ old('price', $course->exists ? explode('.', $course->price)[0] : '0') }}" class="learnova-control" aria-invalid="{{ $errors->has('price') ? 'true' : 'false' }}" aria-describedby="price-hint{{ $errors->has('price') ? ' price-error' : '' }}">
                    </x-form-field>
                    <x-form-field name="sale_price" label="Giá ưu đãi (VNĐ)" hint="Để trống nếu không giảm giá; phải nhỏ hơn giá bán.">
                        <input id="sale_price" name="sale_price" type="text" inputmode="numeric" pattern="[1-9][0-9]{0,16}" maxlength="17" value="{{ old('sale_price', $course->sale_price === null ? '' : explode('.', $course->sale_price)[0]) }}" class="learnova-control" aria-invalid="{{ $errors->has('sale_price') ? 'true' : 'false' }}" aria-describedby="sale_price-hint{{ $errors->has('sale_price') ? ' sale_price-error' : '' }}">
                    </x-form-field>
                </div>
                @foreach ([
                    'short_description' => ['Mô tả ngắn', 2, 'Giới thiệu ngắn gọn nội dung khóa học.'],
                    'description' => ['Mô tả chi tiết', 5, 'Học viên sẽ khám phá điều gì trong khóa học này?'],
                    'objectives' => ['Mục tiêu học tập', 3, 'Kiến thức và kỹ năng học viên đạt được.'],
                    'prerequisites' => ['Yêu cầu đầu vào', 3, 'Kiến thức hoặc công cụ cần chuẩn bị.'],
                ] as $field => [$label, $rows, $placeholder])
                    <x-form-field :name="$field" :label="$label">
                        <textarea id="{{ $field }}" name="{{ $field }}" rows="{{ $rows }}" placeholder="{{ $placeholder }}" class="learnova-control resize-y" aria-invalid="{{ $errors->has($field) ? 'true' : 'false' }}" @error($field) aria-describedby="{{ $field }}-error" @enderror>{{ old($field, $course->{$field}) }}</textarea>
                    </x-form-field>
                @endforeach
                <button type="submit" class="learnova-primary">Lưu thông tin</button>
            </div>
        </section>

        <aside aria-labelledby="thumbnail-heading" class="min-w-0 rounded-panel border border-line bg-surface p-5 sm:p-6">
            <h2 id="thumbnail-heading" class="font-heading text-lg font-semibold">Ảnh đại diện khóa học</h2>
            <p id="thumbnail-hint" class="mt-1 text-xs leading-5 text-muted">JPG, PNG hoặc WebP · Tối đa {{ config('course-basic.thumbnail_max_kb') }} KiB</p>
            @if ($course->exists && $course->thumbnail)
                <img src="{{ route('instructor.courses.thumbnail', $course) }}" alt="Ảnh đại diện hiện tại của khóa học" class="mt-5 aspect-video w-full rounded-xl border border-line object-contain">
            @endif
            <div class="mt-5 rounded-xl border border-line bg-canvas p-5">
                <svg class="mb-3 size-6 text-brand" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 16V3m0 0L7 8m5-5 5 5M4 14v6h16v-6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <label for="thumbnail" class="block text-sm font-semibold">Chọn ảnh đại diện</label>
                <p class="mt-3 text-xs leading-5 text-muted">Ảnh mới được lưu cùng bản nháp. Để trống nếu muốn giữ ảnh hiện tại.</p>
                <input id="thumbnail" name="thumbnail" type="file" accept="image/jpeg,image/png,image/webp" class="mt-4 block w-full min-w-0 text-xs text-muted file:mr-3 file:cursor-pointer file:rounded-lg file:border file:border-line file:bg-surface file:px-4 file:py-3 file:font-semibold file:text-ink focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand" aria-invalid="{{ $errors->has('thumbnail') ? 'true' : 'false' }}" aria-describedby="thumbnail-hint{{ $errors->has('thumbnail') ? ' thumbnail-error' : '' }}">
                @error('thumbnail')<p id="thumbnail-error" role="alert" class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <p class="mt-4 rounded-xl bg-tint p-4 text-xs leading-5 text-brand">Chọn hình ảnh rõ nét, phù hợp chủ đề và không gây hiểu nhầm.</p>
        </aside>
    </form>
@endsection
