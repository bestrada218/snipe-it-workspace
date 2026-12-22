<table class="table">
    <thead>
        <tr>
            <th scope="col">{{ trans('asset-tags.segment') }}</th>
            <th scope="col">{{ trans('asset-tags.meaning') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($parts as $segment => $meaning)
            <tr>
                <th scope="row"><code>{{ $segment }}</code></th>
                <td>{{ $meaning }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
