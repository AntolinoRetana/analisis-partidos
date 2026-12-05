@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'font-medium text-sm text-acento']) }}>
        {{ $status }}
    </div>
@endif
