@extends('layouts.app', ['title' => 'Dashboard Label Room'])

@section('content')
    <div class="bg-white rounded-2xl shadow p-6">
        <div class="border-b border-slate-200 pb-4">
            <h1 class="text-2xl font-semibold text-slate-900">Label Room</h1>
            <p class="text-slate-600 mt-1">
                Operación organizada por área para trabajar más rápido y con menos errores.
            </p>
        </div>

        <div class="mt-6 space-y-8">
            @if(auth()->user()->hasModuleAccess('master'))
                <section>
                    <div class="flex items-center gap-2 mb-3">
                        <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-red-100 text-red-700 text-sm">M</span>
                        <h2 class="text-lg font-semibold text-slate-900">Masters</h2>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                        <a href="{{ route('master_requests.create') }}"
                            class="rounded-2xl bg-slate-900 text-white p-6 hover:bg-slate-800 transition">
                            <div class="text-lg font-semibold">Nueva requisición Master</div>
                            <div class="text-sm opacity-90 mt-1">Crear folios, parciales y std pack</div>
                        </a>

                        <a href="{{ route('master_requests.index') }}"
                            class="rounded-2xl border p-6 hover:shadow transition">
                            <div class="flex items-center justify-between gap-3">
                                <div class="text-lg font-semibold">Requisiciones pendientes</div>
                                @include('dashboards.partials.pending-request-count', [
                                    'count' => $pendingRequestCounts['master'],
                                    'label' => 'requisiciones Master pendientes',
                                ])
                            </div>
                            <div class="text-sm text-slate-600 mt-1">Retomar impresión de requisiciones guardadas</div>
                        </a>

                        <a href="{{ route('master_reprints.search') }}"
                            class="rounded-2xl border p-6 hover:shadow transition">
                            <div class="text-lg font-semibold">Reimprimir / Retrabajo</div>
                            <div class="text-sm text-slate-600 mt-1">Vista general por job para hojas master</div>
                        </a>

                        @if(auth()->user()->hasModuleAccess('master_manual'))
                            <a href="{{ route('manual_master_requests.create') }}"
                                data-manual-master-entry
                                class="rounded-2xl border border-amber-300 bg-amber-50 p-6 text-amber-950 transition hover:border-amber-400 hover:shadow">
                                <div class="text-xs font-semibold uppercase tracking-wide text-amber-700">Flujo Master Manual</div>
                                <div class="mt-1 text-lg font-semibold">Master Manual</div>
                                <div class="mt-1 text-sm text-amber-800">Autocompleta desde Oracle y permite ajustar los datos operativos</div>
                            </a>
                        @endif
                    </div>
                </section>
            @endif

            @if(auth()->user()->hasModuleAccess('labels'))
                <section>
                    <div class="flex items-center gap-2 mb-3">
                        <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-blue-100 text-blue-700 text-sm">S</span>
                        <h2 class="text-lg font-semibold text-slate-900">Seriales y etiquetas</h2>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                        <a href="{{ route('label_requests.index') }}" class="rounded-2xl border p-6 hover:shadow transition">
                            <div class="flex items-center justify-between gap-3">
                                <div class="text-lg font-semibold text-slate-800">Requisiciones de etiquetas pendientes</div>
                                @include('dashboards.partials.pending-request-count', [
                                    'count' => $pendingRequestCounts['labels'],
                                    'label' => 'requisiciones de etiquetas pendientes',
                                ])
                            </div>
                            <div class="text-sm text-slate-600 mt-1">Consultar requisiciones y controlar su preparación y entrega</div>
                        </a>

                        <a href="{{ route('label_requests.weeks') }}" class="rounded-2xl border p-6 hover:shadow transition">
                            <div class="text-lg font-semibold text-slate-800">Periodos y folios</div>
                            <div class="text-sm text-slate-600 mt-1">Administrar consecutivos semanales o mensuales y consultar su historial</div>
                        </a>

                        <a href="{{ route('label_requests.jobs') }}" class="rounded-2xl border p-6 hover:shadow transition">
                            <div class="text-lg font-semibold text-slate-800">Concentrado JOB</div>
                            <div class="text-sm text-slate-600 mt-1">Consultar los trabajos terminados por fecha, línea y turno</div>
                        </a>

                        @if(config('services.rating_sso.enabled') && config('services.rating_sso.url') && strlen((string) config('services.rating_sso.secret')) >= 32)
                            <a href="{{ rtrim(config('services.rating_sso.url'), '/') }}/sso/start"
                                data-rating-sso-entry
                                class="rounded-2xl bg-red-600 p-6 text-left text-white hover:bg-red-700 transition">
                                <span class="block text-xs font-semibold uppercase tracking-wide">Solo planta 2</span>
                                <span class="mt-1 block text-lg font-semibold">Impresión de Rating y Seriales</span>
                            </a>
                        @else
                            <button type="button" disabled class="rounded-2xl bg-red-600 p-6 text-left text-white cursor-not-allowed">
                                <span class="block text-xs font-semibold uppercase tracking-wide">Solo planta 2</span>
                                <span class="mt-1 block text-lg font-semibold">Impresión de Rating y Seriales</span>
                                <span class="mt-1 block text-sm text-red-100">Próximamente</span>
                            </button>
                        @endif
                    </div>
                </section>
            @endif

            @if(auth()->user()->hasModuleAccess('dummy'))
                <section>
                    <div class="flex items-center gap-2 mb-3">
                        <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-indigo-100 text-indigo-700 text-sm">D</span>
                        <h2 class="text-lg font-semibold text-slate-900">Dummy QR</h2>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                        <a href="{{ route('dummy_requests.create') }}" class="rounded-2xl bg-slate-900 text-white p-6 hover:bg-slate-800 transition">
                            <div class="text-xs font-semibold uppercase tracking-wide opacity-80">Paso 1</div>
                            <div class="text-lg font-semibold mt-1">Nueva requisición Dummy QR</div>
                            <div class="text-sm opacity-90 mt-1">Genera lote de dummys con consecutivo único por Job</div>
                        </a>

                        <a href="{{ route('dummy_requests.index') }}" class="rounded-2xl border p-6 hover:shadow transition">
                            <div class="flex items-center justify-between gap-3">
                                <div class="text-lg font-semibold text-slate-800">Requisiciones Dummy QR pendientes</div>
                                @include('dashboards.partials.pending-request-count', [
                                    'count' => $pendingRequestCounts['dummy'],
                                    'label' => 'requisiciones Dummy QR pendientes',
                                ])
                            </div>
                            <div class="text-sm text-slate-600 mt-1">Atiende requisiciones y consulta rangos y estatus por job</div>
                        </a>

                        <a href="{{ route('dummy_reprints.search') }}" class="rounded-2xl border p-6 hover:shadow transition">
                            <div class="text-lg font-semibold text-slate-800">Reimpresión Dummy QR</div>
                            <div class="text-sm text-slate-600 mt-1">Selecciona 1 o varios dummys por requisición y revisa historial</div>
                        </a>
                    </div>
                </section>
            @endif

            @if(auth()->user()->hasModuleAccess('oracle'))
                <section>
                    <div class="flex items-center gap-2 mb-3">
                        <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 text-sm">O</span>
                        <h2 class="text-lg font-semibold text-slate-900">Oracle</h2>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                        <a href="{{ route('oracle_jobs.index') }}"
                            class="rounded-2xl bg-red-600 text-white p-6 hover:bg-red-500 transition">
                            <div class="font-semibold">Consultar Jobs</div>
                            <div class="text-sm opacity-90 mt-1">
                                Buscar jobs para requisiciones
                            </div>
                        </a>

                        <a href="{{ route('oracle_jobs.import_view') }}"
                            class="rounded-2xl border p-6 hover:shadow transition">
                            <div class="font-semibold">Cargar Excel Oracle</div>
                            <div class="text-sm opacity-90 mt-1">
                                Actualizar información de jobs
                            </div>
                        </a>
                    </div>
                </section>
            @endif

        </div>
    </div>
@endsection

@push('scripts')
    @vite('resources/js/pages/label-room-dashboard.js')
@endpush
