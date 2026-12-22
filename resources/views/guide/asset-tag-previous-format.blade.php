<x-box :header="$title">
    <p><code class="tag-format">XX-KKK-PP[-TTT]</code></p>
    <p>{{ $intro ?? '' }} {{ trans('asset-tags.optional') }}</p>
    @include('guide.asset-tag-parts', ['parts' => array_merge(trans('asset-tags.parts'), ['PP' => trans('asset-tags.location_parts.PP')])])
    <ul>
        <li><code>HQ-001-LP-W11</code> — {{ trans('asset-tags.laptop_example') }}</li>
        <li><code>HQ-006-HS</code> — {{ trans('asset-tags.accessory_example') }}</li>
    </ul>
</x-box>
