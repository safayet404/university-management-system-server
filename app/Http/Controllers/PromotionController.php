<?php

namespace App\Http\Controllers;

use App\Models\ClassLevel;
use App\Models\GroupMember;
use App\Models\GroupSubject;
use App\Models\StudentGroup;
use App\Models\Subject;
use App\Models\TermExam;
use App\Support\ExamResults;
use App\Traits\LogsPageVisit;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Year-end promotion of a school class: students who passed the final exam
 * move to the next class, the others stay in the same class, and the top
 * classes can graduate. New roll numbers follow last year's merit position.
 *
 * Last year's sections, marks and report cards are left untouched; students
 * simply get a new section membership in the new academic year.
 */
class PromotionController extends Controller
{
    use LogsPageVisit;

    private const ACTIONS = ['promote', 'retain', 'graduate', 'leave'];

    // GET /api/promotions?class_level_id=&academic_year=&to_year=&term_exam_id=
    public function preview(Request $request)
    {
        $data = $request->validate([
            'class_level_id' => 'required|integer|exists:class_levels,id',
            'academic_year'  => 'required|string|max:20',
            'to_year'        => 'nullable|string|max:20',
            'term_exam_id'   => 'nullable|integer',
        ]);

        $level   = ClassLevel::findOrFail($data['class_level_id']);
        $next    = $this->nextLevel($level);
        $toYear  = $data['to_year'] ?? self::followingYear($data['academic_year']);
        $exams   = $this->finalExams($level, $data['academic_year']);
        $exam    = isset($data['term_exam_id']) ? $exams->firstWhere('id', (int) $data['term_exam_id']) : $this->defaultExam($exams);
        $sources = $this->sourceSections($level, $data['academic_year']);
        $results = $exam ? $this->results($exam, $sources) : [];
        $placed  = $this->placedIn($sources->flatMap->activeMembers->pluck('student_profile_id'), $toYear);

        $promoteTargets = $next ? $this->sections($next, $toYear) : collect();
        $retainTargets  = $this->sections($level, $toYear);

        $students = $sources->flatMap(fn ($g) => $g->activeMembers->sortBy('roll_number')->map(function ($m) use ($g, $results, $placed, $promoteTargets, $retainTargets, $next, $exam) {
            $result = $results[$m->student_profile_id] ?? null;
            // Passed (or no exam to judge by) → next class; failed → stay; result not complete → the admin decides
            $status = $result['status'] ?? null;
            $action = match (true) {
                !$next => 'graduate',
                !$exam || ExamResults::mode($exam) === 'remarks' || $status === 'passed' => 'promote',
                $status === 'failed' => 'retain',
                default => null,
            };
            $targets = $action === 'retain' ? $retainTargets : $promoteTargets;

            return [
                'student_profile_id' => $m->student_profile_id,
                'name'               => $m->student?->user?->name,
                'student_id'         => $m->student?->student_id,
                'from_group'         => ['id' => $g->id, 'name' => $g->name, 'display_name' => $g->display_name, 'stream' => $g->stream],
                'roll_number'        => $m->roll_number,
                'result'             => $result ? array_intersect_key($result, array_flip(['status', 'gpa', 'letter', 'total', 'class_position', 'section_position'])) : null,
                'placed_in'          => $placed[$m->student_profile_id] ?? null,
                'suggestion'         => ['action' => $action, 'target_group_id' => in_array($action, ['promote', 'retain']) ? $this->matchingSection($g, $targets)?->id : null],
            ];
        }))->values();

        return response()->json(['success' => true, 'data' => [
            'class_level' => ['id' => $level->id, 'name' => $level->name],
            'next_level'  => $next ? ['id' => $next->id, 'name' => $next->name, 'has_streams' => (bool) $next->has_streams] : null,
            'academic_year' => $data['academic_year'],
            'to_year'     => $toYear,
            'exams'       => $exams->map(fn ($e) => ['id' => $e->id, 'name' => $e->name, 'kind' => $e->kind])->values(),
            'exam'        => $exam ? ['id' => $exam->id, 'name' => $exam->name, 'mode' => ExamResults::mode($exam)] : null,
            'sections'    => $sources->map(fn ($g) => ['id' => $g->id, 'display_name' => $g->display_name, 'students_count' => $g->activeMembers->count()])->values(),
            'targets'     => ['promote' => $this->formatTargets($promoteTargets), 'retain' => $this->formatTargets($retainTargets)],
            'students'    => $students,
        ]]);
    }

    // POST /api/promotions/sections — open next year's sections of a class, copied from this year
    public function prepareSections(Request $request)
    {
        $data = $request->validate([
            'class_level_id' => 'required|integer|exists:class_levels,id',
            'from_year'      => 'required|string|max:20',
            'to_year'        => 'required|string|max:20|different:from_year',
        ]);
        $level = ClassLevel::findOrFail($data['class_level_id']);

        if ($this->sections($level, $data['to_year'])->isNotEmpty()) {
            throw ValidationException::withMessages(['to_year' => "{$level->name} already has sections in {$data['to_year']}."]);
        }

        // Same class last year is the best model; otherwise mirror the class below
        $models = $this->sections($level, $data['from_year']);
        $sameClass = $models->isNotEmpty();
        if (!$sameClass && ($previous = ClassLevel::where('sort_order', '<', $level->sort_order)->orderByDesc('sort_order')->first())) {
            $models = $this->sections($previous, $data['from_year']);
        }
        if ($models->isEmpty()) {
            throw ValidationException::withMessages(['class_level_id' => "No sections in {$data['from_year']} to copy; add {$level->name} sections for {$data['to_year']} on the Classes page."]);
        }

        $created = DB::transaction(function () use ($models, $level, $data, $sameClass) {
            return $models->map(function (StudentGroup $model) use ($level, $data, $sameClass) {
                $group = StudentGroup::create([
                    'kind'             => 'section',
                    'name'             => $model->name,
                    'class_level_id'   => $level->id,
                    'stream'           => $level->has_streams ? $model->stream : null,
                    'academic_year'    => $data['to_year'],
                    'shift'            => $model->shift,
                    'class_teacher_id' => $sameClass ? $model->class_teacher_id : null,
                    'capacity'         => $model->capacity,
                    'monthly_fee'      => $sameClass ? $model->monthly_fee : null,
                    'schedule_note'    => $sameClass ? $model->schedule_note : null,
                ]);

                if ($sameClass) {
                    // Same subjects and subject teachers as this year
                    foreach ($model->groupSubjects as $gs) {
                        GroupSubject::create(['student_group_id' => $group->id, 'subject_id' => $gs->subject_id, 'faculty_profile_id' => $gs->faculty_profile_id]);
                    }
                } else {
                    Subject::where('class_level_id', $level->id)
                        ->where(fn ($q) => $q->whereNull('stream')->orWhere('stream', $group->stream))
                        ->get()
                        ->each(fn ($s) => GroupSubject::create(['student_group_id' => $group->id, 'subject_id' => $s->id]));
                }

                return $group;
            });
        });

        self::logVisit('classes', 'create', 'created', "Opened {$created->count()} {$level->name} sections for {$data['to_year']}");

        return response()->json(['success' => true, 'message' => "{$created->count()} sections created for {$data['to_year']}.", 'data' => $this->formatTargets($created)], 201);
    }

    // POST /api/promotions
    public function promote(Request $request)
    {
        $data = $request->validate([
            'class_level_id'               => 'required|integer|exists:class_levels,id',
            'academic_year'                => 'required|string|max:20',
            'to_year'                      => 'required|string|max:20|different:academic_year',
            'term_exam_id'                 => 'nullable|integer',
            'students'                     => 'required|array|min:1',
            'students.*.student_profile_id' => 'required|integer|distinct',
            'students.*.action'            => ['required', Rule::in(self::ACTIONS)],
            'students.*.target_group_id'   => 'nullable|integer',
        ]);

        $summary = DB::transaction(function () use ($data) {
            $level   = ClassLevel::findOrFail($data['class_level_id']);
            $next    = $this->nextLevel($level);
            $sources = $this->sourceSections($level, $data['academic_year']);
            $members = $sources->flatMap->activeMembers->keyBy('student_profile_id');
            $exam    = isset($data['term_exam_id']) ? $this->finalExams($level, $data['academic_year'])->firstWhere('id', (int) $data['term_exam_id']) : null;
            $results = $exam ? $this->results($exam, $sources) : [];
            $placed  = $this->placedIn(collect($data['students'])->pluck('student_profile_id'), $data['to_year']);

            // Lock the target sections so two runs cannot hand out the same roll
            $targetIds = collect($data['students'])->pluck('target_group_id')->filter()->unique();
            $targets = StudentGroup::whereIn('id', $targetIds)->lockForUpdate()->get()->keyBy('id');

            $errors = [];
            foreach ($data['students'] as $i => $row) {
                $member = $members->get($row['student_profile_id']);
                $name = $member?->student?->user?->name ?? "Student #{$row['student_profile_id']}";
                if (!$member) {
                    $errors["students.{$i}"] = "{$name} is not in {$level->name} {$data['academic_year']}.";
                    continue;
                }
                if (isset($placed[$row['student_profile_id']])) {
                    $errors["students.{$i}"] = "{$name} is already in {$placed[$row['student_profile_id']]['display_name']}.";
                    continue;
                }
                if (in_array($row['action'], ['promote', 'retain'], true)) {
                    $target = $targets->get($row['target_group_id'] ?? 0);
                    $wanted = $row['action'] === 'promote' ? $next : $level;
                    if ($row['action'] === 'promote' && !$next) {
                        $errors["students.{$i}"] = "{$level->name} is the last class; graduate {$name} instead.";
                    } elseif (!$target || $target->kind !== 'section' || $target->academic_year !== $data['to_year'] || $target->class_level_id !== $wanted->id) {
                        $errors["students.{$i}"] = "Choose a {$wanted->name} section of {$data['to_year']} for {$name}.";
                    }
                }
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            // Seats
            $incoming = collect($data['students'])->whereIn('action', ['promote', 'retain'])->groupBy('target_group_id');
            foreach ($incoming as $targetId => $rows) {
                $target = $targets[$targetId];
                $free = $target->capacity ? $target->capacity - $target->activeMembers()->count() : null;
                if ($free !== null && $rows->count() > $free) {
                    throw ValidationException::withMessages(['students' => "{$target->display_name} has " . max(0, $free) . " seats left for {$rows->count()} students."]);
                }
            }

            // New rolls: last year's merit (class position, then section position), then old roll
            foreach ($incoming as $targetId => $rows) {
                $target = $targets[$targetId];
                $optional = Subject::whereIn('id', $target->groupSubjects()->pluck('subject_id'))->where('is_optional', true)->get();
                $roll = (int) $target->members()->max('roll_number');

                $ordered = $rows->sortBy(function ($row) use ($results, $members) {
                    $r = $results[$row['student_profile_id']] ?? [];
                    return [$r['class_position'] ?? PHP_INT_MAX, $r['section_position'] ?? PHP_INT_MAX, $members[$row['student_profile_id']]->roll_number ?? PHP_INT_MAX];
                });

                foreach ($ordered as $row) {
                    $old = $members[$row['student_profile_id']];
                    // Keep the 4th subject when the new class offers one with the same name
                    $oldOptional = $old->optional_subject_id ? Subject::find($old->optional_subject_id) : null;
                    $newOptional = $oldOptional ? $optional->first(fn ($s) => $s->id === $oldOptional->id || Str::lower($s->name) === Str::lower($oldOptional->name)) : null;

                    GroupMember::updateOrCreate(
                        ['student_group_id' => $target->id, 'student_profile_id' => $row['student_profile_id']],
                        [
                            'status'              => 'active',
                            'roll_number'         => ++$roll,
                            'optional_subject_id' => $newOptional?->id,
                            'monthly_discount'    => $old->monthly_discount,
                            'discount_note'       => $old->discount_note,
                            'joined_on'           => today(),
                            'left_on'             => null,
                        ]
                    );
                    $old->student?->update(['section' => Str::limit($target->name, 5, '')]);
                }
            }

            foreach ($data['students'] as $row) {
                $profile = $members[$row['student_profile_id']]->student;
                if ($row['action'] === 'graduate') {
                    $profile?->update(['academic_status' => 'graduated', 'actual_graduation' => today()]);
                } elseif ($row['action'] === 'leave') {
                    $profile?->update(['academic_status' => 'dropped']);
                }
            }

            return collect($data['students'])->countBy('action')->all() + ['level' => $level->name];
        });

        $counts = collect(self::ACTIONS)->mapWithKeys(fn ($a) => [$a => $summary[$a] ?? 0])->all();
        $text = collect(['promote' => 'promoted', 'retain' => 'kept in the same class', 'graduate' => 'graduated', 'leave' => 'marked as left'])
            ->filter(fn ($_, $a) => $counts[$a])->map(fn ($label, $a) => "{$counts[$a]} {$label}")->implode(', ');

        self::logVisit('classes', 'promote', 'updated', "Year-end promotion of {$summary['level']} {$data['academic_year']} → {$data['to_year']}: {$text}");

        return response()->json(['success' => true, 'message' => ucfirst($text) . '.', 'summary' => $counts]);
    }

    // ── Helpers ───────────────────────────────────────────────

    private function nextLevel(ClassLevel $level): ?ClassLevel
    {
        return ClassLevel::where('sort_order', '>', $level->sort_order)->orderBy('sort_order')->first();
    }

    /** "2026" → "2027", "2026-27" → "2027-28". */
    public static function followingYear(string $year): string
    {
        if (preg_match('/^(\d{4})([-\/])(\d{2,4})$/', $year, $m)) {
            $len = strlen($m[3]);
            return ((int) $m[1] + 1) . $m[2] . str_pad((string) (((int) $m[3] + 1) % (10 ** $len)), $len, '0', STR_PAD_LEFT);
        }

        return preg_match('/^\d{4}$/', $year) ? (string) ((int) $year + 1) : $year;
    }

    private function sourceSections(ClassLevel $level, string $year): Collection
    {
        return StudentGroup::with(['classLevel', 'activeMembers.student.user'])
            ->where('kind', 'section')->where('class_level_id', $level->id)->where('academic_year', $year)
            ->orderBy('name')->get();
    }

    private function sections(ClassLevel $level, string $year): Collection
    {
        return StudentGroup::with(['classLevel', 'groupSubjects'])->withCount('activeMembers')
            ->where('kind', 'section')->where('class_level_id', $level->id)->where('academic_year', $year)
            ->orderBy('name')->orderBy('shift')->get();
    }

    private function formatTargets(Collection $groups): Collection
    {
        return $groups->map(fn ($g) => [
            'id'             => $g->id,
            'name'           => $g->name,
            'display_name'   => $g->display_name,
            'stream'         => $g->stream,
            'shift'          => $g->shift,
            'capacity'       => $g->capacity,
            'students_count' => $g->active_members_count ?? $g->activeMembers()->count(),
        ])->values();
    }

    /** Published exams of the class that year, the annual one first. */
    private function finalExams(ClassLevel $level, string $year): Collection
    {
        return TermExam::where('class_level_id', $level->id)->where('academic_year', $year)->where('status', 'published')
            ->orderByRaw("CASE WHEN kind = 'annual' THEN 0 WHEN kind = 'test' THEN 1 ELSE 2 END")
            ->orderByDesc('starts_on')->orderByDesc('id')->get();
    }

    private function defaultExam(Collection $exams): ?TermExam
    {
        return $exams->first();
    }

    /** @return array<int, array> result row per student profile id */
    private function results(TermExam $exam, Collection $sections): array
    {
        if ($sections->isEmpty()) return [];

        // Keyed by student id (flatMap would renumber the integer keys)
        $results = [];
        foreach (ExamResults::build($exam, $sections) as $sheet) {
            foreach ($sheet['students'] as $row) {
                $results[$row['student_profile_id']] = $row;
            }
        }

        return $results;
    }

    /** Students who already have a section in the new year. */
    private function placedIn(Collection $studentIds, string $toYear): array
    {
        return GroupMember::with('group.classLevel')
            ->whereIn('student_profile_id', $studentIds)->where('status', 'active')
            ->whereHas('group', fn ($q) => $q->where('kind', 'section')->where('academic_year', $toYear))
            ->get()
            ->mapWithKeys(fn ($m) => [$m->student_profile_id => ['id' => $m->group->id, 'display_name' => $m->group->display_name, 'roll_number' => $m->roll_number]])
            ->all();
    }

    /** The new section that continues the old one: same name and stream if possible. */
    private function matchingSection(StudentGroup $from, Collection $targets): ?StudentGroup
    {
        return $targets->first(fn ($t) => $t->name === $from->name && $t->stream === $from->stream && $t->shift === $from->shift)
            ?? $targets->first(fn ($t) => $t->name === $from->name && (!$t->stream || !$from->stream || $t->stream === $from->stream))
            ?? $targets->first(fn ($t) => $from->stream && $t->stream === $from->stream)
            ?? ($targets->count() === 1 ? $targets->first() : null);
    }
}
