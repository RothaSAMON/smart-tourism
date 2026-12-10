<?php

namespace App\Traits\Permissions;

trait TestimonialPermissionTrait
{
    public function canViewTestimonials(): bool
    {
        return $this->can('view testimonials');
    }

    public function canPreviewTestimonials(): bool
    {
        return $this->can('preview testimonials');
    }

    public function canCreateTestimonials(): bool
    {
        return $this->can('create testimonials');
    }

    public function canEditTestimonials(): bool
    {
        return $this->can('edit testimonials');
    }

    public function canDeleteTestimonials(): bool
    {
        return $this->can('delete testimonials');
    }
}
