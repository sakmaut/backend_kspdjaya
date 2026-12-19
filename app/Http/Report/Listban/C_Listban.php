<?php

namespace App\Http\Report\Listban;

use Exception;
use Illuminate\Http\Request;

class C_Listban
{
    public function __construct(
        protected S_Listban $service
    ) {}

    public function index(Request $request)
    {
        try {
            return response()->json($this->service->getListban($request), 200);
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage(), 'status' => 500], 500);
        }
    }

    public function sync(Request $request)
    {
        try {
            return response()->json($this->service->sync($request), 200);
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage(), 'status' => 500], 500);
        }
    }
}
