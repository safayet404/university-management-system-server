<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\ClassLevel;
use App\Models\Department;
use App\Models\Institution as InstitutionModel;
use App\Models\Program;
use App\Models\Setting;
use App\Support\Institution;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The institution's public admission form (/apply?institution=code):
 * parents apply without an account, the admission office takes it from
 * there. Open only while the institution switches it on. Applicants can
 * look up their application with its number and their phone.
 */
class PublicAdmissionController extends Controller
{
    public const OPEN_KEY = 'online_admission_open';
    public const NOTE_KEY = 'online_admission_note';

    // ── GET /api/public/admission-form ────────────────────────
    public function form(Request $request)
    {
        $institution = $this->institution($request);

        return Institution::run($institution, fn () => response()->json(['success' => true, 'data' => [
            'institution'   => $institution->publicInfo(),
            'open'          => (bool) Setting::get(self::OPEN_KEY, false),
            'note'          => Setting::get(self::NOTE_KEY),
            'academic_year' => $this->academicYear(),
            'options'       => $institution->type === 'university'
                ? [
                    'departments' => Department::orderBy('name')->get(['id', 'name']),
                    'programs'    => Program::where('status', 'active')->orderBy('name')->get(['id', 'name', 'department_id']),
                ]
                : ['class_levels' => ClassLevel::orderBy('sort_order')->get(['id', 'name', 'has_streams'])],
        ]]));
    }

    // ── POST /api/public/admissions ───────────────────────────
    public function store(Request $request)
    {
        $institution = $this->institution($request);

        return Institution::run($institution, function () use ($request, $institution) {
            abort_unless(Setting::get(self::OPEN_KEY, false), 422, 'Online admission is closed right now.');
            // Bots fill every field; people never see this one
            abort_if(filled($request->input('website')), 422, 'Validation failed.');

            $university = $institution->type === 'university';
            $data = $request->validate([
                'first_name'        => 'required|string|max:100',
                'last_name'         => 'required|string|max:100',
                'gender'            => 'required|in:male,female,other',
                'date_of_birth'     => 'required|date|before:today',
                'email'             => [Rule::requiredIf($university), 'nullable', 'email', 'max:255', 'unique:admissions,email'],
                'phone'             => 'nullable|string|max:20',
                'religion'          => 'nullable|string|max:50',
                'blood_group'       => 'nullable|string|max:5',
                'present_address'   => 'required|string|max:500',
                'permanent_address' => 'nullable|string|max:500',
                'father_name'       => 'required|string|max:100',
                'father_occupation' => 'nullable|string|max:100',
                'mother_name'       => 'required|string|max:100',
                'mother_occupation' => 'nullable|string|max:100',
                'guardian_phone'    => ['required', 'string', 'max:20', function ($attr, $value, $fail) {
                    if (! Phone::normalize($value)) {
                        $fail('Enter a mobile number like 01712345678.');
                    }
                }],
                'guardian_email'    => 'nullable|email|max:255',
                'class_level_id'    => [Rule::requiredIf(! $university), 'nullable', 'exists:class_levels,id'],
                'hsc_group'         => 'nullable|in:Science,Arts,Commerce,Vocational',
                'department_id'     => [Rule::requiredIf($university), 'nullable', 'exists:departments,id'],
                'program_id'        => 'nullable|exists:programs,id',
                'ssc_gpa'           => 'nullable|numeric|min:0|max:5',
                'hsc_gpa'           => 'nullable|numeric|min:0|max:5',
                'previous_school'   => 'nullable|string|max:200',
            ]);

            $admission = Admission::create([
                ...collect($data)->except('previous_school')->all(),
                'guardian_phone'     => Phone::normalize($data['guardian_phone']),
                'application_number' => 'APP-' . date('Y') . '-' . strtoupper(Str::random(6)),
                'status'             => 'applied',
                'semester'           => $university ? Setting::get('current_semester') : null,
                'academic_year'      => $university ? (Setting::get('current_academic_year') ?: $this->academicYear()) : $this->academicYear(),
                'remarks'            => filled($data['previous_school'] ?? null) ? 'Previous school: ' . $data['previous_school'] : null,
            ]);
            $admission->forceFill(['source' => 'online'])->save();

            return response()->json([
                'success' => true,
                'message' => 'Application submitted.',
                'data'    => ['application_number' => $admission->application_number, 'status' => $admission->status],
            ], 201);
        });
    }

    // ── GET /api/public/admissions/status ─────────────────────
    // With the application number and the guardian's phone
    public function status(Request $request)
    {
        $institution = $this->institution($request);
        $request->validate(['application_number' => 'required|string|max:40', 'phone' => 'required|string|max:20']);

        $admission = Institution::run($institution, fn () => Admission::with('classLevel')
            ->where('application_number', strtoupper(trim($request->application_number)))
            ->where('guardian_phone', Phone::normalize($request->phone) ?? '-')->first());
        abort_unless($admission, 404, 'No application matches this number and phone.');

        return response()->json(['success' => true, 'data' => [
            'application_number' => $admission->application_number,
            'name'               => $admission->full_name,
            'class_level'        => $admission->classLevel?->name,
            'status'             => $admission->status,
            'submitted_on'       => $admission->created_at?->format('Y-m-d'),
        ]]);
    }

    // ── GET /api/admissions/online-form ───────────────────────
    // For the admission office: is the form open, its note, its link
    public function settings()
    {
        return response()->json(['success' => true, 'data' => [
            'open' => (bool) Setting::get(self::OPEN_KEY, false),
            'note' => Setting::get(self::NOTE_KEY),
            'code' => Institution::current()->slug,
        ]]);
    }

    // ── PUT /api/admissions/online-form ───────────────────────
    public function saveSettings(Request $request)
    {
        $data = $request->validate(['open' => 'required|boolean', 'note' => 'nullable|string|max:2000']);

        Setting::updateOrCreate(['key' => self::OPEN_KEY], ['group' => 'admission', 'type' => 'boolean', 'label' => 'Online admission open', 'value' => $data['open'] ? '1' : '0', 'is_public' => false]);
        Setting::updateOrCreate(['key' => self::NOTE_KEY], ['group' => 'admission', 'type' => 'string', 'label' => 'Online admission note', 'value' => $data['note'] ?? '', 'is_public' => false]);
        Setting::forget(self::OPEN_KEY);
        Setting::forget(self::NOTE_KEY);

        return response()->json(['success' => true, 'message' => $data['open'] ? 'Online admission is open.' : 'Online admission is closed.']);
    }

    private function institution(Request $request): InstitutionModel
    {
        $code = strtolower(trim((string) ($request->input('institution') ?: $request->header('X-Institution'))));
        $institution = $code ? InstitutionModel::where('slug', $code)->first() : (InstitutionModel::count() === 1 ? InstitutionModel::first() : null);
        abort_unless($institution?->isActive(), 404, 'No institution has this code.');

        return $institution;
    }

    /** The year applicants join: next year once the current one is nearly over (from October) */
    private function academicYear(): string
    {
        return (string) (now()->month >= 10 ? now()->year + 1 : now()->year);
    }
}
