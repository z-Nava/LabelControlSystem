<?php

namespace App\Http\Controllers\Kiosk;

use App\Http\Controllers\Controller;
use App\Http\Requests\Kiosk\StoreKioskLabelRequestRequest;
use App\Http\Requests\Kiosk\StoreLabelReworkRequest;
use App\Http\Requests\Kiosk\StoreKioskLpkLabelRequestRequest;
use App\Http\Requests\Labels\LookupOracleLabelJobRequest;
use App\Models\LabelRequest;
use App\Models\User;
use App\Services\Kiosk\KioskRequisitionPrintService;
use App\Services\Labels\KioskLabelReworkService;
use App\Services\Labels\LabelRequestReadService;
use App\Services\Labels\LabelRequestService;
use App\Services\Labels\LabelReworkOption;
use App\Services\Labels\LostLabelReworkService;
use App\Services\Oracle\OracleJobService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class KioskLabelRequestController extends Controller
{
    public function __construct(
        private readonly LabelRequestReadService $readService,
        private readonly LabelRequestService $service,
        private readonly LostLabelReworkService $lostLabelReworks,
        private readonly KioskRequisitionPrintService $printService,
    ) {}

    public function createStandard(Request $request): View
    {
        return view('kiosk.label-requests.create', $this->readService->buildKioskStandardCreateFormData(
            $request->session()->getOldInput(),
        ));
    }

    public function createLpk(): View
    {
        return view('kiosk.lpk-label-requests.create', $this->readService->buildKioskCreateFormData());
    }

    public function storeStandard(StoreKioskLabelRequestRequest $request): RedirectResponse
    {
        return $this->storeForKind(
            request: $request,
            kind: LabelRequest::KIND_STANDARD,
            successMessage: 'Requisición de etiquetas registrada correctamente.',
            receiptType: 'Requisición de etiquetas',
        );
    }

    public function storeLpk(StoreKioskLpkLabelRequestRequest $request): RedirectResponse
    {
        return $this->storeForKind(
            request: $request,
            kind: LabelRequest::KIND_LPK,
            successMessage: 'Requisición de etiquetas LPK registrada correctamente.',
            receiptType: 'Requisición de etiquetas LPK',
        );
    }

    public function lookup(LookupOracleLabelJobRequest $request): JsonResponse
    {
        return response()->json(
            $this->service->lookupOracleJob($request->string('job_number')->toString()),
        );
    }

    public function reworkPoDestinations(Request $request, OracleJobService $oracleJobs): JsonResponse
    {
        $data = $request->validate(['po_number' => ['required', 'string', 'max:80']]);

        return response()->json(['options' => $oracleJobs->destinationOptionsForPo($data['po_number'])]);
    }

    public function rework(Request $request): View
    {
        $kind = $this->reworkKind($request);
        $reference = strtoupper(trim($request->validate(['q' => ['nullable', 'string', 'max:40']])['q'] ?? ''));
        $results = $reference === '' ? null : $this->lostLabelReworks->search($reference, $kind)
            ->paginate(12)->withQueryString();

        return view('kiosk.label-requests.rework-search', compact('kind', 'reference', 'results'));
    }

    public function editRework(Request $request, int $source): View
    {
        $kind = $this->reworkKind($request);
        $original = $this->lostLabelReworks->eligibleSources($kind)->with('workTasks')->findOrFail($source);

        return view('kiosk.label-requests.rework', [
            ...$this->readService->buildKioskCreateFormData(),
            'source' => $original,
            'options' => LabelReworkOption::fromTasks($original->workTasks),
        ]);
    }

    public function storeRework(StoreLabelReworkRequest $request, int $source, KioskLabelReworkService $reworks): RedirectResponse
    {
        $actor = $request->attributes->get('kiosk_user');
        $kind = $this->reworkKind($request);
        $created = DB::transaction(function () use ($request, $source, $kind, $actor, $reworks) {
            $original = $this->lostLabelReworks->eligibleSources($kind)->lockForUpdate()->findOrFail($source);
            $created = $reworks->create($original, $request->validated(), $actor);
            $this->printService->prepare($created, $actor);

            return $created;
        }, attempts: 3);

        return $this->receipt($created, $kind === LabelRequest::KIND_LPK ? 'Retrabajo de etiquetas LPK' : 'Retrabajo de etiquetas',
            'Retrabajo registrado para Label Room.');
    }

    private function reworkKind(Request $request): string
    {
        return $request->routeIs('kiosk.lpk_label_requests.*') ? LabelRequest::KIND_LPK : LabelRequest::KIND_STANDARD;
    }

    private function storeForKind(
        StoreKioskLabelRequestRequest|StoreKioskLpkLabelRequestRequest $request,
        string $kind,
        string $successMessage,
        string $receiptType,
    ): RedirectResponse {
        $data = $request->validated();
        /** @var User $kioskUser */
        $kioskUser = $request->attributes->get('kiosk_user');
        $data['requested_by_user_id'] = $kioskUser->id;
        $data['requested_by_name'] = $kioskUser->name;

        $labelRequest = DB::transaction(function () use ($data, $kioskUser, $kind) {
            $labelRequest = $kind === LabelRequest::KIND_LPK
                ? $this->service->createKioskLpk($data)
                : $this->service->createKiosk($data, $kind);
            $this->printService->prepare($labelRequest, $kioskUser);

            return $labelRequest;
        });

        return $this->receipt($labelRequest, $receiptType, $successMessage);
    }

    private function receipt(LabelRequest $labelRequest, string $receiptType, string $successMessage): RedirectResponse
    {
        return redirect()
            ->route('kiosk.dashboard')
            ->with('success', $successMessage)
            ->with('kiosk_receipt', [
                'type' => $receiptType,
                'request_kind' => 'label',
                'request_id' => $labelRequest->id,
                'created_at' => now(config('kiosk.display_timezone'))->format('d/m/Y H:i'),
            ]);
    }
}
