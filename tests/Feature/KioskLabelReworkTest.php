<?php

use App\Models\LabelRequest;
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
        'source_key' => 'original_'.$type, 'label_type' => $type, 'part_number' => 'NP-'.strtoupper($type),
        'rating_part_number' => in_array($type, ['serial', 'rating'], true) ? 'NP-RATING' : null,
        'jobs' => $jobs, 'po_number' => 'PO-ORIGINAL', 'quantity' => 20, 'status' => 'completed', 'completed_at' => now(),
    ]);
}

it('retrabaja sólo el renglón elegido y lo lleva a la propuesta de Label Room', function (string $type, string $kind) {
    $this->original->update(['request_kind' => $kind]);
    $prefix = $kind === 'lpk' ? 'kiosk.lpk_label_requests' : 'kiosk.label_requests';
    foreach (['serial', 'rating', 'inner', 'shipping'] as $available) {
        $tasks[$available] = printedReworkTask($this->original, $available);
    }
    $task = $tasks[$type];
    $this->get(route($prefix.'.rework', ['q' => $this->original->job_number]))
        ->assertOk()->assertSee('Requisición #'.$this->original->id);
    $this->get(route($prefix.'.rework.edit', $this->original))
        ->assertOk()->assertSee('PO-ORIGINAL')->assertSee('MODELO-A')->assertSee($this->actor->name);
    $this->post(route($prefix.'.rework.store', $this->original), [
        ...$this->operation, 'selected' => [$task->id], 'po_number' => 'PO-CORREGIDA', 'destination' => 'MTY',
        'quantity_requested' => 3, 'details' => [$task->id => ['quantity' => 3, 'jobs' => [['model' => 'MODELO-B', 'po_number' => 'PO-CORREGIDA']]]],
    ])->assertSessionHasNoErrors()->assertRedirect(route('kiosk.dashboard'))->assertSessionHas('kiosk_receipt');

    $new = $this->original->lostLabelReworks()->sole();
    expect($new->requestedLabelTypes())->toBe([ucfirst($type)])
        ->and($new->po_number)->toBe('PO-CORREGIDA')
        ->and($new->requested_by_user_id)->toBe($this->actor->id)
        ->and($this->original->fresh()->po_number)->toBe('PO-ORIGINAL')
        ->and($task->fresh()->jobs[0]['model'])->toBe('MODELO-A');
    $line = app(LabelWorkDefinitionService::class)->forRequest($new)->sole();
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
        'tasks' => [$line['source_key'] => []], 'serial_standard' => 'UL', 'control_year' => 2026, 'control_week' => 30,
        'rating_periods' => [LabelRoomAdministrationService::ratingPeriodKey('NP-RATING') => ['year' => 2026, 'number' => 8]],
    ];
    $proposal = $room->proposal($new, $release, $this->actor);
    $release['proposal_signature'] = $room->proposalSignature($new, $proposal, $release);
    $release['tasks'][$line['source_key']]['expected_start'] = $proposal['tasks'][$line['source_key']]['folio_start'];
    $released = $room->release($new, $release, $this->actor)->workTasks()->sole();
    expect($released->folio_start)->toBe($line['requires_folios'] ? 101 : null)
        ->and($released->quantity)->toBe(3)->and($released->po_number)->toBe('PO-CORREGIDA');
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
    $this->post(route('kiosk.lpk_label_requests.rework.store', $source), [
        ...$this->operation, 'selected' => [$task->id], 'details' => [$task->id => ['quantity' => 4, 'jobs' => $editedJobs]],
    ])->assertSessionHasNoErrors()->assertRedirect(route('kiosk.dashboard'));

    $new = $source->lostLabelReworks()->sole();
    $line = app(LabelWorkDefinitionService::class)->forRequest($new)->sole();
    expect($line['quantity'])->toBe(4)->and($new->shipping_quantity)->toBe(4)
        ->and($line['jobs'][1])->toMatchArray([...$editedJobs[1], 'job_number' => 'JOB-SECUNDARIO'])
        ->and($group->items()->get()->last()->po_number)->toBe('PO2');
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
