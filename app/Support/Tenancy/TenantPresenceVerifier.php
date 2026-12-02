<?php

namespace App\Support\Tenancy;

use App\Support\Institution;
use Illuminate\Validation\DatabasePresenceVerifier;

/**
 * Makes "exists:" and "unique:" validation rules look only at the current
 * institution's rows, so a request can neither point at another
 * institution's records nor be refused because of them.
 */
class TenantPresenceVerifier extends DatabasePresenceVerifier
{
    /** Tables shared by all institutions; every other table is filtered by institution */
    private const SHARED_TABLES = ['permissions', 'institutions', 'personal_access_tokens'];

    protected function table($table)
    {
        $query = parent::table($table);
        $id    = Institution::id();
        $name  = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;

        if ($id && ! in_array($name, self::SHARED_TABLES, true)) {
            $query->where($name === 'roles' ? 'team_id' : 'institution_id', $id);
        }

        return $query;
    }
}
