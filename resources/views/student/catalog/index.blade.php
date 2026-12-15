@extends('layouts.student', [
    'title' => 'Khám phá khóa học',
    'activeNav' => 'catalog',
])

@section('content')
    <livewire:student.catalog />
@endsection
