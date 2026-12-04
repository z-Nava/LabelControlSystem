<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\StoreMasterPrintBatchRequest;
use App\Models\MasterPrintBatch;
use App\Models\MasterRequest;
use App\Services\Masters\MasterPrintService;
use App\Services\Masters\MasterRequestPrintWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MasterPrintController extends Controller
{
    public function __construct(
        private readonly MasterPrintService $service,
        private readonly MasterRequestPrintWorkflowService $printWorkflowService,
    ) {}

    public function create(MasterRequest $master_request): RedirectResponse|View
    {
        if ($master_request->isRework() && ! $master_request->printBatches()->exists()) {
            return redirect()->route('master_reworks.show', $master_request);
        }

        if ($master_request->isCancelled()) {
            return redirect()
                ->route('master_requests.show', $master_request)
                ->with('error', 'No se puede imprimir: la requisición está cancelada.');
        }

        $mr = $master_request->load([
            'line',
            'shift',
            'folios' => fn ($q) => $q->orderBy('folio_number'),
        ]);

        $pendingBatches = $mr->printBatches()->pending()->withCount('items')->latest('id')->get();

        return view('master_print.create', compact('mr', 'pendingBatches'));
    }

    public function store(StoreMasterPrintBatchRequest $request, MasterRequest $master_request): RedirectResponse
    {
        $data = $request->validated();

        if ($master_request->isRework() && $data['batch_type'] === 'print') {
            return back()
                ->withErrors(['batch_type' => 'Las revisiones Master deben imprimirse como retrabajo.'])
                ->withInput();
        }

        // reason obligatorio si es reprint/rework
        if (
            in_array($data['batch_type'], ['reprint', 'rework'], true)
            && empty(trim((string) ($data['reason'] ?? '')))
        ) {
            return back()
                ->withErrors(['reason' => 'El motivo es obligatorio para reimpresión o retrabajo.'])
                ->withInput();
        }

        $batch = $this->service->createBatch(
            masterRequest: $master_request,
            folioIds: $data['folio_ids'],
            batchType: $data['batch_type'],
            copies: (int) $data['copies'],
            reason: $data['reason'] ?? null,
            printedByUserId: auth()->id(),
            printedByName: (string) auth()->user()?->name
        );

        return redirect()
            ->route('master_requests.print.create', $master_request)
            ->with('success', "Batch creado (#{$batch->id}). Listo para imprimir.")
            ->with('batch_id', $batch->id);
    }

    public function printPending(MasterRequest $master_request): RedirectResponse
    {
        $batch = $this->printWorkflowService->startPendingKioskPrint(
            masterRequest: $master_request,
            userId: auth()->id(),
            userName: (string) auth()->user()?->name,
        );

        return redirect()->route('master_print_batches.print', $batch);
    }

    public function print(Request $request, MasterPrintBatch $batch): RedirectResponse|View
    {
        $batch->loadMissing('masterRequest');

        if ($batch->masterRequest?->isCancelled()) {
            return redirect()
                ->route('master_requests.show', $batch->master_request_id)
                ->with('error', 'No se puede abrir la impresión: la requisición está cancelada.');
        }

        $view = $this->service->renderPrintable($batch);

        if ($request->boolean('from_master_actions')) {
            $view->with('returnUrl', route('master_action_requests.index'));
        }

        return $view;
    }

    public function confirm(Request $request, MasterPrintBatch $batch): JsonResponse
    {
        $batch = $this->service->confirmPrinted(
            $batch,
            $request->user()?->id,
            (string) $request->user()?->name,
        );

        return response()->json([
            'status' => 'printed',
            'request_status' => $batch->masterRequest->status,
            'message' => 'Impresión confirmada. Los folios fueron actualizados.',
        ]);
    }
}
