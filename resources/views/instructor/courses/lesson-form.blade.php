@extends('layouts.instructor', [
    'title' => $lesson !== null ? 'Chỉnh sửa bài học' : 'Thêm bài học mới',
    'heading' => $lesson !== null ? 'Chỉnh sửa bài học' : 'Thêm bài học mới',
    'activeNav' => 'courses',
    'breadcrumbs' => [
        ['label' => 'Không gian giảng viên'],
        ['label' => 'Nội dung & bài học', 'href' => route('instructor.courses.curriculum', $course)],
        ['label' => $lesson !== null ? 'Chỉnh sửa bài học' : 'Thêm bài học mới'],
    ],
])

@section('content')
    <livewire:instructor.lesson-editor :course="$course" :section="$section" :lesson="$lesson" />
@endsection
