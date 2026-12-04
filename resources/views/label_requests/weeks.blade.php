@extends('layouts.app', ['title' => 'Periodos y folios', 'mainClass' => 'max-w-7xl'])

@section('content')
<div class="space-y-5 text-slate-900">
    @include('label_requests.partials.admin-navigation')

    <header class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">Control de periodos y folios</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $description }}</p>
        </div>
        @unless($registering)
            <a href="{{ route('label_requests.weeks', ['tab' => 'register']) }}" class="folio-primary">Registrar último folio</a>
        @endunless
    </header>

    @include('label_requests.partials.messages')

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" aria-label="Periodos y folios">
        <nav aria-label="Consultas de folios" class="flex flex-wrap gap-x-4 border-b border-slate-200 px-4 sm:gap-x-7 sm:px-6">
            <a href="{{ route('label_requests.weeks', $filters) }}" @if($tab === 'periods') aria-current="page" @endif class="folio-tab">Consecutivos</a>
            <a href="{{ route('label_requests.weeks', [...$filters, 'tab' => 'history']) }}" @if($tab === 'history') aria-current="page" @endif class="folio-tab">Historial de rangos</a>
            @if($registering)
                <span aria-current="page" class="folio-tab">{{ ($period['exists'] ?? false) ? 'Consultar periodo' : 'Registrar último folio' }}</span>
            @endif
        </nav>

        @if(!$registering || !$period)
            @if($registering)
                <h2 class="px-4 pt-4 text-lg font-bold sm:px-6">Elige la etiqueta y el periodo</h2>
            @endif
            <form action="{{ route('label_requests.weeks') }}" method="GET" aria-label="{{ $registering ? 'Elegir etiqueta y periodo' : 'Filtrar resultados' }}" class="grid grid-cols-2 items-end gap-3 border-b border-slate-200 p-4 sm:p-6 md:grid-cols-[2fr_1fr_1fr_1.3fr_auto]">
                @if($tab !== 'periods')<input type="hidden" name="tab" value="{{ $tab }}">@endif
                <label class="col-span-2 text-sm font-semibold md:col-span-1">NP Rating
                    @if($registering)
                        <input name="label_part_number" value="{{ old('label_part_number') }}" list="rating-parts" required maxlength="80" autocomplete="off" placeholder="Busca o escribe el NP" class="label-review-field uppercase">
                    @else
                        <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Buscar por número de parte" class="label-review-field">
                    @endif
                </label>
                @if($registering)
                    <datalist id="rating-parts">
                        @foreach($ratingOptions as $part => $option)
                            <option value="{{ $part }}" label="{{ $option['label'] }}" data-market="{{ $option['market'] }}"></option>
                        @endforeach
                    </datalist>
                @endif
                <label class="text-sm font-semibold">Mercado
                    <select data-folio-market name="serial_standard" @required($registering) class="label-review-field">
                        <option value="">{{ $registering ? 'Selecciona el mercado' : 'Todos' }}</option>
                        @foreach($markets as $market)
                            <option value="{{ $market }}" @selected(($selection['serial_standard'] ?? '') === $market)>{{ $market }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm font-semibold">{{ $registering ? 'Año del periodo en Excel' : 'Año' }}
                    <input name="year" type="number" min="2000" max="2100" value="{{ $selection['year'] }}" @required($registering) class="label-review-field">
                </label>
                <label data-week-field class="text-sm font-semibold"><span data-period-label>Periodo</span>
                    <input type="number" name="period_number" min="1" max="53" value="{{ $selection['period_number'] ?? '' }}" placeholder="{{ $registering ? 'Número del periodo' : 'Todos' }}" @required($registering) class="label-review-field">
                </label>
                <label data-month-field hidden class="text-sm font-semibold">{{ $registering ? 'Mes del folio' : 'Mes' }}
                    <select name="period_number" disabled @required($registering) class="label-review-field">
                        <option value="">{{ $registering ? 'Selecciona el mes' : 'Todos' }}</option>
                        @foreach($months as $number => $monthLabel)
                            <option value="{{ $number }}" @selected($selection['month_number'] == $number)>{{ $monthLabel }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="{{ $registering ? 'folio-primary' : 'folio-secondary' }}">{{ $registering ? 'Consultar periodo' : 'Filtrar' }}</button>
                @if($registering)
                    <p class="col-span-full text-sm text-slate-600">Si el NP tiene varios mercados o no aparece en el catálogo, selecciona el mercado manualmente. UL usa semanas y EMEA, ANZ y APJ usan meses.</p>
                @endif
            </form>
        @endif

        @if($registering && $period)
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-4 sm:px-6">
                <div class="min-w-0">
                    <h2 id="period-title" class="break-words text-lg font-bold">NP Rating {{ $period['identity']['label_part_number'] }}</h2>
                    <p class="mt-1 text-sm text-slate-700">{{ $period['identity']['serial_standard'] }} · {{ $period['label'] }} · {{ $period['identity']['year'] }}</p>
                </div>
                <a href="{{ route('label_requests.weeks', ['tab' => 'register']) }}" class="folio-link">Elegir otro periodo</a>
            </div>
            @if($period['exists'])
                <div class="space-y-5 p-4 sm:p-6">
                    <p role="status" class="rounded-lg bg-blue-50 px-4 py-3 text-sm text-blue-900">Este periodo ya tiene control de consecutivos. Los folios se actualizan automáticamente al liberar las requisiciones.</p>
                    <dl class="grid gap-4 sm:grid-cols-2">
                        <div><dt class="text-sm text-slate-700">Último registrado</dt><dd class="mt-1 text-2xl font-bold tabular-nums">{{ number_format($minimum) }}</dd></div>
                        <div><dt class="text-sm text-slate-700">Siguiente folio</dt><dd class="mt-1 text-2xl font-bold tabular-nums text-blue-800">{{ $period['next'] }}</dd></div>
                    </dl>
                    <a href="{{ route('label_requests.weeks') }}" class="folio-link">Volver a consecutivos</a>
                </div>
            @else
                <form method="POST" action="{{ route('label_requests.weeks.initialize') }}" class="space-y-5 p-4 sm:p-6">
                    @csrf
                    @foreach($period['identity'] as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    @if($catalogWarning)
                        <p class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $catalogWarning }} Verifica el mercado en tu referencia.</p>
                    @endif
                    <div class="grid gap-4 rounded-xl border border-blue-100 bg-blue-50/60 p-4 sm:grid-cols-3 sm:items-end">
                        <div>
                            <div class="text-sm font-medium text-slate-700">{{ $minimum > 0 ? 'Último folio histórico' : 'Último registrado' }}</div>
                            @if($minimum > 0)
                                <p class="mt-1 text-2xl font-bold tabular-nums">{{ number_format($minimum) }}</p>
                            @else
                                <p class="mt-1 font-semibold">Sin registro</p>
                            @endif
                        </div>
                        <label class="text-sm font-semibold">Último folio verificado
                            <input id="verified-folio" name="last_serial_number" type="number" min="{{ $minimum }}" max="{{ $maximumVerified }}" value="{{ old('last_serial_number') }}" required aria-describedby="verified-help" class="label-review-field">
                        </label>
                        <div>
                            <div class="text-sm font-semibold text-blue-900">Siguiente folio</div>
                            <output for="verified-folio" id="next-folio" class="mt-1 block text-2xl font-bold tabular-nums text-blue-800">—</output>
                        </div>
                    </div>
                    <p id="verified-help" class="text-sm text-slate-600">{{ $minimum > 0 ? 'El folio verificado debe ser igual o mayor que '.number_format($minimum).'.' : 'Captura 0 únicamente si no hubo impresiones en este periodo.' }} El rango se reserva al liberar la requisición.</p>
                    <details @if($errors->has('control_week')) open @endif class="text-sm">
                        <summary class="w-fit cursor-pointer font-semibold text-slate-700">Referencia operativa del alta</summary>
                        <label class="mt-3 block max-w-xs">Semana operativa inicial
                            <input name="control_week" type="number" min="1" max="53" value="{{ old('control_week', $currentWeek) }}" class="label-review-field">
                        </label>
                    </details>
                    <label class="block text-sm font-semibold">Referencia y motivo
                        <textarea name="opening_notes" maxlength="2000" required rows="2" placeholder="Hoja de Excel o registro físico que consultaste y motivo del registro" class="label-review-field">{{ old('opening_notes') }}</textarea>
                    </label>
                    <label class="flex items-start gap-3 text-sm">
                        <input type="checkbox" name="history_checked" value="1" @checked(old('history_checked')) required class="size-5 shrink-0 accent-blue-700">
                        Verifiqué el mercado y el último folio de este periodo contra Excel o el registro físico.
                    </label>
                    <div class="flex flex-wrap items-center gap-4 border-t border-slate-200 pt-4">
                        @if($minimum <= $maximumVerified)
                            <button class="folio-primary">Guardar control</button>
                        @else
                            <p class="text-sm font-semibold">Se agotaron los folios de este periodo.</p>
                        @endif
                        <a href="{{ route('label_requests.weeks') }}" class="folio-link">Cancelar</a>
                    </div>
                </form>
            @endif
        @elseif(!$registering)
            <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-4 sm:px-6">
                <h2 class="text-base font-bold">{{ $tab === 'history' ? 'Rangos reservados' : 'Consecutivos por NP Rating' }}
                    <span class="ml-1 text-sm font-normal text-slate-600">({{ number_format($results->total()) }})</span>
                </h2>
                @if($hasFilters)
                    <a href="{{ route('label_requests.weeks', $tab === 'history' ? ['tab' => 'history'] : []) }}" class="folio-link">Limpiar filtros</a>
                @endif
            </div>
            @if($results->isEmpty())
                <p class="border-t border-slate-100 px-6 py-10 text-center text-sm text-slate-600">
                    {{ $tab === 'history' ? 'No hay rangos reservados para estos filtros.' : 'No hay controles de consecutivos para estos filtros.' }}
                </p>
            @elseif($tab === 'history')
                <div aria-hidden="true" class="folio-column-head folio-range-grid">
                    <span>Requisición</span><span>NP Rating / Mercado</span><span>Periodo</span><span>Rango reservado</span><span>Estado</span><span></span>
                </div>
                <ul class="divide-y divide-slate-200 border-t border-slate-200">
                    @foreach($results as $range)
                        <li>
                            <details class="group">
                                <summary class="folio-range-grid grid cursor-pointer list-none items-start gap-3 px-4 py-4 text-sm hover:bg-slate-50 focus-visible:outline-offset-[-3px] sm:px-6">
                                    <strong>Req. #{{ $range['request_id'] }}</strong>
                                    <span class="min-w-0"><span class="block break-words font-mono font-semibold">{{ $range['rating'] }}</span><span class="text-slate-600">{{ $range['market'] }}</span></span>
                                    <span>{{ $range['period'] }}</span>
                                    <span><span class="folio-mobile-label">Rango reservado</span><strong class="tabular-nums">{{ $range['start'] }} – {{ $range['end'] }}</strong></span>
                                    <span data-status="{{ $range['status'] }}" class="w-fit rounded-md bg-slate-100 px-2 py-1 text-xs font-semibold text-slate-700 data-[status=reserved]:bg-blue-50 data-[status=reserved]:text-blue-800 data-[status=completed]:bg-emerald-50 data-[status=completed]:text-emerald-800">{{ $range['status_label'] }}</span>
                                    <span class="font-semibold text-blue-700 md:text-right"><span class="group-open:hidden">Ver detalle</span><span class="hidden group-open:inline">Ocultar detalle</span></span>
                                </summary>
                                <div class="border-t border-slate-200 bg-slate-50 px-4 py-4 text-sm sm:px-6">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <h3 class="font-semibold">Detalle del rango #{{ $range['id'] }}</h3>
                                        <a href="{{ route('label_requests.show', $range['request_id']) }}" class="folio-link">Abrir requisición #{{ $range['request_id'] }}</a>
                                    </div>
                                    <dl class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                                        <div><dt class="text-slate-600">Modelo</dt><dd class="break-words">{{ $range['model'] }}</dd></div>
                                        <div><dt class="text-slate-600">Job</dt><dd class="break-words">{{ $range['job'] }}</dd></div>
                                        <div><dt class="text-slate-600">Fecha de solicitud</dt><dd>{{ $range['request_date'] }}</dd></div>
                                        <div><dt class="text-slate-600">Folio de evidencia</dt><dd>{{ $range['evidence'] }}</dd></div>
                                        <div><dt class="text-slate-600">Control operativo</dt><dd>Sem. {{ $range['week'] }} · {{ $range['year'] }}</dd></div>
                                        @foreach($range['tasks'] as $label => $tasks)
                                            <div>
                                                <dt class="text-slate-600">{{ $label }}</dt>
                                                @forelse($tasks as $task)
                                                    <dd>{{ $task['operator'] }}
                                                        <span class="block text-xs text-slate-600">{{ $task['shift'] }} {{ $task['date'] }}</span>
                                                    </dd>
                                                @empty
                                                    <dd>—</dd>
                                                @endforelse
                                            </div>
                                        @endforeach
                                    </dl>
                                </div>
                            </details>
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="flex items-center gap-1 px-3 pb-3 sm:px-5" data-rating-picker>
                    <button type="button" hidden data-rating-scroll="-1" aria-label="Desplazar números de parte a la izquierda" aria-controls="rating-selector" class="folio-scroll-button">‹</button>
                    <nav id="rating-selector" aria-label="Números de parte Rating" class="flex min-w-0 flex-1 gap-2 overflow-x-auto overscroll-x-contain p-1">
                        @foreach($results as $rating => $group)
                            <a id="{{ $group['panel_id'] }}-link" href="#{{ $group['panel_id'] }}" class="folio-rating-option">
                                {{ $rating }}
                            </a>
                        @endforeach
                    </nav>
                    <button type="button" hidden data-rating-scroll="1" aria-label="Desplazar números de parte a la derecha" aria-controls="rating-selector" class="folio-scroll-button">›</button>
                </div>

                @foreach($results as $rating => $group)
                    <section id="{{ $group['panel_id'] }}" aria-labelledby="{{ $group['panel_id'] }}-link" class="border-t border-slate-200">
                        <h3 class="px-4 py-3 text-sm font-semibold sm:px-6">
                            NP Rating <span class="break-all font-mono">{{ $rating }}</span>
                            <span class="ml-2 font-normal text-slate-600">{{ $group['count_label'] }}</span>
                        </h3>
                        <div aria-hidden="true" class="folio-column-head folio-period-grid border-t border-slate-200">
                            <span>Mercado</span><span>Periodo</span><span>Último registrado</span><span>Siguiente folio</span>
                        </div>
                        <ul class="divide-y divide-slate-100 border-t border-slate-200">
                            @foreach($group['periods'] as $period)
                                <li class="folio-period-grid grid gap-3 px-4 py-3 sm:px-6">
                                    <div class="text-sm font-semibold">{{ $period['market'] }}</div>
                                    <div class="text-sm">
                                        <p>{{ $period['label'] }} · {{ $period['year'] }}</p>
                                        <details class="mt-1">
                                            <summary class="w-fit cursor-pointer text-xs font-semibold text-slate-600 underline">Referencia</summary>
                                            <p class="mt-1 text-slate-600">Semana operativa inicial {{ $period['week'] }}</p>
                                            <p class="mt-1 whitespace-pre-line break-words text-slate-600">{{ $period['notes'] }}</p>
                                        </details>
                                    </div>
                                    <div><span class="folio-mobile-label">Último registrado</span><span class="tabular-nums">{{ $period['last'] }}</span></div>
                                    <div><span class="folio-mobile-label">Siguiente folio</span><strong class="text-lg tabular-nums text-blue-800">{{ $period['next'] }}</strong></div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            @endif
            @if($results->hasPages())<div class="border-t border-slate-200 p-4 sm:px-6">{{ $results->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection

@push('scripts')
    @vite('resources/js/pages/label-requests-weeks.js')
@endpush
