<?php

namespace App\Http\Master\MsRateRanges;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Master\MsRateRanges\Rq_StoreMsRateRanges;
use App\Http\Master\MsRateRanges\Rs_MsRateRanges;
use App\Http\Master\MsRateRanges\S_MsRateRanges;

class C_MsRateRanges extends Controller
{
    public function __construct(
        protected S_MsRateRanges $services
    ) {
        $this->services = $services;
    }

    public function index()
    {
        return ApiResponse::run(fn() => Rs_MsRateRanges::collection($this->services->getAll()));
    }

    public function show(string $id)
    {
        return ApiResponse::run(fn() => Rs_MsRateRanges::collection($this->services->getSchemes($id)));
    }

    // public function index()
    // {
    //     // return $this->services->getAll();
    //     return ApiResponse::run(fn() => Rs_MsRateRanges::collection(
    //         $this->services->getAll()
    //     ));
    // }

    // public function show(string $id)
    // {
    //     return ApiResponse::run(fn() => new Rs_MsRateRanges(
    //         $this->services->findById($id)
    //     ));
    // }

    public function store(Rq_StoreMsRateRanges  $request)
    {
        return ApiResponse::run(fn() => $this->services->create($request));
    }

    public function update(Rq_StoreMsRateRanges  $request, string $id)
    {
        return ApiResponse::run(fn() => $this->services->update($request, $id));
    }

    public function destroy(string $id)
    {
        return ApiResponse::run(fn() => response()->json([
            'message' => 'Data berhasil dihapus',
            'status'  => $this->services->delete($id)
        ]));
    }
}
