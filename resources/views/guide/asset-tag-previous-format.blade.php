<x-box :header="$title">
    <p><code class="tag-format">XX-KKK-PP[-TTT]</code></p>
    <p>{{ $intro ?? '' }} {{ trans('asset-tags.optional') }}</p>
    @include('guide.asset-tag-parts', ['parts' => array_merge(trans('asset-tags.parts'), ['PP' => trans('asset-tags.location_parts.PP')])])
    <h3 class="tag-codes-heading">{{ trans('asset-tags.examples') }}</h3>
    <dl class="tag-examples">
        <dt><code>HQ-001-LP-W11</code></dt>
        <dd>{{ trans('asset-tags.laptop_example') }}</dd>
        <dt><code>HQ-006-HS</code></dt>
        <dd>{{ trans('asset-tags.accessory_example') }}</dd>
    </dl>
</x-box>
