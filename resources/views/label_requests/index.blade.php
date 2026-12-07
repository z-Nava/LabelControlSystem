@extends('layouts.app', ['title' => 'Requisiciones de Etiquetas', 'mainClass' => 'max-w-[1600px]'])

@section('content')
<div class="rounded-2xl bg-white p-4 shadow sm:p-6">
    <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Requisiciones de etiquetas</h1>
            <p class="mt-1 text-slate-600">Usa el filtro de estatus para consultar las requisiciones entregadas o canceladas.</p>
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ route('dashboard') }}" class="rounded-xl border px-4 py-2 text-sm hover:bg-slate-50">Dashboard</a>
        </div>
    </div>

    @if(session('success'))
        <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif

    <form method="GET" action="{{ route('label_requests.index') }}" class="mt-6 rounded-2xl border border-slate-200 bg-slate-50/70 p-4">
        <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-sm font-semibold text-slate-900">Filtros de búsqueda</h2>
                <p class="text-xs text-slate-500">Combina los campos para acotar las requisiciones mostradas.</p>
            </div>
            <div class="text-xs font-medium text-slate-500">
                {{ number_format($totalResults) }} {{ $totalResults === 1 ? 'resultado' : 'resultados' }}
            </div>
        </div>

        <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-12">
            <div class="md:col-span-2 lg:col-span-5">
                <label for="labelRequestSearch" class="text-sm font-medium text-slate-700">Buscar por Job, NP o modelo</label>
                <input id="labelRequestSearch" type="text" name="sku_np" value="{{ $filters['sku_np'] }}" maxlength="80" placeholder="Ej. Job 123456, NP 48-11-1850 o modelo M18" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-red-600" />
                <p class="mt-1 text-xs text-slate-500">Busca también NP y modelos de Serial, Rating, Inner y Shipping.</p>
            </div>

            <div class="lg:col-span-3">
                <label for="labelRequestStatus" class="text-sm font-medium text-slate-700">Estatus</label>
                <select id="labelRequestStatus" name="status" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-red-600">
                    @foreach($statusOptions as $status => $label)
                        <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-2">
                <label for="labelRequestKind" class="text-sm font-medium text-slate-700">Tipo</label>
                <select id="labelRequestKind" name="request_kind" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-red-600">
                    <option value="">Todos</option>
                    <option value="standard" @selected($filters['request_kind'] === 'standard')>Estándar</option>
                    <option value="lpk" @selected($filters['request_kind'] === 'lpk')>LPK</option>
                </select>
            </div>

            <div class="flex items-end gap-2 md:col-span-2 lg:col-span-2">
                <button class="flex-1 rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Aplicar</button>
                <a href="{{ route('label_requests.index') }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100">Limpiar</a>
            </div>

            <div class="lg:col-span-3">
                <label for="labelRequestDateFrom" class="text-sm font-medium text-slate-700">Fecha desde</label>
                <input id="labelRequestDateFrom" type="date" name="date_from" value="{{ $filters['date_from'] }}" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-red-600" />
            </div>

            <div class="lg:col-span-3">
                <label for="labelRequestDateTo" class="text-sm font-medium text-slate-700">Fecha hasta</label>
                <input id="labelRequestDateTo" type="date" name="date_to" value="{{ $filters['date_to'] }}" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-red-600" />
            </div>

            <div class="lg:col-span-3">
                <label for="labelRequestLine" class="text-sm font-medium text-slate-700">Línea</label>
                <select id="labelRequestLine" name="line_id" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-red-600">
                    <option value="">Todas</option>
                    @foreach($lines as $line)
                        <option value="{{ $line->id }}" @selected((string) $filters['line_id'] === (string) $line->id)>{{ $line->code }} · {{ $line->line_type }}</option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-3">
                <label for="labelRequestShift" class="text-sm font-medium text-slate-700">Turno</label>
                <select id="labelRequestShift" name="shift_id" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-red-600">
                    <option value="">Todos</option>
                    @foreach($shifts as $shift)
                        <option value="{{ $shift->id }}" @selected((string) $filters['shift_id'] === (string) $shift->id)>{{ $shift->code }} · {{ $shift->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </form>

    @if($showActiveBoard)
        <div id="line-groups" class="mt-6 space-y-3">
            @forelse($lineGroups as $group)
                <details id="line-{{ $group['key'] }}" class="group rounded-xl border border-slate-200 bg-white" @if((string) request('open_line') === $group['key'] || (string) $filters['line_id'] === $group['key']) open @endif>
                    <summary class="flex cursor-pointer list-none flex-wrap items-center gap-3 rounded-xl px-4 py-4 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 [&::-webkit-details-marker]:hidden">
                        <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="size-4 shrink-0 text-slate-500 transition-transform group-open:rotate-90"><path d="m7 4 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                        <span class="min-w-36 flex-1">
                            <span class="block font-bold text-slate-900">{{ $group['line']?->code ?? 'Sin línea' }}</span>
                            @if($group['line']?->name && strcasecmp($group['line']->name, $group['line']->code) !== 0)<span class="block text-xs text-slate-500">{{ $group['line']->name }}</span>@endif
                        </span>
                        <span class="flex flex-wrap gap-2 text-xs font-semibold">
                            <span class="rounded-full bg-sky-100 px-3 py-1 text-sky-800">Pendiente · {{ number_format($group['counts']['requested'] ?? 0) }}</span>
                            <span class="rounded-full bg-violet-100 px-3 py-1 text-violet-800">En preparación · {{ number_format($group['counts']['in_progress'] ?? 0) }}</span>
                            <span class="rounded-full bg-amber-100 px-3 py-1 text-amber-800">Lista para entregar · {{ number_format($group['counts']['attended'] ?? 0) }}</span>
                        </span>
                    </summary>
                    <div class="grid gap-3 border-t border-slate-200 p-3 lg:grid-cols-3">
                        @foreach($group['columns'] as $status => $requests)
                            @include('label_requests.partials.status-column', ['sectionId' => 'line-'.$group['key'].'-'.$status])
                        @endforeach
                    </div>
                </details>
            @empty
                <p class="rounded-xl border border-dashed border-slate-300 px-4 py-8 text-center text-sm text-slate-500">No hay requisiciones con los filtros seleccionados.</p>
            @endforelse
            @if($lineGroups->hasPages())
                <div class="pt-2">{{ $lineGroups->links() }}</div>
            @endif
        </div>
    @else
        <div class="mt-6 grid gap-4">
            @foreach($columns as $status => $requests)
                @include('label_requests.partials.status-column', ['sectionId' => 'requests-'.$status])
            @endforeach
        </div>
    @endif
</div>
@endsection
