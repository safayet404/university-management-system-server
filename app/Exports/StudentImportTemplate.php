<?php

namespace App\Exports;

use App\Models\StudentGroup;
use App\Support\StudentImport;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Empty student sheet for one section or batch, plus a sheet explaining the columns. */
class StudentImportTemplate implements WithMultipleSheets
{
    public function __construct(private StudentGroup $group) {}

    public function sheets(): array
    {
        $optional = (new StudentImport($this->group))->optionalSubjects();
        $columns = StudentImport::COLUMNS;
        if ($optional->isEmpty()) unset($columns['optional_subject']);

        $help = [
            ['How to fill this sheet'],
            ["Students for {$this->group->display_name} ({$this->group->academic_year}). One student per row; keep the header row as it is."],
            [''],
            ['Column', 'What to write'],
            ['Roll', 'Optional. Empty rolls get the next numbers after the highest roll.'],
            ['Student ID', 'Leave empty for new students: an ID is made for them (it is their login). Write the ID of a student who already has an account to just add them here.'],
            ['Name', 'Required for new students.'],
            ['Gender', 'Male, Female or Other.'],
            ['Date of birth', 'DD/MM/YYYY, e.g. 05/03/2014.'],
            ['Phone', "Student's own mobile, if any."],
            ['Email', 'Optional. Students without email sign in with their student ID.'],
            ["Father's / Mother's / Guardian columns", 'Optional contact details. Guardian email is used for messages from the school.'],
            ['Blood group', 'A+, A-, B+, B-, AB+, AB-, O+ or O-.'],
            ['Address', 'Present address.'],
        ];
        if ($optional->isNotEmpty()) {
            $help[] = ['4th subject', 'One of: ' . $optional->pluck('name')->implode(', ') . '.'];
        }
        $help[] = [''];
        $help[] = ['Every new student gets a temporary password, shown once after the import, and must choose their own at first sign-in.'];

        return [
            new class(array_values($columns)) implements FromArray, WithTitle, WithStyles, WithColumnWidths {
                public function __construct(private array $headings) {}
                public function array(): array { return [$this->headings]; }
                public function title(): string { return 'Students'; }
                public function columnWidths(): array
                {
                    $widths = [];
                    foreach ($this->headings as $i => $heading) {
                        $widths[chr(65 + $i)] = max(12, strlen($heading) + 4);
                    }
                    return ['C' => 28, 'Q' => 36] + $widths;
                }
                public function styles(Worksheet $sheet): array
                {
                    // Keep phone numbers and IDs as text so Excel does not drop leading zeros
                    $last = chr(64 + count($this->headings));
                    $sheet->getStyle("A2:{$last}1001")->getNumberFormat()->setFormatCode('@');
                    $sheet->freezePane('A2');
                    return [1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '059669']]]];
                }
            },
            new class($help) implements FromArray, WithTitle, WithStyles, WithColumnWidths {
                public function __construct(private array $rows) {}
                public function array(): array { return $this->rows; }
                public function title(): string { return 'Instructions'; }
                public function columnWidths(): array { return ['A' => 34, 'B' => 110]; }
                public function styles(Worksheet $sheet): array
                {
                    return [1 => ['font' => ['bold' => true, 'size' => 14]], 4 => ['font' => ['bold' => true]]];
                }
            },
        ];
    }
}
