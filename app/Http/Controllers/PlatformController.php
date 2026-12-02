<?php

namespace App\Http\Controllers;

use App\Models\Institution as InstitutionModel;
use App\Models\InstitutionPayment;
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
            'due_soon'     => $institutions->filter(fn ($i) => $i->subscriptionState() === 'due_soon')->count(),
            'grace'        => $institutions->filter(fn ($i) => $i->subscriptionState() === 'grace')->count(),
            'expired'      => $institutions->filter(fn ($i) => $i->subscriptionState() === 'expired')->count(),
            'grace_days'   => InstitutionModel::graceDays(),
            'paid_this_month' => (float) InstitutionPayment::whereDate('paid_on', '>=', now()->startOfMonth())->whereDate('paid_on', '<=', now()->endOfMonth())->sum('amount'),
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

        $list = $query->get();
        // Payment follow-up: due soon, in the grace days, or locked out
        if (in_array($request->billing, ['due_soon', 'grace', 'expired', 'none'], true)) {
            $list = $list->filter(fn ($i) => $i->subscriptionState() === $request->billing);
        }

        return response()->json(['success' => true, 'data' => $list->values()->map(fn ($i) => $this->format($i))]);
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
            'plan'           => 'nullable|string|max:60',
            'monthly_fee'    => 'nullable|numeric|min:0|max:9999999',
            'paid_until'     => 'nullable|date',
            'auto_suspend'   => 'boolean',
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
                'plan'         => $data['plan'] ?? null,
                'monthly_fee'  => $data['monthly_fee'] ?? null,
                'paid_until'   => $data['paid_until'] ?? null,
                'auto_suspend' => $data['auto_suspend'] ?? true,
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
            'plan'         => 'sometimes|nullable|string|max:60',
            'monthly_fee'  => 'sometimes|nullable|numeric|min:0|max:9999999',
            'paid_until'   => 'sometimes|nullable|date',
            'auto_suspend' => 'sometimes|boolean',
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

    // ── GET /api/platform/institutions/{institution}/payments ─
    public function payments(InstitutionModel $institution)
    {
        return response()->json(['success' => true, 'data' => $institution->payments()->with('recorder:id,name')->get()->map(fn ($p) => $this->formatPayment($p))]);
    }

    // ── POST /api/platform/institutions/{institution}/payments ─
    // A payment for some months: they follow on from the paid date, or start
    // on the payment day when the subscription had already run out
    public function storePayment(Request $request, InstitutionModel $institution)
    {
        $data = $request->validate([
            'amount'  => 'required|numeric|min:0|max:99999999',
            'months'  => 'required|integer|min:1|max:60',
            'paid_on' => 'required|date|before_or_equal:today',
            'method'  => 'nullable|string|max:40',
            'note'    => 'nullable|string|max:255',
        ]);

        $payment = DB::transaction(function () use ($data, $institution, $request) {
            $paidOn = \Illuminate\Support\Carbon::parse($data['paid_on'])->startOfDay();
            $from   = $institution->paid_until && $institution->paid_until->gte($paidOn->copy()->subDays(InstitutionModel::graceDays()))
                ? $institution->paid_until->copy()->addDay()
                : $paidOn;
            $to = $from->copy()->addMonthsNoOverflow($data['months'])->subDay();

            $payment = InstitutionPayment::create($data + [
                'institution_id' => $institution->id,
                'period_from'    => $from,
                'period_to'      => $to,
                'recorded_by'    => $request->user()->id,
            ]);
            $institution->update(['paid_until' => $to]);

            return $payment;
        });

        return response()->json([
            'success' => true,
            'message' => 'Payment recorded.',
            'data'    => $this->formatPayment($payment),
            'institution' => $this->format($institution->fresh()),
        ], 201);
    }

    // ── DELETE /api/platform/institutions/{institution}/payments/{payment} ─
    // Undo a mistake: only the latest payment, and the paid date goes back
    public function destroyPayment(InstitutionModel $institution, InstitutionPayment $payment)
    {
        abort_unless($payment->institution_id === $institution->id, 404, 'Record not found.');
        $latest = $institution->payments()->orderByDesc('period_to')->orderByDesc('id')->first();
        abort_unless($latest?->id === $payment->id, 422, 'Only the latest payment can be removed.');

        DB::transaction(function () use ($institution, $payment) {
            $institution->update(['paid_until' => $payment->period_from->copy()->subDay()]);
            $payment->delete();
        });

        return response()->json(['success' => true, 'message' => 'Payment removed.', 'institution' => $this->format($institution->fresh())]);
    }

    private function formatPayment(InstitutionPayment $p): array
    {
        return [
            'id'          => $p->id,
            'amount'      => (float) $p->amount,
            'months'      => $p->months,
            'paid_on'     => $p->paid_on->format('Y-m-d'),
            'period_from' => $p->period_from->format('Y-m-d'),
            'period_to'   => $p->period_to->format('Y-m-d'),
            'method'      => $p->method,
            'note'        => $p->note,
            'recorded_by' => $p->recorder?->name,
        ];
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
            'logo_url'       => $i->logo?->url(),
            'subscription'   => $i->subscriptionInfo(),
            'students_count' => $i->students_count ?? null,
            'users_count'    => $i->users_count ?? null,
            'last_login_at'  => $i->users_max_last_login_at ? \Illuminate\Support\Carbon::parse($i->users_max_last_login_at)->format('Y-m-d H:i:s') : null,
            'created_at'     => $i->created_at?->format('Y-m-d'),
        ];
    }
}
