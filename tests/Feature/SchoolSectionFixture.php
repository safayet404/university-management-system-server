<?php

namespace Tests\Feature;

use App\Models\ClassLevel;
use App\Models\FacultyProfile;
use App\Models\FeeInvoice;
use App\Models\GroupMember;
use App\Models\GroupSubject;
use App\Models\StudentGroup;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\TermExam;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Database\Seeders\SchoolStructureSeeder;

/** One Class 6 section (rolls 1–3, Agri as 4th subject for roll 1) with a draft exam. */
trait SchoolSectionFixture
{
    protected User $admin;
    protected User $classTeacher;
    protected StudentGroup $section;
    protected TermExam $exam;
    protected array $ids = [];   // student profile ids by roll

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.institution_type' => 'school']);
        $this->seed(RolesPermissionsSeeder::class);
        $this->seed(SchoolStructureSeeder::class);

        $this->admin        = User::factory()->create()->assignRole('admin');
        $this->classTeacher = $this->teacher();
        $level = ClassLevel::where('code', 'C6')->value('id');

        $this->section = StudentGroup::create([
            'kind' => 'section', 'name' => 'A', 'class_level_id' => $level, 'academic_year' => '2026',
            'class_teacher_id' => $this->classTeacher->facultyProfile->id,
        ]);
        foreach (['Bangla' => false, 'Math' => false, 'Agri' => true] as $name => $optional) {
            $subject = Subject::create(['name' => $name, 'code' => 'T-' . $name, 'class_level_id' => $level, 'full_marks' => 100, 'pass_marks' => 33, 'is_optional' => $optional]);
            GroupSubject::create(['student_group_id' => $this->section->id, 'subject_id' => $subject->id]);
        }
        foreach ([1, 2, 3] as $roll) {
            $student = StudentProfile::create([
                'user_id' => User::factory()->create(['name' => "Student {$roll}"])->id, 'student_id' => "A-{$roll}",
                'blood_group' => 'B+', 'guardian_phone' => '0171100000' . $roll,
            ]);
            GroupMember::create([
                'student_group_id' => $this->section->id, 'student_profile_id' => $student->id, 'roll_number' => $roll, 'status' => 'active',
                'optional_subject_id' => $roll === 1 ? Subject::where('name', 'Agri')->value('id') : null,
            ]);
            $this->ids[$roll] = $student->id;
        }

        $this->exam = TermExam::create([
            'name' => 'Half Yearly 2026', 'kind' => 'half_yearly', 'academic_year' => '2026', 'class_level_id' => $level,
            'starts_on' => '2026-06-01', 'ends_on' => '2026-06-10', 'status' => 'draft',
        ]);
    }

    private function teacher(): User
    {
        $user = User::factory()->create()->assignRole('faculty');
        FacultyProfile::create(['user_id' => $user->id, 'employee_id' => 'T-' . $user->id, 'designation' => 'Teacher']);

        return $user;
    }

    private function invoice(int $studentId, string $due, float $amount = 500, float $paid = 0, string $status = 'unpaid'): void
    {
        FeeInvoice::create([
            'invoice_number' => 'INV-' . uniqid(), 'student_profile_id' => $studentId, 'fee_type' => 'tuition', 'description' => 'Monthly fee',
            'amount' => $amount, 'paid_amount' => $paid, 'semester' => '-', 'academic_year' => '2026', 'due_date' => $due, 'status' => $status,
        ]);
    }
}
