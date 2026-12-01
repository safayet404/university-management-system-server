<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One customer of the platform: a university, school or coaching centre.
 * Its type is chosen when it is created and never changes afterwards.
 */
class Institution extends Model
{
    protected $fillable = ['name', 'slug', 'type', 'status', 'is_demo', 'phone', 'email', 'address'];

    protected $casts = ['is_demo' => 'boolean'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(StudentProfile::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** What the app and the sign-in page show about it */
    public function publicInfo(): array
    {
        return [
            'name'    => $this->name,
            'slug'    => $this->slug,
            'type'    => $this->type,
            'is_demo' => $this->is_demo,
        ];
    }
}
