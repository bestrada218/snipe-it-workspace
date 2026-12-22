{{-- What is missing to complete an item added in bulk. The list follows the
     chosen model, and each missing field is marked in the form. --}}
<section class="pending-details" data-pending-details
    data-details="{{ json_encode(\App\Services\FixedAssetBatch::requiredDetails(old('model_id', $item->model_id))) }}"
    data-url="{{ route('hardware.required_details', $item) }}"
    data-missing="{{ trans('asset-batch.missing') }}" data-ready="{{ trans('asset-batch.ready') }}"
    data-title="{{ trans('asset-batch.to_complete') }}" data-title-ready="{{ trans('asset-batch.all_ready') }}">
    <h3 aria-live="polite">{{ trans('asset-batch.to_complete') }}</h3>
    <ul></ul>
    <p data-choose-model>{{ trans('asset-batch.model_may_ask') }}</p>
    <p>{{ trans('asset-batch.save_partial') }}</p>
</section>

@push('js')
    <script nonce="{{ csrf_token() }}">
        $(function () {
            const box = document.querySelector('[data-pending-details]');
            const form = box.closest('form');
            const list = box.querySelector('ul');
            const model = form.querySelector('[name="model_id"]');
            let details = JSON.parse(box.dataset.details);

            const inputs = name => [...form.querySelectorAll('[name="' + name + '"], [name="' + name + '[]"]')];
            const isFilled = name => inputs(name).some(input => ['checkbox', 'radio'].includes(input.type) ? input.checked : input.value.trim() !== '');

            function goTo(name) {
                const input = inputs(name)[0];
                if (!input) {
                    return;
                }
                input.closest('.form-group').scrollIntoView({block: 'center', behavior: 'smooth'});
                if (input === model) {
                    $(model).select2('open');
                } else {
                    input.focus({preventScroll: true});
                }
            }

            function refresh() {
                form.querySelectorAll('.is-needed, .is-ready').forEach(group => group.classList.remove('is-needed', 'is-ready'));
                form.querySelectorAll('.needed-badge').forEach(badge => badge.remove());

                list.replaceChildren(...details.map(detail => {
                    const done = isFilled(detail.input);
                    inputs(detail.input).forEach(input => {
                        // Saving without it is fine: the item stays pending.
                        input.required = false;
                        input.removeAttribute('aria-required');
                    });
                    const group = inputs(detail.input)[0]?.closest('.form-group');
                    if (group) {
                        group.classList.add(done ? 'is-ready' : 'is-needed');
                        const badge = document.createElement('span');
                        badge.className = 'needed-badge';
                        badge.textContent = done ? box.dataset.ready : box.dataset.missing;
                        group.querySelector('label').append(' ', badge);
                    }

                    const entry = document.createElement('li');
                    entry.className = done ? 'is-ready' : 'is-needed';
                    const link = document.createElement('button');
                    link.type = 'button';
                    link.textContent = detail.label;
                    link.addEventListener('click', () => goTo(detail.input));
                    const state = document.createElement('span');
                    state.textContent = done ? box.dataset.ready : box.dataset.missing;
                    entry.append(link, state);

                    return entry;
                }));

                const ready = !list.querySelector('.is-needed');
                box.classList.toggle('is-ready', ready);
                box.querySelector('h3').textContent = ready ? box.dataset.titleReady : box.dataset.title;
                box.querySelector('[data-choose-model]').hidden = model.value !== '';
            }

            async function askModel() {
                const chosen = model.value;
                try {
                    const response = await fetch(box.dataset.url + '?model_id=' + encodeURIComponent(chosen), {headers: {'Accept': 'application/json'}});
                    if (response.ok && model.value === chosen) {
                        details = await response.json();
                    }
                } catch (error) {
                    // The server checks it again when saving.
                }
                refresh();
            }

            form.classList.add('is-completing');
            $(form).on('input change', refresh);
            $(model).on('change', askModel);
            // The fields of the chosen model arrive after it.
            $(document).on('ajaxComplete', refresh);
            refresh();
        });
    </script>
@endpush
