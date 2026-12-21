<?php

namespace App\Http\Master\TrxSaldo;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;

class C_TrxSaldo extends Controller
{
    public function __construct(
        protected S_TrxSaldo $services
    ) {}

    public function index()
    {
        return ApiResponse::run(fn() => Rs_TrxSaldo::collection($this->services->getAll()));
    }

    public function show(string $id)
    {
        return ApiResponse::run(fn() => new Rs_TrxSaldo($this->services->findById($id)));
    }
}
