<?php

namespace App\Http\Master\MsFeeComponents;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class Rs_MsFeeComponents extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'Key'  => $this->id,
            'Kode' => $this->kode,
            'Nama' => $this->nama,
        ];
    }
}
