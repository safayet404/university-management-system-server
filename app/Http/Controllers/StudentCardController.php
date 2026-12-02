<?php

namespace App\Http\Controllers;

use App\Models\StudentGroup;
use App\Models\TermExam;
use App\Support\StudentCards;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Exam admit cards and student ID cards (PDF) of a school section or a
 * coaching batch, for the whole group or one student.
 */
class StudentCardController extends Controller
{
    // GET /api/term-exams/{id}/groups/{groupId}/admit-cards/roster
    public function admitRoster($id, $groupId)
    {
        [, $group] = $this->examContext($id, $groupId);

        return response()->json(['success' => true, 'data' => StudentCards::roster($group)->map(fn ($r) => array_diff_key($r, ['member' => 0]))->values()]);
    }

    // GET /api/term-exams/{id}/groups/{groupId}/admit-cards[?student_profile_id=][&skip_dues=1][&inline=1]
    public function admitCards(Request $request, $id, $groupId)
    {
        [$exam, $group] = $this->examContext($id, $groupId);
        $input = $request->validate(['student_profile_id' => 'nullable|integer', 'skip_dues' => 'nullable|boolean']);

        $rows = $this->rows($group, $input['student_profile_id'] ?? null);
        if ($request->boolean('skip_dues')) {
            $rows = $rows->where('due', '<=', 0)->values();
            abort_if($rows->isEmpty(), 422, 'Every student has unpaid fees, so there is no admit card to print.');
        }

        $pdf  = StudentCards::admitCards($exam, $group, $rows);
        $name = Str::slug('admit card ' . $exam->name . ' ' . (count($rows) === 1 && ($input['student_profile_id'] ?? null) ? $rows[0]['name'] : $group->display_name)) . '.pdf';

        return $request->boolean('inline') ? $pdf->stream($name) : $pdf->download($name);
    }

    // GET /api/student-groups/{id}/id-cards[?student_profile_id=][&inline=1]
    public function idCards(Request $request, $id)
    {
        $group = StudentGroup::with('classLevel')->findOrFail($id);
        Gate::authorize('view-group', $group);
        $studentId = $request->validate(['student_profile_id' => 'nullable|integer'])['student_profile_id'] ?? null;

        $rows = $this->rows($group, $studentId);
        $pdf  = StudentCards::idCards($group, $rows);
        $name = Str::slug('id cards ' . ($studentId ? $rows[0]['name'] : $group->display_name)) . '.pdf';

        return $request->boolean('inline') ? $pdf->stream($name) : $pdf->download($name);
    }

    private function rows(StudentGroup $group, ?int $studentId)
    {
        $rows = StudentCards::roster($group, $studentId);
        abort_if($studentId && $rows->isEmpty(), 404, "That student is not in this {$group->kind}.");
        abort_if($rows->isEmpty(), 422, "This {$group->kind} has no students.");

        return $rows;
    }

    /** @return array{TermExam, StudentGroup} */
    private function examContext($id, $groupId): array
    {
        $exam  = TermExam::with(['classLevel', 'batch'])->findOrFail($id);
        $group = StudentGroup::with('classLevel')->findOrFail($groupId);
        abort_unless($exam->covers($group), 404, "This exam is not for that {$group->kind}.");
        Gate::authorize('view-group', $group);

        return [$exam, $group];
    }
}
