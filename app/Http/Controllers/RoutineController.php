<?php

namespace App\Http\Controllers;

use App\Models\ClassPeriod;
use App\Models\FacultyProfile;
use App\Models\GroupMember;
use App\Models\RoutineSlot;
use App\Models\Setting;
use App\Models\StudentGroup;
use App\Traits\LogsPageVisit;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * School class routine: the bell schedule, each section's weekly routine
 * (with teacher and room clash checks), and the routine of one teacher.
 */
class RoutineController extends Controller
{
    use LogsPageVisit;

    public const DAYS = ['saturday', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday'];
    private const DEFAULT_DAYS = ['saturday', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday'];
    private const DAYS_KEY = 'school_week_days';

    // GET /api/class-periods
    public function periods()
    {
        return response()->json(['success' => true, 'data' => [
            'days'    => self::weekDays(),
            'periods' => ClassPeriod::orderByRaw('CASE WHEN shift IS NULL THEN 0 ELSE 1 END')->orderBy('shift')->orderBy('start_time')->get()->map(fn ($p) => $this->formatPeriod($p))->values(),
        ]]);
    }

    // PUT /api/class-periods — replaces the whole bell schedule and the school days
    public function savePeriods(Request $request)
    {
        $data = $request->validate([
            'days'                 => 'required|array|min:1',
            'days.*'               => ['distinct', Rule::in(self::DAYS)],
            'periods'              => 'present|array|max:60',
            'periods.*.id'         => 'nullable|integer|exists:class_periods,id',
            'periods.*.name'       => 'required|string|max:40',
            'periods.*.shift'      => 'nullable|in:morning,day,evening',
            'periods.*.start_time' => 'required|date_format:H:i',
            'periods.*.end_time'   => 'required|date_format:H:i|after:periods.*.start_time',
            'periods.*.is_break'   => 'sometimes|boolean',
        ], ['periods.*.end_time.after' => 'A period must end after it starts.']);

        // Periods that a section would see together must not overlap
        $periods = collect($data['periods'])->map(fn ($p) => $p + ['shift' => null, 'id' => null, 'is_break' => false])->values();
        foreach ($periods as $i => $p) {
            foreach ($periods->slice($i + 1) as $j => $q) {
                $sameShift = !$p['shift'] || !$q['shift'] || $p['shift'] === $q['shift'];
                if ($sameShift && $p['start_time'] < $q['end_time'] && $q['start_time'] < $p['end_time']) {
                    throw ValidationException::withMessages(["periods.{$j}.start_time" => "{$q['name']} overlaps {$p['name']}."]);
                }
            }
        }

        DB::transaction(function () use ($data, $periods) {
            $keep = $periods->pluck('id')->filter();
            ClassPeriod::whereNotIn('id', $keep)->delete();    // their routine cells go too

            foreach ($periods->sortBy([['shift', 'asc'], ['start_time', 'asc']])->values() as $i => $p) {
                ClassPeriod::updateOrCreate(['id' => $p['id'] ?? null], [
                    'name'       => $p['name'],
                    'shift'      => $p['shift'] ?? null,
                    'start_time' => $p['start_time'] . ':00',
                    'end_time'   => $p['end_time'] . ':00',
                    'is_break'   => (bool) ($p['is_break'] ?? false),
                    'sort_order' => $i,
                ]);
            }

            // Breaks hold no classes
            RoutineSlot::whereIn('class_period_id', ClassPeriod::where('is_break', true)->pluck('id'))->delete();

            $days = array_values(array_intersect(self::DAYS, $data['days']));
            Setting::updateOrCreate(['key' => self::DAYS_KEY], [
                'group' => 'school', 'value' => json_encode($days), 'type' => 'json',
                'label' => 'School days', 'description' => 'Days that appear in class routines', 'is_public' => false,
            ]);
            Cache::forget('setting:' . self::DAYS_KEY);
            RoutineSlot::whereNotIn('day', $days)->delete();
        });

        self::logVisit('classes', 'routine', 'updated', 'Updated the bell schedule');

        return $this->periods();
    }

    // GET /api/student-groups/{id}/routine
    public function show($id)
    {
        $group = StudentGroup::with(['classLevel', 'groupSubjects.subject', 'groupSubjects.teacher.user'])->findOrFail($id);

        return response()->json(['success' => true, 'data' => $this->groupRoutine($group) + [
            'subjects' => $group->groupSubjects->sortBy(fn ($gs) => $gs->subject?->sort_order)->values()->map(fn ($gs) => [
                'id'      => $gs->subject_id,
                'name'    => $gs->subject?->name,
                'teacher' => $gs->teacher ? ['id' => $gs->teacher->id, 'name' => $gs->teacher->user?->name] : null,
            ]),
        ]]);
    }

    // PUT /api/student-groups/{id}/routine — replaces the section's whole routine
    public function save(Request $request, $id)
    {
        $group = StudentGroup::with('groupSubjects')->findOrFail($id);
        $days = self::weekDays();
        $periodIds = ClassPeriod::forShift($group->shift)->where('is_break', false)->pluck('id');
        $subjectIds = $group->groupSubjects->pluck('subject_id');

        $data = $request->validate([
            'slots'                      => 'present|array|max:200',
            'slots.*.day'                => ['required', Rule::in($days)],
            'slots.*.class_period_id'    => ['required', 'integer', Rule::in($periodIds)],
            'slots.*.subject_id'         => ['nullable', 'integer', Rule::in($subjectIds)],
            'slots.*.faculty_profile_id' => 'nullable|integer|exists:faculty_profiles,id',
            'slots.*.room'               => 'nullable|string|max:30',
        ], [
            'slots.*.class_period_id.in' => 'That period is not in this section\'s bell schedule.',
            'slots.*.subject_id.in'      => 'That subject is not taught in this ' . $group->kind . '.',
        ]);

        $slots = collect($data['slots'])
            ->map(fn ($s) => $s + ['room' => null, 'subject_id' => null, 'faculty_profile_id' => null])
            ->map(fn ($s) => ['room' => trim((string) $s['room']) ?: null] + $s)
            ->filter(fn ($s) => $s['subject_id'] || $s['faculty_profile_id'] || $s['room'])
            ->values();

        $duplicate = $slots->groupBy(fn ($s) => "{$s['day']}-{$s['class_period_id']}")->first(fn ($g) => $g->count() > 1);
        if ($duplicate) {
            throw ValidationException::withMessages(['slots' => 'A period appears twice on ' . ucfirst($duplicate->first()['day']) . '.']);
        }

        $this->ensureNoClashes($group, $slots);

        DB::transaction(function () use ($group, $slots) {
            RoutineSlot::where('student_group_id', $group->id)->delete();
            foreach ($slots as $s) {
                RoutineSlot::create(['student_group_id' => $group->id] + $s);
            }
        });

        self::logVisit('classes', 'routine', 'updated', "Updated the routine of {$group->display_name}", [], [], StudentGroup::class, $group->id);

        return response()->json(['success' => true, 'message' => 'Routine saved.', 'data' => $this->groupRoutine($group->fresh('classLevel'))]);
    }

    // GET /api/routines/teachers/{facultyId}
    public function teacher(Request $request, $facultyId)
    {
        $faculty = FacultyProfile::with('user')->findOrFail($facultyId);

        return response()->json(['success' => true, 'data' => ['teacher' => $faculty->user?->name] + $this->teacherRoutine($faculty, $request->get('academic_year'))]);
    }

    // GET /api/me/teaching-routine
    public function mine(Request $request)
    {
        $faculty = $request->user()->facultyProfile;
        abort_unless($faculty, 404, 'No teacher profile is linked to this account.');

        return response()->json(['success' => true, 'data' => $this->teacherRoutine($faculty, $request->get('academic_year'))]);
    }

    // GET /api/me/student/routine
    public function student(Request $request)
    {
        $student = $request->user()->studentProfile;
        abort_unless($student, 404, 'No student profile is linked to this account.');

        $groups = GroupMember::with('group.classLevel')
            ->where('student_profile_id', $student->id)->where('status', 'active')
            ->whereHas('group', fn ($q) => $q->where('is_active', true))
            ->get()->pluck('group')
            ->sortByDesc('academic_year')->values();

        return response()->json(['success' => true, 'data' => $groups->map(fn ($g) => $this->groupRoutine($g))->values()]);
    }

    // ── Helpers ───────────────────────────────────────────────

    public static function weekDays(): array
    {
        $days = Setting::get(self::DAYS_KEY);

        return is_array($days) && $days ? array_values(array_intersect(self::DAYS, $days)) : self::DEFAULT_DAYS;
    }

    private function groupRoutine(StudentGroup $group): array
    {
        $slots = RoutineSlot::with(['subject', 'teacher.user'])->where('student_group_id', $group->id)->get();

        return [
            'group'   => ['id' => $group->id, 'display_name' => $group->display_name, 'academic_year' => $group->academic_year, 'shift' => $group->shift],
            'days'    => self::weekDays(),
            'periods' => ClassPeriod::forShift($group->shift)->get()->map(fn ($p) => $this->formatPeriod($p))->values(),
            'slots'   => $slots->map(fn ($s) => [
                'day'             => $s->day,
                'class_period_id' => $s->class_period_id,
                'subject'         => $s->subject ? ['id' => $s->subject->id, 'name' => $s->subject->name] : null,
                'teacher'         => $s->teacher ? ['id' => $s->teacher->id, 'name' => $s->teacher->user?->name] : null,
                'room'            => $s->room,
            ])->values(),
        ];
    }

    private function teacherRoutine(FacultyProfile $faculty, ?string $year): array
    {
        $all = RoutineSlot::with(['period', 'subject', 'group.classLevel'])
            ->where('faculty_profile_id', $faculty->id)
            ->whereHas('group', fn ($q) => $q->where('is_active', true))
            ->get();

        $years = $all->pluck('group.academic_year')->unique()->sortDesc()->values();
        // This calendar year's routine if there is one, otherwise the newest
        $year ??= $years->first(fn ($y) => str_starts_with($y, (string) now()->year)) ?? $years->first();
        $slots = $all->filter(fn ($s) => $s->group->academic_year === $year);

        return [
            'academic_year' => $year,
            'years'         => $years,
            'days'          => self::weekDays(),
            'slots'         => $slots->sortBy(fn ($s) => [array_search($s->day, self::DAYS), $s->period->start_time])->values()->map(fn ($s) => [
                'day'     => $s->day,
                'period'  => $this->formatPeriod($s->period),
                'group'   => ['id' => $s->group->id, 'display_name' => $s->group->display_name],
                'subject' => $s->subject?->name,
                'room'    => $s->room,
            ]),
        ];
    }

    /** A teacher or room can only be in one place at a time, across every section of the year. */
    private function ensureNoClashes(StudentGroup $group, Collection $slots): void
    {
        if ($slots->isEmpty()) return;

        $periods = ClassPeriod::whereIn('id', $slots->pluck('class_period_id'))->get()->keyBy('id');
        $others = RoutineSlot::with(['period', 'group.classLevel', 'teacher.user'])
            ->where('student_group_id', '!=', $group->id)
            ->whereIn('day', $slots->pluck('day')->unique())
            ->where(fn ($q) => $q->whereIn('faculty_profile_id', $slots->pluck('faculty_profile_id')->filter())
                ->orWhereIn(DB::raw('LOWER(room)'), $slots->pluck('room')->filter()->map(fn ($r) => Str::lower($r))))
            ->whereHas('group', fn ($q) => $q->where('academic_year', $group->academic_year)->where('is_active', true))
            ->get();

        $errors = [];
        foreach ($slots as $i => $s) {
            $p = $periods[$s['class_period_id']];
            foreach ($others->where('day', $s['day']) as $o) {
                if (!($p->start_time < $o->period->end_time && $o->period->start_time < $p->end_time)) continue;
                $when = ucfirst($s['day']) . " {$o->period->start}–{$o->period->end}";

                if ($s['faculty_profile_id'] && (int) $o->faculty_profile_id === (int) $s['faculty_profile_id']) {
                    $errors["slots.{$i}.faculty_profile_id"] = "{$o->teacher?->user?->name} already teaches {$o->group->display_name} on {$when}.";
                } elseif ($s['room'] && $o->room && Str::lower($o->room) === Str::lower($s['room'])) {
                    $errors["slots.{$i}.room"] = "Room {$s['room']} is used by {$o->group->display_name} on {$when}.";
                }
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function formatPeriod(ClassPeriod $p): array
    {
        return ['id' => $p->id, 'name' => $p->name, 'shift' => $p->shift, 'start_time' => $p->start, 'end_time' => $p->end, 'is_break' => $p->is_break];
    }
}
