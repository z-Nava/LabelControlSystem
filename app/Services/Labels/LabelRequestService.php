<?php

namespace App\Services\Labels;

use App\Models\LabelRequest;
use App\Models\LabelRequestLpkLabelGroup;
use App\Models\OracleJob;
use App\Models\ProductionLine;
use App\Services\Catalogs\MasterModelMappingService;
use App\Services\Catalogs\RatingAssemblyMappingService;
use App\Services\Kiosk\KioskLabelCatalogService;
use App\Services\Oracle\OracleJobService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LabelRequestService
{
    public function __construct(
        private readonly OracleJobService $oracleJobService,
        private readonly KioskLabelCatalogService $labelCatalog,
        private readonly LabelRequestJobAvailabilityService $availabilityService,
        private readonly LpkJobReservationCalculator $lpkReservationCalculator,
        private readonly MasterModelMappingService $masterModelMappingService,
        private readonly RatingAssemblyMappingService $ratingAssemblyMappingService,
        private readonly LostLabelReworkService $lostLabelReworks,
    ) {}

    public function describeProductionLine(OracleJob $job): array
    {
        $code = strtoupper(trim((string) $job->line));
        $line = $code === '' ? null : ProductionLine::query()
            ->where('active', true)->whereRaw('UPPER(TRIM(code)) = ?', [$code])->first();

        return ['code' => $code, 'id' => $line?->id];
    }

    /** @param Collection<int, OracleJob> $jobs */
    public function resolveProductionLine(Collection $jobs, string $field): ProductionLine
    {
        $resolved = null;
        foreach ($jobs as $job) {
            $description = $this->describeProductionLine($job);
            if ($description['code'] === '') {
                throw ValidationException::withMessages([$field => "El Job {$job->job_number} no tiene línea en Oracle Jobs."]);
            }
            if (! $description['id']) {
                throw ValidationException::withMessages([$field => "La línea {$description['code']} del Job {$job->job_number} no existe o no está activa en el catálogo de líneas."]);
            }
            if ($resolved && $resolved['id'] !== $description['id']) {
                throw ValidationException::withMessages([$field => "El Job {$job->job_number} pertenece a la línea {$description['code']}; todos los Jobs deben pertenecer a la línea {$resolved['code']}."]);
            }
            $resolved = $description;
        }
        if (! $resolved) {
            throw ValidationException::withMessages([$field => 'No hay Jobs para determinar la línea de la requisición.']);
        }

        return ProductionLine::query()->findOrFail($resolved['id']);
    }

    public function createKiosk(array $data, string $requestKind = LabelRequest::KIND_STANDARD): LabelRequest
    {
        $this->assertSupportedFolioMode($data);

        return DB::transaction(function () use ($data, $requestKind): LabelRequest {
            $source = $this->sourceForRework($data);
            $serialItems = $this->normalizeRequestItems(
                $data['serial_items'] ?? $data['serial_part_numbers'] ?? [],
            );
            $ratingItems = $this->normalizeRequestItems(
                $data['rating_items'] ?? $data['rating_part_numbers'] ?? [],
            );
            $shippingItems = $this->normalizeRequestItems($data['shipping_items'] ?? []);

            unset(
                $data['week'],
                $data['control_year'],
                $data['control_week'],
                $data['serial_items'],
                $data['serial_part_numbers'],
                $data['rating_items'],
                $data['rating_part_numbers'],
                $data['shipping_items'],
            );

            $data['request_kind'] = $requestKind === LabelRequest::KIND_LPK
                ? LabelRequest::KIND_LPK
                : LabelRequest::KIND_STANDARD;
            $data['inner_quantity_independent'] = true;
            if ($source) {
                $data['job_status'] = 'RE';
            }

            if ($data['request_kind'] !== LabelRequest::KIND_LPK || ! $data['include_shipping']) {
                $shippingItems = collect();
            }

            if ($data['request_kind'] === LabelRequest::KIND_LPK) {
                $data['shipping_part_number'] = null;
                $data['shipping_model'] = null;
            }

            $jobNumber = strtoupper(trim((string) ($data['job_number'] ?? '')));
            $job = OracleJob::query()
                ->whereRaw('UPPER(TRIM(job_number)) = ?', [$jobNumber])
                ->lockForUpdate()
                ->first();

            if (! $job) {
                throw ValidationException::withMessages([
                    'job_number' => 'El Job no existe en Oracle Jobs.',
                ]);
            }

            $data['line_id'] = $this->resolveProductionLine(collect([$job]), 'job_number')->id;

            $availability = $this->availabilityService->calculate($job);
            $requestedQuantity = (int) ($data['quantity_requested'] ?? 0);

            if (! in_array(($data['folio_mode'] ?? 'new'), LabelRequest::NON_RESERVING_FOLIO_MODES, true) && $requestedQuantity > $availability['available_quantity']) {
                throw ValidationException::withMessages([
                    'quantity_requested' => "La cantidad solicitada supera la disponibilidad actual del Job ({$availability['available_quantity']}).",
                ]);
            }

            $data['job_number'] = $jobNumber;
            $data['quantity_requested'] = (int) ($data['quantity_requested'] ?? 0);
            $context = collect();
            foreach (['serial', 'rating'] as $type) {
                $items = $type === 'serial' ? $serialItems : $ratingItems;
                $items = $data['include_'.$type] ? $items->map(function (array $item, int $index) use ($job, $type, $data): array {
                    $item['catalog_snapshot'] = $this->labelCatalog->resolve($job->assembly, $type, $item['part_number'], $item['catalog_mapping_id'] ?? null, $type.'_items.'.$index.'.catalog_mapping_id', in_array(($data['folio_mode'] ?? 'new'), LabelRequest::NON_RESERVING_FOLIO_MODES, true));

                    return $item;
                }) : collect();
                $this->labelCatalog->assertDistinct($items, $type.'_items');
                $context = $context->concat($items->pluck('catalog_snapshot'));
                if ($type === 'serial') {
                    $serialItems = $items;
                } else {
                    $ratingItems = $items;
                }
            }
            $folioContext = collect($context->all());
            foreach (['inner', 'shipping'] as $type) {
                if ($data['include_'.$type]) {
                    $context->push($this->labelCatalog->resolve($job->assembly, $type, (string) $data[$type.'_part_number'], $data[$type.'_catalog_mapping_id'] ?? null, $type.'_catalog_mapping_id'));
                }
                unset($data[$type.'_catalog_mapping_id']);
            }
            $data['catalog_context'] = $context->mapWithKeys(fn ($snapshot, $index) => ['line_'.$index => $snapshot])->all();
            $data['serial_standard'] = $this->labelCatalog->market($folioContext->isNotEmpty() ? $folioContext : $context, 'job_number') ?: $source?->serial_standard;
            $data['serial_part_number'] = $data['include_serial']
                ? data_get($serialItems->first(), 'part_number')
                : null;
            $data['label_part_number'] = $data['include_rating']
                ? data_get($ratingItems->first(), 'part_number')
                : null;
            $data['folio_start'] = null;
            $data['folio_end'] = null;
            $data['po_number'] = $this->valueOrOracleFallback($data['po_number'] ?? null, $job->ttl_cust_po);
            $data['destination'] = $this->valueOrOracleFallback($data['destination'] ?? null, $job->ship_code);

            $mappedModel = $this->masterModelMappingService
                ->resolveAssemblyPackagingModel($job->assembly);

            if ($mappedModel) {
                $data['model'] = $mappedModel;
                $data['inner_model'] = $data['include_inner'] ? $mappedModel : null;
                $data['shipping_model'] = $data['include_shipping'] ? $mappedModel : null;
                $serialItems = $this->applyModelToRequestItems($serialItems, $mappedModel);
                $ratingItems = $this->applyModelToRequestItems($ratingItems, $mappedModel);
                $shippingItems = $this->applyModelToRequestItems($shippingItems, $mappedModel);
            }

            $labelRequest = LabelRequest::query()->create($this->buildCreatePayload($data));

            if ($data['include_serial']) {
                $labelRequest->serials()->createMany(
                    $serialItems
                        ->map(fn (array $item, int $position) => [
                            'part_number' => $item['part_number'],
                            'model' => $item['model'],
                            'position' => $position + 1,
                        ])
                        ->all(),
                );
            }

            if ($data['include_rating']) {
                $labelRequest->ratings()->createMany(
                    $ratingItems
                        ->map(fn (array $item, int $position) => [
                            'part_number' => $item['part_number'],
                            'model' => $item['model'],
                            'position' => $position + 1,
                        ])
                        ->all(),
                );
            }

            if ($shippingItems->isNotEmpty()) {
                $labelRequest->shippingItems()->createMany(
                    $shippingItems
                        ->map(fn (array $item, int $position) => [
                            'item_reference' => $item['part_number'],
                            'model' => $item['model'],
                            'position' => $position + 1,
                        ])
                        ->all(),
                );
            }

            if ($source) {
                $this->lostLabelReworks->assertValid($labelRequest, $source);
            }

            return $labelRequest->load(['line', 'shift', 'serials', 'ratings', 'shippingItems']);
        }, attempts: 3);
    }

    public function createKioskLpk(array $data): LabelRequest
    {
        $this->assertSupportedFolioMode($data);

        return DB::transaction(function () use ($data): LabelRequest {
            $source = $this->sourceForRework($data);
            $labelGroups = collect($data['lpk_label_groups'] ?? []);
            $shippingGroups = collect($data['lpk_shipping_groups'] ?? []);
            $reservedByJob = $this->lpkReservationCalculator->calculate($labelGroups);
            $jobNumbers = $this->lpkJobNumbers($labelGroups, $shippingGroups);
            $jobs = $this->lockAndValidateLpkJobs($jobNumbers, in_array(($data['folio_mode'] ?? 'new'), LabelRequest::NON_RESERVING_FOLIO_MODES, true) ? collect() : $reservedByJob);
            $data['line_id'] = $this->resolveProductionLine($jobs->values(), 'lpk_label_groups')->id;
            $mappedModelsByAssembly = $this->masterModelMappingService
                ->resolveAssemblyPackagingModels($jobs->pluck('assembly'));
            $labelGroups = $this->applyMappedModelsToLpkGroups(
                $labelGroups,
                $jobs,
                $mappedModelsByAssembly,
            );
            $shippingGroups = $this->applyMappedModelsToLpkGroups(
                $shippingGroups,
                $jobs,
                $mappedModelsByAssembly,
            );
            $shippingGroups = $this->prepareLpkShippingGroups($shippingGroups, $jobs);

            $folioSnapshots = collect();
            foreach (['label' => $labelGroups, 'shipping' => $shippingGroups] as $kind => $groups) {
                $groups = $groups->map(function (array $group, int $groupIndex) use ($jobs, $kind, $folioSnapshots, $data): array {
                    $type = $kind === 'shipping' ? 'shipping' : $group['label_type'];
                    $items = collect($group['items'])->map(function (array $item, int $index) use ($jobs, $kind, $group, $groupIndex, $type, $data): array {
                        $item['catalog_snapshot'] = $this->labelCatalog->resolve($jobs->get($item['job_number'])?->assembly, $type, $group['part_number'], $item['catalog_mapping_id'] ?? null, 'lpk_'.$kind.'_groups.'.$groupIndex.'.items.'.$index.'.catalog_mapping_id', in_array(($data['folio_mode'] ?? 'new'), LabelRequest::NON_RESERVING_FOLIO_MODES, true));

                        return $item;
                    });
                    foreach ($items->groupBy('job_number') as $jobItems) {
                        $this->labelCatalog->assertDistinct($jobItems->values()->map(fn ($item) => [...$item, 'part_number' => $group['part_number']]), 'lpk_'.$kind.'_groups.'.$groupIndex.'.items', includeModel: true, includeControl: in_array($type, ['serial', 'rating'], true));
                    }
                    if (in_array($type, ['serial', 'rating'], true)) {
                        foreach ($items as $item) {
                            $folioSnapshots->push($item['catalog_snapshot']);
                        }
                    }
                    $group['items'] = $items->all();

                    return $group;
                });
                if ($kind === 'label') {
                    $labelGroups = $groups;
                } else {
                    $shippingGroups = $groups;
                }
            }
            $market = $this->labelCatalog->market($folioSnapshots, 'lpk_label_groups');
            if (! $source) {
                $this->validateLpkSerialQuantities($labelGroups);
            }
            if ($folioSnapshots->isEmpty()) {
                $otherSnapshots = $labelGroups->concat($shippingGroups)->flatMap(fn ($group) => array_column($group['items'], 'catalog_snapshot'));
                if ($otherSnapshots->pluck('market')->filter()->unique()->count() === 1) {
                    $market = $this->labelCatalog->market($otherSnapshots, 'lpk_label_groups');
                }
            }
            $market ??= $source?->serial_standard;
            $context = [];
            $firstLabelGroup = $labelGroups->first();
            $firstShippingGroup = $shippingGroups->first();
            $firstProductionItem = data_get($firstLabelGroup, 'items.0');
            $firstShippingItem = data_get($firstShippingGroup, 'items.0');
            $allShippingItems = $shippingGroups->flatMap(fn (array $group) => $group['items']);
            $representativeJob = data_get($firstProductionItem, 'job_number')
                ?: data_get($firstShippingItem, 'job_number');
            $serialGroup = $labelGroups->firstWhere('label_type', LabelRequestLpkLabelGroup::TYPE_SERIAL);
            $ratingGroup = $labelGroups->firstWhere('label_type', LabelRequestLpkLabelGroup::TYPE_RATING);
            $innerGroup = $labelGroups->firstWhere('label_type', LabelRequestLpkLabelGroup::TYPE_INNER);

            $labelRequest = LabelRequest::query()->create([
                'request_kind' => LabelRequest::KIND_LPK,
                'inner_quantity_independent' => true,
                'folio_mode' => $data['folio_mode'] ?? 'new',
                ...($source ? ['job_status' => 'RE'] : []),
                'source_label_request_id' => $source?->id,
                'rework_reason' => $source ? $data['rework_reason'] : null,
                'request_date' => $data['request_date'],
                'line_id' => $data['line_id'],
                'shift_id' => $data['shift_id'],
                'leader_name' => $data['leader_name'],
                'requested_by_name' => $data['requested_by_name'],
                'requested_by_user_id' => $data['requested_by_user_id'],
                'job_number' => $representativeJob,
                'model' => data_get($firstProductionItem, 'model'),
                'quantity_requested' => $reservedByJob->sum(),
                'shipping_quantity' => $shippingGroups->sum('quantity') ?: null,
                'serial_standard' => $market,
                'serial_part_number' => data_get($serialGroup, 'part_number'),
                'label_part_number' => data_get($ratingGroup, 'part_number'),
                'inner_part_number' => data_get($innerGroup, 'part_number'),
                'inner_model' => data_get($innerGroup, 'items.0.model'),
                'shipping_part_number' => data_get($firstShippingGroup, 'part_number'),
                'shipping_model' => data_get($firstShippingGroup, 'items.0.model'),
                'po_number' => $this->commonShippingValue($allShippingItems, 'po_number'),
                'destination' => $this->commonShippingValue($allShippingItems, 'destination'),
                'folio_start' => null,
                'folio_end' => null,
                'include_serial' => $serialGroup !== null,
                'include_rating' => $ratingGroup !== null,
                'include_inner' => $innerGroup !== null,
                'include_shipping' => $shippingGroups->isNotEmpty(),
                'status' => LabelRequest::STATUS_REQUESTED,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($labelGroups as $groupPosition => $groupData) {
                $group = $labelRequest->lpkLabelGroups()->create([
                    'label_type' => $groupData['label_type'],
                    'part_number' => $groupData['part_number'],
                    'position' => $groupPosition + 1,
                ]);

                $createdItems = $group->items()->createMany(
                    collect($groupData['items'])
                        ->map(fn (array $item, int $itemPosition): array => [
                            'job_number' => $item['job_number'],
                            'model' => $item['model'],
                            'po_number' => $this->valueOrOracleFallback(null, $jobs->get($item['job_number'])?->ttl_cust_po),
                            'quantity' => (int) $item['quantity'],
                            'position' => $itemPosition + 1,
                        ])
                        ->all(),
                );
                foreach ($createdItems as $index => $item) {
                    $context['item_'.$item->id] = $groupData['items'][$index]['catalog_snapshot'];
                }
            }

            foreach ($shippingGroups as $groupPosition => $groupData) {
                $group = $labelRequest->lpkShippingGroups()->create([
                    'part_number' => $groupData['part_number'],
                    'quantity' => (int) $groupData['quantity'],
                    'po_number' => $groupData['po_number'],
                    'destination' => $groupData['destination'],
                    'position' => $groupPosition + 1,
                ]);

                $group->items()->createMany(
                    collect($groupData['items'])
                        ->map(fn (array $item, int $itemPosition): array => [
                            'job_number' => $item['job_number'],
                            'model' => $item['model'],
                            'po_number' => $item['po_number'],
                            'destination' => $item['destination'],
                            'position' => $itemPosition + 1,
                        ])
                        ->all(),
                );
                $context['shipping_'.$group->id] = ['items' => array_column($groupData['items'], 'catalog_snapshot')];
            }

            $labelRequest->update(['catalog_context' => $context]);

            if ($source) {
                $this->lostLabelReworks->assertValid($labelRequest, $source);
            }

            return $labelRequest->load([
                'line',
                'shift',
                'lpkLabelGroups.items',
                'lpkShippingGroups.items',
            ]);
        }, attempts: 3);
    }

    public function lookupOracleJob(string $jobNumber): array
    {
        $payload = $this->oracleJobService->buildLookupPayload($jobNumber);

        if (! ($payload['found'] ?? false)) {
            return $payload;
        }

        $job = $this->oracleJobService->findByJobNumber($jobNumber);

        if (! $job) {
            return $payload;
        }

        return [
            ...$payload,
            'production_line' => $this->describeProductionLine($job),
            'mapped_model' => $this->masterModelMappingService
                ->resolveAssemblyPackagingModel($job->assembly),
            'rating_options' => $this->ratingAssemblyMappingService
                ->activeOptionsForAssembly($job->assembly)
                ->values()
                ->all(),
            ...$this->availabilityService->calculate($job),
        ];
    }

    public function startPreparation(LabelRequest $labelRequest, ?int $userId): LabelRequest
    {
        if (! $labelRequest->canStartPreparation()) {
            throw ValidationException::withMessages([
                'status' => 'Solo una requisición pendiente puede iniciar preparación.',
            ]);
        }

        throw ValidationException::withMessages([
            'status' => 'Revisa la requisición, calcula los folios y libera el trabajo antes de iniciar preparación.',
        ]);
    }

    public function markReadyForDelivery(LabelRequest $labelRequest, ?int $userId): LabelRequest
    {
        if (! $labelRequest->canMarkReadyForDelivery()) {
            throw ValidationException::withMessages([
                'status' => 'Solo una requisición en preparación puede marcarse como lista para entregar.',
            ]);
        }

        throw ValidationException::withMessages([
            'status' => 'Confirma cada tarea de impresión. El cierre genera automáticamente el concentrado JOB.',
        ]);
    }

    public function confirmDelivery(LabelRequest $labelRequest, ?int $userId): LabelRequest
    {
        if (! in_array($labelRequest->folio_mode, array_keys(LabelRequest::FOLIO_MODES), true)) {
            throw ValidationException::withMessages(['folio_mode' => 'Este tipo de trabajo ya no se puede procesar desde la aplicación.']);
        }

        if (! $labelRequest->canConfirmDelivery()) {
            throw ValidationException::withMessages([
                'status' => 'Solo una requisición lista para entregar puede confirmarse como entregada.',
            ]);
        }

        $labelRequest->update([
            'status' => LabelRequest::STATUS_COMPLETED,
            'delivered_at' => now(),
            'delivered_by_user_id' => $userId,
        ]);

        return $labelRequest->refresh();
    }

    public function cancel(LabelRequest $labelRequest, ?int $userId = null): LabelRequest
    {
        if (! $labelRequest->canCancel()) {
            throw ValidationException::withMessages([
                'status' => 'Solo se pueden cancelar requisiciones pendientes o en preparación.',
            ]);
        }

        return DB::transaction(function () use ($labelRequest, $userId) {
            $locked = LabelRequest::whereKey($labelRequest->id)->lockForUpdate()->firstOrFail();
            if (! $locked->canCancel()) {
                throw ValidationException::withMessages(['status' => 'Esta requisición ya está cerrada.']);
            }
            $locked->update(['status' => LabelRequest::STATUS_CANCELLED, 'cancelled_at' => now(), 'cancelled_by_user_id' => $userId]);
            if ($locked->released_at) {
                $locked->workTasks()->where('status', 'pending')->update(['status' => 'cancelled']);
                DB::table('serial_ranges')->where('label_request_id', $locked->id)->update(['status' => 'cancelled', 'updated_at' => now()]);
                DB::table('label_administration_events')->insert([
                    'label_request_id' => $locked->id, 'user_id' => $userId, 'action' => 'cancelled',
                    'details' => json_encode(['folios_retained' => true]), 'created_at' => now(),
                ]);
            }

            return $locked;
        }, 3);
    }

    private function buildCreatePayload(array $data): array
    {
        $payload = $data;
        $payload['status'] = LabelRequest::STATUS_REQUESTED;

        $jobNumber = (string) ($payload['job_number'] ?? '');

        if ($jobNumber === '') {
            return $payload;
        }

        $job = $this->oracleJobService->findByJobNumber($jobNumber);

        if (! $job) {
            return $payload;
        }

        if (empty($payload['po_number'])) {
            $payload['po_number'] = strtoupper(trim((string) $job->ttl_cust_po));
        }

        if (empty($payload['destination'])) {
            $payload['destination'] = strtoupper(trim((string) $job->ship_code));
        }

        return $payload;
    }

    private function assertSupportedFolioMode(array $data): void
    {
        if (! in_array($data['folio_mode'] ?? 'new', array_keys(LabelRequest::FOLIO_MODES), true)) {
            throw ValidationException::withMessages(['folio_mode' => 'Selecciona folios nuevos o retrabajo por faltantes con folios nuevos.']);
        }
    }

    private function sourceForRework(array &$data): ?LabelRequest
    {
        if (($data['folio_mode'] ?? 'new') !== LabelRequest::FOLIO_MODE_LOST_REWORK) {
            unset($data['source_label_request_id'], $data['source_label_request_reference'], $data['rework_reason']);

            return null;
        }

        $source = LabelRequest::query()->whereKey($data['source_label_request_id'] ?? 0)->lockForUpdate()->first();
        if (! $source || ! filled($data['rework_reason'] ?? null)) {
            throw ValidationException::withMessages([
                'source_label_request_id' => 'Indica la requisición original y el motivo del faltante.',
            ]);
        }

        unset($data['source_label_request_reference']);

        return $source;
    }

    private function valueOrOracleFallback(mixed $value, mixed $oracleValue): ?string
    {
        $normalizedValue = strtoupper(trim((string) $value));

        if ($normalizedValue !== '') {
            return $normalizedValue;
        }

        $fallback = strtoupper(trim((string) $oracleValue));

        return $fallback !== '' ? $fallback : null;
    }

    private function validateLpkSerialQuantities(Collection $groups): void
    {
        $ratings = [];
        foreach ($groups->where('label_type', LabelRequestLpkLabelGroup::TYPE_RATING) as $group) {
            foreach ($group['items'] as $item) {
                $ratings[$item['job_number']][$item['model'] ?? ''][$group['part_number']] = (int) $item['quantity'];
            }
        }

        $paired = [];
        foreach ($groups->where('label_type', LabelRequestLpkLabelGroup::TYPE_SERIAL) as $groupIndex => $group) {
            foreach ($group['items'] as $index => $item) {
                $job = $item['job_number'];
                $model = $item['model'] ?? '';
                $candidates = $ratings[$job][$model] ?? [];
                $control = $item['catalog_snapshot']['rating_part_number'] ?? null;
                $path = "lpk_label_groups.{$groupIndex}.items.{$index}.quantity";
                if ($control === null && count($candidates) > 1) {
                    throw ValidationException::withMessages([$path => "Hay varios Ratings para el Job {$job} y modelo {$model}. Identifica el Rating de este Serial en el catálogo o solicita cada pareja por separado."]);
                }
                $control ??= array_key_first($candidates);
                if ($control === null || ! isset($candidates[$control])) {
                    $rating = $control === null ? 'Rating' : "Rating {$control}";
                    throw ValidationException::withMessages([$path => "El Serial {$group['part_number']} del Job {$job} requiere {$rating} para el mismo Job y modelo."]);
                }
                if (isset($paired[$job][$model][$control])) {
                    throw ValidationException::withMessages([$path => "El Rating {$control} del Job {$job} ya está ligado a otro Serial del mismo modelo."]);
                }
                if ((int) $item['quantity'] !== $candidates[$control]) {
                    throw ValidationException::withMessages([$path => "Serial y Rating {$control} deben tener la misma cantidad para el Job {$job}."]);
                }
                $paired[$job][$model][$control] = true;
            }
        }
    }

    private function prepareLpkShippingGroups(Collection $groups, Collection $jobs): Collection
    {
        return $groups->map(function (array $group) use ($jobs): array {
            $group['items'] = collect($group['items'])->map(function (array $item) use ($jobs): array {
                $job = $jobs->get($item['job_number']);
                $item['po_number'] = $this->valueOrOracleFallback($item['po_number'] ?? null, $job?->ttl_cust_po);
                $item['destination'] = $this->valueOrOracleFallback($item['destination'] ?? null, $job?->ship_code);

                return $item;
            })->all();

            $items = collect($group['items']);
            $group['po_number'] = $this->commonShippingValue($items, 'po_number');
            $group['destination'] = $this->commonShippingValue($items, 'destination');

            return $group;
        });
    }

    private function commonShippingValue(Collection $items, string $field): ?string
    {
        $values = $items->pluck($field)->unique();

        return $values->count() === 1 ? $values->first() : null;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $labelGroups
     * @param  Collection<int, array<string, mixed>>  $shippingGroups
     * @return Collection<int, string>
     */
    private function lpkJobNumbers(Collection $labelGroups, Collection $shippingGroups): Collection
    {
        return $labelGroups
            ->concat($shippingGroups)
            ->flatMap(fn (array $group): array => $group['items'])
            ->pluck('job_number')
            ->unique()
            ->sort()
            ->values();
    }

    /**
     * @param  Collection<int, string>  $jobNumbers
     * @param  Collection<string, int>  $reservedByJob
     * @return Collection<string, OracleJob>
     */
    private function lockAndValidateLpkJobs(Collection $jobNumbers, Collection $reservedByJob): Collection
    {
        if ($jobNumbers->isEmpty() || $jobNumbers->count() > 200) {
            throw ValidationException::withMessages([
                'lpk_label_groups' => 'La requisición debe incluir entre 1 y 200 Jobs distintos.',
            ]);
        }

        $jobs = OracleJob::query()
            ->where(function ($query) use ($jobNumbers): void {
                foreach ($jobNumbers as $jobNumber) {
                    $query->orWhereRaw('UPPER(TRIM(job_number)) = ?', [$jobNumber]);
                }
            })
            ->orderBy('job_number')
            ->lockForUpdate()
            ->get()
            ->keyBy(fn (OracleJob $job): string => strtoupper(trim((string) $job->job_number)));

        foreach ($jobNumbers as $jobNumber) {
            /** @var OracleJob|null $job */
            $job = $jobs->get($jobNumber);

            if (! $job) {
                throw ValidationException::withMessages([
                    'lpk_label_groups' => "El Job {$jobNumber} no existe en Oracle Jobs.",
                ]);
            }

            if (! $this->oracleJobService->isPackagingJob($job)) {
                throw ValidationException::withMessages([
                    'lpk_label_groups' => $this->oracleJobService->classificationValidationMessage('packaging'),
                ]);
            }

            $requestedQuantity = $reservedByJob->get($jobNumber);

            if ($requestedQuantity === null) {
                continue;
            }

            $availability = $this->availabilityService->calculate($job);

            if ($requestedQuantity > $availability['available_quantity']) {
                throw ValidationException::withMessages([
                    'lpk_label_groups' => "La cantidad solicitada para el Job {$jobNumber} supera su disponibilidad actual ({$availability['available_quantity']}).",
                ]);
            }
        }

        return $jobs;
    }

    /**
     * @return Collection<int, array{part_number: string, model: ?string}>
     */
    private function normalizeRequestItems(mixed $items): Collection
    {
        return collect(is_array($items) ? $items : [$items])
            ->map(fn ($item) => is_array($item)
                ? [
                    'part_number' => strtoupper(trim((string) ($item['part_number'] ?? ''))),
                    'catalog_mapping_id' => $item['catalog_mapping_id'] ?? null,
                    'model' => $this->nullableUppercase($item['model'] ?? null),
                ]
                : [
                    'part_number' => strtoupper(trim((string) $item)),
                    'model' => null,
                ])
            ->filter(fn (array $item) => $item['part_number'] !== '')
            ->values();
    }

    /**
     * @param  Collection<int, array{part_number: string, model: ?string}>  $items
     * @return Collection<int, array{part_number: string, model: string}>
     */
    private function applyModelToRequestItems(Collection $items, string $model): Collection
    {
        return $items->map(fn (array $item): array => [
            ...$item,
            'model' => $model,
        ]);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $groups
     * @param  Collection<string, OracleJob>  $jobs
     * @param  array<string, string>  $mappedModelsByAssembly
     * @return Collection<int, array<string, mixed>>
     */
    private function applyMappedModelsToLpkGroups(
        Collection $groups,
        Collection $jobs,
        array $mappedModelsByAssembly,
    ): Collection {
        return $groups->map(function (array $group) use ($jobs, $mappedModelsByAssembly): array {
            $group['items'] = collect($group['items'] ?? [])
                ->map(function (array $item) use ($jobs, $mappedModelsByAssembly): array {
                    $jobNumber = strtoupper(trim((string) ($item['job_number'] ?? '')));
                    $job = $jobs->get($jobNumber);
                    $assembly = strtoupper(trim((string) ($job?->assembly ?? '')));
                    $mappedModel = $mappedModelsByAssembly[$assembly] ?? null;

                    if ($mappedModel) {
                        $item['model'] = $mappedModel;
                    }

                    return $item;
                })
                ->all();

            return $group;
        });
    }

    private function nullableUppercase(mixed $value): ?string
    {
        $normalized = strtoupper(trim((string) $value));

        return $normalized !== '' ? $normalized : null;
    }
}
