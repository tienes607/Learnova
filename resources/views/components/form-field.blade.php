@props(['name', 'label', 'required' => false, 'hint' => null])

<div {{ $attributes }}>
    <label for="{{ $name }}" class="mb-2 block text-sm font-semibold text-ink">
        {{ $label }} @if ($required)<span aria-hidden="true">*</span>@endif
    </label>
    {{ $slot }}
    @if ($hint)<p id="{{ $name }}-hint" class="mt-2 text-xs leading-5 text-muted">{{ $hint }}</p>@endif
    @error($name)<p id="{{ $name }}-error" class="mt-2 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
</div>
