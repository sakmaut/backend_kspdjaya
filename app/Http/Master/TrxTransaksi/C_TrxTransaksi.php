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
        $user = $request->user();
        $filters = $request->only(['Type', 'StartDate', 'EndDate']);

        if ($user->position !== 'HO') {
            $filters['BranchId'] = $user->branch_id;
        }

        return ApiResponse::run(fn() => $this->services->getAll($filters));
    }

    public function GetTransactionReports(Request $request)
    {
        $user = $request->user();
        $filters = $request->only(['Type', 'StartDate', 'EndDate']);

        if ($user->position !== 'HO') {
            $filters['BranchId'] = $user->branch_id;
        }

        return ApiResponse::run(fn() => $this->services->getAllBranch($filters));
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
