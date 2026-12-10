<?php

namespace App\Observers;

use App\Models\M_MsRateLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class RateMasterObserver
{
    public function created(Model $model): void
    {
        $this->writeLog($model, 'create', null, $model->getAttributes());
    }

    public function updated(Model $model): void
    {
        $dirty = $model->getDirty();

        if (empty($dirty)) {
            return;
        }

        $oldValues = array_intersect_key($model->getOriginal(), $dirty);

        $this->writeLog($model, 'update', $oldValues, $dirty);
    }

    public function deleted(Model $model): void
    {
        $this->writeLog($model, 'delete', $model->getOriginal(), null);
    }

    private function writeLog(Model $model, string $action, ?array $oldValues, ?array $newValues): void
    {
        $userId = request()?->user()?->id ?? 'SYSTEM';

        M_MsRateLog::create([
            'table_name' => $model->getTable(),
            'record_id'  => (string) $model->getKey(),
            'action'     => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'changed_by' => (string) $userId,
            'changed_at' => Carbon::now('Asia/Jakarta'),
        ]);
    }
}
