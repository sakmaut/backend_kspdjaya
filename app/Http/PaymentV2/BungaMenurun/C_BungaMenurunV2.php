<?php

namespace App\Http\PaymentV2\BungaMenurun;

use App\Http\Controllers\Component\ExceptionHandling;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * V2 Controller for payment_bunga_menurun (replaces C_PokokSebagian).
 */
class C_BungaMenurunV2 extends Controller
{
    public function __construct(
        protected S_BungaMenurunV2 $service,
        protected ExceptionHandling $log
    ) {}

    public function proccessPayment(Request $request)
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
