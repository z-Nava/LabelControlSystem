@extends('layouts.app', ['title' => 'Revisar requisición', 'mainClass' => 'max-w-7xl'])

@section('content')
<div class="space-y-5 text-slate-900">
    @include('label_requests.partials.admin-navigation')

    <header>
        <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">Revisar requisición #{{ $summary['id'] }}</h1>
        <p class="mt-2 text-sm text-slate-700">
            Línea <strong>{{ $summary['line'] }}</strong> · Turno <strong>{{ $summary['shift'] }}</strong>
            · {{ $summary['date'] }} · {{ $summary['folio_mode'] }}
        </p>
        @if($summary['is_rework'])
            <div class="mt-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950">
                <strong>Reposición por faltantes de la requisición #{{ $summary['source_id'] }}</strong>
                <p>Motivo: {{ $summary['rework_reason'] }}</p>
                <p>Verifica el periodo actual. Al liberar se emiten folios nuevos y se conservan los rangos anteriores.</p>
            </div>
        @endif
    </header>

    @include('label_requests.partials.messages')
    @if($closedMessage)
        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <p>{{ $closedMessage }}</p>
            <a href="{{ route('label_requests.show', $summary['id']) }}" class="mt-2 inline-block font-semibold text-blue-700 underline">Ver detalle de la requisición</a>
        </div>
    @else
        <form id="label-review" method="POST" action="{{ route('label_requests.preview', $summary['id']) }}"
              data-period-url="{{ route('label_requests.weeks.status') }}" class="space-y-5">
            @csrf
            @if($hasProposal)
                <input type="hidden" name="proposal_signature" value="{{ $proposalSignature }}" />
            @endif

            <section aria-labelledby="review-request" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="review-request" class="text-xl font-bold">1. Revisar lo solicitado</h2>
                    <a href="{{ route('label_requests.show', $summary['id']) }}" target="_blank" rel="noopener" class="text-sm font-semibold text-blue-700 underline">Consultar datos de Oracle<span class="sr-only"> (abre otra pestaña)</span></a>
                </div>
                <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-left text-sm">
                        <caption class="sr-only">Etiquetas y cantidades solicitadas por Job y modelo</caption>
                        <thead class="border-b border-slate-200 bg-slate-100 text-slate-700">
                            <tr>
                                <th scope="col" class="px-3 py-3">Etiqueta / NP</th>
                                <th scope="col" class="px-3 py-3">PO y destino</th>
                                <th scope="col" class="px-3 py-3 text-right">Cantidad solicitada</th>
                            </tr>
                        </thead>
                        @forelse($jobGroups as $group)
                            <tbody class="divide-y divide-slate-200">
                                <tr class="border-t border-slate-200 bg-slate-50">
                                    <th scope="rowgroup" colspan="3" class="px-3 py-2 text-left">
                                        @if($group['shared_shipping'])
                                            Shipping compartido
                                            <span class="font-normal text-slate-600">· Una cantidad para todo el grupo</span>
                                        @else
                                            Job {{ $group['job_number'] ?? '—' }} · Modelo {{ $group['model'] ?? '—' }}
                                        @endif
                                    </th>
                                </tr>
                                @foreach($group['lines'] as $line)
                                    <tr>
                                        <th scope="row" class="px-3 py-2.5 text-left">
                                            {{ $line['type_label'] }}
                                            <span class="block break-words font-mono font-normal">{{ $line['part_number'] ?: 'Sin NP' }}</span>
                                            @if($line['assembly_number'])
                                                <span class="block text-xs font-normal text-slate-600">Ensamble {{ $line['assembly_number'] }} · SKU {{ $line['folio_family'] ?: 'sin mapear' }}</span>
                                            @endif
                                        </th>
                                        <td class="space-y-1 px-3 py-2.5">
                                            @foreach($line['jobs'] as $job)
                                                <div>
                                                    @if($group['shared_shipping'])<strong class="block">Job {{ $job['job_number'] }} · {{ $job['model'] ?? 'Sin modelo' }}</strong>@endif
                                                    <span>PO {{ $job['po_number'] ?? $line['po_number'] ?? '—' }}</span>
                                                    <span class="block text-slate-600">Destino {{ $job['destination'] ?? $line['destination'] ?? '—' }}</span>
                                                </div>
                                            @endforeach
                                        </td>
                                        <td class="px-3 py-2.5 text-right text-base font-bold tabular-nums">{{ $line['quantity_label'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @empty
                            <tbody><tr><td colspan="3" class="p-3">La requisición no tiene etiquetas para revisar.</td></tr></tbody>
                        @endforelse
                    </table>
                </div>
                <label class="mt-4 flex cursor-pointer items-start gap-3 rounded-lg bg-blue-50 p-3 font-medium text-blue-950">
                    <input type="checkbox" name="plan_checked" value="1" required @checked($values['plan_checked']) class="mt-0.5 size-5 shrink-0 accent-blue-700" />
                    Confirmo que los Jobs, modelos, números de parte, cantidades, PO y destinos coinciden con producción.
                </label>
            </section>

            <section aria-labelledby="review-periods" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="review-periods" class="text-xl font-bold">2. Elegir el mercado y los periodos</h2>
                    @if($ratingPeriods)
                        <a href="{{ route('label_requests.weeks') }}" target="_blank" rel="noopener" class="text-sm font-semibold text-blue-700 underline">Consultar control de folios<span class="sr-only"> (abre otra pestaña)</span></a>
                    @endif
                </div>
                <div class="mt-4 grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <label class="text-sm font-semibold">Mercado de serialización
                        <select id="release-market" name="serial_standard" required class="label-review-field">
                            <option value="">Selecciona el mercado</option>
                            @foreach($markets as $market)
                                <option value="{{ $market['code'] }}" data-period-type="{{ $market['type'] }}" @selected($selectedMarket === $market['code'])>{{ $market['code'] }} · {{ $market['label'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm font-semibold">Clasificación del trabajo
                        <select name="job_status" required class="label-review-field">
                            @foreach($jobStatuses as $code => $label)
                                <option value="{{ $code }}" @selected($values['job_status'] === $code)>{{ $label }} ({{ $code }})</option>
                            @endforeach
                        </select>
                    </label>
                    <label data-operational class="text-sm font-semibold" @if(!$monthly) hidden @endif>Año operativo
                        <input type="number" name="control_year" required min="2000" max="2100" data-default="{{ $defaultYear }}" value="{{ $values['control_year'] }}" class="label-review-field" />
                    </label>
                    <label data-operational class="text-sm font-semibold" @if(!$monthly) hidden @endif>Semana operativa
                        <input type="number" name="control_week" required min="1" max="53" data-default="{{ $defaultWeek }}" value="{{ $values['control_week'] }}" class="label-review-field" />
                    </label>
                </div>

                @foreach($ratingPeriods as $rating)
                    <fieldset data-rating="{{ $rating['rating'] }}" class="mt-5 min-w-0 rounded-xl border border-slate-200 px-4 pb-4">
                        <legend class="px-1 font-bold">NP Rating {{ $rating['rating'] }}</legend>
                        @if($rating['serial_parts'] !== '')
                            <p class="mt-1 text-sm text-slate-700">Serial vinculada a este periodo: {{ $rating['serial_parts'] }}</p>
                        @endif
                        <div class="mt-3 grid items-start gap-3 sm:grid-cols-2 lg:max-w-xl">
                            <label class="text-sm font-semibold">Año del Rating
                                <input data-year type="number" name="rating_periods[{{ $rating['key'] }}][year]" min="2000" max="2100" required value="{{ $rating['year'] ?: '' }}" class="label-review-field" />
                            </label>
                            <label data-week-field @if($monthly) hidden @endif class="text-sm font-semibold">Semana del Rating
                                <input data-week type="number" name="rating_periods[{{ $rating['key'] }}][number]" min="1" max="53" required @disabled($monthly) value="{{ !$monthly && $rating['number'] ? $rating['number'] : '' }}" class="label-review-field" />
                            </label>
                            <label data-month-field @if(!$monthly) hidden @endif class="text-sm font-semibold">Mes del Rating
                                <select data-month name="rating_periods[{{ $rating['key'] }}][number]" required @disabled(!$monthly) class="label-review-field">
                                    <option value="">Selecciona el mes</option>
                                    @foreach($months as $number => $month)
                                        <option value="{{ $number }}" @selected($monthly && $rating['number'] === $number)>{{ $month }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                        <div data-period-status role="status" class="mt-3 text-sm text-slate-700">
                            <span data-message>
                                @if($rating['status'])
                                    {{ $rating['status']['message'] }}
                                @elseif(!$selectedMarket)
                                    Selecciona el mercado para consultar el periodo.
                                @else
                                    {{ $monthly ? 'Completa el año y el mes del Rating.' : 'Completa el año y la semana del Rating.' }}
                                @endif
                            </span>
                            <a data-control-link @if($rating['status']['control_url'] ?? null) href="{{ $rating['status']['control_url'] }}" @else hidden @endif target="_blank" rel="noopener" class="font-semibold text-blue-700 underline">Registrar último folio<span class="sr-only"> (abre otra pestaña)</span></a>
                        </div>
                    </fieldset>
                @endforeach
                <label class="mt-5 block text-sm font-semibold">Observaciones de la revisión <span class="font-normal text-slate-500">(opcional)</span>
                    <textarea name="review_notes" maxlength="2000" rows="2" class="label-review-field">{{ $values['review_notes'] }}</textarea>
                </label>
            </section>

            <section id="propuesta" tabindex="-1" aria-labelledby="review-proposal" class="scroll-mt-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                <h2 id="review-proposal" class="text-xl font-bold">3. Revisar y liberar la propuesta</h2>
                <p id="proposal-status" role="status" class="mt-2 font-semibold text-blue-900">{{ $hasProposal ? 'Propuesta calculada · Pendiente de liberar' : 'Calcula la propuesta para revisar las tareas antes de liberar.' }}</p>
                @unless($canAssignTasks)
                    <p class="mt-2 text-sm text-slate-600">La líder asigna cada tarea antes de confirmar la impresión.</p>
                @endunless

                @foreach($taskGroups as $group)
                    <div class="mt-4 overflow-hidden rounded-xl border border-slate-200">
                        @if($group['bundle'])
                            <div data-range class="border-b border-blue-200 bg-blue-50 p-4">
                                <h3 class="font-bold text-blue-950">Job {{ $group['bundle']['job_number'] }} · {{ $group['bundle']['model'] }} · NP Rating {{ $group['bundle']['rating'] }}</h3>
                                <p class="mt-1 text-sm text-blue-950">
                                    {{ $group['bundle']['market'] }} · {{ $group['bundle']['period_label'] }}
                                    {{ $group['bundle']['period_year'] }}
                                    @if($group['bundle']['monthly'])
                                        · Semana operativa {{ $group['bundle']['operational_week'] }} de {{ $group['bundle']['operational_year'] }}
                                    @endif
                                </p>
                                <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-3">
                                    <div>
                                        <dt>Rango a reservar{{ $group['shared'] ? ' (compartido)' : '' }}</dt>
                                        <dd class="font-bold">{{ $group['bundle']['range_start'] }} al {{ $group['bundle']['range_end'] }}</dd>
                                    </div>
                                    <div>
                                        <dt>Guardar como evidencia por tarea</dt>
                                        <dd class="font-bold">Folio {{ $group['bundle']['evidence_folio'] }}</dd>
                                    </div>
                                    <div>
                                        <dt>Folios para producción por tarea</dt>
                                        <dd class="font-bold">{{ $group['bundle']['production_range'] }}</dd>
                                    </div>
                                </dl>
                            </div>
                        @elseif($hasProposal)
                            <h3 class="bg-slate-50 px-3 py-2 font-bold">Tareas sin folios</h3>
                        @endif
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <caption class="sr-only">Cantidades de impresión por tarea{{ $group['bundle'] ? ' del NP Rating '.$group['bundle']['rating'] : '' }}</caption>
                                <thead class="bg-slate-50 text-slate-700">
                                    <tr>
                                        <th scope="col" class="px-3 py-2 text-left">Tarea</th>
                                        @if($isLpk)
                                            <th scope="col" class="min-w-64 px-3 py-2 text-left">
                                                <div class="grid grid-cols-[3fr_2fr] gap-x-4"><span>Job</span><span>Modelo</span></div>
                                            </th>
                                        @endif
                                        <th scope="col" class="px-3 py-2 text-right">Producción</th>
                                        <th scope="col" class="px-3 py-2 text-right">Evidencia</th>
                                        <th scope="col" class="px-3 py-2 text-right">Total a imprimir</th>
                                        @if($canAssignTasks)<th scope="col" class="px-3 py-2 text-left">Responsable</th>@endif
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200">
                                    @foreach($group['tasks'] as $key => $task)
                                        <tr>
                                            <th scope="row" class="px-3 py-3 text-left">
                                                {{ $task['type_label'] }} · {{ $task['part_number'] }}
                                                @unless($isLpk)
                                                    @foreach($task['jobs'] as $job)
                                                        <span class="block text-xs font-normal text-slate-600">Job {{ $job['job_number'] }} · {{ $job['model'] ?? 'Sin modelo' }}</span>
                                                    @endforeach
                                                @endunless
                                                @unless($canAssignTasks)
                                                    <input type="hidden" name="tasks[{{ $key }}][assigned_to_user_id]" value="" />
                                                @endunless
                                                @if($group['bundle'])
                                                    <input type="hidden" name="tasks[{{ $key }}][expected_start]" value="{{ $task['folio_start'] }}" />
                                                @endif
                                            </th>
                                            @if($isLpk)
                                                <td class="px-3 py-2 text-left">
                                                    <dl class="divide-y divide-slate-200">
                                                        @foreach($task['jobs'] as $job)
                                                            <div class="grid grid-cols-[3fr_2fr] gap-x-4 py-1">
                                                                <dt class="break-words font-medium">{{ $job['job_number'] ?: 'Sin Job' }}</dt>
                                                                <dd class="break-words text-slate-700">{{ $job['model'] ?: 'Sin modelo' }}</dd>
                                                            </div>
                                                        @endforeach
                                                    </dl>
                                                </td>
                                            @endif
                                            <td class="px-3 py-3 text-right tabular-nums">{{ $task['quantity'] }}</td>
                                            <td class="px-3 py-3 text-right tabular-nums">{{ $task['evidence'] }}</td>
                                            <td class="px-3 py-3 text-right text-base font-bold tabular-nums">{{ $task['print_total'] }}</td>
                                            @if($canAssignTasks)
                                                <td class="px-3 py-2">
                                                    <select name="tasks[{{ $key }}][assigned_to_user_id]" aria-label="Responsable de {{ $task['type_label'] }} {{ $task['part_number'] }} para Job {{ $task['job_numbers'] }}" class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-2">
                                                        <option value="">Asignar después</option>
                                                        @foreach($operators as $operatorId => $operatorName)
                                                            <option value="{{ $operatorId }}" @selected(($values['tasks'][$key]['assigned_to_user_id'] ?? '') == $operatorId)>{{ $operatorName }}</option>
                                                        @endforeach
                                                    </select>
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach

                <footer class="mt-5 flex flex-wrap items-center justify-end gap-3 border-t border-slate-200 pt-4">
                    <button type="submit" id="calculate-proposal" class="{{ $hasProposal ? 'border border-slate-300 bg-white text-slate-800' : 'bg-blue-700 text-white' }} min-h-11 rounded-lg px-5 py-2.5 font-semibold">{{ $hasProposal ? 'Recalcular propuesta' : 'Calcular propuesta' }}</button>
                    @if($hasProposal)
                        <button type="submit" id="release-proposal" formaction="{{ route('label_requests.release', $summary['id']) }}" class="min-h-11 rounded-lg bg-blue-700 px-5 py-2.5 font-semibold text-white hover:bg-blue-800">{{ $hasRanges ? 'Liberar y reservar folios' : 'Liberar requisición' }}</button>
                    @endif
                </footer>
            </section>
        </form>
    @endif
</div>
@endsection

@push('scripts')
    @vite('resources/js/pages/label-requests-review.js')
@endpush
