<?php

namespace App\Http\PaymentV2\Pelunasan;

use App\Http\Controllers\Component\ExceptionHandling;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class C_PelunasanV2 extends Controller
{
    public function __construct(
        protected S_PelunasanV2 $service,
        protected ExceptionHandling $log
    ) {}

    public function checkCredit(Request $request)
    {
        try {
            $data = $this->service->getSummary((string) $request->loan_number);
            return response()->json($data, 200);
        } catch (Exception $e) {
            $code = $e->getCode() === 422 ? 422 : 500;
            return response()->json(['message' => $e->getMessage(), 'status' => $code], $code);
        }
    }

    public function processPayment(Request $request)
    {
        DB::beginTransaction();
        try {
            $data = $this->service->processPayment($request);
            DB::commit();
            return response()->json($data, 200);
        } catch (Exception $e) {
            DB::rollback();
            return $this->log->logError($e, $request);
        }
    }
}
