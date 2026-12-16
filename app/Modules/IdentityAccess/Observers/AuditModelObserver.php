<?php

namespace App\Modules\IdentityAccess\Observers;

use App\Models\Account;
use App\Models\User;
use App\Modules\IdentityAccess\Actions\RecordAuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AuditModelObserver
{
    public function created(Model $model): void
    {
        $this->record('created', $model, $model->getAttributes());
    }

    public function updated(Model $model): void
    {
        $changes = $model->getChanges();
        unset($changes['updated_at']);

        if ($changes === []) {
            return;
        }

        $this->record('updated', $model, ['changes' => $changes]);
    }

    public function deleted(Model $model): void
    {
        $this->record('deleted', $model, []);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function record(string $action, Model $model, array $metadata): void
    {
        $entity = Str::snake(class_basename($model));
        $accountId = match (true) {
            $model instanceof Account => $model->getKey(),
            $model instanceof User => $model->account_id,
            default => null,
        };

        $actor = auth()->user();
        $actorId = $actor instanceof User ? $actor->getKey() : null;

        app(RecordAuditLog::class)->handle(
            event: "{$entity}.{$action}",
            actorId: $actorId,
            actorType: $actorId !== null ? 'user' : 'system',
            accountId: $accountId,
            subject: $model,
            metadata: $metadata,
        );
    }
}
