<?php

namespace App\Models\Scopes;

use App\Support\Institution;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class InstitutionScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if ($id = Institution::id()) {
            $builder->where($model->qualifyColumn('institution_id'), $id);
        }
    }
}
