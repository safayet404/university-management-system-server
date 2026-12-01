<?php

namespace App\Models\Concerns;

use App\Models\Institution as InstitutionModel;
use App\Models\Scopes\InstitutionScope;
use App\Support\Institution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rows of this model belong to one institution: queries only see the
 * current institution's rows, and new rows are stamped with it.
 */
trait BelongsToInstitution
{
    public static function bootBelongsToInstitution(): void
    {
        static::addGlobalScope(new InstitutionScope);

        static::creating(function ($model) {
            if ($model->institution_id || $model->ownsNoInstitution()) {
                return;
            }
            $id = Institution::id();
            if (! $id) {
                throw new \LogicException('No institution selected while creating ' . static::class . '.');
            }
            $model->institution_id = $id;
        });
    }

    /** Platform-wide rows (only platform admin users) */
    protected function ownsNoInstitution(): bool
    {
        return false;
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(InstitutionModel::class);
    }
}
