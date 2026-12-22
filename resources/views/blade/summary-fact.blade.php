{{-- One labelled value of a summary card. Nothing is shown without a value.
     copy_what adds a button to copy it. --}}
@props(['label', 'copy_what' => null])

@php($content = trim((string) $slot))
@if (trim(strip_tags($content, '<img><input><a><i>')) !== '')
    <div>
        <dt>{{ $label }}</dt>
        <dd>
            @if ($copy_what)
                <x-copy-to-clipboard :copy_what="$copy_what">{!! $content !!}</x-copy-to-clipboard>
            @else
                {!! $content !!}
            @endif
        </dd>
    </div>
@endif
