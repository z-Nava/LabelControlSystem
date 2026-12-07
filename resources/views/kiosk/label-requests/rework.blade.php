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
    <form method="POST" action="{{ route($prefix.'.rework.store', $source->id) }}" data-po-url="{{ route($prefix.'.rework.po_destinations') }}" data-lookup-url="{{ route($prefix.'.lookup_job') }}" id="reworkForm" class="space-y-4">
        @csrf
        <section class="kiosk-label-panel">
            <h2 class="kiosk-label-heading">¿Qué etiquetas necesitas retrabajar?</h2>
            <p class="mt-1 text-sm text-slate-600">Para Rating y Serial, usa esta requisición cuando necesites folios nuevos. Si entregas una etiqueta dañada para reemplazarla con el mismo folio, llévala a Label Room.</p>
            <div class="mt-3 space-y-3">
                @foreach($options as $id => $option)
                    @php
                        $task = $option->task;
                        $key = 'details.'.$id;
                        $checked = ! $option->unavailable && $selected->contains($id);
                    @endphp
                    <div @class(['rounded-xl border p-3', 'border-amber-300 bg-amber-50' => $task->label_type === 'shipping', 'border-slate-200' => $task->label_type !== 'shipping'])>
                        <label class="flex min-h-11 cursor-pointer items-center gap-3">
                            <input type="checkbox" name="selected[]" value="{{ $id }}" data-jobs="{{ collect($task->jobs)->pluck('job_number')->toJson() }}" aria-controls="task{{ $id }}" @disabled($option->unavailable) @checked($checked) class="size-5 accent-red-600" />
                            <span>
                                <strong>{{ $option->serial ? 'Rating + Serial' : ucfirst($task->label_type) }}</strong>
                                <span class="block break-words text-sm text-slate-700">{{ $option->serial ? 'NP Rating' : 'NP' }} {{ $task->part_number }} @if($option->serial) · NP Serial {{ $option->serial->part_number }} @endif</span>
                                <span class="block break-words text-sm text-slate-700">Job {{ collect($task->jobs)->pluck('job_number')->implode(', ') }} @if(count($task->jobs) === 1 && filled($task->jobs[0]['model'] ?? null)) · Modelo {{ $task->jobs[0]['model'] }} @endif · Cantidad original {{ $option->quantity() }}</span>
                                @if($option->unavailable)<span class="block text-sm font-medium">{{ $option->unavailable }}</span>@endif
                            </span>
                        </label>
                        <fieldset id="task{{ $id }}" class="mt-3 space-y-3 border-t border-slate-200 pt-3" @disabled(!$checked) @if(!$checked) hidden @endif>
                            <label class="kiosk-label-caption block sm:max-w-xs">{{ $option->serial ? 'Cantidad de juegos' : 'Cantidad de etiquetas' }}
                                @php($maxQuantity = $task->label_type === 'inner' ? min($option->quantity(), \App\Models\LabelRequest::MAX_INNER_QUANTITY) : $option->quantity())
                                <input name="details[{{ $id }}][quantity]" type="number" min="1" max="{{ $maxQuantity }}" value="{{ old($key.'.quantity', $maxQuantity) }}" required class="kiosk-label-field" />
                            </label>
                            @foreach($task->jobs as $i => $job)
                                <div>
                                    @if($lpk)<p class="mb-1 text-sm font-semibold">Job {{ $job['job_number'] }}</p>@endif
                                    <div class="grid gap-2 sm:grid-cols-3">
                                        <label class="kiosk-label-caption">Modelo
                                            <input name="details[{{ $id }}][jobs][{{ $i }}][model]" value="{{ old($key.'.jobs.'.$i.'.model', $job['model'] ?? $task->model) }}" maxlength="80" class="kiosk-label-field" />
                                        </label>
                                        @if($lpk)
                                            @include('kiosk.label-requests.rework-po', [
                                                'poName' => "details[{$id}][jobs][{$i}][po_number]", 'poKey' => "{$key}.jobs.{$i}.po_number",
                                                'destinationName' => "details[{$id}][jobs][{$i}][destination]", 'destinationKey' => "{$key}.jobs.{$i}.destination",
                                                'originalPo' => $job['po_number'] ?? $task->po_number, 'originalDestination' => $job['destination'] ?? $task->destination,
                                                'hintId' => "po-hint-{$id}-{$i}",
                                            ])
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </fieldset>
                    </div>
                @endforeach
            </div>
            @unless($lpk)
                <div class="mt-4">
                    @include('kiosk.label-requests.rework-po', [
                        'poName' => 'po_number', 'poKey' => 'po_number', 'destinationName' => 'destination', 'destinationKey' => 'destination',
                        'originalPo' => $source->po_number, 'originalDestination' => $source->destination, 'hintId' => 'po-hint',
                    ])
                </div>
            @endunless
        </section>
        @include('kiosk.partials.label-operation', ['defaultShift' => $source->shift_id])
        <section class="kiosk-label-panel space-y-3">
            <label class="kiosk-label-caption">Motivo del retrabajo
                <textarea name="rework_reason" minlength="10" maxlength="2000" required rows="2" placeholder="Describe qué se debe corregir o reponer" class="kiosk-label-field">{{ old('rework_reason') }}</textarea>
            </label>
            <label class="kiosk-label-caption">Notas para Label Room (opcional)
                <textarea name="notes" maxlength="1000" rows="2" class="kiosk-label-field">{{ old('notes', $source->notes) }}</textarea>
            </label>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-600" id="selectionCount" aria-live="polite"></p>
                <button type="submit" @disabled(! $options->contains(fn ($option) => $option->unavailable === null)) class="min-h-12 rounded-xl bg-red-600 px-6 py-3 font-semibold text-white hover:bg-red-700 disabled:bg-slate-500">Enviar retrabajo</button>
            </div>
        </section>
    </form>
</div>
@endsection

@push('scripts')
@vite('resources/js/pages/kiosk-label-rework.js')
@endpush
