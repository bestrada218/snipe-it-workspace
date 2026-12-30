{{-- Table library. The export libraries are only downloaded when someone exports. --}}
<script src="{{ url(mix('js/dist/bootstrap-table.js')) }}"
        data-export-library="{{ url(mix('js/dist/table-export.js')) }}"
        data-export-pdf-library="{{ url(mix('js/dist/table-export-pdf.js')) }}"
        data-export-error="{{ trans('general.export_library_failed') }}"></script>
<script src="{{ url(mix('js/dist/bootstrap-table-locale-all.min.js')) }}"></script>

<!-- load english again here, even though it's in the all.js file, because if BS table doesn't have the translation, it otherwise defaults to chinese. See https://bootstrap-table.com/docs/api/table-options/#locale -->
<script src="{{ url(mix('js/dist/bootstrap-table-en-US.min.js')) }}"></script>
