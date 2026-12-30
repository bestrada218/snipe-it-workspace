/**
 * Loads the export libraries the first time someone exports a table, instead
 * of on every page that shows one. PDF needs jsPDF and its Unicode fonts,
 * which are most of the weight; the other formats do not.
 *
 * The addresses (with their version) come from the script tag, see
 * resources/views/partials/bootstrap-table-scripts.blade.php.
 */
(function ($) {
    'use strict';

    var sources = document.currentScript.dataset;
    var pending = {};

    function load(name) {
        pending[name] = pending[name] || $.ajax({
            url: sources[name],
            dataType: 'script',
            cache: true
        }).fail(function () {
            // Allow another try, for example after a dropped connection.
            delete pending[name];
        });

        return pending[name];
    }

    $.BootstrapTable = class extends $.BootstrapTable {
        exportTable(options) {
            var type = options && options.type;
            var ready = load('exportLibrary');

            if (type === 'pdf') {
                ready = $.when(ready, load('exportPdfLibrary'));
            }

            ready.done(() => super.exportTable(options)).fail(function () {
                window.alert(sources.exportError);
            });
        }
    };
})(jQuery);
