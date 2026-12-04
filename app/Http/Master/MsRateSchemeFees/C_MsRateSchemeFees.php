<?php

namespace App\Http\Master\MsRateSchemeFees;

use App\Http\Controllers\Controller;
use App\Http\Master\MsRateSchemeFees\Rs_MsRateSchemeFees;
use App\Http\Master\MsRateSchemeFees\S_MsRateSchemeFees;
use Illuminate\Http\Request;

class C_MsRateSchemeFees extends Controller
{
    public function __construct(
        protected S_MsRateSchemeFees $services
    ) {
        $this->services = $services;
    }

    public function index(Request $request)
    {
        if ($request->has('ms_rate_scheme_id')) {
            return run(fn() => Rs_MsRateSchemeFees::collection(
                $this->services->findBySchemeId($request->ms_rate_scheme_id)
            ));
        }

        return run(fn() => Rs_MsRateSchemeFees::collection(
            $this->services->getAll()
        ));
    }

    public function show(string $id)
    {
        return run(fn() => new Rs_MsRateSchemeFees(
            $this->services->findById($id)
        ));
    }

    public function store(Request $request)
    {
        return run(fn() => new Rs_MsRateSchemeFees($this->services->create($request)));
    }

    public function update(Request $request, string $id)
    {
        return run(fn() => new Rs_MsRateSchemeFees($this->services->update($request, $id)));
    }

    public function destroy(string $id)
    {
        return run(fn() => response()->json([
            'message' => 'Data berhasil dihapus',
            'status'  => $this->services->delete($id)
        ]));
    }
}
