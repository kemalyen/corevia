<?php

namespace App\Policies;

use App\Models\User;
use App\Modules\IntegrationEngine\Models\OutboundOrderExport;

class OutboundOrderExportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view-integration-runs');
    }

    public function view(User $user, OutboundOrderExport $export): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can('retry-integration-runs');
    }

    public function update(User $user, OutboundOrderExport $export): bool
    {
        return false;
    }

    public function delete(User $user, OutboundOrderExport $export): bool
    {
        return false;
    }
}
