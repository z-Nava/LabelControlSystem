<?php

namespace App\Services\Labels;

use App\Models\LabelRequest;
use App\Models\LabelWorkTask;
use App\Models\ProductionLine;
use App\Models\RatingAssemblyMapping;
use App\Models\SerialPeriod;
use App\Models\SerialRange;
use App\Models\Shift;
use App\Models\User;
use App\Support\SerialPeriods;
use App\Support\SerialStandards;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LabelRequestReadService
{
    private const INDEX_STATUS_OPTIONS = [
        'active' => 'Activas (todas)',
        ...LabelRequest::STATUS_LABELS,
        'all' => 'Todas',
    ];

    private const RANGE_STATUS_LABELS = ['reserved' => 'Reservado', 'completed' => 'Terminado', 'cancelled' => 'Cancelado'];

    public function __construct(
        private readonly LabelRoomAdministrationService $administration,
        private readonly LabelFolioService $folios,
    ) {}

    public function paginateForIndex(array $filters, int $perPage = 15): array
    {
        $validated = [
            'date_from' => $filters['date_from'] ?? null,
            'date_to' => $filters['date_to'] ?? null,
            'line_id' => $filters['line_id'] ?? null,
            'shift_id' => $filters['shift_id'] ?? null,
            'request_kind' => $filters['request_kind'] ?? null,
            'status' => $filters['status'] ?? 'active',
            'sku_np' => trim((string) ($filters['sku_np'] ?? '')),
        ];

        $query = LabelRequest::query()
            ->with([
                'line:id,name,code',
                'shift:id,name,code',
                'serials:id,label_request_id,part_number,model,position',
                'ratings:id,label_request_id,part_number,model,position',
                'shippingItems:id,label_request_id,item_reference,model,position',
                'lpkLabelGroups:id,label_request_id,label_type,part_number,position',
                'lpkLabelGroups.items:id,label_request_lpk_label_group_id,job_number,model,po_number,quantity,position',
                'lpkShippingGroups:id,label_request_id,part_number,quantity,po_number,destination,position',
                'lpkShippingGroups.items:id,label_request_lpk_shipping_group_id,job_number,model,po_number,destination,position',
            ])
            ->when($validated['date_from'], fn ($query, $value) => $query->whereDate('request_date', '>=', $value))
            ->when($validated['date_to'], fn ($query, $value) => $query->whereDate('request_date', '<=', $value))
            ->when($validated['line_id'], fn ($query, $value) => $query->where('line_id', $value))
            ->when($validated['shift_id'], fn ($query, $value) => $query->where('shift_id', $value))
            ->when($validated['request_kind'], fn ($query, $value) => $query->where('request_kind', $value))
            ->when($validated['sku_np'] !== '', function ($query) use ($validated) {
                $search = $validated['sku_np'];

                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('label_part_number', 'like', "%{$search}%")
                        ->orWhere('serial_part_number', 'like', "%{$search}%")
                        ->orWhere('inner_part_number', 'like', "%{$search}%")
                        ->orWhere('shipping_part_number', 'like', "%{$search}%")
                        ->orWhere('model', 'like', "%{$search}%")
                        ->orWhere('inner_model', 'like', "%{$search}%")
                        ->orWhere('shipping_model', 'like', "%{$search}%")
                        ->orWhereHas('serials', fn ($serialQuery) => $serialQuery
                            ->where('part_number', 'like', "%{$search}%")
                            ->orWhere('model', 'like', "%{$search}%"))
                        ->orWhereHas('ratings', fn ($ratingQuery) => $ratingQuery
                            ->where('part_number', 'like', "%{$search}%")
                            ->orWhere('model', 'like', "%{$search}%"))
                        ->orWhereHas('shippingItems', fn ($itemQuery) => $itemQuery
                            ->where('item_reference', 'like', "%{$search}%")
                            ->orWhere('model', 'like', "%{$search}%"))
                        ->orWhereHas('lpkLabelGroups', fn ($groupQuery) => $groupQuery
                            ->where('part_number', 'like', "%{$search}%")
                            ->orWhereHas('items', fn ($itemQuery) => $itemQuery
                                ->where('job_number', 'like', "%{$search}%")
                                ->orWhere('model', 'like', "%{$search}%")
                                ->orWhere('po_number', 'like', "%{$search}%")))
                        ->orWhereHas('lpkShippingGroups', fn ($groupQuery) => $groupQuery
                            ->where('part_number', 'like', "%{$search}%")
                            ->orWhere('po_number', 'like', "%{$search}%")
                            ->orWhere('destination', 'like', "%{$search}%")
                            ->orWhereHas('items', fn ($itemQuery) => $itemQuery
                                ->where('job_number', 'like', "%{$search}%")
                                ->orWhere('model', 'like', "%{$search}%")
                                ->orWhere('po_number', 'like', "%{$search}%")
                                ->orWhere('destination', 'like', "%{$search}%")))
                        ->orWhere('job_number', 'like', "%{$search}%")
                        ->orWhereIn('label_part_number', function ($labelSkuQuery) use ($search) {
                            $labelSkuQuery->select('label_part_number')
                                ->from('label_skus')
                                ->where('sku', 'like', "%{$search}%");
                        });
                });
            })
            ->orderBy('created_at')
            ->orderBy('id');

        $showActiveBoard = $validated['status'] === 'active';
        $columns = [];
        $lineGroups = null;
        if ($showActiveBoard) {
            [$lineGroups, $totalResults] = $this->paginateActiveLines($query);
        } else {
            $status = $validated['status'];
            $columnQuery = clone $query;
            if ($status !== 'all') {
                $columnQuery->where('status', $status);
            }

            $columns[$status] = $columnQuery
                ->paginate($perPage, ['*'], 'page')
                ->withQueryString()
                ->fragment('requests-'.$status)
                ->through(fn (LabelRequest $labelRequest): array => $this->buildIndexRow($labelRequest));
            $totalResults = $columns[$status]->total();
        }

        $lineRequests = LabelRequest::query()->select('line_id');
        if ($showActiveBoard) {
            $lineRequests->whereIn('status', LabelRequest::OPEN_STATUSES);
        } elseif ($validated['status'] !== 'all') {
            $lineRequests->where('status', $validated['status']);
        }

        return [
            'columns' => $columns,
            'lineGroups' => $lineGroups,
            'showActiveBoard' => $showActiveBoard,
            'totalResults' => $totalResults,
            'filters' => $validated,
            'statusOptions' => self::INDEX_STATUS_OPTIONS,
            'lines' => ProductionLine::query()
                ->whereIn('id', $lineRequests)
                ->orderBy('name')->get(['id', 'name', 'code', 'line_type']),
            'shifts' => Shift::query()->orderBy('id')->get(['id', 'name', 'code']),
        ];
    }

    /** Group all matching active requests before paginating lines and individual status columns. */
    private function paginateActiveLines(Builder $query): array
    {
        $counts = (clone $query)->setEagerLoads([])->reorder()
            ->whereIn('status', LabelRequest::OPEN_STATUSES)
            ->select('line_id', 'status')->selectRaw('COUNT(*) as request_count')
            ->groupBy('line_id', 'status')->get();
        $lines = ProductionLine::query()->whereIn('id', $counts->pluck('line_id')->filter()->unique())
            ->get(['id', 'code', 'name', 'line_type'])->keyBy('id');
        $groups = $counts->groupBy(fn ($row) => (string) ($row->line_id ?? 'none'))
            ->map(function (Collection $rows, string $key) use ($lines): array {
                $line = $key === 'none' ? null : $lines->get((int) $key);
                return [
                    'key' => $key,
                    'line' => $line,
                    'counts' => $rows->mapWithKeys(fn ($row) => [$row->status => (int) $row->request_count])->all(),
                ];
            })->sortBy(fn ($group) => $group['line']?->code ?? 'ZZZZ')->values();

        $linePage = max(1, LengthAwarePaginator::resolveCurrentPage('lines_page'));
        $linePage = min($linePage, max(1, (int) ceil($groups->count() / 8)));
        $visible = $groups->forPage($linePage, 8)->values();
        $lineGroups = new LengthAwarePaginator($visible, $groups->count(), 8, $linePage, [
            'path' => LengthAwarePaginator::resolveCurrentPath(), 'pageName' => 'lines_page',
        ]);
        $lineGroups->withQueryString()->fragment('line-groups');

        $bucketIds = [];
        $requestIds = collect();
        foreach ($visible as $group) {
            foreach (LabelRequest::OPEN_STATUSES as $status) {
                $key = $group['key'];
                $total = $group['counts'][$status] ?? 0;
                $pageName = 'line_'.$key.'_'.$status.'_page';
                $page = min(max(1, LengthAwarePaginator::resolveCurrentPage($pageName)), max(1, (int) ceil($total / 5)));
                $bucketQuery = (clone $query)->where('status', $status);
                $key === 'none' ? $bucketQuery->whereNull('line_id') : $bucketQuery->where('line_id', $key);
                $ids = $total ? $bucketQuery->forPage($page, 5)->pluck('id') : collect();
                $bucketIds[$key][$status] = compact('ids', 'total', 'page', 'pageName');
                $requestIds = $requestIds->concat($ids);
            }
        }
        $requests = $requestIds->isEmpty() ? collect() : (clone $query)->whereIn('id', $requestIds)->get()->keyBy('id');
        $lineGroups->setCollection($visible->map(function (array $group) use ($bucketIds, $requests): array {
            $group['columns'] = [];
            foreach (LabelRequest::OPEN_STATUSES as $status) {
                $bucket = $bucketIds[$group['key']][$status];
                $rows = $bucket['ids']->map(fn ($id) => $requests->get($id))->filter()
                    ->map(fn (LabelRequest $request) => $this->buildIndexRow($request));
                $paginator = new LengthAwarePaginator($rows, $bucket['total'], 5, $bucket['page'], [
                    'path' => LengthAwarePaginator::resolveCurrentPath(), 'pageName' => $bucket['pageName'],
                ]);
                $group['columns'][$status] = $paginator->withQueryString()
                    ->appends('open_line', $group['key'])->fragment('line-'.$group['key']);
            }
            return $group;
        }));

        return [$lineGroups, (int) $counts->sum('request_count')];
    }

    /**
     * @return array{
     *     labelRequest: LabelRequest,
     *     serialPartNumbers: array<int, string>,
     *     ratingPartNumbers: array<int, string>,
     *     innerItem: ?string,
     *     shippingItems: array<int, string>,
     *     hasGroupedLpkDetails: bool,
     *     lpkProductionJobs: Collection<int, string>
     * }
     */
    private function buildIndexRow(LabelRequest $labelRequest): array
    {
        $formatItems = fn (array $items): array => collect($items)
            ->map(fn (array $item): string => $item['part_number'].($item['model'] ? ' · '.$item['model'] : ''))
            ->all();

        $serialPartNumbers = $formatItems($labelRequest->requestedSerialItems());
        $ratingPartNumbers = $formatItems($labelRequest->requestedRatingItems());
        $shippingItems = $formatItems($labelRequest->requestedShippingItems());
        $hasGroupedLpkDetails = $labelRequest->hasGroupedLpkDetails();

        return [
            'labelRequest' => $labelRequest,
            'serialPartNumbers' => $serialPartNumbers,
            'ratingPartNumbers' => $ratingPartNumbers,
            'innerItem' => $labelRequest->include_inner
                ? collect([$labelRequest->inner_part_number, $labelRequest->inner_model])->filter()->implode(' · ')
                : null,
            'shippingItems' => $shippingItems,
            'hasGroupedLpkDetails' => $hasGroupedLpkDetails,
            'lpkProductionJobs' => $hasGroupedLpkDetails
                ? $labelRequest->lpkLabelGroups->flatMap->items->pluck('job_number')->unique()->values()
                : collect(),
        ];
    }

    public function buildPeriodControlData(array $filters, bool $history): array
    {
        $fields = $this->periodFields($filters);
        $query = SerialPeriod::query()->where('year', $fields['selection']['year'])
            ->when($filters['serial_standard'] ?? null, fn ($q, $market) => $q->where('serial_standard', $market))
            ->when($filters['period_number'] ?? null, fn ($q, $number) => $q->where('period_number', $number))
            ->when($filters['search'] ?? null, fn ($q, $term) => $q->where('label_part_number', 'like', "%{$term}%"));
        $results = $history
            ? SerialRange::with(['period', 'labelRequest', 'tasks.assignee', 'tasks.printedShift'])
                ->whereIn('serial_week_id', $query->select('id'))->orderByDesc('id')
                ->paginate(30, ['*'], 'ranges_page')->appends([...$filters, 'tab' => 'history'])
                ->through($this->rangeRow(...))
            : $this->paginatePeriodsByRating($query)->appends($filters);

        return [
            ...$fields,
            'tab' => $history ? 'history' : 'periods',
            'description' => $history
                ? 'Consulta los rangos reservados por requisición.'
                : 'Selecciona un NP Rating para ver sus periodos y el siguiente folio de cada uno.',
            'registering' => false, 'period' => null, 'results' => $results,
            'filters' => $filters, 'hasFilters' => collect($filters)->contains(fn ($value) => filled($value)),
        ];
    }

    public function buildPeriodRegistrationData(?array $identity, array $previous): array
    {
        $data = [
            'tab' => 'register', 'registering' => true, 'filters' => [],
            'description' => 'Usa el periodo al que pertenece el último folio en Excel o en el registro físico.',
        ];
        $catalog = RatingAssemblyMapping::query()->active()->whereNotNull('rating_part_number')
            ->where('rating_part_number', '!=', '')->select('rating_part_number', 'market')->distinct();

        if ($identity === null) {
            return [
                ...$data, ...$this->periodFields($previous), 'period' => null,
                'ratingOptions' => $catalog->orderBy('rating_part_number')->orderBy('market')->get()
                    ->groupBy('rating_part_number')->map(fn ($mappings) => [
                        'label' => $mappings->pluck('market')->implode(', '),
                        'market' => $mappings->count() === 1 ? $mappings->first()->market : null,
                    ])->all(),
            ];
        }

        $identity['label_part_number'] = strtoupper(trim($identity['label_part_number']));
        $period = SerialPeriod::firstOrNew([...$identity, 'period_type' => SerialPeriods::forMarket($identity['serial_standard'])]);
        $minimum = $this->folios->minimumVerifiedFolio($period);
        $markets = $catalog->where('rating_part_number', $period->label_part_number)->orderBy('market')->pluck('market');
        $warning = null;
        if (! $markets->contains($period->serial_standard)) {
            $warning = $markets->isEmpty() ? 'Este NP no aparece en el catálogo activo.' : 'El catálogo activo relaciona este NP con '.$markets->implode(', ').'.';
        }

        return [
            ...$data,
            'period' => [
                'identity' => $period->only('label_part_number', 'serial_standard', 'year', 'period_number'),
                'label' => $period->period_label, 'exists' => $period->exists,
                'next' => $minimum < LabelFolioService::MAX_FOLIO ? number_format($minimum + 1) : 'Agotado',
            ],
            'minimum' => $minimum, 'maximumVerified' => LabelFolioService::MAX_FOLIO - 1,
            'catalogWarning' => $warning, 'currentWeek' => now(config('app.display_timezone'))->isoWeek(),
        ];
    }

    private function periodFields(array $values): array
    {
        $market = $values['serial_standard'] ?? '';
        $number = $values['period_number'] ?? null;

        return [
            'markets' => SerialStandards::all(),
            'months' => collect(SerialPeriods::monthLetters())->map(fn ($letter, $number) => $letter.' · '.SerialPeriods::describe(SerialPeriods::MONTH, $number))->all(),
            'selection' => [
                'year' => $values['year'] ?? now(config('app.display_timezone'))->year,
                'serial_standard' => $market, 'period_number' => $number,
                'month_number' => is_string($market) && SerialStandards::isInternational($market) ? $number : null,
            ],
        ];
    }

    private function paginatePeriodsByRating(Builder $query): LengthAwarePaginator
    {
        $rating = 'UPPER(TRIM(label_part_number))';
        $page = (clone $query)->toBase()->selectRaw("$rating as rating")
            ->groupBy('rating')->orderBy('rating')->paginate(20, ['*'], 'periods_page');

        $groups = $query->whereIn(DB::raw($rating), $page->pluck('rating'))->withRecordedFolios()->selectRaw("$rating as rating")
            ->orderBy('rating')->orderBy('serial_standard')->orderByDesc('period_number')->orderByDesc('week')->orderBy('id')
            ->get()->groupBy('rating')->map(fn (Collection $periods, $rating) => [
                'panel_id' => 'rating-'.bin2hex((string) $rating),
                'count_label' => $periods->count().($periods->count() === 1 ? ' periodo' : ' periodos'),
                'periods' => $periods->map($this->periodRow(...))->all(),
            ]);

        return $page->setCollection($groups);
    }

    private function periodRow(SerialPeriod $period): array
    {
        $last = $period->last_recorded_folio;

        return [
            'market' => $period->serial_standard ?? 'Histórico sin mercado',
            'label' => $period->period_label,
            'week' => $period->week,
            'year' => $period->year,
            'notes' => $period->opening_notes ?: 'Sin referencia registrada.',
            'last' => number_format($last),
            'next' => $last < LabelFolioService::MAX_FOLIO ? number_format($last + 1) : 'Agotado',
        ];
    }

    private function rangeRow(SerialRange $range): array
    {
        $request = $range->labelRequest;
        $period = $range->period;
        $control = $range->tasks->first();
        $tasks = ['Serial' => [], 'Rating' => []];
        foreach ($range->tasks->where('label_request_id', $range->label_request_id) as $task) {
            if (! in_array($task->label_type, ['serial', 'rating'], true)) {
                continue;
            }
            $tasks[ucfirst($task->label_type)][] = [
                'operator' => $task->printed_by_name ?? ($task->assignee ? 'Asignada a '.$task->assignee->name : 'Sin asignar'),
                'shift' => $task->printedShift?->code, 'date' => $task->work_date?->format('d/m/Y'),
            ];
        }

        return [
            'id' => $range->id,
            'request_id' => $range->label_request_id,
            'rating' => $period->label_part_number,
            'market' => $period->serial_standard ?? 'Histórico',
            'period' => $period->period_label.' · '.$period->year,
            'start' => number_format($range->range_start),
            'end' => number_format($range->range_end),
            'status' => $range->status,
            'status_label' => self::RANGE_STATUS_LABELS[$range->status] ?? $range->status,
            'model' => $range->model ?? $request->model ?? '—',
            'job' => $range->job_number ?? $request->job_number ?? '—',
            'request_date' => $request->request_date->format('d/m/Y'),
            'evidence' => $range->evidence_folio ?? '—',
            'week' => $control?->control_week ?? $request->control_week ?? '—',
            'year' => $control?->control_year ?? $request->control_year ?? '—',
            'tasks' => $tasks,
        ];
    }

    public function buildKioskCreateFormData(): array
    {
        return [
            'defaultDate' => now()->toDateString(),
            'lines' => ProductionLine::query()
                ->where('active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'line_type']),
            'shifts' => Shift::query()
                ->where('active', true)
                ->orderBy('id')
                ->get(['id', 'name', 'code']),
        ];
    }

    public function buildKioskStandardCreateFormData(array $oldInput = []): array
    {
        $formData = $this->buildKioskCreateFormData();

        return [
            ...$formData,
            'lineTypes' => $formData['lines']->pluck('line_type')->filter()->unique()->sort()->values(),
            'serialItems' => $this->normalizeKioskLabelItems($oldInput['serial_items'] ?? null),
            'ratingItems' => $this->normalizeKioskLabelItems($oldInput['rating_items'] ?? null),
            'labelTypes' => [
                ['id' => 'includeSerial', 'name' => 'include_serial', 'label' => 'Serial', 'description' => 'Etiqueta normal con uno o varios NP; LabelRoom asignará los folios.'],
                ['id' => 'includeRating', 'name' => 'include_rating', 'label' => 'Rating', 'description' => 'Nameplate con uno o varios NP para combos.'],
                ['id' => 'includeInner', 'name' => 'include_inner', 'label' => 'Inner', 'description' => 'Etiqueta interior con la cantidad general.'],
                ['id' => 'includeShipping', 'name' => 'include_shipping', 'label' => 'Shipping', 'description' => 'Etiqueta con cantidad independiente.'],
            ],
        ];
    }

    /**
     * @return array<int, array{part_number: string, model: string}>
     */
    private function normalizeKioskLabelItems(mixed $items): array
    {
        if (! is_array($items) || $items === []) {
            return [['part_number' => '', 'model' => '']];
        }

        return array_map(static function (mixed $item): array {
            $partNumber = is_array($item) ? ($item['part_number'] ?? '') : $item;
            $model = is_array($item) ? ($item['model'] ?? '') : '';

            return [
                'part_number' => is_scalar($partNumber) ? (string) $partNumber : '',
                'catalog_mapping_id' => is_array($item) ? ($item['catalog_mapping_id'] ?? null) : null,
                'model' => is_scalar($model) ? (string) $model : '',
            ];
        }, array_values($items));
    }

    public function findForShow(int $id): LabelRequest
    {
        return LabelRequest::query()
            ->with([
                'line:id,name,code',
                'shift:id,name,code',
                'requestedByUser:id,name',
                'oracleJob:id,job_number,assembly,part_description,job_qty',
                'requisitionPrintedByUser:id,name',
                'readyForDeliveryByUser:id,name',
                'deliveredByUser:id,name',
                'cancelledByUser:id,name',
                'releasedBy:id,name',
                'sourceLabelRequest:id,request_kind,job_number,status',
                'lostLabelReworks:id,source_label_request_id,status,folio_mode',
                'workTasks.assignee',
                'workTasks.range.period',
                'workTasks.printedShift',
                'serials:id,label_request_id,part_number,model,position',
                'ratings:id,label_request_id,part_number,model,position',
                'shippingItems:id,label_request_id,item_reference,model,position',
                'lpkLabelGroups:id,label_request_id,label_type,part_number,position',
                'lpkLabelGroups.items:id,label_request_lpk_label_group_id,job_number,model,po_number,quantity,position',
                'lpkShippingGroups:id,label_request_id,part_number,quantity,po_number,destination,position',
                'lpkShippingGroups.items:id,label_request_lpk_shipping_group_id,job_number,model,po_number,destination,position',
            ])
            ->findOrFail($id);
    }

    /**
     * @return array<string, mixed>
     */
    public function buildShowViewData(int $id, User $actor): array
    {
        $labelRequest = $this->findForShow($id);
        $hasGroupedLpkDetails = $labelRequest->hasGroupedLpkDetails();
        $workTasks = $labelRequest->workTasks;

        return [
            'labelRequest' => $labelRequest,
            'hasGroupedLpkDetails' => $hasGroupedLpkDetails,
            'lpkProductionJobs' => $hasGroupedLpkDetails
                ? $labelRequest->lpkLabelGroups->flatMap->items->pluck('job_number')->unique()->values()
                : collect(),
            'workBlocks' => $this->buildWorkBlocks($labelRequest, $hasGroupedLpkDetails),
            'workTaskMonthLetters' => $workTasks->mapWithKeys(fn (LabelWorkTask $task) => [
                $task->id => in_array($task->label_type, ['serial', 'rating'], true) && $task->evidence_folio !== null
                    ? SerialPeriods::monthLetterFor(
                        $labelRequest->serial_standard ?? '',
                        $task->serial_period_type,
                        $task->serial_period_number,
                    )
                    : null,
            ])->all(),
            'workTaskPeriodLabels' => $workTasks->mapWithKeys(fn (LabelWorkTask $task) => [
                $task->id => $task->folio_start === null
                    ? '—'
                    : ($labelRequest->serial_standard ?: 'Mercado histórico').' · '
                        .SerialPeriods::display(
                            $task->serial_period_type ?: 'week',
                            (int) ($task->serial_period_number ?: $task->control_week),
                        ).' '.($task->serial_period_year ?: $task->control_year),
            ])->all(),
            'canProcessWorkTasks' => array_key_exists($labelRequest->folio_mode, LabelRequest::FOLIO_MODES),
            'canAssignWorkTasks' => $this->administration->canAssignTasks($actor),
            'canCompleteWorkTasks' => $workTasks->mapWithKeys(fn (LabelWorkTask $task) => [
                $task->id => $this->administration->canCompleteTask($actor, $task),
            ])->all(),
            'workOperators' => $labelRequest->released_at ? $this->administration->operators() : collect(),
            'workShifts' => $labelRequest->released_at
                ? Shift::query()->where('active', true)->orderBy('code')->get()
                : collect(),
            'isLabelRoomLeader' => $actor->isLabelRoomLeader(),
            'selectedWorkShiftId' => $actor->shift_id,
            'administrationEvents' => DB::table('label_administration_events as events')
                ->leftJoin('users', 'users.id', '=', 'events.user_id')
                ->where('events.label_request_id', $id)->orderByDesc('events.id')->limit(50)
                ->get(['events.*', 'users.name as user_name']),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildWorkBlocks(LabelRequest $labelRequest, bool $hasGroupedLpkDetails): array
    {
        $legacyLines = collect($labelRequest->requestedLabelLines());
        $types = [
            ['key' => 'serial', 'label' => 'Serial', 'selected' => $labelRequest->include_serial],
            ['key' => 'rating', 'label' => 'Rating', 'selected' => $labelRequest->include_rating],
            ['key' => 'inner', 'label' => 'Inner', 'selected' => $labelRequest->include_inner],
            ['key' => 'shipping', 'label' => 'Shipping', 'selected' => $labelRequest->include_shipping],
        ];

        return collect($types)
            ->filter(fn (array $type) => $type['selected'])
            ->map(function (array $type) use ($labelRequest, $legacyLines, $hasGroupedLpkDetails): array {
                if (! $hasGroupedLpkDetails) {
                    $lines = $legacyLines
                        ->filter(fn (array $line) => str_starts_with(strtolower($line['type']), $type['key']))
                        ->values();

                    return [
                        'key' => $type['key'],
                        'label' => $type['label'],
                        'mode' => 'legacy',
                        'groups' => collect(),
                        'lines' => $lines,
                        'task_count' => $lines->count(),
                    ];
                }

                $groups = $type['key'] === 'shipping'
                    ? $labelRequest->lpkShippingGroups
                    : $labelRequest->lpkLabelGroups->where('label_type', $type['key'])->values();

                return [
                    'key' => $type['key'],
                    'label' => $type['label'],
                    'mode' => $type['key'] === 'shipping' ? 'shipping' : 'production',
                    'groups' => $groups,
                    'lines' => collect(),
                    'task_count' => $groups->count(),
                ];
            })
            ->values()
            ->all();
    }
}
