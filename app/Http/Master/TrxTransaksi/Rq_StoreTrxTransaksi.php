<?php

namespace App\Http\Master\TrxTransaksi;

use App\Helpers\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class Rq_StoreTrxTransaksi extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['Type' => strtoupper(trim((string) $this->input('Type')))]);
    }

    public function rules(): array
    {
        return [
            'Type'  => ['required', 'string', Rule::in(['IN', 'OUT'])],
            'Value' => ['required', 'numeric', 'gt:0'],
            'Descr' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'string'   => ':attribute harus berupa teks.',
            'numeric'  => ':attribute harus berupa angka.',
            'in'       => ':attribute tidak valid (IN / OUT).',
            'gt'       => ':attribute harus lebih besar dari 0.',
            'max'      => ':attribute maksimal :max karakter.',
        ];
    }

    public function attributes(): array
    {
        return [
            'Type'  => 'Tipe',
            'Value' => 'Nominal',
            'Descr' => 'Keterangan',
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(
            ApiResponse::error($validator->errors()->first(), 422, $validator->errors())
        );
    }
}
