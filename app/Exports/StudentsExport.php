<?php

namespace App\Exports;

use App\Models\StudentProfile;
use App\Support\Institution;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StudentsExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize, WithStyles
{
    public function __construct(protected array $filters = []) {}

    public function query()
    {
        $query = StudentProfile::with(['user', 'department', 'program', 'groupMembers' => fn ($q) => $q->where('status', 'active')->with('group.classLevel')])->latest();
        if (!empty($this->filters['department_id'])) $query->where('department_id', $this->filters['department_id']);
        if (!empty($this->filters['academic_status'])) $query->where('academic_status', $this->filters['academic_status']);
        return $query;
    }

    /** Column names in the interface language (Accept-Language) */
    public function headings(): array
    {
        $columns = Institution::isUniversity()
            ? ['Student ID', 'Name', 'Email', 'Phone', 'Gender', 'Department', 'Program', 'Batch', 'Semester', 'Section', 'CGPA', 'Academic Status', 'Admission Date']
            // Schools and coaching centres: class, section/batch and roll instead
            : ['Student ID', 'Name', 'Email', 'Phone', 'Gender', 'Class', Institution::isCoaching() ? 'Batch' : 'Section', 'Roll', 'Guardian', 'Guardian phone', 'Blood group', 'Academic Status', 'Admission Date'];

        return array_map(fn ($c) => __($c), $columns);
    }

    public function map($s): array
    {
        $word = fn ($v) => $v ? __(ucfirst(str_replace('_', ' ', $v))) : null;

        if (Institution::isUniversity()) {
            return [
                $s->student_id, $s->user?->name, $s->user?->email, $s->user?->phone,
                $word($s->user?->gender), $s->department?->name, $s->program?->name,
                $s->batch, $s->semester, $s->section, $s->cgpa,
                $word($s->academic_status), $s->admission_date?->format('Y-m-d'),
            ];
        }

        $member = $s->groupMembers->first();

        return [
            $s->student_id, $s->user?->name, $s->user?->email, $s->user?->phone,
            $word($s->user?->gender), $member?->group?->classLevel ? __($member->group->classLevel->name) : null,
            $member?->group?->display_name, $member?->roll_number, $s->guardian_name, $s->guardian_phone, $s->blood_group,
            $word($s->academic_status), $s->admission_date?->format('Y-m-d'),
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '4F46E5']]]];
    }
}
