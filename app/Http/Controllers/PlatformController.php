<?php

namespace App\Http\Controllers;

use App\Models\Institution as InstitutionModel;
use App\Models\User;
use App\Support\Institution;
use App\Support\InstitutionSetup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * The platform admin's view of every institution on this deployment:
 * open a new one (with its first admin account), edit or suspend it.
 * Runs without a current institution, so counts cover all of them.
 */
class PlatformController extends Controller
{
    // ── GET /api/platform/overview ────────────────────────────
    public function overview()
    {
        $institutions = InstitutionModel::all();

        return response()->json(['success' => true, 'data' => [
            'institutions' => $institutions->count(),
            'active'       => $institutions->where('status', 'active')->count(),
            'suspended'    => $institutions->where('status', 'suspended')->count(),
            'by_type'      => collect(Institution::TYPES)->mapWithKeys(fn ($t) => [$t => $institutions->where('type', $t)->count()]),
            'students'     => DB::table('student_profiles')->whereNull('deleted_at')->count(),
            'users'        => User::whereNotNull('institution_id')->count(),
        ]]);
    }

    // ── GET /api/platform/institutions ────────────────────────
    public function index(Request $request)
    {
        $query = InstitutionModel::query()
            ->withCount(['students', 'users'])
            ->withMax('users', 'last_login_at')
            ->orderBy('name');

        if ($search = trim((string) $request->search)) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%"));
        }
        if (in_array($request->type, Institution::TYPES, true)) {
            $query->where('type', $request->type);
        }
        if (in_array($request->status, ['active', 'suspended'], true)) {
            $query->where('status', $request->status);
        }

        return response()->json(['success' => true, 'data' => $query->get()->map(fn ($i) => $this->format($i))]);
    }

    // ── POST /api/platform/institutions ───────────────────────
    // A new institution, set up with the standard roles and settings, and
    // its first account (super-admin of that institution)
    public function store(Request $request)
    {
        $data = $request->validate([
            'name'           => 'required|string|max:255',
            'slug'           => ['required', 'string', 'min:2', 'max:60', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'unique:institutions,slug'],
            'type'           => ['required', Rule::in(Institution::TYPES)],
            'phone'          => 'nullable|string|max:30',
            'email'          => 'nullable|email|max:255',
            'address'        => 'nullable|string|max:1000',
            'is_demo'        => 'boolean',
            'admin_name'     => 'required|string|max:255',
            'admin_email'    => 'required|email|max:255',
            'admin_password' => ['nullable', 'string', Password::min(8)->letters()->numbers()],
        ], ['slug.regex' => 'The code may only use small letters, numbers and single dashes (e.g. green-valley).']);

        $temporary = empty($data['admin_password']) ? Str::password(10, symbols: false) : null;

        [$institution, $admin] = DB::transaction(function () use ($data, $temporary) {
            $institution = InstitutionModel::create([
                'name'    => $data['name'],
                'slug'    => $data['slug'],
                'type'    => $data['type'],
                'phone'   => $data['phone'] ?? null,
                'email'   => $data['email'] ?? null,
                'address' => $data['address'] ?? null,
                'is_demo' => $data['is_demo'] ?? false,
            ]);
            InstitutionSetup::provision($institution);

            $admin = Institution::run($institution, function () use ($data, $temporary) {
                $admin = User::create([
                    'name'                 => $data['admin_name'],
                    'email'                => $data['admin_email'],
                    'password'             => $temporary ?? $data['admin_password'],
                    'must_change_password' => (bool) $temporary,
                    'status'               => 'active',
                ]);
                $admin->assignRole('super-admin');

                return $admin;
            });

            return [$institution, $admin];
        });

        return response()->json([
            'success'     => true,
            'message'     => 'Institution created.',
            'data'        => $this->format($institution->loadCount(['students', 'users'])),
            'credentials' => ['institution' => $institution->slug, 'login' => $admin->email, 'temporary_password' => $temporary],
        ], 201);
    }

    // ── GET /api/platform/institutions/{institution} ──────────
    public function show(InstitutionModel $institution)
    {
        $institution->loadCount(['students', 'users'])->loadMax('users', 'last_login_at');

        $admins = Institution::run($institution, fn () => User::role(['super-admin', 'admin'])
            ->orderBy('id')->get(['id', 'name', 'email', 'status', 'last_login_at'])
            ->map(fn ($u) => [
                'id'            => $u->id,
                'name'          => $u->name,
                'email'         => $u->email,
                'status'        => $u->status,
                'last_login_at' => $u->last_login_at?->format('Y-m-d H:i:s'),
            ]));

        return response()->json(['success' => true, 'data' => $this->format($institution) + ['admins' => $admins]]);
    }

    // ── PUT /api/platform/institutions/{institution} ──────────
    // The type is fixed: a school's data does not fit a university
    public function update(Request $request, InstitutionModel $institution)
    {
        $data = $request->validate([
            'name'    => 'sometimes|required|string|max:255',
            'slug'    => ['sometimes', 'required', 'string', 'min:2', 'max:60', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('institutions', 'slug')->ignore($institution->id)],
            'type'    => ['sometimes', Rule::in([$institution->type])],
            'status'  => ['sometimes', Rule::in(['active', 'suspended'])],
            'phone'   => 'sometimes|nullable|string|max:30',
            'email'   => 'sometimes|nullable|email|max:255',
            'address' => 'sometimes|nullable|string|max:1000',
            'is_demo' => 'sometimes|boolean',
        ], [
            'slug.regex' => 'The code may only use small letters, numbers and single dashes (e.g. green-valley).',
            'type.in'    => 'The type of an institution cannot be changed.',
        ]);

        $institution->update(collect($data)->except('type')->all());

        return response()->json(['success' => true, 'message' => 'Institution updated.', 'data' => $this->format($institution->loadCount(['students', 'users']))]);
    }

    // ── POST /api/platform/institutions/{institution}/admin-password ──
    // When an institution's admin is locked out: a new temporary password,
    // to be changed at the next sign-in
    public function resetAdminPassword(Request $request, InstitutionModel $institution)
    {
        $request->validate(['user_id' => 'required|integer']);

        $temporary = Str::password(10, symbols: false);

        $admin = Institution::run($institution, function () use ($request, $temporary) {
            $admin = User::role(['super-admin', 'admin'])->findOrFail($request->user_id);
            $admin->update(['password' => $temporary, 'must_change_password' => true]);
            $admin->tokens()->delete();

            return $admin;
        });

        return response()->json([
            'success'     => true,
            'message'     => 'A new temporary password was set.',
            'credentials' => ['institution' => $institution->slug, 'login' => $admin->email ?? $admin->employee_id, 'temporary_password' => $temporary],
        ]);
    }

    private function format(InstitutionModel $i): array
    {
        return [
            'id'             => $i->id,
            'name'           => $i->name,
            'slug'           => $i->slug,
            'type'           => $i->type,
            'status'         => $i->status,
            'is_demo'        => $i->is_demo,
            'phone'          => $i->phone,
            'email'          => $i->email,
            'address'        => $i->address,
            'students_count' => $i->students_count ?? null,
            'users_count'    => $i->users_count ?? null,
            'last_login_at'  => $i->users_max_last_login_at ? \Illuminate\Support\Carbon::parse($i->users_max_last_login_at)->format('Y-m-d H:i:s') : null,
            'created_at'     => $i->created_at?->format('Y-m-d'),
        ];
    }
}
