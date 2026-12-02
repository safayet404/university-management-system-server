<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A notice on the institution's notice board */
class Notice extends Model
{
    use \App\Models\Concerns\BelongsToInstitution;

    public const ALL  = 'all';
    public const SOME = 'some';
    public const TARGET_TYPES = ['role', 'group'];

    protected $fillable = ['title', 'body', 'audience', 'is_active', 'popup', 'valid_from', 'valid_until', 'created_by'];

    protected $attributes = ['is_active' => true, 'popup' => false, 'audience' => 'all'];

    protected $casts = ['valid_from' => 'datetime', 'valid_until' => 'datetime', 'is_active' => 'boolean', 'popup' => 'boolean'];

    public function targets(): HasMany
    {
        return $this->hasMany(NoticeTarget::class);
    }

    public function files(): BelongsToMany
    {
        return $this->belongsToMany(Media::class, 'notice_files')->withPivot('id')->orderBy('notice_files.id');
    }

    public function reads(): HasMany
    {
        return $this->hasMany(NoticeRead::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function status(): string
    {
        if (! $this->is_active) {
            return 'off';
        }
        if ($this->valid_from->isFuture()) {
            return 'scheduled';
        }

        return $this->valid_until && ! $this->valid_until->isFuture() ? 'expired' : 'active';
    }
}
