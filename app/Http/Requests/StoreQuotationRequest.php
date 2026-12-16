<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    protected function prepareForValidation(): void
    {
        $status = $this->input('status');
        if (!is_string($status) || trim($status) === '') {
            $status = 'Draft';
        }

        $client = $this->input('client');
        $this->merge([
            'status' => trim($status),
            'client' => is_string($client) ? trim($client) : $client,
        ]);
    }

    public function rules(): array
    {
        return [
            'id' => 'nullable|string',
            'client' => 'required|string|max:255',
            'status' => 'required|string|in:Draft,Terkirim,Disetujui,Ditolak',
            'items' => 'required|array|min:1',
            'termins' => 'nullable|array',
            'phone' => 'nullable|string|max:50',
            'venue' => 'nullable|string|max:255',
            'event_date' => 'nullable|date',
            'valid_until' => 'nullable|date',
            'grandTotal' => 'nullable|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'tnc' => 'nullable|string',
            'internal_notes' => 'nullable|string',
        ];
    }

    public function messages(): array
    {
        return [
            'client.required' => 'Nama klien wajib diisi.',
            'items.required' => 'Minimal 1 item penawaran wajib diisi.',
            'items.array' => 'Format daftar item penawaran tidak valid.',
            'items.min' => 'Minimal 1 item penawaran wajib diisi.',
            'status.required' => 'Status penawaran wajib diisi.',
            'status.in' => 'Status penawaran harus Draft, Terkirim, Disetujui, atau Ditolak.',
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        if ($this->is('api/*') || $this->expectsJson()) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => $validator->errors()->first() ?: 'Data penawaran tidak lengkap.',
                'errors' => $validator->errors(),
            ], 422));
        }

        parent::failedValidation($validator);
    }
}
