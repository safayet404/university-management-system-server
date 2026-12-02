<?php

namespace Tests\Feature;

use App\Models\ExamSchedule;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Support\StudentCards;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExamScheduleTest extends TestCase
{
    use RefreshDatabase, SchoolSectionFixture;

    private function url(): string
    {
        return "/api/term-exams/{$this->exam->id}/schedule";
    }

    private function subject(string $name): int
    {
        return Subject::where('code', "T-{$name}")->value('id');
    }

    public function test_the_routine_lists_every_subject_of_the_exam_and_saves_dates_and_times(): void
    {
        Sanctum::actingAs($this->admin);
        $subjects = $this->getJson($this->url())->assertOk()->json('data.subjects');
        $this->assertSame(['Agri', 'Bangla', 'Math'], array_column($subjects, 'name'));   // by sort order, then name
        $this->assertNull($subjects[0]['exam_date']);

        $this->putJson($this->url(), ['rows' => [
            ['subject_id' => $this->subject('Math'), 'exam_date' => '2026-06-02', 'start_time' => '10:00', 'end_time' => '13:00'],
            ['subject_id' => $this->subject('Bangla'), 'exam_date' => '2026-06-01', 'start_time' => '10:00', 'end_time' => '13:00'],
            ['subject_id' => $this->subject('Agri'), 'exam_date' => '2026-06-03'],
        ]])->assertOk()->assertJsonPath('message', 'Exam routine saved.');

        $saved = collect($this->getJson($this->url())->json('data.subjects'))->keyBy('name');
        $this->assertSame('2026-06-02', $saved['Math']['exam_date']);
        $this->assertSame('10:00', $saved['Math']['start_time']);
        $this->assertSame('13:00', $saved['Math']['end_time']);
        $this->assertNull($saved['Agri']['start_time']);

        // A row without a date takes the subject off the routine
        $this->putJson($this->url(), ['rows' => [['subject_id' => $this->subject('Agri'), 'exam_date' => null]]])->assertOk();
        $this->assertSame(2, ExamSchedule::count());
    }

    public function test_dates_must_fall_inside_the_exam_and_times_must_make_sense(): void
    {
        Sanctum::actingAs($this->admin);
        $math = $this->subject('Math');

        $this->putJson($this->url(), ['rows' => [['subject_id' => $math, 'exam_date' => '2026-07-01']]])->assertJsonValidationErrors('rows.0.exam_date');
        $this->putJson($this->url(), ['rows' => [['subject_id' => $math, 'exam_date' => '2026-06-02', 'start_time' => '13:00', 'end_time' => '10:00']]])->assertJsonValidationErrors('rows.0.end_time');
        $this->putJson($this->url(), ['rows' => [['subject_id' => $math, 'start_time' => '10:00', 'end_time' => '12:00']]])->assertJsonValidationErrors('rows.0.exam_date');
        $this->putJson($this->url(), ['rows' => [['subject_id' => Subject::create(['name' => 'Other', 'code' => 'O-1', 'full_marks' => 100, 'pass_marks' => 33])->id, 'exam_date' => '2026-06-02']]])
            ->assertJsonValidationErrors('rows.0.subject_id');

        $this->putJson($this->url(), ['rows' => [['subject_id' => $math, 'exam_date' => '2026-06-02', 'start_time' => '13:00', 'end_time' => '10:00']]], ['Accept-Language' => 'bn'])
            ->assertJsonPath('errors', ['rows.0.end_time' => ['পরীক্ষা শেষের সময় শুরুর পরে হতে হবে।']]);
    }

    public function test_only_class_managers_change_the_routine_but_teachers_can_read_it(): void
    {
        Sanctum::actingAs($this->classTeacher);
        $this->getJson($this->url())->assertOk();
        $this->putJson($this->url(), ['rows' => []])->assertForbidden();
    }

    public function test_admit_cards_print_the_routine_in_date_order_with_the_students_own_subjects(): void
    {
        foreach ([['Math', '2026-06-02'], ['Bangla', '2026-06-01'], ['Agri', '2026-06-04']] as [$name, $date]) {
            ExamSchedule::create(['term_exam_id' => $this->exam->id, 'subject_id' => $this->subject($name), 'exam_date' => $date, 'start_time' => '10:00', 'end_time' => '13:00']);
        }

        $html = StudentCards::admitCards($this->exam, $this->section, StudentCards::roster($this->section, $this->ids[2]));
        $view = (new \ReflectionProperty($html, 'data'))->getValue($html);
        $subjects = $view['cards'][0]['subjects'];
        $this->assertSame(['Bangla', 'Math'], array_column($subjects, 'name'));   // roll 2 does not sit Agri

        $rendered = view('cards.admit-card', $view + ['mpdf' => false, 'pdfFont' => 'DejaVu Sans'])->render();
        $this->assertStringContainsString('Exam routine', $rendered);
        $this->assertStringContainsString('01 Jun', $rendered);
        $this->assertStringContainsString('10:00 AM–1:00 PM', $rendered);
        $this->assertLessThan(strpos($rendered, 'Math'), strpos($rendered, 'T-Bangla') ?: strpos($rendered, '>Bangla'));

        app()->setLocale('bn');
        $bn = view('cards.admit-card', $view + ['mpdf' => true, 'pdfFont' => 'hindsiliguri'])->render();
        $this->assertStringContainsString('পরীক্ষার রুটিন', $bn);
        $this->assertStringContainsString('জুন', $bn);
        $this->assertStringContainsString('সকাল 10:00–দুপুর 1:00', $bn);
    }

    public function test_without_a_routine_admit_cards_keep_the_plain_subject_list(): void
    {
        $html = StudentCards::admitCards($this->exam, $this->section, StudentCards::roster($this->section, $this->ids[1]));
        $view = (new \ReflectionProperty($html, 'data'))->getValue($html);
        $rendered = view('cards.admit-card', $view + ['mpdf' => false, 'pdfFont' => 'DejaVu Sans'])->render();
        $this->assertStringNotContainsString('Exam routine', $rendered);
        $this->assertStringContainsString('Subjects', $rendered);
    }

    public function test_students_see_the_routine_of_their_coming_exams_with_their_own_subjects(): void
    {
        $this->exam->update(['starts_on' => today()->addDay(), 'ends_on' => today()->addDays(10)]);
        foreach ([['Math', 3, '14:00'], ['Bangla', 1, '10:00'], ['Agri', 5, '10:00']] as [$name, $days, $start]) {
            ExamSchedule::create(['term_exam_id' => $this->exam->id, 'subject_id' => $this->subject($name), 'exam_date' => today()->addDays($days), 'start_time' => $start, 'end_time' => '17:00']);
        }

        $roll2 = StudentProfile::find($this->ids[2])->user->assignRole('student');
        Sanctum::actingAs($roll2);
        $routines = $this->getJson('/api/me/student/exam-routines')->assertOk()->json('data');
        $this->assertCount(1, $routines);
        $this->assertSame(['Bangla', 'Math'], array_column($routines[0]['papers'], 'subject'));   // no Agri: not their 4th subject
        $this->assertSame('14:00', $routines[0]['papers'][1]['start']);

        $next = $this->getJson('/api/me/student/overview-school')->json('data.next_paper');
        $this->assertSame('Bangla', $next['subject']);
        $this->assertSame($this->exam->name, $next['exam']);

        // Roll 1 sits Agri as the 4th subject
        Sanctum::actingAs(StudentProfile::find($this->ids[1])->user->assignRole('student'));
        $this->assertSame(['Bangla', 'Math', 'Agri'], array_column($this->getJson('/api/me/student/exam-routines')->json('data.0.papers'), 'subject'));

        // Published or finished exams drop off
        $this->exam->update(['status' => 'published']);
        $this->assertSame([], $this->getJson('/api/me/student/exam-routines')->json('data'));
        $this->exam->update(['status' => 'draft']);
        ExamSchedule::query()->update(['exam_date' => today()->subDay()]);
        $this->assertSame([], $this->getJson('/api/me/student/exam-routines')->json('data'));
        $this->assertNull($this->getJson('/api/me/student/overview-school')->json('data.next_paper'));
    }
}
