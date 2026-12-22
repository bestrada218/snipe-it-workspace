{{-- One labelled value of a summary card. Nothing is shown without a value. --}}
@props(['label'])

@php($content = trim((string) $slot))
@if (trim(strip_tags($content, '<img><input><a><i>')) !== '')
    <div>
        <dt>{{ $label }}</dt>
        <dd>{!! $content !!}</dd>
    </div>
@endif
