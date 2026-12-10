<?php

namespace App\Traits\Permissions;

trait StatusPermissionTrait
{
    public function canEditStatus(): bool
    {
        return $this->checkPermissionTo('edit status', 'web');
    }
}
