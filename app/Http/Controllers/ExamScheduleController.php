<?php

namespace App\Http\Controllers;

use App\Models\ExamSchedule;
use App\Models\TermExam;
use App\Traits\LogsPageVisit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The exam routine of a term exam (school) or model test (coaching): the date
 * and time of each subject. It is printed on the admit cards.
 */
class ExamScheduleController extends Controller
{
    use LogsPageVisit;

    // GET /api/term-exams/{id}/schedule
    public function show($id)
    {
        $exam = TermExam::with(['classLevel', 'batch'])->findOrFail($id);

        return response()->json(['success' => true, 'data' => $this->sheet($exam)]);
    }

    // PUT /api/term-exams/{id}/schedule   { rows: [{ subject_id, exam_date?, start_time?, end_time? }] }
    public function save(Request $request, $id)
    {
        $exam = TermExam::with(['classLevel', 'batch'])->findOrFail($id);
        $subjectIds = $exam->subjects()->pluck('id')->all();

        $data = $request->validate([
            'rows'              => 'present|array',
            'rows.*.subject_id' => ['required', 'integer', 'distinct', 'in:' . implode(',', $subjectIds ?: [0])],
            'rows.*.exam_date'  => array_values(array_filter([
                'nullable', 'date', 'required_with:rows.*.start_time',
                $exam->starts_on ? 'after_or_equal:' . $exam->starts_on->toDateString() : null,
                $exam->ends_on ? 'before_or_equal:' . $exam->ends_on->toDateString() : null,
            ])),
            'rows.*.start_time' => 'nullable|date_format:H:i',
            'rows.*.end_time'   => 'nullable|date_format:H:i|required_with:rows.*.start_time',
        ], [], [
            'rows.*.exam_date'  => 'exam date',
            'rows.*.start_time' => 'start time',
            'rows.*.end_time'   => 'end time',
        ]);

        $errors = [];
        foreach ($data['rows'] as $i => $row) {
            if (! empty($row['start_time']) && ! empty($row['end_time']) && $row['end_time'] <= $row['start_time']) {
                $errors["rows.{$i}.end_time"] = 'The exam must end after it starts.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($exam, $data) {
            foreach ($data['rows'] as $row) {
                if (empty($row['exam_date'])) {
                    ExamSchedule::where('term_exam_id', $exam->id)->where('subject_id', $row['subject_id'])->delete();
                    continue;
                }
                ExamSchedule::updateOrCreate(
                    ['term_exam_id' => $exam->id, 'subject_id' => $row['subject_id']],
                    ['exam_date' => $row['exam_date'], 'start_time' => $row['start_time'] ?? null, 'end_time' => $row['end_time'] ?? null],
                );
            }
        });

        self::logVisit('exams', 'schedule', 'updated', "Updated the exam routine of {$exam->name}", [], [], TermExam::class, $exam->id);

        return response()->json(['success' => true, 'message' => 'Exam routine saved.', 'data' => $this->sheet($exam)]);
    }

    private function sheet(TermExam $exam): array
    {
        $schedules = ExamSchedule::where('term_exam_id', $exam->id)->get()->keyBy('subject_id');

        return [
            'exam'     => ['id' => $exam->id, 'name' => $exam->name, 'starts_on' => $exam->starts_on?->toDateString(), 'ends_on' => $exam->ends_on?->toDateString()],
            'subjects' => $exam->subjects()->map(fn ($s) => [
                'subject_id'  => $s->id,
                'name'        => $s->name,
                'code'        => $s->code,
                'is_optional' => (bool) $s->is_optional,
                'stream'      => $s->stream,
                'exam_date'   => $schedules->get($s->id)?->exam_date?->toDateString(),
                'start_time'  => $schedules->get($s->id)?->start,
                'end_time'    => $schedules->get($s->id)?->end,
            ])->values(),
        ];
    }
}
