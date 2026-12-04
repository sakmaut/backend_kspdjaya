<?php

namespace App\Http\Master\MsFeeComponents;

use App\Http\Controllers\Controller;
use App\Http\Master\MsFeeComponents\Rs_MsFeeComponents;
use App\Http\Master\MsFeeComponents\S_MsFeeComponents;
use Illuminate\Http\Request;

class C_MsFeeComponents extends Controller
{
    public function __construct(
        protected S_MsFeeComponents $services
    ) {
        $this->services = $services;
    }

    public function index()
    {
        return run(fn() => Rs_MsFeeComponents::collection(
            $this->services->getAll()
        ));
    }

    public function show(string $id)
    {
        return run(fn() => new Rs_MsFeeComponents(
            $this->services->findById($id)
        ));
    }

    public function store(Request $request)
    {
        return run(fn() => new Rs_MsFeeComponents($this->services->create($request)));
    }

    public function update(Request $request, string $id)
    {
        return run(fn() => new Rs_MsFeeComponents($this->services->update($request, $id)));
    }

    public function destroy(string $id)
    {
        return run(fn() => response()->json([
            'message' => 'Data berhasil dihapus',
            'status'  => $this->services->delete($id)
        ]));
    }
}
