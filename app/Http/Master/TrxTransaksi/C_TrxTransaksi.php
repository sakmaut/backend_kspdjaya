<?php

namespace App\Http\Master\TrxTransaksi;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class C_TrxTransaksi extends Controller
{
    public function __construct(
        protected S_TrxTransaksi $services
    ) {}

    public function index(Request $request)
    {

    return $this->services->getAll();
        return ApiResponse::run(fn() => Rs_TrxTransaksi::collection(
            $this->services->getAll(
                $request->only(['Type', 'StartDate', 'EndDate'])
                    + ['BranchId' => $request->user()->branch_id]
            )
        ));
    }

    public function show(string $id)
    {
        return ApiResponse::run(fn() => new Rs_TrxTransaksi($this->services->findById($id)));
    }

    public function store(Rq_StoreTrxTransaksi $request)
    {
        return ApiResponse::run(fn() => $this->services->create($request));
    }
}
