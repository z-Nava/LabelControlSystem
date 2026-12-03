<div class="grid gap-2 sm:col-span-2 sm:grid-cols-2" data-po-fields>
    <label class="kiosk-label-caption">{{ $lpk ? 'PO' : 'PO del Job' }}
        <input data-po data-original="{{ $originalPo }}" name="{{ $poName }}" value="{{ old($poKey, $originalPo) }}" maxlength="80" class="kiosk-label-field" />
    </label>
    <label class="kiosk-label-caption">{{ $lpk ? 'Destino' : 'Destino del Job' }}
        <input data-destination data-original="{{ $originalDestination }}" name="{{ $destinationName }}" value="{{ old($destinationKey, $originalDestination) }}" maxlength="80" aria-describedby="{{ $hintId }}" class="kiosk-label-field" />
    </label>
    <div class="sm:col-span-2">
        <p id="{{ $hintId }}" data-po-status role="status" class="text-sm text-slate-700"></p>
        <div data-po-choices class="flex flex-wrap gap-2"></div>
    </div>
</div>
