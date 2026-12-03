<?php

namespace App\Http\Requests\Kiosk;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLabelReworkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'selected' => ['required', 'array', 'min:1'],
            'selected.*' => ['required', 'regex:/^(?:set-)?[1-9][0-9]*$/D', 'distinct'],
            'details' => ['required', 'array'],
            'details.*' => ['array:quantity,jobs'],
            'details.*.quantity' => ['required', 'integer', 'min:1'],
            'details.*.jobs' => ['required', 'array', 'min:1'],
            'details.*.jobs.*' => ['array:model,po_number,destination'],
            'details.*.jobs.*.model' => ['present', 'nullable', 'string', 'max:80'],
            'details.*.jobs.*.po_number' => ['nullable', 'string', 'max:80'],
            'details.*.jobs.*.destination' => ['nullable', 'string', 'max:80'],
            'po_number' => ['nullable', 'string', 'max:80'],
            'destination' => ['nullable', 'string', 'max:80'],
            'leader_name' => ['required', 'string', 'min:3', 'max:120'],
            'request_date' => ['required', 'date', 'before_or_equal:today'],
            'line_id' => ['required', 'integer', Rule::exists('production_lines', 'id')->where('active', true)],
            'shift_id' => ['required', 'integer', Rule::exists('shifts', 'id')->where('active', true)],
            'rework_reason' => ['required', 'string', 'min:10', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'selected.required' => 'Selecciona al menos una etiqueta para retrabajar.',
            'details.required' => 'Completa los datos de las etiquetas seleccionadas.',
            'destination.max' => 'El destino admite hasta 80 caracteres. Captura una referencia más corta.',
            'details.*.jobs.*.destination.max' => 'El destino del Job admite hasta 80 caracteres. Captura una referencia más corta.',
            'rework_reason.required' => 'Indica el motivo del retrabajo.',
            'rework_reason.min' => 'Describe el motivo del retrabajo con al menos 10 caracteres.',
        ];
    }
}
