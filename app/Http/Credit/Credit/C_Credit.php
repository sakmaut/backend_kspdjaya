<?php

namespace App\Http\Credit\Credit;

use App\Http\Controllers\API\ActivityLogger;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class C_Credit extends Controller
{
    public function __construct(
        protected S_Credit $service
    ) {}

    public function index(Request $request)
    {
        try {
            return response()->json($this->service->handlePk($request), 200);
        } catch (\Exception $e) {
            ActivityLogger::logActivity($request, $e->getMessage(), 500);
            return response()->json(['message' => $e->getMessage(), 'status' => 500], 500);
        }
    }

    public function checkCollateral(Request $request)
    {
        try {
            $result = $this->service->checkCollateral($request);
            return response()->json($result['body'], $result['http_status']);
        } catch (\Exception $e) {
            ActivityLogger::logActivity($request, $e->getMessage(), 500);
            return response()->json(['status' => false, 'message' => $e->getMessage()], 400);
        }
    }

    public function pkCancel(Request $request)
    {
        try {
            $request->validate([
                'order_number' => 'required|string',
                'req_flag' => 'required|string',
            ]);

            $result = $this->service->pkCancel($request);
            return empty($result) ? response()->noContent(200) : response()->json($result, 200);
        } catch (\Exception $e) {
            ActivityLogger::logActivity($request, $e->getMessage(), 500);
            return response()->json(['message' => $e->getMessage(), 'status' => 500], 500);
        }
    }

    public function pkCancelList(Request $request)
    {
        try {
            return response()->json($this->service->pkCancelList(), 200);
        } catch (\Exception $e) {
            ActivityLogger::logActivity($request, $e->getMessage(), 500);
            return response()->json(['message' => $e->getMessage(), 'status' => 500], 500);
        }
    }

    public function CreditCancel(Request $request)
    {
        try {
            $request->validate([
                'LoanNumber' => 'required|string',
            ]);

            $result = $this->service->creditCancel($request);
            return response()->json($result['body'], $result['http_status']);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage(), 'status' => 500], 500);
        }
    }
}
