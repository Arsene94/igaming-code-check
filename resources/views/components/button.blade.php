@props([
    'variant' => 'primary',
    'size' => 'md',
    'type' => 'button',
])

@php
    $baseClasses = 'inline-flex items-center justify-center gap-2 rounded-sm border leading-normal transition-colors duration-200 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF4433] disabled:opacity-50 disabled:pointer-events-none';

    $variantClasses = [
        'primary' => 'bg-[#1B1B18] text-white border-black hover:bg-black hover:border-black dark:bg-[#EEEEEC] dark:border-[#EEEEEC] dark:text-[#1C1C1A] dark:hover:bg-white dark:hover:border-white',
        'secondary' => 'bg-[#FDFDFC] text-[#1B1B18] border-[#19140035] hover:bg-[#F3F1EC] hover:border-[#1915014a] dark:bg-transparent dark:text-[#EDEDEC] dark:border-[#3E3E3A] dark:hover:border-[#62605b] dark:hover:bg-[#1f1f1d]',
    ];

    $sizeClasses = [
        'sm' => 'px-3 py-1 text-xs',
        'md' => 'px-5 py-1.5 text-sm',
        'lg' => 'px-6 py-2.5 text-base',
    ];

    $variantKey = is_string($variant) ? strtolower($variant) : $variant;
    $sizeKey = is_string($size) ? strtolower($size) : $size;

    $resolvedVariant = $variantClasses[$variantKey] ?? $variantClasses['primary'];
    $resolvedSize = $sizeClasses[$sizeKey] ?? $sizeClasses['md'];

    $classes = trim("$baseClasses $resolvedVariant $resolvedSize");
@endphp

@if ($attributes->has('href'))
    <a {{ $attributes->merge(['class' => $classes]) }}>
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        {{ $slot }}
    </button>
@endif
