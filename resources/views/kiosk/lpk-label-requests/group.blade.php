@php($kind = $shipping ? 'shipping' : 'label')
<article @class(['lpk-'.$kind.'-group', 'kiosk-label-group', 'border-amber-200 bg-amber-100/50' => $shipping])>
    <div @class(['grid items-end gap-3 sm:grid-cols-2', 'lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]' => !$shipping])>
        @unless($shipping)
            <label class="kiosk-label-caption">Tipo de etiqueta
                <select data-field="label_type" required class="kiosk-label-field">
                    @foreach(['serial' => 'Serial', 'rating' => 'Rating', 'inner' => 'Inner'] as $value => $label)
                        <option value="{{ $value }}" @selected(($group['label_type'] ?? 'serial') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        @endunless
        <label class="kiosk-label-caption">{{ $shipping ? 'NP de Shipping' : 'NP del grupo' }}
            <input data-field="part_number" type="text" value="{{ $group['part_number'] ?? '' }}" maxlength="80" required placeholder="Se consulta con el Job" class="kiosk-label-field uppercase" />
        </label>
        @if($shipping)
            <label class="kiosk-label-caption">Total de etiquetas del grupo
                <input data-field="quantity" type="number" value="{{ $group['quantity'] ?? '' }}" min="1" max="100000" required class="kiosk-label-field" />
            </label>
        @endif
        @unless($shipping)
            <button type="button" class="remove-lpk-label-group kiosk-label-secondary justify-self-start">Quitar grupo</button>
        @endunless
    </div>
    <div data-items class="mt-3 space-y-3">
        @foreach(($group['items'] ?? [[]]) as $item)
            @include('kiosk.lpk-label-requests.job')
        @endforeach
    </div>
    <button type="button" class="add-lpk-{{ $kind }}-item kiosk-label-secondary mt-3">Agregar otro Job al grupo</button>
</article>
