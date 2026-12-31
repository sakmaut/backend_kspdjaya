<?php

namespace App\Http\PaymentV2\Arrears;

use App\Http\Controllers\Component\ExceptionHandling;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;

class C_ArrearsV2 extends Controller
{
    public function __construct(
        protected S_ArrearsV2 $service,
        protected ExceptionHandling $log
    ) {}

    public function show(Request $request, string $loanNumber)
    {
        try {
            return response()->json($this->service->getByLoan($loanNumber), 200);
        } catch (Exception $e) {
            return $this->log->logError($e, $request);
        }
    }
}
