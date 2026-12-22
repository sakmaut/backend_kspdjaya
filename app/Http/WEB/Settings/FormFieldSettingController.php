<?php

namespace App\Http\WEB\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FormFieldSettingController extends Controller
{
    public function __construct(
        private readonly FormFieldSettingService $service
    ) {}

    public function index(): Response
    {
        return Inertia::render('Settings/FormFields', [
            'groupedFields' => $this->service->getGroupedSettings(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'required' => ['nullable', 'array'],
            'required.orders' => ['nullable', 'array'],
            'required.orders.*' => ['string'],
            'required.jaminan' => ['nullable', 'array'],
            'required.jaminan.*' => ['string'],
            'required.penjamin' => ['nullable', 'array'],
            'required.penjamin.*' => ['string'],
        ]);

        $actor = (string) ($request->user()?->username ?? $request->session()->get('web_auth_user', 'ADMIN'));

        $this->service->updateSettings([
            'orders' => $validated['required']['orders'] ?? [],
            'jaminan' => $validated['required']['jaminan'] ?? [],
            'penjamin' => $validated['required']['penjamin'] ?? [],
        ], $actor);

        return back()->with('success', 'Pengaturan required field berhasil disimpan.');
    }
}
