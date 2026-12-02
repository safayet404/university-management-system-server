<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One period of the school's bell schedule (a shift's own, or every shift's). */
class ClassPeriod extends Model
{
    use \App\Models\Concerns\BelongsToInstitution;
    protected $fillable = ['name', 'shift', 'start_time', 'end_time', 'is_break', 'sort_order'];

    protected $casts = ['is_break' => 'boolean'];

    /** Periods that apply to a section of this shift, in time order. */
    public function scopeForShift($query, ?string $shift)
    {
        return $query->where(fn ($q) => $q->whereNull('shift')->when($shift, fn ($w) => $w->orWhere('shift', $shift)))
            ->orderBy('start_time')->orderBy('sort_order');
    }

    public function getStartAttribute(): string { return substr((string) $this->start_time, 0, 5); }
    public function getEndAttribute(): string   { return substr((string) $this->end_time, 0, 5); }
}
