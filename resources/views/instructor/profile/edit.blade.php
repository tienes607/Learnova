@extends('layouts.instructor', [
    'title' => 'Cài đặt tài khoản',
    'heading' => 'Cài đặt tài khoản',
    'activeNav' => 'profile',
])

@section('content')
    <div class="max-w-3xl">
        <x-account.settings :user="$user" />
    </div>
@endsection
