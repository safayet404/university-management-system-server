<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An institution paid the platform for some months (platform data, no institution scope) */
class InstitutionPayment extends Model
{
    protected $fillable = ['institution_id', 'amount', 'months', 'paid_on', 'period_from', 'period_to', 'method', 'note', 'recorded_by'];

    protected $casts = ['amount' => 'decimal:2', 'months' => 'integer', 'paid_on' => 'date', 'period_from' => 'date', 'period_to' => 'date'];

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withoutGlobalScopes();
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }
}
