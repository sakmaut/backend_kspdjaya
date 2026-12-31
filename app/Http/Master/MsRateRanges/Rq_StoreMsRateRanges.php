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

    protected function prepareForValidation(): void
    {
        $kategori = strtoupper(trim((string) $this->input('Kategori')));

        $this->merge(['Kategori' => $kategori]);

        if ($kategori === 'BUNGA_MENURUN') {
            $this->merge(['Tenor' => 5]);
        }
    }

    public function rules(): array
    {
        return [
            'SchemeId'          => ['nullable', 'string'],
            'Kategori'          => ['required', 'string', Rule::in(['BULANAN', 'MUSIMAN', 'BUNGA_MENURUN'])],
            'MinNominal'        => ['required', 'numeric', 'min:1000000'],
            'MaxNominal'        => ['nullable', 'numeric', 'gte:MinNominal'],
            'Tenor'             => ['required', 'integer', 'min:1'],
            'FlatRate'          => ['required', 'numeric', 'min:0'],
            'Periode'           => ['nullable', 'integer', 'min:0'],
            'Parameter'         => ['required', 'array', 'min:1'],
            'Parameter.*.key'   => ['required', 'string'],
            'Parameter.*.value' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'string'   => ':attribute harus berupa teks.',
            'numeric'  => ':attribute harus berupa angka.',
            'integer'  => ':attribute harus berupa bilangan bulat.',
            'boolean'  => ':attribute harus bernilai true atau false.',
            'array'    => ':attribute harus berupa daftar.',
            'in'       => ':attribute tidak valid.',
            'exists'   => ':attribute tidak terdaftar.',
            'min'      => ':attribute minimal :min.',
            'gte'      => ':attribute harus lebih besar atau sama dengan Nominal Minimum.',
        ];
    }

    public function attributes(): array
    {
        return [
            'Kategori'          => 'Kategori',
            'MinNominal'        => 'Nominal Minimum',
            'MaxNominal'        => 'Nominal Maksimum',
            'Tenor'             => 'Tenor',
            'Bunga'             => 'Bunga',
            'Parameter'         => 'Parameter',
            'Parameter.*.key'   => 'Kode Komponen',
            'Parameter.*.value' => 'Nominal Komponen',
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(
            ApiResponse::error($validator->errors()->first(), 422, $validator->errors())
        );
    }
}
