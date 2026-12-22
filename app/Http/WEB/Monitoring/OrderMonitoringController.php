<?php

namespace App\Http\WEB\Monitoring;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;

class OrderMonitoringController extends Controller
{
    public function __construct(
        private readonly OrderMonitoringService $service,
        private readonly OrderMonitoringPolicy $policy,
        private readonly OrderCrudService $crudService
    ) {
    }

    public function index(Request $request): Response
    {
        abort_unless($this->policy->viewAny($request), 403);

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'search_order' => ['nullable', 'string', 'max:60'],
            'search_name' => ['nullable', 'string', 'max:100'],
            'search_nik' => ['nullable', 'string', 'max:32'],
            'order_status' => ['nullable', 'string', 'max:50'],
            'survey_status' => ['nullable', 'string', 'max:50'],
            'branch_id' => ['nullable', 'string', 'max:60'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:50'],
        ]);

        $allowedBranches = $this->policy->allowedBranchIds($request);
        $perPage = (int) ($validated['per_page'] ?? 10);

        $orders = $this->service->listOrders($validated, $allowedBranches, $perPage);
        $filterOptions = $this->service->getFilterOptions($allowedBranches);

        return Inertia::render('Monitoring/Orders/Index', [
            'orders' => $orders['data'],
            'pagination' => $orders['meta'],
            'filterOptions' => $filterOptions,
            'filters' => [
                'q' => $validated['q'] ?? '',
                'search_order' => $validated['search_order'] ?? '',
                'search_name' => $validated['search_name'] ?? '',
                'search_nik' => $validated['search_nik'] ?? '',
                'order_status' => $validated['order_status'] ?? '',
                'survey_status' => $validated['survey_status'] ?? '',
                'branch_id' => $validated['branch_id'] ?? '',
                'date_from' => $validated['date_from'] ?? '',
                'date_to' => $validated['date_to'] ?? '',
                'per_page' => $perPage,
            ],
        ]);
    }

    public function show(Request $request, string $order): Response
    {
        $orderAuth = $this->service->findOrderForAuth($order);
        abort_if(!$orderAuth, 404, 'Order tidak ditemukan.');
        abort_unless($this->policy->view($request, $orderAuth->BRANCH), 403);

        $detail = $this->service->getOrderDetail(
            $orderAuth->ID,
            $this->policy->cacheScopeKey($request),
            $this->policy->canViewSensitiveData($request)
        );
        abort_if(!$detail, 404, 'Order tidak ditemukan.');

        return Inertia::render('Monitoring/Orders/Show', [
            'order' => $detail,
            'canDownloadDocument' => $this->policy->canDownloadDocument($request),
            'downgradeOptions' => $this->service->getDowngradeOptions($orderAuth->ID),
            'backFilters' => $request->only([
                'q',
                'search_order',
                'search_name',
                'search_nik',
                'order_status',
                'survey_status',
                'branch_id',
                'date_from',
                'date_to',
                'page',
            ]),
        ]);
    }

    public function streamDocument(Request $request, string $order, string $document): BinaryFileResponse|RedirectResponse
    {
        $orderAuth = $this->service->findOrderForAuth($order);
        abort_if(!$orderAuth, 404);
        abort_unless($this->policy->view($request, $orderAuth->BRANCH), 403);
        abort_unless($this->policy->canDownloadDocument($request), 403);

        $doc = $this->service->resolveDocumentForOrder($orderAuth->ID, $document);
        abort_if(!$doc || empty($doc['path']), 404, 'Dokumen tidak ditemukan.');

        $rawPath = trim((string) $doc['path']);
        if (str_starts_with($rawPath, 'http://') || str_starts_with($rawPath, 'https://')) {
            return redirect()->away($rawPath);
        }

        $relative = ltrim(preg_replace('#^/?storage/#', '', $rawPath), '/');
        if (str_contains($relative, '..')) {
            abort(403);
        }

        $candidates = [
            storage_path('app/public/' . $relative),
            public_path('storage/' . $relative),
            public_path(ltrim($rawPath, '/')),
        ];

        foreach ($candidates as $filePath) {
            if (is_file($filePath) && is_readable($filePath)) {
                return response()->file($filePath);
            }
        }

        abort(404, 'File dokumen tidak tersedia di storage.');
    }

    public function downgradeStatus(Request $request, string $order): RedirectResponse
    {
        $orderAuth = $this->service->findOrderForAuth($order);
        abort_if(!$orderAuth, 404, 'Order tidak ditemukan.');
        abort_unless($this->policy->view($request, $orderAuth->BRANCH), 403);

        $validated = $request->validate([
            'target_code' => ['required', 'string', 'max:20'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $actor = $request->user();
        abort_if(!$actor, 401);

        $selected = $this->service->downgradeStatus(
            $orderAuth->ID,
            $validated['target_code'],
            trim((string) ($validated['reason'] ?? '')),
            $actor,
            $this->policy->cacheScopeKey($request)
        );

        return back()->with('success', "Status order berhasil diturunkan ke {$selected['label']}.");
    }

    public function create(Request $request): Response
    {
        abort_unless($this->policy->viewAny($request), 403);
        $allowedBranches = $this->policy->allowedBranchIds($request);

        return Inertia::render('Monitoring/Orders/Form', [
            'mode' => 'create',
            'order' => null,
            'options' => $this->crudService->getFormOptions($allowedBranches),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->policy->viewAny($request), 403);

        $validated = $this->crudService->validatePayload($request);
        $actor = (string) ($request->user()?->id ?? $request->session()->get('web_auth_user', 'WEB_ADMIN'));
        $app = $this->crudService->createOrder($validated, $actor);

        return redirect()
            ->route('web.monitoring.orders.show', ['order' => $app->ID])
            ->with('success', "Order {$app->ORDER_NUMBER} berhasil ditambahkan.");
    }

    public function edit(Request $request, string $order): Response
    {
        $orderAuth = $this->service->findOrderForAuth($order);
        abort_if(!$orderAuth, 404, 'Order tidak ditemukan.');
        abort_unless($this->policy->view($request, $orderAuth->BRANCH), 403);

        $formOrder = $this->crudService->getOrderForEdit($orderAuth->ID);
        abort_if(!$formOrder, 404, 'Order tidak ditemukan.');

        $allowedBranches = $this->policy->allowedBranchIds($request);

        return Inertia::render('Monitoring/Orders/Form', [
            'mode' => 'edit',
            'order' => $formOrder,
            'options' => $this->crudService->getFormOptions($allowedBranches),
        ]);
    }

    public function update(Request $request, string $order): RedirectResponse
    {
        $orderAuth = $this->service->findOrderForAuth($order);
        abort_if(!$orderAuth, 404, 'Order tidak ditemukan.');
        abort_unless($this->policy->view($request, $orderAuth->BRANCH), 403);

        $validated = $this->crudService->validatePayload($request, $orderAuth->ID);
        $actor = (string) ($request->user()?->id ?? $request->session()->get('web_auth_user', 'WEB_ADMIN'));

        $app = $this->crudService->updateOrder(
            $orderAuth->ID,
            $validated,
            $actor,
            $this->policy->cacheScopeKey($request)
        );

        return redirect()
            ->route('web.monitoring.orders.show', ['order' => $app->ID])
            ->with('success', "Order {$app->ORDER_NUMBER} berhasil diperbarui.");
    }

    public function destroy(Request $request, string $order): RedirectResponse
    {
        $orderAuth = $this->service->findOrderForAuth($order);
        abort_if(!$orderAuth, 404, 'Order tidak ditemukan.');
        abort_unless($this->policy->view($request, $orderAuth->BRANCH), 403);

        $actor = (string) ($request->user()?->id ?? $request->session()->get('web_auth_user', 'WEB_ADMIN'));

        $this->crudService->deleteOrder(
            $orderAuth->ID,
            $actor,
            $this->policy->cacheScopeKey($request)
        );

        return redirect()
            ->route('web.monitoring.orders.index')
            ->with('success', "Order {$orderAuth->ORDER_NUMBER} berhasil dihapus.");
    }
}
