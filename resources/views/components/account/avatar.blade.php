@props(['user' => null, 'initials', 'src' => null])

@php
    $src ??= filled($user?->avatar) ? route('profile.avatar', ['v' => substr(md5($user->avatar), 0, 12)]) : null;
@endphp

<span {{ $attributes->class(['relative inline-flex shrink-0 items-center justify-center overflow-hidden rounded-full bg-tint font-heading font-semibold text-brand select-none']) }}>
    <span aria-hidden="true">{{ $initials }}</span>
    @if ($src !== null)
        <img
            src="{{ $src }}"
            alt=""
            class="absolute inset-0 size-full object-cover"
            onerror="this.remove()"
        >
    @endif
</span>
