<?php

namespace App\Http\WEB\Settings;

use App\Models\M_FormFieldSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class FormFieldSettingService
{
    public const CACHE_KEY = 'web:form_field_settings:v1';

    public function getGroupedSettings(): array
    {
        return Cache::remember(self::CACHE_KEY, 600, function () {
            $rows = M_FormFieldSetting::query()
                ->orderBy('category')
                ->orderBy('sort_order')
                ->get();

            return [
                'orders' => $rows->where('category', 'orders')->values()->toArray(),
                'jaminan' => $rows->where('category', 'jaminan')->values()->toArray(),
                'penjamin' => $rows->where('category', 'penjamin')->values()->toArray(),
            ];
        });
    }

    public function getRequiredMap(): array
    {
        $grouped = $this->getGroupedSettings();
        $map = [];

        foreach (['orders', 'jaminan', 'penjamin'] as $category) {
            $map[$category] = [];
            foreach ($grouped[$category] ?? [] as $field) {
                $map[$category][$field['field_key']] = (bool) $field['is_required'];
            }
        }

        return $map;
    }

    public function updateSettings(array $requiredByCategory, string $actor): void
    {
        DB::transaction(function () use ($requiredByCategory, $actor) {
            $all = M_FormFieldSetting::all();

            foreach ($all as $setting) {
                $selectedKeys = $requiredByCategory[$setting->category] ?? [];
                $isRequired = in_array($setting->field_key, $selectedKeys, true);

                $setting->update([
                    'is_required' => $isRequired,
                    'updated_by' => $actor,
                ]);
            }
        });

        Cache::forget(self::CACHE_KEY);
    }
}
