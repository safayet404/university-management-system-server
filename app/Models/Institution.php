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
    protected $fillable = ['name', 'slug', 'type', 'status', 'is_demo', 'phone', 'email', 'address', 'logo_media_id', 'plan', 'monthly_fee', 'paid_until', 'auto_suspend'];

    protected $casts = ['is_demo' => 'boolean', 'paid_until' => 'date', 'auto_suspend' => 'boolean', 'monthly_fee' => 'decimal:2'];

    /** Days before the paid date when admins are reminded, and days after it before the lock */
    public const REMIND_DAYS = 7;

    public static function graceDays(): int
    {
        return (int) config('app.subscription_grace_days', 7);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(StudentProfile::class);
    }

    public function logo(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Media::class, 'logo_media_id')->withoutGlobalScope(\App\Models\Scopes\InstitutionScope::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InstitutionPayment::class)->latest('paid_on')->latest('id');
    }

    /** Can its people sign in: not suspended, and (with auto_suspend) not past the grace days */
    public function isActive(): bool
    {
        return $this->status === 'active' && ! ($this->auto_suspend && $this->subscriptionState() === 'expired');
    }

    /** Why its people cannot sign in, if they cannot */
    public function lockReason(): ?string
    {
        if ($this->status !== 'active') {
            return 'This institution\'s account is suspended. Please contact the platform team.';
        }

        return $this->isActive() ? null : 'This institution\'s subscription has ended. Please contact the platform team to renew it.';
    }

    /** none (not billed), ok, due_soon, grace (past the paid date, still open) or expired */
    public function subscriptionState(): string
    {
        if (! $this->paid_until) {
            return 'none';
        }
        $today = today();
        if ($this->paid_until->gte($today)) {
            return $this->paid_until->lte($today->copy()->addDays(self::REMIND_DAYS)) ? 'due_soon' : 'ok';
        }

        return $this->paid_until->copy()->addDays(self::graceDays())->gte($today) ? 'grace' : 'expired';
    }

    public function subscriptionInfo(): array
    {
        return [
            'plan'         => $this->plan,
            'monthly_fee'  => $this->monthly_fee !== null ? (float) $this->monthly_fee : null,
            'paid_until'   => $this->paid_until?->format('Y-m-d'),
            'state'        => $this->subscriptionState(),
            'auto_suspend' => (bool) $this->auto_suspend,
            // The last day people can still sign in
            'locks_on'     => $this->paid_until && $this->auto_suspend ? $this->paid_until->copy()->addDays(self::graceDays())->format('Y-m-d') : null,
        ];
    }

    /** What the app and the sign-in page show about it */
    public function publicInfo(): array
    {
        return [
            'name'    => $this->name,
            'slug'    => $this->slug,
            'type'    => $this->type,
            'is_demo' => $this->is_demo,
            'logo_url' => $this->logo?->url(),
        ];
    }
}
