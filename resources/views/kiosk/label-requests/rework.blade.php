@php
    $lpk = $source->isLpk();
    $prefix = $lpk ? 'kiosk.lpk_label_requests' : 'kiosk.label_requests';
    $title = $lpk ? 'Retrabajo de etiquetas LPK' : 'Retrabajo de etiquetas';
    $selected = collect(old('selected', []));
@endphp
@extends('layouts.kiosk', ['title' => $title, 'mainClass' => 'max-w-5xl'])

@section('content')
<div class="space-y-4">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ $title }}</h1>
            <p class="mt-1 text-slate-700">Origen #{{ $source->id }} · {{ $source->request_date?->format('d/m/Y') }} · {{ $source->leader_name }}</p>
        </div>
        <a class="kiosk-label-secondary" href="{{ route($prefix.'.rework', ['q' => request()->query('q', $source->id)]) }}">Cambiar requisición</a>
    </header>
    @include('kiosk.partials.form-errors')
    <form method="POST" action="{{ route($prefix.'.rework.store', $source->id) }}" id="reworkForm" class="space-y-4">
        @csrf
        <section class="kiosk-label-panel">
            <h2 class="kiosk-label-heading">¿Qué etiquetas necesitas retrabajar?</h2>
            <p class="mt-1 text-sm text-slate-600">Marca las etiquetas impresas que necesitas y corrige sus datos.</p>
            <div class="mt-3 space-y-3">
                @foreach($source->workTasks as $task)
                    @php($key = 'details.'.$task->id)
                    <div @class(['rounded-xl border p-3', 'border-amber-300 bg-amber-50' => $task->label_type === 'shipping', 'border-slate-200' => $task->label_type !== 'shipping'])>
                        <label class="flex min-h-11 cursor-pointer items-center gap-3">
                            <input type="checkbox" name="selected[]" value="{{ $task->id }}" data-type="{{ $task->label_type }}" aria-controls="task{{ $task->id }}" @checked($selected->contains($task->id)) class="size-5 accent-red-600" />
                            <span>
                                <strong>{{ ucfirst($task->label_type) }} · NP {{ $task->part_number }}</strong>
                                <span class="block break-words text-sm text-slate-700">Job {{ collect($task->jobs)->pluck('job_number')->implode(', ') }} · Cantidad original {{ $task->quantity }}</span>
                                @if($task->model || ($task->label_type === 'serial' && $task->rating_part_number))
                                    <span class="block text-sm text-slate-700">
                                        @if($task->model) Modelo {{ $task->model }} @endif
                                        @if($task->label_type === 'serial' && $task->rating_part_number) · Rating de control {{ $task->rating_part_number }} @endif
                                    </span>
                                @endif
                            </span>
                        </label>
                        <fieldset id="task{{ $task->id }}" class="mt-3 space-y-3 border-t border-slate-200 pt-3" @disabled(!$selected->contains($task->id)) @if(!$selected->contains($task->id)) hidden @endif>
                            @if($lpk || $task->label_type === 'shipping')
                                <label class="kiosk-label-caption block sm:max-w-xs">Cantidad a retrabajar
                                    <input name="details[{{ $task->id }}][quantity]" type="number" min="1" max="{{ $task->quantity }}" value="{{ old($key.'.quantity', $task->quantity) }}" required class="kiosk-label-field" />
                                </label>
                            @endif
                            @foreach($task->jobs as $i => $job)
                                <div>
                                    @if($lpk)<p class="mb-1 text-sm font-semibold">Job {{ $job['job_number'] }}</p>@endif
                                    <div class="grid gap-2 sm:grid-cols-3">
                                        @foreach(['model' => 'Modelo', 'po_number' => 'PO', 'destination' => 'Destino'] as $field => $label)
                                            @continue($field !== 'model' && (!$lpk || ($field === 'destination' && $task->label_type !== 'shipping')))
                                            <label class="kiosk-label-caption">{{ $label }}
                                                <input name="details[{{ $task->id }}][jobs][{{ $i }}][{{ $field }}]" value="{{ old($key.'.jobs.'.$i.'.'.$field, $job[$field] ?? $task->{$field}) }}" maxlength="80" class="kiosk-label-field" />
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </fieldset>
                    </div>
                @endforeach
            </div>
            @unless($lpk)
                <div class="mt-4 grid gap-3 sm:grid-cols-3">
                    <fieldset id="productionQuantity" hidden disabled>
                        <label class="kiosk-label-caption">Cantidad por NP de Serial, Rating e Inner
                            <input type="number" name="quantity_requested" value="{{ old('quantity_requested', $source->quantity_requested) }}" min="1" required class="kiosk-label-field" />
                        </label>
                    </fieldset>
                    <label class="kiosk-label-caption">PO del Job
                        <input name="po_number" value="{{ old('po_number', $source->po_number) }}" maxlength="80" class="kiosk-label-field" />
                    </label>
                    <label class="kiosk-label-caption">Destino del Job
                        <input name="destination" value="{{ old('destination', $source->destination) }}" maxlength="80" class="kiosk-label-field" />
                    </label>
                </div>
            @endunless
        </section>
        @include('kiosk.partials.label-operation', ['hideLineFilter' => true, 'defaultLine' => $source->line_id, 'defaultShift' => $source->shift_id])
        <section class="kiosk-label-panel space-y-3">
            <label class="kiosk-label-caption">Motivo del retrabajo
                <textarea name="rework_reason" minlength="10" maxlength="2000" required rows="2" placeholder="Describe qué se debe corregir o reponer" class="kiosk-label-field">{{ old('rework_reason') }}</textarea>
            </label>
            <label class="kiosk-label-caption">Notas para Label Room (opcional)
                <textarea name="notes" maxlength="1000" rows="2" class="kiosk-label-field">{{ old('notes', $source->notes) }}</textarea>
            </label>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-600" id="selectionCount" aria-live="polite"></p>
                <button type="submit" class="min-h-12 rounded-xl bg-red-600 px-6 py-3 font-semibold text-white hover:bg-red-700">Enviar retrabajo</button>
            </div>
        </section>
    </form>
</div>
@endsection

@push('scripts')
<script>
    const reworkForm = document.getElementById('reworkForm');
    const choices = Array.from(reworkForm.querySelectorAll('[name="selected[]"]'));
    function updateSelection() {
        const selected = choices.filter(choice => choice.checked);
        for (const choice of choices) {
            const fields = document.getElementById(choice.getAttribute('aria-controls'));
            fields.disabled = fields.hidden = !choice.checked;
        }
        const quantity = document.getElementById('productionQuantity');
        if (quantity) quantity.disabled = quantity.hidden = !selected.some(choice => choice.dataset.type !== 'shipping');
        document.getElementById('selectionCount').textContent = 'Renglones seleccionados: ' + selected.length;
        choices[0]?.setCustomValidity(selected.length ? '' : 'Selecciona una etiqueta para retrabajar.');
    }
    choices.forEach(choice => choice.addEventListener('change', updateSelection));
    updateSelection();
</script>
@endpush
