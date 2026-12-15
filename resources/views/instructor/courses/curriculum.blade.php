@extends('layouts.instructor', [
    'title' => 'Nội dung & bài học',
    'heading' => null,
    'activeNav' => 'courses',
    'breadcrumbs' => [
        ['label' => 'Không gian giảng viên'],
        ['label' => 'Nội dung & bài học'],
    ],
])

@section('content')
    <livewire:instructor.curriculum :course="$course" />
@endsection
