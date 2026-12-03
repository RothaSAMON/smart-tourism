<?php

namespace App\Traits\Permissions;

trait LogViewerPermissionTrait
{
    public function canViewLogViewer(): bool
    {
        return $this->can('view log_viewer');
    }
}
