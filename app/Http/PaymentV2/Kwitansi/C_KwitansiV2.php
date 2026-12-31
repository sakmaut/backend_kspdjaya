<?php

namespace App\Http\PaymentV2\Kwitansi;

use App\Http\Controllers\Component\ExceptionHandling;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;

class C_KwitansiV2 extends Controller
{
    public function __construct(
        protected S_KwitansiV2 $service,
        protected ExceptionHandling $log
    ) {}

    public function cancelList(Request $request)
    {
        try {
            return response()->json($this->service->getCancelList($request), 200);
        } catch (Exception $e) {
            return $this->log->logError($e, $request);
        }
    }
}
