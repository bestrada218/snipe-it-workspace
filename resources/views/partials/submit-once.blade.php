{{-- Forms with data-submit-once cannot be sent twice by clicking again. The
     button comes back when the page is shown again, and after the seconds in
     the attribute if the page never moved on (a lost connection). --}}
@once
    @push('js')
        <script nonce="{{ csrf_token() }}">
            document.querySelectorAll('form[data-submit-once]').forEach(form => {
                const button = form.querySelector('button[type=submit]');
                const label = button.innerHTML;
                const restore = () => {
                    button.disabled = false;
                    button.innerHTML = label;
                };
                form.addEventListener('submit', () => {
                    button.disabled = true;
                    if (form.dataset.running) {
                        button.textContent = form.dataset.running;
                    }
                    if (form.dataset.submitOnce) {
                        setTimeout(restore, form.dataset.submitOnce * 1000);
                    }
                });
                window.addEventListener('pageshow', restore);
            });
        </script>
    @endpush
@endonce
