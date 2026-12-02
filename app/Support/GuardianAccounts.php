<?php

namespace App\Support;

use App\Models\GuardianStudent;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Guardian accounts, made from the guardian details on student records.
 * A guardian signs in with their mobile number; brothers and sisters with
 * the same guardian number share one account.
 */
class GuardianAccounts
{
    /** What a guardian may see: their children's portal, nothing else */
    public const PERMISSIONS = [
        'dashboard.read', 'courses.read', 'timetable.read', 'attendance.own',
        'grades.own', 'fees.own', 'library.read', 'notifications.read',
    ];

    /** The current institution's guardian role (made when first needed) */
    public static function role(): Role
    {
        $role = Role::where('team_id', Institution::id())->where('name', 'guardian')->first();
        if (! $role) {
            // Institutions made before guardian accounts existed get the role now
            InstitutionSetup::permissions();
            $role = Role::findOrCreate('guardian', 'web');
            $role->syncPermissions(self::PERMISSIONS);
        }

        return $role;
    }

    /**
     * Give a student's guardian an account (or link the existing one).
     * Returns status: exists, created, linked, no_phone or bad_phone.
     */
    public static function forStudent(StudentProfile $student): array
    {
        $linked = GuardianStudent::with('guardian')->where('student_profile_id', $student->id)->first();
        if ($linked) {
            return ['status' => 'exists', 'guardian' => $linked->guardian];
        }
        if (blank($student->guardian_phone)) {
            return ['status' => 'no_phone'];
        }
        $phone = Phone::normalize($student->guardian_phone);
        if (! $phone) {
            return ['status' => 'bad_phone'];
        }

        $temporary = null;
        $guardian  = self::findByPhone($phone);
        if (! $guardian) {
            $temporary = Str::password(10, symbols: false);
            $email     = $student->guardian_email && ! User::where('email', $student->guardian_email)->exists() ? $student->guardian_email : null;
            $guardian  = User::create([
                'name'                 => $student->guardian_name ?: 'Guardian of ' . $student->user?->name,
                'phone'                => $phone,
                'email'                => $email,
                'password'             => $temporary,
                'must_change_password' => true,
                'status'               => 'active',
            ]);
            $guardian->assignRole(self::role());
        }

        GuardianStudent::firstOrCreate(
            ['guardian_user_id' => $guardian->id, 'student_profile_id' => $student->id],
            ['relation' => $student->guardian_relation]
        );

        return ['status' => $temporary ? 'created' : 'linked', 'guardian' => $guardian, 'temporary_password' => $temporary];
    }

    public static function findByPhone(string $phone): ?User
    {
        return User::role(self::role())->where('phone', $phone)->orderBy('id')->first();
    }
}
