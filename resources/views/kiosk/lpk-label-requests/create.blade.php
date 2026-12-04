@extends('layouts.kiosk', ['title' => 'Requisición de etiquetas LPK', 'mainClass' => 'max-w-6xl'])

@section('content')
<div class="space-y-4">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Requisición de etiquetas LPK</h1>
        <nav class="flex flex-wrap items-center gap-2" aria-label="Acciones de requisición">
            <a href="{{ route('kiosk.lpk_label_requests.rework') }}" class="kiosk-label-primary">Solicitar retrabajo</a>
            <a href="{{ route('kiosk.dashboard') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 font-semibold text-slate-700 underline underline-offset-4 hover:bg-white">Volver al menú</a>
        </nav>
    </header>

    @include('kiosk.partials.form-errors')

    <form id="kioskLpkLabelRequestCreate" class="space-y-4"
          data-lookup-url="{{ route('kiosk.lpk_label_requests.lookup_job') }}"
          method="POST" action="{{ route('kiosk.lpk_label_requests.store') }}">
        @csrf
        @include('kiosk.partials.label-operation', ['lineTypes' => $lines->pluck('line_type')->filter()->unique()->sort()])

        <section class="kiosk-label-panel" aria-labelledby="productionHeading">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 id="productionHeading" class="kiosk-label-heading">Rating, Serial e Inner</h2>
                    <p class="mt-1 text-sm text-slate-600">Agrupa los Jobs por tipo y número de parte (NP). Si pides Serial, captura la cantidad en Rating para ese Job y modelo.</p>
                </div>
                <button id="addLpkLabelGroup" type="button" class="kiosk-label-secondary">Agregar grupo de etiquetas</button>
            </div>
            <div id="lpkLabelGroups" class="space-y-3 empty:hidden [&:not(:empty)]:mt-4">
                @foreach(old('lpk_label_groups', session()->hasOldInput() ? [] : [['label_type' => 'rating']]) as $group)
                    @include('kiosk.lpk-label-requests.group', ['shipping' => false])
                @endforeach
            </div>
            <p id="lpkCatalogMarketHint" class="mt-2 text-sm text-slate-600 empty:hidden"></p>
            <div id="lpkReservationSummary" hidden class="mt-3 border-t border-slate-200 pt-3 text-sm">
                <p id="lpkReservationHeading" class="font-semibold">Saldo por Job · se descuenta la cantidad mayor</p>
                <p id="lpkPreviewReservations" class="mt-1 whitespace-pre-line break-words text-slate-700"></p>
            </div>
        </section>

        <fieldset id="lpkShippingFields" class="kiosk-label-panel min-w-0 border-amber-200 bg-amber-50" aria-labelledby="shippingHeading">
            <h2 id="shippingHeading" class="kiosk-label-heading">Shipping LPK (opcional)</h2>
            <p class="mt-1 text-sm text-slate-600">Todos los Jobs comparten un solo NP y la cantidad total de etiquetas.</p>
            <div class="mt-4">
                @include('kiosk.lpk-label-requests.group', ['shipping' => true, 'group' => old('lpk_shipping_groups.0', [])])
            </div>
        </fieldset>

        <div class="kiosk-label-panel">
            <label for="notes" class="kiosk-label-caption">Notas para Label Room (opcional)</label>
            <textarea id="notes" name="notes" rows="2" maxlength="1000" class="kiosk-label-field">{{ old('notes') }}</textarea>
            <div class="mt-4 flex justify-end">
                <button type="submit" class="min-h-12 w-full rounded-xl bg-red-600 px-6 py-3 font-semibold text-white hover:bg-red-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600 sm:w-auto">Revisar requisición LPK</button>
            </div>
        </div>
    </form>
</div>

<template id="lpkLabelGroupTemplate">
    @include('kiosk.lpk-label-requests.group', ['group' => [], 'shipping' => false])
</template>
@foreach(['Label' => false, 'Shipping' => true] as $prefix => $shipping)
    <template id="lpk{{ $prefix }}ItemTemplate">
        @include('kiosk.lpk-label-requests.job', ['item' => [], 'shipping' => $shipping])
    </template>
@endforeach
@endsection

@push('scripts')
    @vite('resources/js/pages/kiosk-lpk-label-requests-create.js')
@endpush
