<?php

namespace App\Support;

use App\Models\StudentProfile;
use Illuminate\Http\Request;

/**
 * The student whose portal a request is about: the caller's own student
 * profile, or for a guardian, the child chosen in the app (X-Student
 * header or ?student=), by default the first one.
 */
class PortalStudent
{
    public static function resolve(?Request $request = null): StudentProfile
    {
        $request ??= request();
        $user = $request->user();

        if ($own = $user->studentProfile) {
            return $own;
        }

        if ($user->hasRole('guardian')) {
            $wanted = $request->header('X-Student') ?: $request->query('student');
            $child  = $wanted
                ? $user->children()->where('student_profiles.id', (int) $wanted)->first()
                : $user->children()->first();
            abort_unless($child, 404, 'No student is linked to this guardian account.');

            return $child;
        }

        abort(404, 'No student profile is linked to this account.');
    }
}
