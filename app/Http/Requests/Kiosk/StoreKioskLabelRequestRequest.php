<?php

namespace App\Http\Requests\Kiosk;

use App\Models\LabelRequest;
use App\Services\Labels\LabelRequestJobAvailabilityService;
use App\Services\Oracle\OracleJobService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreKioskLabelRequestRequest extends FormRequest
{
    private ?OracleJobService $oracleJobService = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $requiresSerialPartNumber = fn (): bool => $this->boolean('include_serial');
        $requiresRatingPartNumber = fn (): bool => $this->boolean('include_rating');
        $requiresInnerPartNumber = fn (): bool => $this->boolean('include_inner');
        $requiresShippingQuantity = fn (): bool => $this->boolean('include_shipping');
        $requiresShippingPartNumber = fn (): bool => $this->boolean('include_shipping');

        return [
            'folio_mode' => ['sometimes', 'in:new'],
            'request_date' => ['required', 'date', 'before_or_equal:today'],
            'week' => ['exclude'],
            'line_id' => ['exclude'],
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'leader_name' => ['required', 'string', 'min:3', 'max:120', 'regex:/^[\pL\s\-.\x27"]+$/u'],
            'job_number' => ['required', 'string', 'max:40', 'regex:/^[0-9A-Za-z\-]+$/'],
            'po_number' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9\-\/_\s]+$/'],
            'destination' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9\-\/_\s]+$/'],
            'model' => ['nullable', 'string', 'max:80'],
            'serial_items' => [Rule::requiredIf($requiresSerialPartNumber), 'array'],
            'serial_items.*.part_number' => ['required', 'string', 'max:80'],
            'serial_items.*.catalog_mapping_id' => ['nullable', 'integer', 'min:1'],
            'rating_items.*.catalog_mapping_id' => ['nullable', 'integer', 'min:1'],
            'inner_catalog_mapping_id' => ['nullable', 'integer', 'min:1'],
            'shipping_catalog_mapping_id' => ['nullable', 'integer', 'min:1'],
            'serial_items.*.model' => ['nullable', 'string', 'max:80'],
            'rating_items' => [Rule::requiredIf($requiresRatingPartNumber), 'array'],
            'rating_items.*.part_number' => ['required', 'string', 'max:80', 'distinct:ignore_case'],
            'rating_items.*.model' => ['nullable', 'string', 'max:80'],
            'inner_part_number' => [Rule::requiredIf($requiresInnerPartNumber), 'nullable', 'string', 'max:80'],
            'inner_model' => ['nullable', 'string', 'max:80'],
            'shipping_part_number' => [Rule::requiredIf($requiresShippingPartNumber), 'nullable', 'string', 'max:80'],
            'shipping_model' => ['nullable', 'string', 'max:80'],
            'quantity_requested' => [Rule::requiredIf(fn (): bool => $this->requiresProductionQuantity()), 'nullable', 'integer', 'min:1', 'max:100000'],
            'inner_quantity' => [Rule::requiredIf($requiresInnerPartNumber), 'nullable', 'integer', 'min:1', 'max:'.LabelRequest::MAX_INNER_QUANTITY],
            'shipping_quantity' => [Rule::requiredIf($requiresShippingQuantity), 'nullable', 'integer', 'min:1', 'max:100000'],
            'include_serial' => ['nullable', 'boolean'],
            'include_rating' => ['nullable', 'boolean'],
            'include_inner' => ['nullable', 'boolean'],
            'include_shipping' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $includeSerial = $this->boolean('include_serial');
        $includeRating = $this->boolean('include_rating');
        $includeShipping = $this->boolean('include_shipping');
        $serialItems = $this->normalizePartNumberItems(
            $this->input('serial_items', $this->input('serial_part_numbers', [])),
        );
        $ratingItems = $this->normalizePartNumberItems(
            $this->input('rating_items', $this->input('rating_part_numbers', [])),
        );

        $this->merge([
            'include_serial' => $includeSerial,
            'include_rating' => $includeRating,
            'include_inner' => $this->boolean('include_inner'),
            'include_shipping' => $includeShipping,
            'serial_items' => $includeSerial ? $serialItems : [],
            'rating_items' => $includeRating ? $ratingItems : [],
            'inner_part_number' => $this->boolean('include_inner')
                ? strtoupper(trim((string) $this->input('inner_part_number')))
                : null,
            'inner_model' => $this->boolean('include_inner')
                ? $this->nullableUppercase($this->input('inner_model'))
                : null,
            'inner_quantity' => $this->boolean('include_inner') ? $this->input('inner_quantity') : null,
            'quantity_requested' => $this->requiresProductionQuantity() ? $this->input('quantity_requested') : null,
            'shipping_part_number' => $includeShipping
                ? strtoupper(trim((string) $this->input('shipping_part_number')))
                : null,
            'shipping_model' => $includeShipping
                ? $this->nullableUppercase($this->input('shipping_model'))
                : null,
            'shipping_quantity' => $includeShipping && trim((string) $this->input('shipping_quantity')) !== ''
                ? $this->input('shipping_quantity')
                : null,
            'job_number' => strtoupper(trim((string) $this->input('job_number'))),
            'po_number' => strtoupper(trim((string) $this->input('po_number'))),
            'destination' => strtoupper(trim((string) $this->input('destination'))),
            'model' => $this->nullableUppercase($this->input('model')),
        ]);
    }

    /**
     * @return array<int, array{part_number: string, model: ?string}>
     */
    protected function normalizePartNumberItems(mixed $values): array
    {
        if (! is_array($values)) {
            $values = [$values];
        }

        return collect($values)
            ->map(function ($value): array {
                if (! is_array($value)) {
                    return [
                        'part_number' => strtoupper(trim((string) $value)),
                        'model' => null,
                    ];
                }

                return [
                    'part_number' => strtoupper(trim((string) ($value['part_number'] ?? ''))),
                    'catalog_mapping_id' => $value['catalog_mapping_id'] ?? null,
                    'model' => $this->nullableUppercase($value['model'] ?? null),
                ];
            })
            ->filter(fn (array $item): bool => $item['part_number'] !== '' || $item['model'] !== null)
            ->values()
            ->all();
    }

    protected function nullableUppercase(mixed $value): ?string
    {
        $normalized = strtoupper(trim((string) $value));

        return $normalized !== '' ? $normalized : null;
    }

    private function requiresProductionQuantity(): bool
    {
        return $this->boolean('include_serial') || $this->boolean('include_rating')
            || ($this->boolean('include_shipping') && ! $this->boolean('include_inner'));
    }

    public function attributes(): array
    {
        return [
            'serial_items' => 'etiquetas Serial',
            'serial_items.*.part_number' => 'NP de Serial',
            'serial_items.*.model' => 'modelo de Serial',
            'rating_items' => 'etiquetas Rating',
            'rating_items.*.part_number' => 'NP de Rating',
            'rating_items.*.model' => 'modelo de Rating',
            'inner_part_number' => 'NP de Inner',
            'inner_model' => 'modelo de Inner',
            'inner_quantity' => 'cantidad de Inner',
            'shipping_part_number' => 'NP de Shipping',
            'shipping_model' => 'modelo de Shipping',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateAtLeastOneLabelType($validator);
            $this->validateJobAndAvailability($validator);
        });
    }

    private function validateAtLeastOneLabelType(Validator $validator): void
    {
        if (
            $this->boolean('include_serial')
            || $this->boolean('include_rating')
            || $this->boolean('include_inner')
            || $this->boolean('include_shipping')
        ) {
            return;
        }

        $validator->errors()->add('include_serial', 'Debes seleccionar al menos un tipo de etiqueta.');
    }

    private function validateJobAndAvailability(Validator $validator): void
    {
        $jobNumber = (string) $this->input('job_number');

        if ($jobNumber === '') {
            return;
        }

        $jobService = $this->oracleJobService();
        $job = $jobService->findByJobNumber($jobNumber);

        if (! $job) {
            $validator->errors()->add('job_number', 'El Job no existe en Oracle Jobs.');

            return;
        }

        if (! $jobService->isPackagingJob($job)) {
            $validator->errors()->add('job_number', $jobService->classificationValidationMessage('packaging'));

            return;
        }

        $availability = app(LabelRequestJobAvailabilityService::class)->calculate($job);
        $requestedQuantity = (int) $this->input('quantity_requested');

        if ($requestedQuantity > $availability['available_quantity']) {
            $validator->errors()->add(
                'quantity_requested',
                "La cantidad solicitada supera la disponibilidad del Job ({$availability['available_quantity']})."
            );
        }
    }

    private function oracleJobService(): OracleJobService
    {
        if ($this->oracleJobService instanceof OracleJobService) {
            return $this->oracleJobService;
        }

        return $this->oracleJobService = app(OracleJobService::class);
    }
}
