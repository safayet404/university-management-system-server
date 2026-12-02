<?php

namespace App\Http\Controllers;

use App\Models\GuardianStudent;
use App\Models\StudentGroup;
use App\Models\User;
use App\Support\GuardianAccounts;
use App\Support\Phone;
use App\Traits\LogsPageVisit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Guardian logins of a section or batch: who has one, make the missing
 * ones in one go (temporary passwords are shown once, for printing), and
 * give a guardian who forgot it a new temporary password.
 */
class GuardianAccountController extends Controller
{
    use LogsPageVisit;

    // ── GET /api/student-groups/{id}/guardians ────────────────
    public function index($id)
    {
        $group = StudentGroup::findOrFail($id);

        return response()->json(['success' => true, 'data' => $this->rows($group)]);
    }

    // ── POST /api/student-groups/{id}/guardians ───────────────
    // Accounts for every active student's guardian who has none yet
    public function store($id)
    {
        $group = StudentGroup::findOrFail($id);
        GuardianAccounts::role();

        $results = DB::transaction(fn () => $group->activeMembers()->with('student.user')->orderBy('roll_number')->get()
            ->map(fn ($m) => ['member' => $m] + GuardianAccounts::forStudent($m->student)));

        $created = $results->where('status', 'created');
        self::logVisit('classes', 'guardians', 'created', "Guardian logins for {$group->display_name}: {$created->count()} new", [], [], StudentGroup::class, $group->id);

        return response()->json([
            'success' => true,
            'message' => $created->count() . ' new guardian logins.',
            'count'   => $created->count(),
            'data'    => $this->rows($group->fresh()),
            // Shown once, for the login slips
            'credentials' => $created->map(fn ($r) => $this->credentials($r['guardian'], $r['temporary_password']))->values(),
        ]);
    }

    // ── POST /api/student-groups/{id}/guardians/{userId}/password ──
    public function resetPassword($id, $userId)
    {
        $group    = StudentGroup::findOrFail($id);
        $guardian = User::role(GuardianAccounts::role())->findOrFail($userId);
        // Only guardians of this section's students
        abort_unless(GuardianStudent::where('guardian_user_id', $guardian->id)
            ->whereIn('student_profile_id', $group->members()->select('student_profile_id'))->exists(), 404, 'Record not found.');

        $temporary = Str::password(10, symbols: false);
        $guardian->update(['password' => $temporary, 'must_change_password' => true]);
        $guardian->tokens()->delete();
        self::logVisit('classes', 'guardians', 'password-reset', "New temporary password for guardian {$guardian->name}", [], [], User::class, $guardian->id);

        return response()->json([
            'success'     => true,
            'message'     => 'A new temporary password was set.',
            'credentials' => $this->credentials($guardian, $temporary),
        ]);
    }

    /** One row per active student: their guardian details and login, if any */
    private function rows(StudentGroup $group): array
    {
        $members = $group->activeMembers()->with('student.user')->orderBy('roll_number')->get();
        $links   = GuardianStudent::with('guardian')->whereIn('student_profile_id', $members->pluck('student_profile_id'))->get()
            ->groupBy('student_profile_id');

        return $members->map(function ($m) use ($links) {
            $s        = $m->student;
            $guardian = $links->get($m->student_profile_id)?->first()?->guardian;

            return [
                'student_profile_id' => $m->student_profile_id,
                'roll_number'        => $m->roll_number,
                'student_name'       => $s?->user?->name,
                'guardian_name'      => $s?->guardian_name,
                'guardian_phone'     => $s?->guardian_phone,
                'phone_ok'           => (bool) Phone::normalize($s?->guardian_phone),
                'account'            => $guardian ? [
                    'id'                   => $guardian->id,
                    'name'                 => $guardian->name,
                    'phone'                => $guardian->phone,
                    'must_change_password' => (bool) $guardian->must_change_password,
                    'last_login_at'        => $guardian->last_login_at?->format('Y-m-d H:i:s'),
                ] : null,
            ];
        })->all();
    }

    private function credentials(User $guardian, string $temporary): array
    {
        return [
            'name'               => $guardian->name,
            'login'              => $guardian->phone,
            'temporary_password' => $temporary,
            'children'           => $guardian->children()->with('user')->get()->map(fn ($c) => $c->user?->name)->filter()->values(),
        ];
    }
}
