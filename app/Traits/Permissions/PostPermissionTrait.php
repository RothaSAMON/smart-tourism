<?php

namespace App\Traits\Permissions;

trait PostPermissionTrait
{
    public function canViewPosts(): bool
    {
        return $this->can('view posts');
    }

    public function canPreviewPosts(): bool
    {
        return $this->can('preview posts');
    }

    public function canCreatePosts(): bool
    {
        return $this->can('create posts');
    }

    public function canEditPosts(): bool
    {
        return $this->can('edit posts');
    }

    public function canDeletePosts(): bool
    {
        return $this->can('delete posts');
    }
}
