@extends('layouts.app', ['title' => 'Detalle de requisición de etiquetas'])

@section('content')
<div class="mb-4">@include('label_requests.partials.admin-navigation')</div>
<div class="rounded-2xl bg-white p-6 shadow">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-semibold text-slate-900">Requisición{{ $labelRequest->isLpk() ? ' LPK' : '' }} #{{ $labelRequest->id }}</h1>
                @if($labelRequest->isLpk())
                    <span class="inline-flex rounded-full border border-amber-300 bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800">LPK</span>
                @endif
                @if($labelRequest->isLostLabelRework())
                    <span class="inline-flex rounded-full border border-amber-300 bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800">Retrabajo de etiquetas</span>
                @endif
                <span class="inline-flex rounded-full border px-3 py-1 text-xs font-semibold {{ $labelRequest->status_badge_classes }}">{{ $labelRequest->status_label }}</span>
            </div>
            <p class="mt-1 text-slate-600">{{ $labelRequest->line?->code }} · Turno {{ $labelRequest->shift?->code }} · {{ $labelRequest->request_date?->format('Y-m-d') }}</p>
        </div>

        <a href="{{ route('label_requests.index') }}" class="rounded-xl border px-4 py-2 text-sm hover:bg-slate-50">Volver al listado</a>
    </div>

    @if(session('success'))
        <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('success') }}</div>
    @endif

    @if($labelRequest->isLostLabelRework())
        <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950">
            <div class="font-semibold">Retrabajo de etiquetas · origen <a class="underline" href="{{ route('label_requests.show', $labelRequest->source_label_request_id) }}">requisición #{{ $labelRequest->source_label_request_id }}</a></div>
            <div class="mt-1">Turno que reporta: {{ $labelRequest->shift?->code ?: '—' }}. Motivo: {{ $labelRequest->rework_reason }}</div>
            <div class="mt-1">Serial y Rating reciben folios nuevos en el periodo autorizado por Label Room.</div>
        </div>
    @elseif($labelRequest->lostLabelReworks->isNotEmpty())
        <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm">
            <span class="font-semibold">Retrabajos vinculados:</span>
            @foreach($labelRequest->lostLabelReworks as $rework)
                <a class="ml-2 text-blue-700 underline" href="{{ route('label_requests.show', $rework) }}">#{{ $rework->id }}</a>
            @endforeach
        </div>
    @endif
    @if(session('error'))
        <div class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            <ul class="list-inside list-disc space-y-1">
                @foreach($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4">
        <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Acciones de la requisición</div>
        <div class="mt-3">
            @include('label_requests.partials.workflow-actions', ['labelRequest' => $labelRequest])
        </div>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
            <div class="text-xs uppercase tracking-wide text-slate-500">Solicitud</div>
            <div class="mt-1 font-semibold">{{ implode(' + ', $labelRequest->requestedLabelTypes()) ?: 'Sin tipo' }}</div>
            <div class="text-slate-700">{{ $labelRequest->isLostLabelRework() ? 'Cantidad de producción' : ($hasGroupedLpkDetails ? 'Reserva total por Jobs' : 'Cantidad general') }}: {{ number_format($labelRequest->quantity_requested) }}</div>
            @if(! $hasGroupedLpkDetails && $labelRequest->include_inner)
                <div class="text-slate-700">Cantidad Inner: {{ number_format(data_get(collect($labelRequest->requestedLabelLines())->firstWhere('type', 'Inner'), 'quantity', 0)) }}</div>
            @endif
            <div class="text-slate-700">{{ $hasGroupedLpkDetails ? 'Grupos Shipping' : 'Cantidad Shipping' }}: {{ $hasGroupedLpkDetails ? $labelRequest->lpkShippingGroups->count() : ($labelRequest->include_shipping ? number_format($labelRequest->shipping_quantity ?? $labelRequest->quantity_requested) : 'No requerida') }}</div>
            <div class="text-slate-700">
                Mercado / periodo serial:
                @if($labelRequest->serial_period_year !== null && $labelRequest->serial_period_number !== null)
                    {{ $labelRequest->serial_standard ?: 'Mercado histórico' }} · {{ \App\Support\SerialPeriods::display($labelRequest->serial_period_type ?: 'week', $labelRequest->serial_period_number) }} {{ $labelRequest->serial_period_year }}
                @elseif($labelRequest->released_at)
                    Ver detalle por etiqueta
                @else
                    Pendiente de autorización
                @endif
            </div>
            @if($labelRequest->control_year !== null && $labelRequest->control_week !== null)
                <div class="text-slate-700">Control operativo: {{ $labelRequest->control_year }} / Semana {{ $labelRequest->control_week }}</div>
            @endif
            <div class="text-slate-700">Solicita: {{ $labelRequest->requested_by_name }}</div>
        </div>

        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
            <div class="text-xs uppercase tracking-wide text-slate-500">Producción</div>
            @if($hasGroupedLpkDetails)
                <div class="mt-1 font-semibold">Jobs de producción: {{ $lpkProductionJobs->count() }}</div>
                <div class="break-words text-slate-700">{{ $lpkProductionJobs->implode(', ') ?: 'Sólo Shipping' }}</div>
                <div class="text-slate-700">Los Jobs Shipping son informativos.</div>
            @else
                <div class="mt-1 font-semibold">Job: {{ $labelRequest->job_number ?: '—' }}</div>
                <div class="text-slate-700">Assembly: {{ $labelRequest->oracleJob?->assembly ?: '—' }}</div>
                <div class="text-slate-700">{{ $labelRequest->isLpk() ? 'Ensamble final' : 'Modelo general' }}: {{ $labelRequest->model ?: '—' }}</div>
            @endif
            <div class="text-slate-700">Líder: {{ $labelRequest->leader_name }}</div>
        </div>

        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
            <div class="text-xs uppercase tracking-wide text-slate-500">Números de parte y folios</div>
            @if($hasGroupedLpkDetails)
                @foreach($labelRequest->lpkLabelGroups->sortBy(fn ($group) => $group->label_type === 'rating' ? 0 : 1) as $group)
                    <div class="{{ $loop->first ? 'mt-1' : '' }} text-slate-700">
                        @if($group->label_type === 'rating')
                            <strong>NP Rating: {{ $group->part_number }}</strong>
                        @else
                            <strong>{{ $group->type_label }}: {{ $group->part_number }}</strong>
                        @endif
                        · {{ $group->items->count() }} modelo(s)/Job(s)
                    </div>
                @endforeach
                @foreach($labelRequest->lpkShippingGroups as $group)
                    <div class="text-amber-800">
                        <strong>Shipping: {{ $group->part_number }}</strong> · {{ number_format($group->quantity) }} etiqueta(s) · {{ $group->items->count() }} modelo(s)/Job(s)
                        @if(filled($group->po_number))
                            · PO: {{ $group->po_number }}
                        @endif
                    </div>
                @endforeach
            @else
                @forelse($labelRequest->requestedRatingItems() as $item)
                    <div class="text-slate-700 {{ $loop->first ? 'mt-1' : '' }}"><strong>NP Rating: {{ $item['part_number'] }}</strong> · Modelo: {{ $item['model'] ?: '—' }}</div>
                @empty
                    <div class="mt-1 text-slate-700">NP Rating: No requerido</div>
                @endforelse
                @forelse($labelRequest->requestedSerialItems() as $item)
                    <div class="text-slate-700"><strong>NP Serial: {{ $item['part_number'] }}</strong> · Modelo: {{ $item['model'] ?: '—' }}</div>
                @empty
                    <div class="text-slate-700">NP Serial: No requerido</div>
                @endforelse
                @if($labelRequest->include_inner)
                    <div class="text-slate-700">
                        <strong>NP Inner: {{ $labelRequest->inner_part_number ?: 'Sin NP capturado' }}</strong> · Modelo: {{ $labelRequest->inner_model ?: '—' }}
                        @if(filled($labelRequest->po_number))
                            · PO: {{ $labelRequest->po_number }}
                        @endif
                    </div>
                @endif
                @if($labelRequest->include_shipping)
                    @forelse($labelRequest->requestedShippingItems() as $item)
                        <div class="text-slate-700">
                            <strong>NP Shipping: {{ $item['part_number'] }}</strong> · Modelo: {{ $item['model'] ?: '—' }}
                            @if(filled($labelRequest->po_number))
                                · PO: {{ $labelRequest->po_number }}
                            @endif
                        </div>
                    @empty
                        <div class="text-slate-700">NP Shipping: Sin NP capturado</div>
                    @endforelse
                @endif
            @endif
            <div class="text-slate-700">Folio inicial: {{ $labelRequest->folio_start ?? ($labelRequest->released_at ? 'Ver por tarea' : 'Pendiente de asignar') }}</div>
            <div class="text-slate-700">Folio final: {{ $labelRequest->folio_end ?? ($labelRequest->released_at ? 'Ver por tarea' : 'Pendiente de asignar') }}</div>
        </div>

        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
            <div class="text-xs uppercase tracking-wide text-slate-500">Oracle</div>
            @if($hasGroupedLpkDetails)
                <div class="mt-1 font-semibold">Todos los Jobs fueron validados al crear la requisición.</div>
                <div class="text-slate-700">La disponibilidad aplica sólo a Serial, Rating e Inner.</div>
            @else
                <div class="mt-1 font-semibold">PO: {{ $labelRequest->po_number ?: '—' }}</div>
                <div class="text-slate-700">Destino: {{ $labelRequest->destination ?: '—' }}</div>
                <div class="text-slate-700">Job Qty: {{ $labelRequest->oracleJob?->job_qty !== null ? number_format($labelRequest->oracleJob->job_qty) : '—' }}</div>
            @endif
        </div>
    </div>

    @if($labelRequest->released_at)
        @include('label_requests.partials.work-tasks')
    @else
    <section class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-slate-50/60">
        <div class="border-b border-slate-200 bg-white px-5 py-4">
            <h2 class="text-lg font-semibold text-slate-900">Bloques de trabajo por etiqueta</h2>
            <p class="mt-1 text-sm text-slate-600">Cada bloque puede asignarse como una tarea independiente. Dentro de cada tipo, cada tarjeta corresponde a un NP de etiqueta física.</p>
        </div>

        <div class="space-y-5 p-4 sm:p-5">
            @foreach($workBlocks as $workBlock)
                <article @class([
                    'overflow-hidden rounded-2xl border bg-white shadow-sm',
                    'border-blue-200' => $workBlock['key'] === 'serial',
                    'border-violet-200' => $workBlock['key'] === 'rating',
                    'border-emerald-200' => $workBlock['key'] === 'inner',
                    'border-amber-200' => $workBlock['key'] === 'shipping',
                ])>
                    <header @class([
                        'flex flex-col gap-3 border-b px-5 py-4 sm:flex-row sm:items-center sm:justify-between',
                        'border-blue-200 bg-blue-50' => $workBlock['key'] === 'serial',
                        'border-violet-200 bg-violet-50' => $workBlock['key'] === 'rating',
                        'border-emerald-200 bg-emerald-50' => $workBlock['key'] === 'inner',
                        'border-amber-200 bg-amber-50' => $workBlock['key'] === 'shipping',
                    ])>
                        <div class="flex items-center gap-3">
                            <span @class([
                                'inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-sm font-bold text-white',
                                'bg-blue-700' => $workBlock['key'] === 'serial',
                                'bg-violet-700' => $workBlock['key'] === 'rating',
                                'bg-emerald-700' => $workBlock['key'] === 'inner',
                                'bg-amber-600' => $workBlock['key'] === 'shipping',
                            ])>
                                {{ $loop->iteration }}
                            </span>
                            <div>
                                <h3 class="text-lg font-bold text-slate-950">Etiqueta {{ $workBlock['label'] }}</h3>
                                <p class="text-xs text-slate-600">Pendiente de revisión y liberación administrativa.</p>
                            </div>
                        </div>
                        <span class="inline-flex w-fit rounded-full border border-white/80 bg-white px-3 py-1 text-xs font-semibold text-slate-700 shadow-sm">
                            {{ $workBlock['task_count'] }} {{ $workBlock['task_count'] === 1 ? 'NP físico' : 'NP físicos' }}
                        </span>
                    </header>

                    <div class="space-y-4 p-4">
                        @if($workBlock['mode'] === 'production')
                            @forelse($workBlock['groups'] as $group)
                                <section class="overflow-hidden rounded-xl border border-slate-200">
                                    <div class="flex flex-col gap-2 border-b border-slate-200 bg-slate-50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                                        <div>
                                            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Número de parte de etiqueta</div>
                                            <div class="mt-0.5 font-mono text-base font-bold text-slate-950">{{ $group->part_number }}</div>
                                        </div>
                                        <span class="text-xs font-semibold text-slate-600">{{ $group->items->count() }} {{ $group->items->count() === 1 ? 'renglón' : 'renglones' }}</span>
                                    </div>
                                    <div class="overflow-x-auto">
                                        <table class="w-full min-w-[560px] text-sm">
                                            <thead class="bg-white text-left text-xs uppercase text-slate-500">
                                                <tr>
                                                    <th class="px-4 py-2.5">Job</th>
                                                    <th class="px-4 py-2.5">Modelo</th>
                                                    @if($workBlock['key'] === 'inner')<th class="px-4 py-2.5">PO de la Job (informativa)</th>@endif
                                                    <th class="px-4 py-2.5 text-right">Cantidad</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-slate-100">
                                                @foreach($group->items as $item)
                                                    <tr>
                                                        <td class="px-4 py-3 font-mono font-semibold text-slate-900">{{ $item->job_number }}</td>
                                                        <td class="px-4 py-3 text-slate-700">{{ $item->model ?: 'Sin modelo' }}</td>
                                                        @if($workBlock['key'] === 'inner')<td class="px-4 py-3 text-slate-700">{{ $item->po_number ?: '—' }}</td>@endif
                                                        <td class="px-4 py-3 text-right text-base font-bold text-slate-950">{{ number_format($item->quantity) }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </section>
                            @empty
                                <div class="rounded-xl border border-dashed border-slate-300 p-4 text-sm text-slate-500">No hay NP capturados para este tipo.</div>
                            @endforelse
                        @elseif($workBlock['mode'] === 'shipping')
                            @forelse($workBlock['groups'] as $group)
                                <section class="overflow-hidden rounded-xl border border-amber-200">
                                    <div class="grid grid-cols-1 gap-3 border-b border-amber-200 bg-amber-50/70 px-4 py-3 md:grid-cols-[minmax(0,1fr)_auto_auto] md:items-center">
                                        <div>
                                            <div class="text-xs font-semibold uppercase tracking-wide text-amber-800">NP Shipping</div>
                                            <div class="mt-0.5 font-mono text-base font-bold text-slate-950">{{ $group->part_number }}</div>
                                        </div>
                                        <div class="text-sm text-slate-700">PO y Destino por Job/Modelo</div>
                                        <div class="rounded-xl bg-amber-600 px-4 py-2 text-center text-white">
                                            <div class="text-[10px] font-semibold uppercase tracking-wide">Cantidad total</div>
                                            <div class="text-xl font-black">{{ number_format($group->quantity) }}</div>
                                        </div>
                                    </div>
                                    <div class="border-b border-amber-100 bg-white px-4 py-2 text-xs font-medium text-amber-800">Esta cantidad corresponde al grupo completo; no se multiplica por los modelos.</div>
                                    <div class="overflow-x-auto">
                                        <table class="w-full min-w-[760px] text-sm">
                                            <thead class="bg-white text-left text-xs uppercase text-slate-500">
                                                <tr>
                                                    <th class="px-4 py-2.5">Job informativo</th>
                                                    <th class="px-4 py-2.5">Modelo</th>
                                                    <th class="px-4 py-2.5">PO</th>
                                                    <th class="px-4 py-2.5">Destino</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-slate-100">
                                                @foreach($group->items as $item)
                                                    <tr>
                                                        <td class="px-4 py-3 font-mono font-semibold text-slate-900">{{ $item->job_number }}</td>
                                                        <td class="px-4 py-3 text-slate-700">{{ $item->model ?: 'Sin modelo' }}</td>
                                                        <td class="px-4 py-3 text-slate-700">{{ $item->po_number ?? $group->po_number ?? 'Sin PO' }}</td>
                                                        <td class="px-4 py-3 text-slate-700">{{ $item->destination ?? $group->destination ?? 'Sin destino' }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </section>
                            @empty
                                <div class="rounded-xl border border-dashed border-amber-300 p-4 text-sm text-amber-800">No hay grupos Shipping capturados.</div>
                            @endforelse
                        @else
                            @forelse($workBlock['lines'] as $line)
                                <section class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 sm:grid-cols-2 lg:grid-cols-4">
                                    <div>
                                        <div class="text-xs font-semibold uppercase text-slate-500">NP de etiqueta</div>
                                        <div class="mt-1 font-mono font-bold text-slate-950">{{ $line['part_number'] ?: 'No capturado' }}</div>
                                    </div>
                                    <div>
                                        <div class="text-xs font-semibold uppercase text-slate-500">Job</div>
                                        <div class="mt-1 font-mono font-semibold text-slate-900">{{ ($line['job_number'] ?? $labelRequest->job_number) ?: '—' }}</div>
                                        @if(in_array($workBlock['key'], ['inner', 'shipping'], true))<div class="mt-1 text-xs text-slate-600">PO de la Job (informativa): {{ $labelRequest->po_number ?: '—' }}</div>@endif
                                    </div>
                                    <div>
                                        <div class="text-xs font-semibold uppercase text-slate-500">Modelo</div>
                                        <div class="mt-1 text-slate-700">{{ $line['model'] ?: 'Sin modelo' }}</div>
                                    </div>
                                    <div class="sm:text-right">
                                        <div class="text-xs font-semibold uppercase text-slate-500">Cantidad</div>
                                        <div class="mt-1 text-xl font-black text-slate-950">{{ number_format($line['quantity']) }}</div>
                                    </div>
                                </section>
                            @empty
                                <div class="rounded-xl border border-dashed border-slate-300 p-4 text-sm text-slate-500">No hay detalle capturado para este tipo.</div>
                            @endforelse
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    </section>

    @endif
    <section class="mt-6 rounded-xl border border-slate-200 p-5">
        <h2 class="font-bold">Clasificación administrativa</h2>
        @if(array_key_exists($labelRequest->folio_mode, \App\Models\LabelRequest::FOLIO_MODES))
        <form method="POST" action="{{ route('label_requests.classify', $labelRequest) }}" class="mt-3 flex flex-wrap items-end gap-3">
            @csrf
            <label class="text-sm">Status del trabajo
                <select name="job_status" class="mt-1 block rounded-lg border border-slate-300 px-3 py-2">
                    @foreach(\App\Models\LabelRequest::JOB_STATUSES as $code => $label)
                        <option value="{{ $code }}" @selected($labelRequest->job_status === $code)>{{ $code }} · {{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex-1 text-sm">Motivo del cambio<input name="reason" maxlength="1000" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2" /></label>
            <button class="rounded-lg border border-slate-300 px-4 py-2 text-sm">Guardar clasificación</button>
        </form>
        @endif
        @if($labelRequest->review_notes)<p class="mt-3 whitespace-pre-line text-sm text-slate-600">{{ $labelRequest->review_notes }}</p>@endif
    </section>
    <div class="mt-6 rounded-xl border border-slate-200">
        <div class="border-b border-slate-200 bg-slate-50 px-4 py-3">
            <h2 class="font-semibold text-slate-900">Trazabilidad del flujo físico</h2>
        </div>
        <div class="grid grid-cols-1 divide-y text-sm md:grid-cols-4 md:divide-x md:divide-y-0">
            <div class="p-4">
                <div class="font-semibold text-slate-900">Registrada</div>
                <div class="mt-1 text-slate-600">{{ $labelRequest->created_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</div>
                <div class="text-slate-500">{{ $labelRequest->requested_by_name }}</div>
            </div>
            <div class="p-4">
                <div class="font-semibold text-slate-900">Comprobante Kiosk</div>
                <div class="mt-1 text-slate-600">{{ $labelRequest->requisition_printed_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') ?? 'Pendiente' }}</div>
                <div class="text-slate-500">{{ $labelRequest->requisitionPrintedByUser?->name ?? '—' }}</div>
            </div>
            <div class="p-4">
                <div class="font-semibold text-slate-900">Lista para entregar</div>
                <div class="mt-1 text-slate-600">{{ $labelRequest->attended_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') ?? 'Pendiente' }}</div>
                <div class="text-slate-500">{{ $labelRequest->readyForDeliveryByUser?->name ?? '—' }}</div>
            </div>
            <div class="p-4">
                <div class="font-semibold text-slate-900">Entregada</div>
                <div class="mt-1 text-slate-600">{{ $labelRequest->delivered_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') ?? 'Pendiente' }}</div>
                <div class="text-slate-500">{{ $labelRequest->deliveredByUser?->name ?? '—' }}</div>
            </div>
        </div>
    </div>

    @if($administrationEvents->isNotEmpty())
        <details class="mt-6 rounded-xl border border-slate-200 p-5">
            <summary class="cursor-pointer font-bold">Historial administrativo</summary>
            <ul class="mt-4 space-y-3 text-sm">
                @foreach($administrationEvents as $event)
                    @php
                        $eventDetails = json_decode($event->details, true);
                        $actionLabels = ['released'=>'Requisición liberada', 'assigned'=>'Asignación actualizada', 'task_completed'=>'Impresión confirmada', 'work_closed'=>'Trabajo terminado y registrado en JOB', 'classified'=>'Clasificación actualizada', 'cancelled'=>'Requisición cancelada; folios conservados'];
                    @endphp
                    <li class="border-l-2 border-slate-200 pl-3">
                        <strong>{{ $actionLabels[$event->action] ?? $event->action }}</strong> · {{ $event->user_name ?? 'Usuario no disponible' }}
                        <div class="text-slate-500">{{ \Illuminate\Support\Carbon::parse($event->created_at)->timezone(config('app.display_timezone'))->format('d/m/Y H:i') }}</div>
                        @if($event->action === 'task_completed' && !empty($eventDetails['label_type']))
                            <div>{{ ucfirst($eventDetails['label_type']) }} · {{ $eventDetails['part_number'] ?? 'NP no disponible' }} · Imprimió {{ $eventDetails['printed_by_name'] ?? 'Operadora no disponible' }}</div>
                        @endif
                        @if($event->action === 'classified')<div>{{ $eventDetails['before'] }} → {{ $eventDetails['after'] }} · {{ $eventDetails['reason'] }}</div>@endif
                        @if($event->action === 'released' && !empty($eventDetails['notes']))<div>{{ $eventDetails['notes'] }}</div>@endif
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
    @if($labelRequest->notes)
        <div class="mt-6 rounded-xl border border-slate-200 p-4">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Notas</div>
            <p class="mt-2 whitespace-pre-line text-sm text-slate-700">{{ $labelRequest->notes }}</p>
        </div>
    @endif
</div>
@endsection
