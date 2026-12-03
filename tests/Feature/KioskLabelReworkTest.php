<?php

use App\Models\LabelRequest;
use App\Models\OracleJob;
use App\Models\ProductionLine;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Services\Labels\LabelFolioService;
use App\Services\Labels\LabelRoomAdministrationService;
use App\Services\Labels\LabelWorkDefinitionService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $line = ProductionLine::create(['code' => 'TEST', 'name' => 'Pruebas', 'line_type' => 'EMPAQUE']);
    $shift = Shift::firstOrCreate(['code' => 'A'], ['name' => 'Turno A']);
    $this->actor = User::create([
        'name' => 'Operadora Kiosko', 'employee_no' => '19999', 'password' => 'test', 'is_active' => true,
        'shift_id' => $shift->id, 'production_line_id' => $line->id, 'position' => 'leader',
    ]);
    $this->actor->roles()->attach(Role::firstOrCreate(['name' => 'kiosk'])->id);
    $this->withSession(['kiosk_user_id' => $this->actor->id, 'kiosk_employee_no' => '19999']);
    $this->operation = [
        'leader_name' => $this->actor->name, 'request_date' => today()->toDateString(), 'line_id' => $line->id,
        'shift_id' => $shift->id, 'rework_reason' => 'Corregir los datos de la PO.',
    ];
    $this->original = LabelRequest::create([
        ...$this->operation, 'requested_by_name' => 'Solicitante original', 'request_kind' => 'standard',
        'folio_mode' => 'new', 'status' => 'in_progress', 'released_at' => now(), 'serial_standard' => 'UL',
        'po_number' => 'PO-ORIGINAL', 'quantity_requested' => 20, 'job_number' => 'MP018622047-O2649UN-PC02',
    ]);
});

function printedReworkTask(LabelRequest $source, string $type, array $jobs = []): \App\Models\LabelWorkTask
{
    $jobs = $jobs ?: [['job_number' => $source->job_number, 'model' => 'MODELO-A']];
    $source->update(['include_'.$type => true]);

    return $source->workTasks()->create([
        'source_key' => 'original_'.$type.'_'.$source->workTasks()->count(), 'label_type' => $type, 'part_number' => 'NP-'.strtoupper($type),
        'rating_part_number' => in_array($type, ['serial', 'rating'], true) ? 'NP-RATING' : null,
        'jobs' => $jobs, 'po_number' => 'PO-ORIGINAL', 'quantity' => 20, 'status' => 'completed', 'completed_at' => now(),
    ]);
}

it('libera únicamente las etiquetas del juego o tipo elegido', function (string $type, string $kind) {
    $this->original->update(['request_kind' => $kind]);
    $prefix = $kind === 'lpk' ? 'kiosk.lpk_label_requests' : 'kiosk.label_requests';
    foreach ($type === 'rating' ? ['rating', 'inner', 'shipping'] : ['serial', 'rating', 'inner', 'shipping'] as $available) {
        $tasks[$available] = printedReworkTask($this->original, $available);
    }
    $task = $tasks[$type];
    $paired = $type === 'serial';
    $key = $paired ? 'set-'.$task->id : $task->id;
    $this->get(route($prefix.'.rework', ['q' => $this->original->job_number]))
        ->assertOk()->assertSee('Requisición #'.$this->original->id);
    $form = $this->get(route($prefix.'.rework.edit', $this->original))
        ->assertOk()->assertSee('PO-ORIGINAL')->assertSee('MODELO-A')->assertSee($this->actor->name);
    if ($paired) {
        $form->assertSee('Rating + Serial')->assertSee('Cantidad de juegos')
            ->assertSee('name="details['.$key.'][quantity]"', false)
            ->assertDontSee('name="details['.$tasks['rating']->id.'][quantity]"', false);
    } elseif ($type === 'rating') {
        $form->assertDontSee('Cantidad de juegos');
    }
    $this->post(route($prefix.'.rework.store', $this->original), [
        ...$this->operation, 'selected' => [$key], 'po_number' => 'PO-CORREGIDA', 'destination' => 'MTY',
        'details' => [$key => ['quantity' => 3, 'jobs' => [['model' => 'MODELO-B', 'po_number' => 'PO-CORREGIDA']]]],
    ])->assertSessionHasNoErrors()->assertRedirect(route('kiosk.dashboard'))->assertSessionHas('kiosk_receipt');

    $new = $this->original->lostLabelReworks()->sole();
    expect($new->requestedLabelTypes())->toBe($paired ? ['Serial', 'Rating'] : [ucfirst($type)])
        ->and($new->po_number)->toBe('PO-CORREGIDA')
        ->and($new->requested_by_user_id)->toBe($this->actor->id)
        ->and($this->original->fresh()->po_number)->toBe('PO-ORIGINAL')
        ->and($task->fresh()->jobs[0]['model'])->toBe('MODELO-A');
    $lines = app(LabelWorkDefinitionService::class)->forRequest($new);
    $line = $lines->first();
    expect($line['model'])->toBe('MODELO-B')->and($line['quantity'])->toBe(3);
    $room = app(LabelRoomAdministrationService::class);
    if ($line['requires_folios']) {
        app(LabelFolioService::class)->initialize([
            'label_part_number' => 'NP-RATING', 'serial_standard' => 'UL', 'year' => 2026, 'period_number' => 8,
            'last_serial_number' => 100, 'opening_notes' => 'Consecutivo anterior verificado.',
        ], $this->actor);
    }
    $release = [
        'job_status' => 'RE', 'plan_checked' => true,
        'tasks' => $lines->map(fn () => [])->all(), 'serial_standard' => 'UL', 'control_year' => 2026, 'control_week' => 30,
        'rating_periods' => [LabelRoomAdministrationService::ratingPeriodKey('NP-RATING') => ['year' => 2026, 'number' => 8]],
    ];
    $proposal = $room->proposal($new, $release, $this->actor);
    $release['proposal_signature'] = $room->proposalSignature($new, $proposal, $release);
    foreach ($proposal['tasks'] as $taskKey => $proposed) {
        $release['tasks'][$taskKey]['expected_start'] = $proposed['folio_start'];
    }
    $released = $room->release($new, $release, $this->actor)->workTasks()->get();
    expect($released)->toHaveCount($paired ? 2 : 1);
    foreach ($released as $printed) {
        expect($printed->folio_start)->toBe($line['requires_folios'] ? 101 : null)
            ->and($printed->folio_end)->toBe($line['requires_folios'] ? 104 : null)
            ->and($printed->quantity)->toBe(3)->and($printed->po_number)->toBe('PO-CORREGIDA')
            ->and($printed->model)->toBe('MODELO-B');
    }
    if ($paired) {
        expect($released->pluck('serial_range_id')->unique())->toHaveCount(1);
        $new->workTasks()->update(['status' => 'completed']);
        $this->get(route($prefix.'.rework.edit', $new))->assertOk()->assertSee('Rating + Serial');
    }
})->with(['serial', 'rating', 'shipping', 'inner'])->with(['standard', 'lpk']);

it('encuentra un Job secundario y conserva una sola cantidad Shipping LPK con datos por Job', function () {
    $source = $this->original;
    $source->update(['request_kind' => 'lpk']);
    $jobs = [
        ['job_number' => $source->job_number, 'model' => 'A', 'po_number' => 'PO1', 'destination' => 'D1'],
        ['job_number' => 'JOB-SECUNDARIO', 'model' => 'B', 'po_number' => 'PO2', 'destination' => 'D2'],
    ];
    $group = $source->lpkShippingGroups()->create(['part_number' => 'NP-SHIPPING', 'quantity' => 20]);
    $group->items()->createMany($jobs);
    $task = printedReworkTask($source, 'shipping', $jobs);
    $this->get(route('kiosk.lpk_label_requests.rework', ['q' => 'JOB-SECUNDARIO']))
        ->assertOk()->assertSee('Requisición #'.$source->id);
    $this->get(route('kiosk.label_requests.rework.edit', $source))->assertNotFound();
    $this->get(route('kiosk.lpk_label_requests.rework.edit', $source))->assertOk()->assertSee('PO2')->assertSee('JOB-SECUNDARIO');
    $editedJobs = [
        ['model' => 'A', 'po_number' => 'PO1', 'destination' => 'D1'],
        ['model' => 'B2', 'po_number' => 'PO3', 'destination' => 'D3'],
    ];
    OracleJob::create(['job_number' => 'OTRA-JOB', 'ttl_cust_po' => 'PO3', 'ship_code' => 'D3', 'ship_to' => 'RESPALDO']);
    $submittedJobs = $editedJobs;
    unset($submittedJobs[1]['destination']);
    $this->post(route('kiosk.lpk_label_requests.rework.store', $source), [
        ...$this->operation, 'selected' => [$task->id], 'details' => [$task->id => ['quantity' => 4, 'jobs' => $submittedJobs]],
    ])->assertSessionHasNoErrors()->assertRedirect(route('kiosk.dashboard'));

    $new = $source->lostLabelReworks()->sole();
    $line = app(LabelWorkDefinitionService::class)->forRequest($new)->sole();
    expect($line['quantity'])->toBe(4)->and($new->shipping_quantity)->toBe(4)
        ->and($line['jobs'][1])->toMatchArray([...$editedJobs[1], 'job_number' => 'JOB-SECUNDARIO'])
        ->and($group->items()->get()->last()->po_number)->toBe('PO2');
});

it('consulta el destino por PO e identifica el campo de Oracle usado', function (string $prefix) {
    foreach ([
        ['A', ' po-1 ', ' MTY ', 'OTRO'],
        ['B', 'PO-1', 'MTY', null],
        ['C', 'PO-1', null, 'SIN-CODIGO'],
        ['D', 'PO-1', 'TRC', 'RESPALDO'],
        ['E', 'PO-2', '   ', ' Dallas '],
        ['F', 'PO-3', null, null],
    ] as [$job, $po, $code, $shipTo]) {
        OracleJob::create(['job_number' => $job, 'ttl_cust_po' => $po, 'ship_code' => $code, 'ship_to' => $shipTo]);
    }
    $lookup = fn ($po) => $this->getJson(route($prefix.'.rework.po_destinations', ['po_number' => $po]));
    $lookup('Po-1')->assertOk()->assertExactJson(['options' => [
        ['destination' => 'MTY', 'source' => 'ship_code'], ['destination' => 'TRC', 'source' => 'ship_code'],
    ]]);
    $lookup('po-2')->assertOk()->assertExactJson(['options' => [['destination' => 'DALLAS', 'source' => 'ship_to']]]);
    $lookup('PO-3')->assertOk()->assertExactJson(['options' => []]);
    $lookup('DESCONOCIDA')->assertOk()->assertExactJson(['options' => []]);
})->with(['kiosk.label_requests', 'kiosk.lpk_label_requests']);

it('lleva el ship_to de la PO corregida hasta Label Room', function (string $kind) {
    $source = $this->original;
    $source->update(['request_kind' => $kind, 'destination' => 'ANTERIOR']);
    $task = printedReworkTask($source, 'inner');
    $oracleDestination = 'CENTRO DE DISTRIBUCIÓN NORTE';
    OracleJob::create(['job_number' => 'JOB-OTRA-PO', 'ttl_cust_po' => 'PO-NUEVA', 'ship_code' => null, 'ship_to' => $oracleDestination]);
    $lpk = $source->isLpk();
    $prefix = $lpk ? 'kiosk.lpk_label_requests' : 'kiosk.label_requests';
    $this->get(route($prefix.'.rework.edit', $source))->assertOk()
        ->assertSee(route($prefix.'.rework.po_destinations'))
        ->assertSee($lpk ? "details[{$task->id}][jobs][0][destination]" : 'name="destination"', false);
    $this->post(route($prefix.'.rework.store', $source), [
        ...$this->operation, 'selected' => [$task->id], 'po_number' => 'PO-NUEVA',
        'details' => [$task->id => ['quantity' => 1, 'jobs' => [['model' => 'M', 'po_number' => 'PO-NUEVA']]]],
    ])->assertSessionHasNoErrors();
    $new = $source->lostLabelReworks()->sole();
    expect($new->destination)->toBe($oracleDestination)
        ->and(app(LabelWorkDefinitionService::class)->forRequest($new)->sole()['destination'])->toBe($oracleDestination)
        ->and($new->requestedLabelLines()[0]['destination'] ?? $new->destination)->toBe($oracleDestination)
        ->and($source->fresh()->destination)->toBe('ANTERIOR');
})->with(['standard', 'lpk']);

it('permite corregir un destino de Oracle que supera el límite del formulario', function () {
    $task = printedReworkTask($this->original, 'inner');
    OracleJob::create(['job_number' => 'JOB-LARGO', 'ttl_cust_po' => 'PO-LARGA', 'ship_to' => str_repeat('D', 100)]);
    $payload = [...$this->operation, 'po_number' => 'PO-LARGA', 'selected' => [$task->id],
        'details' => [$task->id => ['quantity' => 2, 'jobs' => [['model' => 'M']]]]];
    $url = route('kiosk.label_requests.rework.store', $this->original);
    $this->post($url, $payload)->assertSessionHasErrors('destination');
    $this->post($url, [...$payload, 'destination' => 'CENTRO NORTE'])->assertSessionHasNoErrors();
    expect($this->original->lostLabelReworks()->sole()->destination)->toBe('CENTRO NORTE');
});

it('muestra todas las requisiciones elegibles y permite buscar con el número impreso', function () {
    printedReworkTask($this->original, 'inner');
    $second = $this->original->replicate();
    $second->save();
    printedReworkTask($second, 'shipping');
    $cancelled = $this->original->replicate();
    $cancelled->status = LabelRequest::STATUS_CANCELLED;
    $cancelled->save();
    printedReworkTask($cancelled, 'rating');

    $this->get(route('kiosk.label_requests.rework', ['q' => $second->job_number]))->assertOk()
        ->assertSee('Requisición #'.$second->id.' ·')->assertSee('Requisición #'.$this->original->id.' ·')
        ->assertDontSee('Requisición #'.$cancelled->id.' ·');
    $this->get(route('kiosk.label_requests.rework', ['q' => '#'.$second->id]))->assertOk()
        ->assertSee('Requisición #'.$second->id.' ·')->assertDontSee('Requisición #'.$this->original->id.' ·');
    foreach (['label_requests', 'lpk_label_requests'] as $form) {
        $this->get(route("kiosk.{$form}.create"))->assertOk()->assertSee('Solicitar retrabajo')
            ->assertSee(route("kiosk.{$form}.rework"))->assertDontSee('Tipo de trabajo solicitado');
    }
});

it('rechaza cantidades superiores, tareas ajenas y etiquetas pendientes', function () {
    $task = printedReworkTask($this->original, 'shipping');
    $pending = printedReworkTask($this->original, 'inner');
    $pending->update(['status' => 'pending']);
    $url = route('kiosk.label_requests.rework.store', $this->original);
    foreach ([[$task->id, 21], [$task->id + 100, 1], [$pending->id, 1]] as [$id, $qty]) {
        $this->post($url, [
            ...$this->operation, 'selected' => [$id], 'quantity_requested' => $qty,
            'details' => [$id => ['quantity' => $qty, 'jobs' => [['model' => 'B']]]],
        ])->assertSessionHasErrors();
    }
    expect($this->original->lostLabelReworks()->count())->toBe(0);
});

it('impide enviar una mitad del juego o usar una contraparte pendiente', function () {
    $source = $this->original;
    $serial = printedReworkTask($source, 'serial');
    $rating = printedReworkTask($source, 'rating');
    $submit = function ($key, int $quantity = 2) use ($source) {
        return $this->post(route('kiosk.label_requests.rework.store', $source), [
            ...$this->operation, 'selected' => [$key],
            'details' => [$key => ['quantity' => $quantity, 'jobs' => [['model' => 'CORREGIDO']]]],
        ]);
    };
    $submit($serial->id)->assertSessionHasErrors('selected');
    $submit($rating->id)->assertSessionHasErrors('selected');
    $submit('set-'.$serial->id, 21)->assertSessionHasErrors('details.set-'.$serial->id.'.quantity');
    $serial->update(['status' => 'pending']);
    $this->get(route('kiosk.label_requests.rework.edit', $source))->assertSee('Disponible cuando se complete');
    $submit($rating->id)->assertSessionHasErrors('selected');
    $submit('set-'.$serial->id)->assertSessionHasErrors('selected');
    expect($source->lostLabelReworks()->count())->toBe(0);
});

it('mantiene una cantidad independiente para Inner al seleccionar también un juego estándar', function () {
    $source = $this->original;
    $serial = printedReworkTask($source, 'serial');
    printedReworkTask($source, 'rating');
    $inner = printedReworkTask($source, 'inner');
    $job = [['model' => 'B']];
    $key = 'set-'.$serial->id;
    $this->post(route('kiosk.label_requests.rework.store', $source), [
        ...$this->operation, 'selected' => [$key, $inner->id], 'details' => [
            $key => ['quantity' => 5, 'jobs' => $job], $inner->id => ['quantity' => 2, 'jobs' => $job],
        ],
    ])->assertSessionHasNoErrors();
    $new = $source->lostLabelReworks()->sole();
    expect(array_column($new->requestedLabelLines(), 'quantity', 'type'))->toBe(['Serial' => 5, 'Rating' => 5, 'Inner' => 2])
        ->and(app(LabelWorkDefinitionService::class)->forRequest($new)->pluck('quantity')->all())->toBe([5, 5, 2]);
});

it('vuelve a comprobar el juego original antes de autorizar folios', function () {
    $source = $this->original;
    $serial = printedReworkTask($source, 'serial');
    printedReworkTask($source, 'rating');
    $key = 'set-'.$serial->id;
    $this->post(route('kiosk.label_requests.rework.store', $source), [
        ...$this->operation, 'selected' => [$key],
        'details' => [$key => ['quantity' => 5, 'jobs' => [['model' => 'B']]]],
    ])->assertSessionHasNoErrors();
    $new = $source->lostLabelReworks()->sole();
    $new->ratings()->update(['model' => 'OTRO']);
    $room = app(LabelRoomAdministrationService::class);
    expect(fn () => $room->proposal($new, ['tasks' => [], 'serial_standard' => 'UL'], $this->actor))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'El retrabajo requiere el juego original');
    expect($new->fresh()->released_at)->toBeNull()->and($new->workTasks()->count())->toBe(0);
});

it('conserva los juegos LPK por Job y modelo de origen aunque se corrijan al mismo modelo', function () {
    $source = $this->original;
    $source->update(['request_kind' => 'lpk']);
    $jobs = [['JOB-A', 'M1', 5], ['JOB-B', 'M2', 12], ['JOB-A', 'M3', 7]];
    $details = [];
    foreach ($jobs as [$job, $model, $qty]) {
        $originalJob = [['job_number' => $job, 'model' => $model]];
        $serial = printedReworkTask($source, 'serial', $originalJob);
        printedReworkTask($source, 'rating', $originalJob);
        $details['set-'.$serial->id] = ['quantity' => $qty, 'jobs' => [['model' => 'CORREGIDO', 'po_number' => 'PO-'.$job]]];
    }
    $rating = printedReworkTask($source, 'rating', [['job_number' => 'JOB-C', 'model' => 'M4']]);
    $details[$rating->id] = ['quantity' => 8, 'jobs' => [['model' => 'M4', 'po_number' => 'PO-C']]];
    $this->post(route('kiosk.lpk_label_requests.rework.store', $source), [
        ...$this->operation, 'selected' => array_keys($details), 'details' => $details,
    ])->assertSessionHasNoErrors();
    $new = $source->lostLabelReworks()->sole();
    $lines = app(LabelWorkDefinitionService::class)->forRequest($new);
    app(LabelFolioService::class)->initialize([
        'label_part_number' => 'NP-RATING', 'serial_standard' => 'UL', 'year' => 2026, 'period_number' => 8,
        'last_serial_number' => 0, 'opening_notes' => 'Inicio de periodo.',
    ], $this->actor);
    $room = app(LabelRoomAdministrationService::class);
    $input = [
        'tasks' => $lines->map(fn () => [])->all(), 'serial_standard' => 'UL', 'control_year' => 2026, 'control_week' => 8,
        'rating_periods' => [LabelRoomAdministrationService::ratingPeriodKey('NP-RATING') => ['year' => 2026, 'number' => 8]],
        'job_status' => 'RE', 'plan_checked' => true,
    ];
    $proposal = $room->proposal($new, $input, $this->actor);
    expect($proposal['bundles'])->toHaveCount(4);
    $input['proposal_signature'] = $room->proposalSignature($new, $proposal, $input);
    foreach ($proposal['tasks'] as $taskKey => $task) {
        $input['tasks'][$taskKey]['expected_start'] = $task['folio_start'];
    }
    $ranges = $room->release($new, $input, $this->actor)->workTasks()->get()->groupBy('serial_range_id');
    expect($ranges)->toHaveCount(4);
    foreach ($ranges as $tasks) {
        $first = $tasks->first();
        expect($tasks->pluck('quantity')->unique()->all())->toBe([$first->quantity]);
        if ($first->job_number === 'JOB-C') {
            expect($tasks->pluck('label_type')->all())->toBe(['rating'])->and($first->quantity)->toBe(8);
        } else {
            expect($tasks->pluck('label_type')->sort()->values()->all())->toBe(['rating', 'serial'])
                ->and($first->quantity)->toBeIn($first->job_number === 'JOB-A' ? [5, 7] : [12]);
        }
    }
});
