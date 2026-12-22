{{-- The way to XX-LL-KKK-PP tags, with what is already done. For superadministrators. --}}
@php
    $siteCount = \App\Services\AssetTagCodes::offered()->count();
    $oldTags = \App\Services\AssetTagMigration::pendingCount();
    $perLocation = \App\Services\AssetTagSequence::usesLocations();
    $moved = $siteCount > 0 && $oldTags === 0 && $perLocation;
    $steps = [
        [
            'name' => 'step_codes',
            'state' => $siteCount > 0 ? 'done' : 'next',
            'status' => $siteCount > 0 ? trans_choice('asset-tags.step_codes_done', $siteCount, ['count' => $siteCount]) : null,
            'route' => route('settings.asset_tag_codes.index'),
            'action' => $siteCount > 0 ? 'step_codes_edit' : 'step_codes_action',
        ],
        [
            'name' => 'step_move',
            'state' => $moved ? 'done' : ($siteCount > 0 ? 'next' : 'later'),
            'status' => $oldTags > 0 ? trans_choice('asset-tags.step_move_left', $oldTags, ['count' => $oldTags]) : trans('asset-tags.step_move_none'),
            'route' => $siteCount > 0 && $oldTags > 0 ? route('settings.asset_tag_migration.index') : null,
            'action' => 'step_move_action',
        ],
        [
            'name' => 'step_labels',
            'state' => $moved ? 'next' : 'later',
            'status' => null,
            'route' => $moved ? route('settings.asset_tag_migration.index') : null,
            'action' => 'step_labels',
        ],
    ];
@endphp

<p>{{ trans($moved ? 'asset-tags.steps_done' : ($perLocation ? 'asset-tags.old_format_help' : 'asset-tags.steps_intro')) }}</p>
<ol class="migration-steps">
    @foreach ($steps as $step)
        <li @class(['is-'.$step['state']])>
            <div>
                <strong>{{ trans('asset-tags.'.$step['name']) }}</strong>
                <span class="status-pill {{ ['done' => 'tone-ok', 'next' => 'tone-info', 'later' => ''][$step['state']] }}">{{ trans('asset-tags.step_state_'.$step['state']) }}</span>
                <p>{{ trans('asset-tags.'.$step['name'].'_help') }}</p>
                @if ($step['status'])
                    <p class="cell-sub">{{ $step['status'] }}</p>
                @endif
                @if ($step['route'])
                    <a class="btn {{ $step['state'] === 'next' ? 'btn-primary' : 'btn-default' }}" href="{{ $step['route'] }}">{{ trans('asset-tags.'.$step['action']) }}</a>
                @endif
            </div>
        </li>
    @endforeach
</ol>
@if (! $perLocation && $siteCount > 0)
    <p class="help-block">{{ trans('asset-tags.only_new') }}
        @unless (request()->routeIs('settings.asset_tags.index'))
            <a href="{{ route('settings.asset_tags.index') }}">{{ trans('asset-tags.only_new_action') }}</a>
        @endunless
    </p>
@endif
