@extends('layouts.kiosk', ['title' => 'Requisición de etiquetas', 'mainClass' => 'max-w-6xl'])

@section('content')
<div class="space-y-4">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Requisición de etiquetas</h1>
        <nav class="flex flex-wrap items-center gap-2" aria-label="Acciones de requisición">
            <a href="{{ route('kiosk.label_requests.rework') }}" class="kiosk-label-primary">Solicitar retrabajo</a>
            <a href="{{ route('kiosk.dashboard') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 font-semibold text-slate-700 underline underline-offset-4 hover:bg-white">Volver al menú</a>
        </nav>
    </header>

    @include('kiosk.partials.form-errors')

    <form id="kioskLabelRequestCreate" class="space-y-4"
          data-lookup-url="{{ route('kiosk.label_requests.lookup_job') }}"
          method="POST" action="{{ route('kiosk.label_requests.store') }}">
        @csrf
        @include('kiosk.partials.label-operation')

        <section class="kiosk-label-panel" aria-labelledby="jobHeading">
            <h2 id="jobHeading" class="kiosk-label-heading">Job y cantidad</h2>
            <div class="mt-3 grid gap-4 md:grid-cols-2">
                <div>
                    <label for="jobNumber" class="kiosk-label-caption">Job de Empaque</label>
                    <input id="jobNumber" type="text" name="job_number" value="{{ old('job_number') }}" maxlength="40" pattern="^[0-9A-Za-z\-]+$" placeholder="Número de Job" autocomplete="off" spellcheck="false" required aria-describedby="jobHint" class="kiosk-label-field uppercase" />
                    <p id="jobHint" class="mt-2 text-sm text-slate-600" role="status">Escribe el Job para consultar su disponibilidad.</p>
                </div>
                <div>
                    <label for="quantityRequested" class="kiosk-label-caption">Cantidad general del Job</label>
                    <input id="quantityRequested" type="number" name="quantity_requested" min="1" max="100000" value="{{ old('quantity_requested') }}" required aria-describedby="quantityAppliesTo quantityHint" class="kiosk-label-field" />
                    <p id="quantityAppliesTo" class="mt-1 text-sm text-slate-600">Aplica a cada NP de Serial y Rating.</p>
                    <p id="quantityHint" role="status" class="mt-1 text-sm empty:hidden"></p>
                </div>
            </div>
            <dl id="jobCapacitySummary" class="mt-3 hidden grid-cols-3 gap-3 rounded-lg bg-slate-50 px-3 py-2 text-sm">
                <div><dt class="text-slate-600">Total del Job</dt><dd id="jobQtyValue" class="font-semibold tabular-nums">—</dd></div>
                <div><dt class="text-slate-600">Ya solicitado</dt><dd id="reservedQuantityValue" class="font-semibold tabular-nums">—</dd></div>
                <div><dt class="font-semibold text-slate-800">Saldo al enviar</dt><dd id="availableQuantityValue" class="font-bold tabular-nums">—</dd></div>
            </dl>
            <div class="mt-4 grid gap-3 border-t border-slate-200 pt-3 sm:grid-cols-2 lg:grid-cols-4">
                <label class="kiosk-label-caption">Ensamble del Job
                    <input id="assemblyInfo" type="text" readonly placeholder="Desde Oracle" class="kiosk-label-field" />
                </label>
                <div>
                    <label for="modelInput" class="kiosk-label-caption">Modelo general (opcional)</label>
                    <input id="modelInput" type="text" name="model" value="{{ old('model') }}" maxlength="80" aria-describedby="modelMappingHint" class="mapped-model-input kiosk-label-field" />
                    <p id="modelMappingHint" class="mt-1 text-sm text-slate-600"></p>
                </div>
                <label class="kiosk-label-caption">PO
                    <input id="poNumber" type="text" name="po_number" value="{{ old('po_number') }}" maxlength="80" pattern="[A-Za-z0-9\-\/\s_]+" placeholder="Desde Oracle" class="kiosk-label-field" />
                </label>
                <label class="kiosk-label-caption">Destino
                    <input id="destination" type="text" name="destination" value="{{ old('destination') }}" maxlength="80" pattern="[A-Za-z0-9\-\/\s_]+" placeholder="Desde Oracle" class="kiosk-label-field" />
                </label>
            </div>
        </section>

        <section class="kiosk-label-panel space-y-4" aria-labelledby="labelsHeading">
            <fieldset>
                <legend id="labelsHeading" class="kiosk-label-heading">Etiquetas que necesitas</legend>
                <p id="typeHint" class="mt-1 text-sm text-slate-600">Selecciona uno o varios tipos.</p>
                <div class="mt-3 grid grid-cols-2 gap-2 md:grid-cols-4">
                    @foreach($labelTypes as $type)
                        <label data-label-type-card class="flex min-h-12 cursor-pointer items-center gap-3 rounded-xl border border-slate-200 px-3 py-2 font-semibold text-slate-800 focus-within:ring-2 focus-within:ring-red-600 aria-disabled:cursor-default">
                            <input id="{{ $type['id'] }}" type="checkbox" name="{{ $type['name'] }}" value="1" @checked(old($type['name'])) aria-describedby="typeHint" class="rounded accent-red-600" />
                            {{ $type['label'] }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            @foreach(['serial' => $serialItems, 'rating' => $ratingItems] as $type => $items)
                <div id="{{ $type }}Fields" @class(['kiosk-label-group', 'hidden' => !old('include_'.$type)])>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="font-bold text-slate-900">{{ ucfirst($type) }}</h3>
                        <button id="add{{ ucfirst($type) }}PartNumber" type="button" class="kiosk-label-secondary">Agregar otro NP de {{ ucfirst($type) }}</button>
                    </div>
                    <div id="{{ $type }}PartNumbers" class="mt-2 space-y-3">
                        @foreach($items as $index => $item)
                            @include('kiosk.label-requests.part-row', ['rowIndex' => $index, 'values' => $item])
                        @endforeach
                    </div>
                    <p id="{{ $type }}ItemsHint" class="mt-2 text-sm text-slate-600">{{ $type === 'serial' ? 'Un NP Serial puede tener distintos Ratings de control.' : 'Usa una fila por NP de Rating.' }}</p>
                </div>
                <template id="{{ $type }}PartNumberTemplate">
                    @include('kiosk.label-requests.part-row', ['rowIndex' => null, 'values' => []])
                </template>
            @endforeach

            <div id="innerFields" @class(['kiosk-label-group', 'hidden' => !old('include_inner')])>
                <h3 class="font-bold text-slate-900">Inner</h3>
                <p class="mt-1 text-sm text-slate-600">PO del Job: <span id="innerPoInfo">Pendiente</span></p>
                <input type="hidden" id="innerCatalogId" name="inner_catalog_mapping_id" value="{{ old('inner_catalog_mapping_id') }}" />
                <div class="mt-2 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <label class="kiosk-label-caption">Número de parte (NP)
                        <input id="innerPartNumber" type="text" name="inner_part_number" value="{{ old('inner_part_number') }}" maxlength="80" autocomplete="off" spellcheck="false" class="kiosk-label-field" />
                    </label>
                    <label class="kiosk-label-caption">Modelo (opcional)
                        <input id="innerModel" type="text" name="inner_model" value="{{ old('inner_model') }}" maxlength="80" class="mapped-model-input kiosk-label-field" />
                    </label>
                    <div>
                        <label for="innerQuantity" class="kiosk-label-caption">Cantidad de etiquetas Inner</label>
                        <input id="innerQuantity" type="number" name="inner_quantity" min="1" max="5000" value="{{ old('inner_quantity') }}" @disabled(!old('include_inner')) aria-describedby="innerQuantityHint" class="kiosk-label-field" />
                        <p id="innerQuantityHint" class="mt-1 text-sm text-slate-600">Independiente de la cantidad general; máximo 5,000.</p>
                    </div>
                </div>
            </div>

            <div id="shippingFields" @class(['kiosk-label-group', 'hidden' => !old('include_shipping')])>
                <h3 class="font-bold text-slate-900">Shipping</h3>
                <p class="mt-1 text-sm text-slate-600">PO del Job: <span id="shippingPoInfo">Pendiente</span></p>
                <input type="hidden" id="shippingCatalogId" name="shipping_catalog_mapping_id" value="{{ old('shipping_catalog_mapping_id') }}" />
                <div class="mt-2 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <label class="kiosk-label-caption">Número de parte (NP)
                        <input id="shippingPartNumber" type="text" name="shipping_part_number" value="{{ old('shipping_part_number') }}" maxlength="80" autocomplete="off" spellcheck="false" class="kiosk-label-field" />
                    </label>
                    <label class="kiosk-label-caption">Modelo (opcional)
                        <input id="shippingModel" type="text" name="shipping_model" value="{{ old('shipping_model') }}" maxlength="80" class="mapped-model-input kiosk-label-field" />
                    </label>
                    <div>
                        <label for="shippingQuantity" class="kiosk-label-caption">Cantidad de etiquetas Shipping</label>
                        <input id="shippingQuantity" type="number" name="shipping_quantity" min="1" max="100000" value="{{ old('shipping_quantity') }}" @disabled(!old('include_shipping')) aria-describedby="shippingQuantityHint" class="kiosk-label-field" />
                        <p id="shippingQuantityHint" class="mt-1 text-sm text-slate-600">Independiente de la cantidad general.</p>
                    </div>
                </div>
            </div>
        </section>

        <div class="kiosk-label-panel">
            <label for="notesInput" class="kiosk-label-caption">Notas para Label Room (opcional)</label>
            <textarea id="notesInput" name="notes" rows="2" maxlength="1000" class="kiosk-label-field">{{ old('notes') }}</textarea>
            <div class="mt-4 flex justify-end">
                <button type="submit" class="min-h-12 w-full rounded-xl bg-red-600 px-6 py-3 font-semibold text-white hover:bg-red-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600 sm:w-auto">Revisar requisición</button>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
    @vite('resources/js/pages/kiosk-label-requests-create.js')
@endpush
