<?php

namespace App\Http\Master\MsRateRanges;

use App\Helpers\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class Rq_StoreMsRateRanges extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'Kategori'     => ['required', 'string', Rule::in(['bulanan', 'musiman'])],
            'LabelRentang' => ['required', 'string', 'max:100'],
            'MinNominal'   => ['required', 'numeric', 'min:0'],
            'MaxNominal'   => ['nullable', 'numeric', 'gte:MinNominal'],
            'IsActive'     => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'string'   => ':attribute harus berupa teks.',
            'numeric'  => ':attribute harus berupa angka.',
            'boolean'  => ':attribute harus bernilai true atau false.',
            'in'       => ':attribute tidak valid.',
            'min'      => ':attribute minimal :min.',
            'max'      => ':attribute maksimal :max karakter.',
            'gte'      => ':attribute harus lebih besar atau sama dengan Nominal Minimum.',
        ];
    }

    public function attributes(): array
    {
        return [
            'Kategori'     => 'Kategori',
            'LabelRentang' => 'Label Rentang',
            'MinNominal'   => 'Nominal Minimum',
            'MaxNominal'   => 'Nominal Maksimum',
            'IsActive'     => 'Status Aktif',
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(
            ApiResponse::error($validator->errors()->first(), 422, $validator->errors())
        );
    }
}
