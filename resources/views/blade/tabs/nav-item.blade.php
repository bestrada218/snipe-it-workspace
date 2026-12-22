@props([
    'name' => null,
    'label' => null,
    'count' => 0,
    // Tabs show their name; the icons are still accepted because the pages that
    // come from Snipe-IT pass them.
    'icon' => null,
    'icon_style' => null,
    'tooltip' => null,
    'icon_type' => null,
])

<!-- start tab nav item -->
<li {{ $attributes->merge(['class' => 'snipetab']) }} role="presentation">


    <a href="#{{ $name ?? 'details' }}" data-toggle="tab" data-breadcrumb-label="{{ $label }}">

        {{ $label ?? $tooltip }}

        @if ($count > 0)
            <span class="badge">{{ number_format($count) }}</span>
        @endif

    </a>
</li>
<!-- end tab nav item -->