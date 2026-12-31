<?php

namespace App\Http\PaymentV2\Payment;

use App\Http\Controllers\Component\ExceptionHandling;
use App\Http\Controllers\Controller;
use App\Http\PaymentV2\Kwitansi\S_KwitansiV2;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * V2 Controller for regular payment, approval, cancel, and cancel list.
 */
class C_PaymentV2 extends Controller
{
    public function __construct(
        protected S_PaymentV2 $service,
        protected S_KwitansiV2 $kwitansiService,
        protected ExceptionHandling $log
    ) {}

    public function index(Request $request)
    {
        try {
            return response()->json($this->kwitansiService->getPaymentList($request), 200);
        } catch (Exception $e) {
            return $this->log->logError($e, $request);
        }
    }

    public function ListPendingPayment(Request $request)
    {
        try {
            return response()->json($this->kwitansiService->getPendingPaymentList($request), 200);
        } catch (Exception $e) {
            return $this->log->logError($e, $request);
        }
    }

    public function cancelList(Request $request)
    {
        try {
            return response()->json($this->kwitansiService->getCancelList($request), 200);
        } catch (Exception $e) {
            return $this->log->logError($e, $request);
        }
    }

    public function store(Request $request)
    {
        DB::beginTransaction();
        try {
            $data = $this->service->storeAngsuran($request);
            DB::commit();
            return response()->json($data, 200);
        } catch (Exception $e) {
            DB::rollback();
            return $this->log->logError($e, $request);
        }
    }

    public function approval(Request $request)
    {
        DB::beginTransaction();
        try {
            $this->service->approve($request);
            DB::commit();
            return response()->json(['message' => 'success'], 200);
        } catch (Exception $e) {
            DB::rollback();
            return $this->log->logError($e, $request);
        }
    }

    public function cancel(Request $request)
    {
        DB::beginTransaction();
        try {
            $this->service->cancel($request);
            DB::commit();
            return response()->json(['message' => "Invoice Number {$request->no_invoice} Cancel Success"], 200);
        } catch (Exception $e) {
            DB::rollback();
            return $this->log->logError($e, $request);
        }
    }
}
