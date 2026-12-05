@props([
    'text' => '',
    'limit' => 160,
    'textClass' => 'text-sm text-slate-600 leading-relaxed',
    'buttonClass' => 'text-emerald-600 hover:text-emerald-700 font-bold text-xs ml-1 focus:outline-none underline-offset-2 hover:underline',
])

@php
    $fullText = trim((string) $text);
    $needsTruncation = mb_strlen($fullText) > (int) $limit;
    $shortText = $needsTruncation ? rtrim(mb_substr($fullText, 0, (int) $limit)) . '...' : $fullText;
@endphp

@if($needsTruncation)
    <div x-data="{ expanded: false }" {{ $attributes->merge(['class' => 'inline']) }}>
        <p class="{{ $textClass }} whitespace-pre-line">
            <span x-show="!expanded">{{ $shortText }}</span>
            <span x-show="expanded" x-cloak>{{ $fullText }}</span>
            <button type="button" @click.stop="expanded = !expanded" class="{{ $buttonClass }}">
                <span x-text="expanded ? 'See less' : 'See more...'">See more...</span>
            </button>
        </p>
    </div>
@else
    <p {{ $attributes->merge(['class' => $textClass . ' whitespace-pre-line']) }}>{{ $fullText }}</p>
@endif
