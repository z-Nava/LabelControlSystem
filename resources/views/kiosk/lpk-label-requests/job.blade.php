<div class="lpk-{{ $shipping ? 'shipping' : 'label' }}-item rounded-xl border border-slate-200 bg-white p-3">
    <input type="hidden" data-field="catalog_mapping_id" value="{{ $item['catalog_mapping_id'] ?? '' }}" />
    <div class="grid items-start gap-3 sm:grid-cols-2 {{ $shipping ? 'lg:grid-cols-4' : 'lg:grid-cols-3' }}">
        <div>
            <label class="kiosk-label-caption">Job de producción
                <input data-field="job_number" type="text" value="{{ $item['job_number'] ?? '' }}" maxlength="40" pattern="^[0-9A-Za-z\-]+$" required autocomplete="off" spellcheck="false" class="lpk-job-input kiosk-label-field uppercase" />
            </label>
            <p data-job-status role="status" class="mt-1 text-sm text-slate-600"></p>
            @unless($shipping)
                <p data-job-po hidden class="mt-1 text-sm text-slate-700"></p>
            @endunless
        </div>
        <div>
            <label class="kiosk-label-caption">Modelo (opcional)
                <input data-field="model" type="text" value="{{ $item['model'] ?? '' }}" maxlength="80" placeholder="Desde el Job" class="lpk-model-input kiosk-label-field uppercase" />
            </label>
            <p data-model-status class="mt-1 text-sm text-slate-600 empty:hidden"></p>
        </div>
        @if($shipping)
            <label class="kiosk-label-caption">PO del Job
                <input data-field="po_number" type="text" value="{{ $item['po_number'] ?? '' }}" maxlength="80" class="kiosk-label-field uppercase" />
            </label>
            <label class="kiosk-label-caption">Destino
                <input data-field="destination" type="text" value="{{ $item['destination'] ?? '' }}" maxlength="80" class="kiosk-label-field uppercase" />
            </label>
        @else
            <div>
                <label class="kiosk-label-caption">Cantidad para este Job
                    <input data-field="quantity" type="number" value="{{ $item['quantity'] ?? '' }}" min="1" max="100000" {{ ($group['label_type'] ?? null) === 'serial' ? 'readonly' : 'required' }} class="lpk-item-quantity kiosk-label-field" />
                </label>
                <p data-quantity-balance role="status" class="mt-1 text-sm empty:hidden"></p>
                <p data-quantity-hint class="mt-1 text-sm text-slate-600 empty:hidden"></p>
            </div>
        @endif
    </div>
    <div data-relation-slot hidden></div>
    <button type="button" class="remove-lpk-{{ $shipping ? 'shipping' : 'label' }}-item kiosk-label-secondary mt-2">Quitar Job</button>
</div>
