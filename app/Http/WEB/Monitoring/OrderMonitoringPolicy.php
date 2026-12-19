<?php

namespace App\Http\WEB\Monitoring;

use App\Models\User;
use Illuminate\Http\Request;

class OrderMonitoringPolicy
{
    public function viewAny(Request $request): bool
    {
        return $request->session()->has('web_auth_user') || $request->user() !== null;
    }

    public function view(Request $request, ?string $orderBranchId = null): bool
    {
        if (!$this->viewAny($request)) {
            return false;
        }

        $allowed = $this->allowedBranchIds($request);
        if ($allowed === null) {
            return true;
        }

        if ($orderBranchId === null || $orderBranchId === '') {
            return false;
        }

        return in_array($orderBranchId, $allowed, true);
    }

    public function canViewSensitiveData(Request $request): bool
    {
        $sessionUser = $request->session()->get('web_auth_user');
        if (is_string($sessionUser) && $sessionUser !== '') {
            return true;
        }

        $user = $request->user();
        if ($user instanceof User) {
            $position = strtoupper((string) ($user->position ?? ''));
            return in_array($position, ['HO', 'ADMIN', 'SUPERADMIN', 'SUPERVISOR', 'KAPOS', 'BM'], true);
        }

        return false;
    }

    public function canDownloadDocument(Request $request): bool
    {
        return $this->viewAny($request);
    }

    /**
     * Returns null when user can access all branches (e.g. admin / HO),
     * or an array of allowed branch IDs.
     */
    public function allowedBranchIds(Request $request): ?array
    {
        $user = $request->user();
        if ($user instanceof User) {
            $position = strtoupper((string) ($user->position ?? ''));
            if (in_array($position, ['HO', 'ADMIN', 'SUPERADMIN'], true) || empty($user->branch_id)) {
                return null;
            }
            return [(string) $user->branch_id];
        }

        return null;
    }

    public function cacheScopeKey(Request $request): string
    {
        $allowed = $this->allowedBranchIds($request);
        $branchScope = $allowed === null ? 'all' : implode('_', $allowed);
        $sensitive = $this->canViewSensitiveData($request) ? 'full' : 'masked';

        return hash('sha256', $branchScope . '|' . $sensitive);
    }
}
