<?php

namespace App\Http\Master\MsRateSchemes;

use App\Http\Controllers\Controller;
use App\Http\Master\MsRateSchemes\Rs_MsRateSchemes;
use App\Http\Master\MsRateSchemes\S_MsRateSchemes;
use Illuminate\Http\Request;

class C_MsRateSchemes extends Controller
{
    public function __construct(
        protected S_MsRateSchemes $services
    ) {
        $this->services = $services;
    }

    public function index(Request $request)
    {
        if ($request->has('ms_rate_range_id')) {
            return run(fn() => Rs_MsRateSchemes::collection(
                $this->services->findByRangeId($request->ms_rate_range_id)
            ));
        }

        return run(fn() => Rs_MsRateSchemes::collection(
            $this->services->getAll()
        ));
    }

    public function show(string $id)
    {
        return run(fn() => new Rs_MsRateSchemes(
            $this->services->findById($id)
        ));
    }

    public function store(Request $request)
    {
        return run(fn() => new Rs_MsRateSchemes($this->services->create($request)));
    }

    public function update(Request $request, string $id)
    {
        return run(fn() => new Rs_MsRateSchemes($this->services->update($request, $id)));
    }

    public function destroy(string $id)
    {
        return run(fn() => response()->json([
            'message' => 'Data berhasil dihapus',
            'status'  => $this->services->delete($id)
        ]));
    }
}
