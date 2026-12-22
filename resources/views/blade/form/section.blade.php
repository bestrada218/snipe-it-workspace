{{-- Optional part of a form, shown with its option in [data-form-sections]. --}}
@props(['name', 'open' => false])

<fieldset id="section-{{ $name }}" class="form-section" @if (! $open) hidden @endif>
    <legend>{{ trans('asset-form.sections.'.$name) }}</legend>
    {{ $slot }}
</fieldset>
