@extends('layouts.student', ['title' => 'Khóa học không khả dụng', 'activeNav' => 'catalog'])

@section('content')
    <section class="mx-auto max-w-xl px-4 py-16 text-center">
        <h1 class="font-heading text-heading-3">Khóa học đã hết hạn hoặc không khả dụng.</h1>
        <a class="learnova-primary mt-6" href="{{ route('catalog.index') }}">Khám phá khóa học khác</a>
    </section>
@endsection
