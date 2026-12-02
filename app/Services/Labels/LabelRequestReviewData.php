<?php

namespace App\Services\Labels;

use App\Models\LabelRequest;
use App\Models\User;
use App\Services\Catalogs\RatingAssemblyMappingService;
use App\Support\SerialPeriods;
use App\Support\SerialStandards;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class LabelRequestReviewData
{
    public function __construct(
        private readonly LabelWorkDefinitionService $definitions,
        private readonly LabelRoomAdministrationService $administration,
        private readonly RatingAssemblyMappingService $ratingMappings,
        private readonly LabelFolioService $folios,
    ) {}

    public function forRequest(LabelRequest $request, User $actor, array $values, ?array $proposal): array
    {
        $request->loadMissing(['line', 'shift']);
        $summary = [
            'id' => $request->id,
            'line' => $request->line?->code ?? '—',
            'shift' => $request->shift?->name ?? $request->shift?->code ?? '—',
            'date' => $request->request_date->format('d/m/Y'),
            'folio_mode' => $request->folioModeLabel(),
            'is_rework' => $request->isLostLabelRework(),
            'source_id' => $request->source_label_request_id,
            'rework_reason' => $request->rework_reason,
        ];
        if (! array_key_exists($request->folio_mode, LabelRequest::FOLIO_MODES)) {
            return ['summary' => $summary, 'closedMessage' => 'Este tipo de trabajo es histórico.'];
        }
        if ($request->released_at || ! in_array($request->status, [LabelRequest::STATUS_REQUESTED, LabelRequest::STATUS_IN_PROGRESS], true)) {
            return ['summary' => $summary, 'closedMessage' => 'Esta requisición ya fue liberada o cerrada.'];
        }

        $lines = $this->definitions->forRequest($request);
        $market = $this->selectedMarket($values['serial_standard'] ?? $request->serial_standard, $lines);
        $monthly = $market !== '' && SerialPeriods::forMarket($market) === SerialPeriods::MONTH;
        $today = now(config('app.display_timezone'));
        $defaultYear = $monthly ? $today->year : $today->isoWeekYear();
        $controlYear = (int) ($values['control_year'] ?? $defaultYear);
        $controlWeek = filled($values['control_week'] ?? null) ? (int) $values['control_week'] : null;
        $canAssign = $this->administration->canAssignTasks($actor);

        return [
            'summary' => $summary, 'closedMessage' => null,
            'isLpk' => $request->isLpk(),
            'jobGroups' => $this->jobGroups($lines),
            'markets' => collect(SerialStandards::all())->map(function (string $market) {
                $type = SerialPeriods::forMarket($market);

                return ['code' => $market, 'type' => $type, 'label' => $type === SerialPeriods::WEEK ? 'Semanal' : 'Mensual'];
            })->all(),
            'selectedMarket' => $market, 'monthly' => $monthly,
            'months' => collect(SerialPeriods::monthLetters())->map(fn ($letter, $number) => SerialPeriods::describe(SerialPeriods::MONTH, $number)." ({$letter})")->all(),
            'jobStatuses' => LabelRequest::JOB_STATUSES,
            'values' => [
                'plan_checked' => $values['plan_checked'] ?? false,
                'job_status' => $values['job_status'] ?? $request->job_status,
                'control_year' => $values['control_year'] ?? $defaultYear,
                'control_week' => $values['control_week'] ?? $today->isoWeek(),
                'review_notes' => $values['review_notes'] ?? '',
                'tasks' => $values['tasks'] ?? [],
            ],
            'defaultYear' => $defaultYear, 'defaultWeek' => $today->isoWeek(),
            'ratingPeriods' => $this->ratingPeriods($lines, (array) ($values['rating_periods'] ?? []), $market, $controlYear, $monthly ? $today->month : $controlWeek),
            'hasProposal' => $proposal !== null,
            'hasRanges' => ! empty($proposal['bundles']),
            'taskGroups' => $this->taskGroups($lines, $proposal),
            'canAssignTasks' => $canAssign,
            'operators' => $canAssign ? $this->administration->operators()->pluck('name', 'id')->all() : [],
        ];
    }

    private function selectedMarket(?string $value, Collection $lines): string
    {
        $market = strtoupper(trim((string) $value));
        if (in_array($market, SerialStandards::all(), true)) {
            return $market;
        }

        $markets = $lines->where('requires_folios', true)
            ->map(fn ($line) => $line['catalog_market'] ?? $this->ratingMappings->resolveMarket($line['assembly_number'], [$line['rating_part_number']]))
            ->filter()->unique();

        return $markets->count() === 1 ? $markets->first() : '';
    }

    private function ratingPeriods(Collection $lines, array $selections, string $market, int $controlYear, ?int $defaultNumber): array
    {
        $byRating = $lines->where('requires_folios', true)->filter(fn ($line) => filled($line['rating_part_number']))
            ->groupBy(fn ($line) => strtoupper(trim($line['rating_part_number'])));
        $type = $market === '' ? SerialPeriods::WEEK : SerialPeriods::forMarket($market);
        $periods = [];
        foreach ($byRating as $rating => $tasks) {
            $key = LabelRoomAdministrationService::ratingPeriodKey($rating);
            $selection = $selections[$key] ?? ['year' => $controlYear, 'number' => $defaultNumber];
            $year = (int) ($selection['year'] ?? 0);
            $number = (int) ($selection['number'] ?? 0);
            $periods[] = [
                'rating' => $rating, 'key' => $key, 'year' => $year, 'number' => $number,
                'serial_parts' => $tasks->where('label_type', 'serial')->pluck('part_number')->unique()->implode(', '),
                'status' => $market && $year >= 2000 && $year <= 2100 && $number >= 1 && $number <= SerialPeriods::maximum($type)
                    ? $this->describePeriod($rating, $market, $year, $number)
                    : null,
            ];
        }

        return $periods;
    }

    public function describePeriod(string $rating, string $market, int $year, int $number): array
    {
        try {
            $next = $this->folios->nextNumber($rating, $market, SerialPeriods::forMarket($market), $year, $number);
        } catch (ValidationException $exception) {
            if (! isset($exception->errors()['tasks'])) {
                throw $exception;
            }

            return [
                'message' => $exception->errors()['tasks'][0],
                'control_url' => route('label_requests.weeks', [
                    'tab' => 'register',
                    'label_part_number' => $rating, 'serial_standard' => $market, 'year' => $year, 'period_number' => $number,
                ]),
            ];
        }

        return [
            'message' => $next === 1 ? 'El consecutivo de este periodo empieza en 1.' : 'Último folio registrado en este periodo: '.number_format($next - 1).'.',
            'control_url' => null,
        ];
    }

    private function jobGroups(Collection $lines): array
    {
        return $lines->groupBy(fn ($line) => count($line['jobs']) === 1
            ? json_encode([$line['job_number'], $line['model']])
            : $line['source_key'])
            ->map(function (Collection $group) {
                $first = $group->first();

                return [
                    'shared_shipping' => count($first['jobs']) > 1,
                    'job_number' => $first['job_number'], 'model' => $first['model'],
                    'lines' => $group->map(fn ($line) => [
                        'type_label' => ucfirst($line['label_type']),
                        'part_number' => $line['part_number'],
                        'assembly_number' => $line['requires_folios'] ? $line['assembly_number'] : null,
                        'folio_family' => $line['folio_family'],
                        'jobs' => $line['jobs'],
                        'po_number' => $line['po_number'],
                        'destination' => $line['destination'],
                        'quantity_label' => number_format($line['quantity']),
                    ])->all(),
                ];
            })->values()->all();
    }

    private function taskGroups(Collection $lines, ?array $proposal): array
    {
        $groups = $proposal === null ? [$lines] : collect($proposal['tasks'])->groupBy('bundle_key', true);
        $result = [];
        foreach ($groups as $key => $tasks) {
            $bundle = $proposal['bundles'][$key] ?? null;
            if ($bundle !== null) {
                $type = $bundle['period_type'];
                $number = $bundle['period_number'];
                $bundle['monthly'] = $type === SerialPeriods::MONTH;
                $bundle['period_label'] = SerialPeriods::describe($type, $number);
                if ($bundle['monthly']) {
                    $bundle['period_label'] .= ' ('.SerialPeriods::display($type, $number).')';
                }
                $start = $bundle['range_start'] + 1;
                $bundle['production_range'] = $bundle['range_end'] > $start ? $start.' al '.$bundle['range_end'] : (string) $start;
            }

            $result[] = [
                'bundle' => $bundle,
                'shared' => $tasks->count() > 1,
                'tasks' => $tasks->map(function (array $task) {
                    $jobs = collect($task['jobs']);
                    $evidence = $task['evidence_quantity'] ?? 1;

                    return [
                        'type_label' => ucfirst($task['label_type']), 'part_number' => $task['part_number'],
                        'jobs' => $task['jobs'],
                        'job_numbers' => $jobs->implode('job_number', ', '),
                        'folio_start' => $task['folio_start'] ?? null,
                        'quantity' => number_format($task['quantity']), 'evidence' => $evidence,
                        'print_total' => number_format($task['quantity'] + $evidence),
                    ];
                })->all(),
            ];
        }

        return $result;
    }
}
