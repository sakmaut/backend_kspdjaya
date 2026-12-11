<?php

namespace App\Http\PaymentV2;

use App\Http\Controllers\Component\ExceptionHandling;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * V2 Controller for pelunasan & payment_pelunasan (replaces PelunasanController).
 */
class C_PelunasanV2 extends Controller
{
    public function __construct(
        protected S_PaymentV2 $service,
        protected R_PaymentV2 $repository,
        protected ExceptionHandling $log
    ) {}

    public function checkCredit(Request $request)
    {
        try {
            $data = $this->repository->getPelunasanSummary($request->loan_number);
            return response()->json($data, 200);
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage(), 'status' => 500], 500);
        }
    }

    public function processPayment(Request $request)
    {
        DB::beginTransaction();
        try {
            $data = $this->service->processPelunasan($request);
            DB::commit();
            return response()->json($data, 200);
        } catch (Exception $e) {
            DB::rollback();
            return $this->log->logError($e, $request);
        }
    }
}
