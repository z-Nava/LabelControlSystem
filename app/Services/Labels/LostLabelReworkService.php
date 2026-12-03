<?php

namespace App\Services\Labels;

use App\Models\LabelRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class LostLabelReworkService
{
    public function search(string $reference, string $kind): Builder
    {
        return $this->eligibleSources($kind)->where(function (Builder $query) use ($reference) {
            $query->where('job_number', $reference)
                ->orWhereHas('lpkLabelGroups.items', fn ($items) => $items->where('job_number', $reference))
                ->orWhereHas('lpkShippingGroups.items', fn ($items) => $items->where('job_number', $reference));
            if (preg_match('/^#?([0-9]+)$/D', $reference, $match)) {
                $query->orWhere('label_requests.id', (int) $match[1]);
            }
        })->latest('id');
    }

    public function assertValid(LabelRequest $request, LabelRequest $source, ?Collection $lines = null): void
    {
        if ($source->id === $request->id || $source->request_kind !== $request->request_kind
            || ! $source->released_at || $source->status === LabelRequest::STATUS_CANCELLED
            || $source->isOriginalReprint()) {
            throw ValidationException::withMessages([
                'source_label_request_id' => 'Selecciona una requisición liberada del mismo tipo con etiquetas impresas.',
            ]);
        }

        // Older requests have no task references and retain their original validation.
        if (collect($request->catalog_context)->contains(fn ($snapshot) => isset($snapshot['source_task_id']))) {
            $this->assertPrintedTasks($request, $source, $lines ?? app(LabelWorkDefinitionService::class)->forRequest($request));

            return;
        }

        if ($request->include_inner || $request->include_shipping) {
            throw ValidationException::withMessages([
                'folio_mode' => 'La reposición con folios nuevos sólo puede contener etiquetas Serial o Rating.',
            ]);
        }

        if ($source->serial_standard && $request->serial_standard
            && $source->serial_standard !== $request->serial_standard) {
            throw ValidationException::withMessages([
                'source_label_request_id' => 'El mercado del retrabajo debe ser el mismo de la requisición original.',
            ]);
        }

        $requested = $this->folioLines($request);
        $original = $this->folioLines($source);
        $requestedTypes = $this->folioTypes($request);
        $originalTypes = $this->folioTypes($source);

        if ($originalTypes->isEmpty()) {
            throw ValidationException::withMessages([
                'source_label_request_id' => 'La requisición original no contiene etiquetas Serial ni Rating para reponer.',
            ]);
        }

        if ($requestedTypes->all() !== $originalTypes->all()) {
            throw ValidationException::withMessages([
                'folio_mode' => 'El retrabajo debe conservar los tipos Serial y/o Rating de la requisición original.',
            ]);
        }

        if ($requested->isEmpty() || $requested->pluck('type')->unique()->sort()->values()->all() !== $requestedTypes->all()) {
            throw ValidationException::withMessages([
                'folio_mode' => 'Captura las etiquetas Serial y/o Rating indicadas por la requisición original.',
            ]);
        }

        foreach ($requested as $line) {
            $matchingOriginal = $original->first(fn (array $item) => $this->identity($item) === $this->identity($line));
            if (! $matchingOriginal) {
                throw ValidationException::withMessages([
                    'source_label_request_id' => "La requisición original no contiene {$line['type']} {$line['part']} para Job {$line['job']} y modelo {$line['model']}.",
                ]);
            }
            if ($line['quantity'] > $matchingOriginal['quantity']) {
                throw ValidationException::withMessages([
                    'source_label_request_id' => 'La cantidad a reponer no puede superar la cantidad original de ese Job y etiqueta.',
                ]);
            }
        }

        $source->loadMissing('workTasks');
        foreach ($requested as $line) {
            if (! $source->workTasks->contains(fn ($task) => $task->status === 'completed'
                && strtolower((string) $task->label_type) === $line['type']
                && strtoupper((string) $task->part_number) === $line['part']
                && collect($task->jobs ?? [])->contains(fn ($job) => strtoupper((string) ($job['job_number'] ?? '')) === $line['job']))) {
                throw ValidationException::withMessages([
                    'source_label_request_id' => 'Cada etiqueta del retrabajo debe corresponder a una etiqueta impresa de la requisición original.',
                ]);
            }
        }
    }

    private function assertPrintedTasks(LabelRequest $request, LabelRequest $source, Collection $lines): void
    {
        $originals = $source->workTasks()->get()->keyBy('id');
        $options = LabelReworkOption::fromTasks($originals);
        $context = $request->catalog_context;
        $used = [];
        foreach ($lines as $key => $line) {
            $id = $context[$key]['source_task_id'] ?? null;
            $task = $originals->get($id);
            if (! $task || $task->status !== 'completed' || isset($used[$id]) || $task->label_type !== $line['label_type']
                || $task->part_number !== $line['part_number'] || $line['quantity'] < 1 || $line['quantity'] > $task->quantity
                || array_column($task->jobs, 'job_number') !== array_column($line['jobs'], 'job_number')
                || $request->serial_standard !== $source->serial_standard) {
                throw ValidationException::withMessages(['selected' => 'El detalle ya no coincide con las etiquetas impresas de la requisición original.']);
            }
            $used[$id] = $line;
        }

        $pairedRatings = [];
        foreach ($used as $id => $line) {
            if ($line['label_type'] !== 'serial') {
                continue;
            }
            $option = $options->get('set-'.$id);
            $rating = $option ? ($used[$option->task->id] ?? null) : null;
            if (! $option || $option->unavailable || ! $rating || isset($pairedRatings[$option->task->id])
                || $line['rating_part_number'] !== $rating['part_number'] || $line['quantity'] !== $rating['quantity']
                || $line['model'] !== $rating['model'] || $line['po_number'] !== $rating['po_number']
                || ($context[$line['source_key']]['rework_option'] ?? null) !== ($context[$rating['source_key']]['rework_option'] ?? null)) {
                throw ValidationException::withMessages(['tasks' => 'El retrabajo requiere el juego original de Rating y Serial con el mismo modelo, PO y cantidad. Revisa la solicitud en Kiosko.']);
            }
            $pairedRatings[$option->task->id] = true;
        }
        foreach ($used as $id => $line) {
            if ($line['label_type'] === 'rating' && ! isset($pairedRatings[$id]) && ! $options->has($id)) {
                throw ValidationException::withMessages(['tasks' => 'Esta Rating pertenece a un juego. Solicita su retrabajo junto con la Serial de origen.']);
            }
        }
    }

    /** @return Collection<int, array{type: string, part: string, job: string, model: string, quantity: int}> */
    private function folioLines(LabelRequest $request): Collection
    {
        return collect($request->requestedLabelLines())
            ->filter(fn (array $line) => in_array(strtolower((string) $line['type']), ['serial', 'rating'], true))
            ->map(fn (array $line) => [
                'type' => strtolower((string) $line['type']),
                'part' => strtoupper(trim((string) ($line['part_number'] ?? ''))),
                'job' => strtoupper(trim((string) ($line['job_number'] ?? $request->job_number))),
                'model' => strtoupper(trim((string) ($line['model'] ?? ''))),
                'quantity' => (int) $line['quantity'],
            ])->values();
    }

    private function identity(array $line): string
    {
        return implode('|', [$line['type'], $line['part'], $line['job'], $line['model']]);
    }

    /** @return Collection<int, string> */
    private function folioTypes(LabelRequest $request): Collection
    {
        return collect([
            $request->include_rating ? 'rating' : null,
            $request->include_serial ? 'serial' : null,
        ])->filter()->sort()->values();
    }

    public function eligibleSources(string $requestKind): Builder
    {
        return LabelRequest::query()
            ->where('request_kind', $requestKind)
            ->whereNotNull('released_at')
            ->where('status', '!=', LabelRequest::STATUS_CANCELLED)
            ->where(function (Builder $query): void {
                $query->whereNull('folio_mode')
                    ->orWhere('folio_mode', '!=', LabelRequest::FOLIO_MODE_REPRINT_ORIGINALS);
            })
            ->whereHas('workTasks', fn ($tasks) => $tasks->availableForRework());
    }
}
