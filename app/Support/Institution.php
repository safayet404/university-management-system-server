<?php

namespace App\Support;

use App\Models\Institution as InstitutionModel;

/**
 * The institution (tenant) the current request or command works for.
 *
 * Every institution has a type, fixed when it is created: university
 * (departments, semesters, credits, CGPA), school (classes, sections, roll
 * numbers, GPA-5) or coaching (batches, monthly fees, model tests).
 *
 * Signed-in requests use the user's institution (UseUserInstitution
 * middleware); sign-in pages name it by its slug. Models with the
 * BelongsToInstitution trait only see and create rows of the current one.
 * With none selected (platform admin, console) nothing is filtered.
 */
class Institution
{
    public const TYPES = ['university', 'school', 'coaching'];

    private static ?InstitutionModel $current = null;

    public static function current(): ?InstitutionModel
    {
        return self::$current;
    }

    public static function id(): ?int
    {
        return self::$current?->id;
    }

    public static function set(?InstitutionModel $institution): void
    {
        self::$current = $institution;
        // Roles and their permissions belong to an institution (Spatie "teams")
        app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($institution?->id);
    }

    /** Run $callback with $institution selected, then restore the previous one */
    public static function run(InstitutionModel $institution, callable $callback): mixed
    {
        $previous = self::$current;
        self::set($institution);
        try {
            return $callback($institution);
        } finally {
            self::set($previous);
        }
    }

    public static function type(): string
    {
        $type = self::$current?->type ?? config('app.institution_type');

        return in_array($type, self::TYPES, true) ? $type : 'university';
    }

    /** Shown on PDFs, emails and the app header */
    public static function name(): string
    {
        return self::$current?->name ?? config('app.name');
    }

    public static function isUniversity(): bool { return self::type() === 'university'; }
    public static function isSchool(): bool     { return self::type() === 'school'; }
    public static function isCoaching(): bool   { return self::type() === 'coaching'; }
}
