{{-- Named actions beside the title of the asset page. --}}
<div class="page-actions hidden-print">
    @if ($asset->deleted_at == '')
        <form method="POST" action="{{ route('hardware.bulkedit.show') }}" target="_blank">
            @csrf
            <input type="hidden" name="bulk_actions" value="labels">
            <input type="hidden" name="ids[{{ $asset->id }}]" value="{{ $asset->id }}">
            <button class="btn btn-default" @disabled(! $asset->model)>{{ trans('asset-page.print_label') }}</button>
        </form>
        @can('update', $asset)
            <a class="btn btn-default" href="{{ route('hardware.edit', $asset) }}">{{ trans('general.update') }}</a>
        @endcan
    @endif

    @if (! $asset->assignedTo && Gate::allows('checkout', $asset))
        @if ($asset->showCheckoutButton($asset) == 'show-active')
            <a class="btn btn-primary" href="{{ route('hardware.checkout.create', $asset->id) }}">{{ trans('general.checkout') }}</a>
        @elseif ($asset->showCheckoutButton($asset) == 'show-disabled')
            <span data-tooltip="true" title="{{ trans('admin/hardware/general.undeployable_tooltip') }}"><button type="button" class="btn btn-default" disabled>{{ trans('general.checkout') }}</button></span>
        @endif
    @elseif (! $asset->hasOrphanedAssignment() && Gate::allows('checkin', $asset) && $asset->showCheckinButton($asset) == 'show-active')
        <a class="btn btn-primary" href="{{ route('hardware.checkin.create', $asset->id) }}">{{ trans('general.checkin') }}</a>
    @endif

    <div class="btn-group">
        <button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" title="{{ trans('asset-page.more_actions') }}" aria-label="{{ trans('asset-page.more_actions') }}">
            <i class="fas fa-ellipsis-v" aria-hidden="true"></i>
        </button>
        <ul class="dropdown-menu dropdown-menu-right">
            @if ($asset->deleted_at == '')
                @can('update', $asset)
                    <li><a href="#" data-toggle="modal" data-target="#createNoteModal"><x-icon type="note" class="fa-fw"/> {{ trans('general.add_note') }}</a></li>
                @endcan
                @can('files', $asset)
                    <li><a href="#" data-toggle="modal" data-target="#uploadFileModal"><x-icon type="paperclip" class="fa-fw"/> {{ trans('general.upload_files') }}</a></li>
                @endcan
                @if ($asset->model && Gate::allows('audit', $asset))
                    <li><a href="{{ route('asset.audit.create', $asset->id) }}"><x-icon type="audit" class="fa-fw"/> {{ trans('general.audit') }}</a></li>
                @endif
            @endif
            @can('create', $asset)
                <li><a href="{{ route('clone/hardware', $asset->id) }}"><x-icon type="clone" class="fa-fw"/> {{ trans('general.clone') }}</a></li>
            @endcan
            @if ($asset->deleted_at == '')
                @if (Gate::allows('delete', $asset) && $asset->isDeletable())
                    @php($deleteTitle = $asset->assignedTo ? trans('general.checkin_and_delete') : trans('general.delete'))
                    <li role="separator" class="divider"></li>
                    <li><a href="{{ route('hardware.show', $asset) }}" class="delete-asset text-danger" data-toggle="modal" data-title="{{ $deleteTitle }}" data-content="{{ trans('general.sure_to_delete_var', ['item' => $asset->display_name]) }}" data-target="#dataConfirmModal" data-icon="fa fa-trash" onclick="return false;"><x-icon type="delete" class="fa-fw"/> {{ $deleteTitle }}</a></li>
                @endif
            @elseif (Gate::allows('update', $asset))
                <li>
                    <form method="POST" action="{{ route('restore/hardware', ['asset' => $asset->id]) }}">
                        @csrf
                        <button class="btn btn-link"><x-icon type="restore" class="fa-fw"/> {{ trans('general.restore') }}</button>
                    </form>
                </li>
            @endif
        </ul>
    </div>
</div>
