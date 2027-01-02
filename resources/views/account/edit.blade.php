@extends('layouts.student', [
    'title' => 'Cài đặt tài khoản',
    'activeNav' => 'profile',
])

@section('content')
    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 py-8 sm:px-6 sm:py-12">
        <h1 class="font-heading text-heading-2">Cài đặt tài khoản</h1>
        <x-account.settings :user="$user" />
    </div>
@endsection
