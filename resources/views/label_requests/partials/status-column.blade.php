<section id="{{ $sectionId }}" aria-labelledby="heading-{{ $sectionId }}" class="min-w-0 rounded-xl border border-slate-200 bg-slate-50">
    <header class="flex items-center gap-2.5 border-b border-slate-200 px-4 py-3">
        <span aria-hidden="true" @class(['size-2.5 shrink-0 rounded-full', match ($status) {
            \App\Models\LabelRequest::STATUS_REQUESTED => 'bg-sky-500',
            \App\Models\LabelRequest::STATUS_IN_PROGRESS => 'bg-violet-500',
            \App\Models\LabelRequest::STATUS_READY_FOR_DELIVERY => 'bg-amber-500',
            \App\Models\LabelRequest::STATUS_COMPLETED => 'bg-emerald-500',
            \App\Models\LabelRequest::STATUS_CANCELLED => 'bg-red-500',
            default => 'bg-slate-500',
        }])></span>
        <h3 id="heading-{{ $sectionId }}" class="font-semibold text-slate-900">{{ $statusOptions[$status] }}</h3>
        <span class="ml-auto rounded-full border border-slate-200 bg-white px-2.5 py-0.5 text-sm font-semibold tabular-nums text-slate-700">{{ number_format($requests->total()) }}</span>
    </header>
    <div @class(['grid items-start gap-3 p-3', 'md:grid-cols-2 xl:grid-cols-3' => ! $showActiveBoard])>
        @forelse($requests as $row)
            @include('label_requests.partials.request-card', ['labelRequest' => $row['labelRequest']])
        @empty
            <p class="col-span-full rounded-lg border border-dashed border-slate-300 px-4 py-6 text-center text-sm text-slate-500">No hay requisiciones con los filtros seleccionados.</p>
        @endforelse
    </div>
    @if($requests->hasPages())
        <div class="border-t border-slate-200 p-3">
            {{ $requests->links($showActiveBoard ? 'pagination::simple-tailwind' : 'pagination::tailwind') }}
        </div>
    @endif
</section>
