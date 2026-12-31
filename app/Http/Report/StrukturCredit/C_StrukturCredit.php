<?php

namespace App\Http\Report\StrukturCredit;

use App\Http\Controllers\Component\ExceptionHandling;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;

class C_StrukturCredit extends Controller
{
    public function __construct(
        protected S_StrukturCredit $service,
        protected ExceptionHandling $log
    ) {}

    public function show(Request $request, string $id)
    {
        try {
            return response()->json($this->service->getStruktur((string) $id), 200);
        } catch (Exception $e) {
            return $this->log->logError($e, $request);
        }
    }
}
