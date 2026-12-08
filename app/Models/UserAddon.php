<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable(['user_id', 'profile_path'])]
class UserAddon extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isStoredLocally(): bool
    {
        if (! is_string($this->profile_path)) {
            return false;
        }

        $path = trim($this->profile_path);

        if ($path === '') {
            return false;
        }

        return ! str_starts_with($path, 'http://')
            && ! str_starts_with($path, 'https://')
            && ! str_starts_with($path, 'images/')
            && ! str_starts_with($path, 'seeder/');
    }

    public function profileUrl(): ?string
    {
        if (! is_string($this->profile_path) || trim($this->profile_path) === '') {
            return null;
        }

        if (str_starts_with($this->profile_path, 'http://') || str_starts_with($this->profile_path, 'https://')) {
            return $this->profile_path;
        }

        if (str_starts_with($this->profile_path, 'images/')) {
            return asset($this->profile_path);
        }

        return Storage::disk('public')->url($this->profile_path);
    }
}
