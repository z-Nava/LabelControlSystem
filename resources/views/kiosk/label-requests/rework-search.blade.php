@php
    $lpk = $kind === \App\Models\LabelRequest::KIND_LPK;
    $prefix = $lpk ? 'kiosk.lpk_label_requests' : 'kiosk.label_requests';
    $title = $lpk ? 'Retrabajo de etiquetas LPK' : 'Retrabajo de etiquetas';
@endphp
@extends('layouts.kiosk', ['title' => $title, 'mainClass' => 'max-w-4xl'])

@section('content')
<div class="space-y-4">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold text-slate-900">{{ $title }}</h1>
        <a class="kiosk-label-primary" href="{{ route($prefix.'.create') }}">Volver a requisición nueva</a>
    </header>
    @include('kiosk.partials.form-errors')
    <form class="kiosk-label-panel" method="GET" action="{{ route($prefix.'.rework') }}">
        <label for="sourceSearch" class="kiosk-label-caption">Número de requisición o Job completo</label>
        <div class="flex flex-wrap items-end gap-3">
            <input id="sourceSearch" name="q" type="search" value="{{ $reference }}" required maxlength="40" autocomplete="off" class="kiosk-label-field min-w-0 flex-1" />
            <button class="kiosk-label-secondary" type="submit">Buscar</button>
        </div>
    </form>
    @if($results !== null)
        <section class="kiosk-label-panel" aria-labelledby="matches">
            <h2 id="matches" class="kiosk-label-heading">Requisiciones encontradas ({{ $results->total() }})</h2>
            @forelse($results as $result)
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 py-3">
                    <div>
                        <p class="font-semibold">Requisición #{{ $result->id }} · {{ $result->request_date?->format('d/m/Y') }}</p>
                        <p class="break-words text-sm text-slate-700">Job {{ $result->job_number }} · {{ implode(', ', $result->requestedLabelTypes()) }}</p>
                    </div>
                    <a class="kiosk-label-secondary" href="{{ route($prefix.'.rework.edit', ['source' => $result->id, 'q' => $reference]) }}" aria-label="Elegir etiquetas de la requisición {{ $result->id }}">Elegir etiquetas</a>
                </div>
            @empty
                <p class="mt-2 text-slate-700">No se encontró una requisición {{ $lpk ? 'LPK' : 'estándar' }} liberada con etiquetas impresas para esa referencia.</p>
            @endforelse
            {{ $results->links() }}
        </section>
    @endif
</div>
@endsection
