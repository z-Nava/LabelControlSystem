<div class="{{ $type }}-part-number-row grid min-w-0 gap-2 rounded-lg border border-slate-200 bg-white p-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
    <input type="hidden" class="catalog-id" value="{{ $values['catalog_mapping_id'] ?? '' }}" />
    <label class="kiosk-label-caption">NP de {{ ucfirst($type) }}
        <input type="text" @if($rowIndex !== null) name="{{ $type }}_items[{{ $rowIndex }}][part_number]" @endif
               value="{{ $values['part_number'] ?? '' }}" maxlength="80" autocomplete="off" spellcheck="false" class="{{ $type }}-part-number-input kiosk-label-field" />
    </label>
    <label class="kiosk-label-caption">Modelo (opcional)
        <input type="text" @if($rowIndex !== null) name="{{ $type }}_items[{{ $rowIndex }}][model]" @endif
               value="{{ $values['model'] ?? '' }}" maxlength="80" class="mapped-model-input part-model-input kiosk-label-field" />
    </label>
    <button type="button" aria-label="Quitar esta fila de {{ ucfirst($type) }}" class="remove-{{ $type }}-part-number kiosk-label-secondary self-end">Quitar</button>
</div>
