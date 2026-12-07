<?php

namespace App\Services\Labels;

use App\Models\LabelRequest;
use App\Models\OracleJob;
use App\Models\User;
use App\Services\Oracle\OracleJobService;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class KioskLabelReworkService
{
    public function __construct(
        private readonly OracleJobService $oracleJobs,
        private readonly LabelRequestService $labelRequests,
    ) {}

    /** Called inside the same transaction as the source lock and kiosk receipt. */
    public function create(LabelRequest $source, array $data, User $actor): LabelRequest
    {
        $rows = $this->selectedRows($source, $data);
        $jobNumbers = $rows->flatMap(fn ($row) => collect($row['jobs'])->pluck('job_number'))
            ->map(fn ($number) => strtoupper(trim((string) $number)))->unique()->sort()->values();
        $jobs = OracleJob::query()->where(function ($query) use ($jobNumbers) {
            foreach ($jobNumbers as $number) {
                $query->orWhereRaw('UPPER(TRIM(job_number)) = ?', [$number]);
            }
        })->orderBy('job_number')->lockForUpdate()->get()
            ->keyBy(fn ($job) => strtoupper(trim((string) $job->job_number)));
        foreach ($jobNumbers as $number) {
            if (! $jobs->has($number)) {
                throw ValidationException::withMessages(['selected' => "El Job {$number} ya no existe en Oracle Jobs."]);
            }
        }
        $line = $this->labelRequests->resolveProductionLine($jobs->values(), 'selected');
        $types = $rows->groupBy('task.label_type');
        $shipping = $types->get('shipping', collect());
        if ($source->isLpk() && $shipping->count() > 1) {
            throw ValidationException::withMessages(['selected' => 'Selecciona un solo grupo Shipping LPK por retrabajo.']);
        }
        $production = $rows->reject(fn ($row) => $row['task']->label_type === 'shipping');
        $job = ($production->first() ?? $rows->first())['jobs'][0];
        $headerJobs = ($shipping->isNotEmpty() ? $shipping : $production)->flatMap(fn ($row) => $row['jobs']);
        $request = LabelRequest::create([
            ...Arr::only($data, ['request_date', 'shift_id', 'leader_name', 'rework_reason', 'notes']),
            'line_id' => $line->id,
            'folio_mode' => LabelRequest::FOLIO_MODE_LOST_REWORK,
            'request_kind' => $source->request_kind,
            'source_label_request_id' => $source->id,
            'serial_standard' => $source->serial_standard,
            'job_status' => 'RE',
            'status' => LabelRequest::STATUS_REQUESTED,
            'requested_by_name' => $actor->name,
            'requested_by_user_id' => $actor->id,
            'job_number' => $job['job_number'],
            'model' => $job['model'],
            'po_number' => $this->common($headerJobs, 'po_number'),
            'destination' => $this->common($headerJobs, 'destination'),
            'quantity_requested' => $production->filter(fn ($row) => in_array($row['task']->label_type, ['serial', 'rating'], true))
                ->groupBy('jobs.0.job_number')->sum(fn ($items) => $items->max('quantity')),
            'inner_quantity' => $source->isLpk() ? null : ($types->get('inner', collect())->first()['quantity'] ?? null),
            'inner_quantity_independent' => true,
            'shipping_quantity' => $shipping->first()['quantity'] ?? null,
            'include_serial' => $types->has('serial'),
            'include_rating' => $types->has('rating'),
            'include_inner' => $types->has('inner'),
            'include_shipping' => $types->has('shipping'),
            'serial_part_number' => data_get($types, 'serial.0.task.part_number'),
            'label_part_number' => data_get($types, 'rating.0.task.part_number'),
            'inner_part_number' => data_get($types, 'inner.0.task.part_number'),
            'inner_model' => data_get($types, 'inner.0.jobs.0.model'),
            'shipping_part_number' => data_get($types, 'shipping.0.task.part_number'),
            'shipping_model' => data_get($types, 'shipping.0.jobs.0.model'),
        ]);
        $this->storeLines($request, $source, $types);

        return $request;
    }

    private function selectedRows(LabelRequest $source, array $data): Collection
    {
        $options = LabelReworkOption::fromTasks($source->workTasks()->lockForUpdate()->get());
        $rows = collect();
        $destinationsByPo = [];
        foreach ($data['selected'] as $key) {
            $option = $options->get($key);
            if (! $option || $option->unavailable || ! isset($data['details'][$key])) {
                throw ValidationException::withMessages(['selected' => 'Vuelve a elegir las etiquetas disponibles. Rating y Serial se solicitan juntas cuando forman un juego.']);
            }
            $task = $option->task;
            $detail = $data['details'][$key];
            $quantity = (int) $detail['quantity'];
            $maximum = $task->label_type === 'inner' ? min($option->quantity(), LabelRequest::MAX_INNER_QUANTITY) : $option->quantity();
            if ($quantity < 1 || $quantity > $maximum) {
                throw ValidationException::withMessages(["details.{$key}.quantity" =>
                    "La cantidad para {$task->part_number} debe estar entre 1 y {$maximum}."]);
            }
            $jobs = $task->jobs ?? [];
            if (! $jobs || array_keys($jobs) !== array_keys($detail['jobs'] ?? [])) {
                throw ValidationException::withMessages(['details' => 'Revisa los Jobs de las etiquetas seleccionadas.']);
            }
            foreach ($jobs as $index => $job) {
                $edited = $detail['jobs'][$index];
                $fields = $source->isLpk() ? $edited : $data;
                $po = $fields['po_number'] ?? null;
                $destination = $fields['destination'] ?? null;
                $originalPo = $source->isLpk() ? ($job['po_number'] ?? $task->po_number) : $source->po_number;
                $lookupPo = strtoupper(trim((string) $po));
                if ($lookupPo !== '' && $lookupPo !== strtoupper(trim((string) $originalPo))) {
                    $choices = $destinationsByPo[$lookupPo] ??= $this->oracleJobs->destinationOptionsForPo($lookupPo);
                    $field = $source->isLpk() ? "details.{$key}.jobs.{$index}.destination" : 'destination';
                    if ($destination === null && count($choices) > 1) {
                        throw ValidationException::withMessages([$field => "La PO {$po} tiene varios destinos. Indica cuál corresponde a este Job."]);
                    }
                    $destination ??= $choices[0]['destination'] ?? null;
                    if (mb_strlen($destination ?? '') > 80) {
                        throw ValidationException::withMessages([$field => "El destino de la PO {$po} supera los 80 caracteres. Captura una referencia más corta."]);
                    }
                }
                $jobs[$index] = [
                    'job_number' => $job['job_number'],
                    'model' => $edited['model'],
                    'po_number' => $po,
                    'destination' => $destination,
                ];
            }

            foreach (array_filter([$task, $option->serial]) as $original) {
                if ($rows->has($original->id)) {
                    throw ValidationException::withMessages(['selected' => 'Estos juegos comparten una misma etiqueta Rating de origen. Selecciona un juego para esa Rating.']);
                }
                $rows->put($original->id, [
                    'task' => $original, 'jobs' => $jobs, 'quantity' => $quantity, 'option' => $option->key(),
                    'rating_part_number' => $task->label_type === 'rating' ? $task->part_number : null,
                ]);
            }
        }

        return $rows->values();
    }

    private function storeLines(LabelRequest $request, LabelRequest $source, Collection $types): void
    {
        $context = [];
        $index = 0;
        foreach (['serial', 'rating', 'inner', 'shipping'] as $type) {
            $groups = [];
            foreach ($types->get($type, []) as $position => $row) {
                $task = $row['task'];
                $part = $task->part_number;
                $item = $row['jobs'][0];
                if ($source->isLpk() && $type === 'shipping') {
                    $jobs = collect($row['jobs']);
                    $group = $request->lpkShippingGroups()->create([
                        'part_number' => $part, 'quantity' => $row['quantity'], 'position' => 1,
                        'po_number' => $this->common($jobs, 'po_number'), 'destination' => $this->common($jobs, 'destination'),
                    ]);
                    foreach ($jobs as $i => $shippingJob) {
                        $group->items()->create([...$shippingJob, 'position' => $i + 1]);
                    }
                    $key = 'shipping_'.$group->id;
                } elseif ($source->isLpk()) {
                    $group = $groups[$part] ??= $request->lpkLabelGroups()->create([
                        'label_type' => $type, 'part_number' => $part, 'position' => $index + 1,
                    ]);
                    $created = $group->items()->create([
                        ...Arr::only($item, ['job_number', 'model', 'po_number']),
                        'quantity' => $row['quantity'], 'position' => $position + 1,
                    ]);
                    $key = 'item_'.$created->id;
                } else {
                    $fields = ['model' => $item['model'], 'position' => $position + 1];
                    match ($type) {
                        'serial' => $request->serials()->create([...$fields, 'part_number' => $part]),
                        'rating' => $request->ratings()->create([...$fields, 'part_number' => $part]),
                        'shipping' => $request->shippingItems()->create([...$fields, 'item_reference' => $part]),
                        'inner' => null, // Stored on the request itself.
                    };
                    $key = 'line_'.$index;
                }
                $snapshot = $source->catalog_context[$task->source_key] ?? [];
                if (in_array($type, ['serial', 'rating'], true)) {
                    $snapshot['market'] = $source->serial_standard;
                    $snapshot['rating_part_number'] = $row['rating_part_number'];
                    $snapshot['folio_family'] = $task->folio_family;
                }
                $context[$key] = [...$snapshot, 'source_task_id' => $task->id, 'rework_option' => $row['option']];
                if ($source->isLpk() && $type !== 'shipping') {
                    $context[$key]['destination'] = $item['destination'];
                }
                if (! $source->isLpk()) {
                    $context[$key]['rework_quantity'] = $row['quantity'];
                }
                $index++;
            }
        }
        $request->update(['catalog_context' => $context]);
    }

    private function common(Collection $jobs, string $field): ?string
    {
        $values = $jobs->pluck($field)->unique();

        return $values->count() === 1 ? $values->first() : null;
    }
}
