<?php

namespace App\Http\WEB\MasterProduct;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MasterProductController extends Controller
{
    public function __construct(
        private readonly MasterProductService $service
    ) {}

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        $products = $this->service->listProducts($q, $status);

        return Inertia::render('MasterProduct/Index', [
            'products' => $products,
            'productOptions' => MasterProductService::PRODUCTS,
            'feeComponents' => $this->service->getFeeComponents(),
            'filters' => [
                'q' => $q,
                'status' => $status,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateRequest($request);
        $userId = (string) ($request->session()->get('web_auth_user') ?? 'SYSTEM');

        $this->service->saveProduct($validated, $userId, null);

        return redirect()
            ->route('web.master_products.index')
            ->with('success', "Master Product {$validated['nama_product']} berhasil ditambahkan.");
    }

    public function update(Request $request, string $kategori): RedirectResponse
    {
        $validated = $this->validateRequest($request);
        $userId = (string) ($request->session()->get('web_auth_user') ?? 'SYSTEM');

        $this->service->saveProduct($validated, $userId, $kategori);

        return redirect()
            ->route('web.master_products.index')
            ->with('success', "Master Product {$validated['nama_product']} berhasil diperbarui.");
    }

    public function destroy(string $kategori): RedirectResponse
    {
        $this->service->deleteProduct($kategori);

        return redirect()
            ->route('web.master_products.index')
            ->with('success', "Master Product {$kategori} berhasil dihapus.");
    }

    private function validateRequest(Request $request): array
    {
        return $request->validate([
            'nama_product' => ['required', 'string', Rule::in(MasterProductService::PRODUCTS)],
            'is_active' => ['nullable', 'boolean'],
            'ranges' => ['required', 'array', 'min:1'],
            'ranges.*.min_nominal' => ['required', 'numeric', 'min:0'],
            'ranges.*.max_nominal' => ['required', 'numeric', 'gt:ranges.*.min_nominal'],
            'ranges.*.schemes' => ['required', 'array', 'min:1'],
            'ranges.*.schemes.*.period' => ['nullable', 'integer', 'min:0'],
            'ranges.*.schemes.*.tenor_input' => ['required', 'integer', 'min:1'],
            'ranges.*.schemes.*.bunga' => ['required', 'numeric', 'min:0'],
            'ranges.*.schemes.*.fees' => ['nullable', 'array'],
            'ranges.*.schemes.*.fees.*.fee_component_id' => ['required', 'string', 'exists:ms_fee_components,id'],
            'ranges.*.schemes.*.fees.*.nominal' => ['required', 'numeric', 'min:0'],
        ]);
    }
}
