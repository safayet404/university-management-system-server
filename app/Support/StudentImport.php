<?php

namespace App\Support;

use App\Models\GroupMember;
use App\Models\StudentGroup;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Bulk student import into one school section or coaching batch from an Excel
 * or CSV sheet. Rows whose student ID already exists are only placed in the
 * group; the others get a new account (temporary password, must change it on
 * first sign-in) and are then placed in the group with their roll number.
 *
 * The upload is first parsed and checked as a whole (preview); the rows the
 * admin confirms are then sent back in small chunks and checked again before
 * anything is written, so a chunk is either imported completely or not at all.
 */
class StudentImport
{
    public const MAX_ROWS  = 1000;
    public const MAX_CHUNK = 100;

    /** Column order and labels of the template. */
    public const COLUMNS = [
        'roll'              => 'Roll',
        'student_id'        => 'Student ID',
        'name'              => 'Name',
        'gender'            => 'Gender',
        'date_of_birth'     => 'Date of birth',
        'phone'             => 'Phone',
        'email'             => 'Email',
        'father_name'       => "Father's name",
        'father_phone'      => "Father's phone",
        'mother_name'       => "Mother's name",
        'mother_phone'      => "Mother's phone",
        'guardian_name'     => 'Guardian name',
        'guardian_relation' => 'Guardian relation',
        'guardian_phone'    => 'Guardian phone',
        'guardian_email'    => 'Guardian email',
        'blood_group'       => 'Blood group',
        'present_address'   => 'Address',
        'optional_subject'  => '4th subject',
    ];

    /** Other header spellings people use, after lower-casing and removing everything but letters and digits. */
    private const ALIASES = [
        'roll' => ['rollno', 'rollnumber', 'classroll'],
        'student_id' => ['id', 'studentno', 'idno', 'studentidno', 'registrationno', 'regno'],
        'name' => ['studentname', 'fullname', 'studentsname'],
        'gender' => ['sex'],
        'date_of_birth' => ['dob', 'birthdate', 'dateofbirthddmmyyyy', 'birthday'],
        'phone' => ['mobile', 'studentphone', 'studentmobile', 'phoneno', 'mobileno', 'contactno'],
        'email' => ['studentemail', 'emailaddress'],
        'father_name' => ['father', 'fathername'],
        'father_phone' => ['fatherphone', 'fathermobile', 'fathersmobile'],
        'mother_name' => ['mother', 'mothername'],
        'mother_phone' => ['motherphone', 'mothermobile', 'mothersmobile'],
        'guardian_name' => ['guardian', 'guardiansname'],
        'guardian_relation' => ['relation', 'relationwithstudent', 'guardiansrelation'],
        'guardian_phone' => ['guardianmobile', 'guardiansphone', 'guardiansmobile', 'parentphone'],
        'guardian_email' => ['guardiansemail', 'parentemail'],
        'blood_group' => ['blood', 'bloodgroup'],
        'present_address' => ['address', 'presentaddress'],
        'optional_subject' => ['4thsubject', 'fourthsubject', 'optionalsubject', 'optional'],
    ];

    private const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    public function __construct(private StudentGroup $group) {}

    // ── Parsing ───────────────────────────────────────────────

    /**
     * Reads the first sheet. Returns ['rows' => [...], 'error' => ?string];
     * each row is ['row' => sheet row number, 'data' => [field => string]].
     */
    public static function parse(UploadedFile $file): array
    {
        try {
            $sheets = Excel::toArray(new \stdClass(), $file);
        } catch (Throwable) {
            return ['rows' => [], 'error' => 'The file could not be read. Save it as .xlsx or .csv and try again.'];
        }
        $lines = $sheets[0] ?? [];

        // The header is the first row that has a "Name" column (title rows above it are fine)
        $map = null;
        foreach ($lines as $index => $line) {
            $candidate = self::headerMap($line);
            if (in_array('name', $candidate, true)) {
                $map = $candidate;
                $headerIndex = $index;
                break;
            }
            if ($index > 10) break;
        }
        if ($map === null) {
            return ['rows' => [], 'error' => 'No header row with a "Name" column was found. Use the template.'];
        }

        $rows = [];
        foreach (array_slice($lines, $headerIndex + 1, null, true) as $index => $line) {
            $data = [];
            foreach ($map as $col => $field) {
                $data[$field] = self::cell($line[$col] ?? null, $field);
            }
            if (collect($data)->filter(fn ($v) => $v !== '')->isEmpty()) continue; // blank line

            $rows[] = ['row' => $index + 1, 'data' => $data];
            if (count($rows) > self::MAX_ROWS) {
                return ['rows' => [], 'error' => 'A file can have at most ' . self::MAX_ROWS . ' students.'];
            }
        }

        return ['rows' => $rows, 'error' => $rows ? null : 'The file has no student rows under the header.'];
    }

    /** @return array<int, string> column index => field */
    private static function headerMap(array $line): array
    {
        $lookup = [];
        foreach (self::COLUMNS as $field => $label) {
            $lookup[self::key($label)] = $field;
            $lookup[self::key($field)] = $field;
            foreach (self::ALIASES[$field] ?? [] as $alias) $lookup[$alias] = $field;
        }

        $map = [];
        foreach ($line as $col => $heading) {
            $field = $lookup[self::key((string) $heading)] ?? null;
            if ($field && !in_array($field, $map, true)) $map[$col] = $field;
        }

        return $map;
    }

    private static function key(string $text): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($text));
    }

    /** Turns a raw cell into a trimmed string, undoing what Excel does to dates, phone numbers and rolls. */
    private static function cell(mixed $value, string $field): string
    {
        if ($value === null) return '';

        if ($field === 'date_of_birth' && is_numeric($value)) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (Throwable) {
                return (string) $value;
            }
        }

        if (is_float($value) && floor($value) === $value) $value = (int) $value;
        $text = trim(preg_replace('/\s+/u', ' ', (string) $value));

        // Excel drops the leading zero of mobile numbers typed as numbers: 1712345678 → 01712345678
        if (str_ends_with($field, 'phone') && preg_match('/^1[3-9]\d{8}$/', $text)) {
            $text = '0' . $text;
        }

        return $text;
    }

    // ── Checking ──────────────────────────────────────────────

    /**
     * Normalises and checks the rows against the database and each other.
     * Each returned row has 'data' (clean values), 'errors' (list of messages)
     * and 'existing' (the matching student, or null for a new account).
     * Rows without a roll get the next free roll numbers after every roll
     * already used in the group or in the file.
     */
    public function check(array $rows): array
    {
        $group = $this->group;
        $optional = $this->optionalSubjects();

        $ids = collect($rows)->pluck('data.student_id')->filter()->map(fn ($id) => (string) $id);
        $existing = StudentProfile::with('user')->whereIn('student_id', $ids)->get()->keyBy('student_id');
        $deletedIds = StudentProfile::onlyTrashed()->whereIn('student_id', $ids)->pluck('student_id')
            ->merge(User::withTrashed()->whereIn('student_id', $ids)->whereNotIn('student_id', $existing->keys())->pluck('student_id'))
            ->flip();

        $emails = collect($rows)->pluck('data.email')->filter()->map(fn ($e) => Str::lower($e));
        $takenEmails = User::withTrashed()->whereIn('email', $emails)->pluck('email')->map(fn ($e) => Str::lower($e))->flip();

        $activeMembers = $group->members()->where('status', 'active')->get();
        $activeIds = $activeMembers->pluck('student_profile_id')->flip();
        $takenRolls = $group->members()->whereNotNull('roll_number')->pluck('roll_number')->flip();

        $otherSection = collect();
        if ($group->kind === 'section') {
            $otherSection = GroupMember::with('group.classLevel')
                ->whereIn('student_profile_id', $existing->pluck('id'))
                ->where('status', 'active')
                ->where('student_group_id', '!=', $group->id)
                ->whereHas('group', fn ($q) => $q->where('kind', 'section')->where('academic_year', $group->academic_year))
                ->get()->keyBy('student_profile_id');
        }

        $seenIds = $seenEmails = $seenRolls = [];
        $checked = [];

        foreach ($rows as $row) {
            $raw = array_map(fn ($v) => trim((string) $v), $row['data'] ?? []);
            $d = array_fill_keys(array_keys(self::COLUMNS), '');
            foreach ($d as $field => $_) $d[$field] = $raw[$field] ?? '';
            $errors = [];

            // Student ID: an existing student is only placed in the group
            $student = null;
            if ($d['student_id'] !== '') {
                $student = $existing->get($d['student_id']);
                if (isset($seenIds[Str::lower($d['student_id'])])) {
                    $errors[] = "Student ID {$d['student_id']} appears twice in the file.";
                }
                $seenIds[Str::lower($d['student_id'])] = true;

                if (!$student && isset($deletedIds[$d['student_id']])) {
                    $errors[] = "Student ID {$d['student_id']} belonged to a deleted student; use another ID.";
                } elseif (!$student && !preg_match('/^[A-Za-z0-9][A-Za-z0-9\-\/_.]{0,29}$/', $d['student_id'])) {
                    $errors[] = 'Student ID may only have letters, digits, - / _ . (up to 30).';
                }
            }

            if ($student) {
                if (isset($activeIds[$student->id])) {
                    $errors[] = "{$student->user?->name} is already in this {$group->kind}.";
                }
                if ($m = $otherSection->get($student->id)) {
                    $errors[] = "{$student->user?->name} is already in {$m->group->display_name} this year.";
                }
            } else {
                // A new account
                if ($d['name'] === '') $errors[] = 'Name is required.';
                elseif (Str::length($d['name']) > 255) $errors[] = 'Name is too long.';

                if ($d['email'] !== '') {
                    $lower = Str::lower($d['email']);
                    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $errors[] = "Email {$d['email']} is not valid.";
                    elseif (isset($takenEmails[$lower])) $errors[] = "Email {$d['email']} already has an account.";
                    elseif (isset($seenEmails[$lower])) $errors[] = "Email {$d['email']} appears twice in the file.";
                    $seenEmails[$lower] = true;
                }

                if ($d['gender'] !== '') {
                    $gender = self::gender($d['gender']);
                    $gender ? $d['gender'] = $gender : $errors[] = 'Gender must be Male, Female or Other.';
                }

                if ($d['date_of_birth'] !== '') {
                    $date = self::date($d['date_of_birth']);
                    $date ? $d['date_of_birth'] = $date : $errors[] = "Date of birth {$d['date_of_birth']} is not a date (use DD/MM/YYYY).";
                }

                foreach (['phone', 'father_phone', 'mother_phone', 'guardian_phone'] as $field) {
                    if ($d[$field] !== '' && !preg_match('/^\+?[0-9][0-9 \-]{4,18}$/', $d[$field])) {
                        $errors[] = self::COLUMNS[$field] . " {$d[$field]} is not a phone number.";
                    }
                }

                if ($d['guardian_email'] !== '' && !filter_var($d['guardian_email'], FILTER_VALIDATE_EMAIL)) {
                    $errors[] = "Guardian email {$d['guardian_email']} is not valid.";
                }

                if ($d['blood_group'] !== '') {
                    // A+, a+ve, A positive, AB (-ve) …
                    $blood = str_replace([' ', '(', ')'], '', strtoupper($d['blood_group']));
                    $blood = str_replace(['POSITIVE', 'NEGATIVE', 'POS', 'NEG', 'VE'], ['+', '-', '+', '-', ''], $blood);
                    in_array($blood, self::BLOOD_GROUPS, true) ? $d['blood_group'] = $blood : $errors[] = 'Blood group must be like A+, O- or AB+.';
                }

                foreach (['father_name', 'mother_name', 'guardian_name', 'guardian_relation'] as $field) {
                    if (Str::length($d[$field]) > ($field === 'guardian_relation' ? 50 : 255)) $errors[] = self::COLUMNS[$field] . ' is too long.';
                }
                if (Str::length($d['present_address']) > 1000) $errors[] = 'Address is too long.';
            }

            // Roll number
            if ($d['roll'] !== '') {
                if (!ctype_digit($d['roll']) || (int) $d['roll'] < 1 || (int) $d['roll'] > 9999) {
                    $errors[] = 'Roll must be a whole number from 1 to 9999.';
                } else {
                    $roll = (int) $d['roll'];
                    if (isset($takenRolls[$roll])) $errors[] = "Roll {$roll} is already taken in this {$group->kind}.";
                    elseif (isset($seenRolls[$roll])) $errors[] = "Roll {$roll} appears twice in the file.";
                    $seenRolls[$roll] = true;
                    $d['roll'] = $roll;
                }
            }

            // 4th subject, by name or code
            $d['optional_subject_id'] = null;
            if ($d['optional_subject'] !== '') {
                $subject = $optional->first(fn ($s) => Str::lower($s->name) === Str::lower($d['optional_subject']) || Str::lower($s->code) === Str::lower($d['optional_subject']));
                if ($subject) {
                    $d['optional_subject_id'] = $subject->id;
                    $d['optional_subject'] = $subject->name;
                } else {
                    $errors[] = $optional->isEmpty()
                        ? "This {$group->kind} has no 4th subject to choose."
                        : "4th subject {$d['optional_subject']} is not offered here (choose " . $optional->pluck('name')->implode(', ') . ').';
                }
            }

            $checked[] = [
                'row'      => $row['row'] ?? null,
                'data'     => $d,
                'errors'   => $errors,
                'existing' => $student ? ['id' => $student->id, 'student_id' => $student->student_id, 'name' => $student->user?->name] : null,
            ];
        }

        // Blank rolls continue after the highest roll used anywhere
        $next = max([0, ...array_keys($takenRolls->all()), ...array_keys($seenRolls)]);
        foreach ($checked as &$row) {
            if ($row['data']['roll'] === '') $row['data']['roll'] = ++$next;
        }
        unset($row);

        return $checked;
    }

    /** Seats problem for adding this many students, or null. */
    public function capacityError(int $adding): ?string
    {
        if (!$this->group->capacity) return null;
        $free = $this->group->capacity - $this->group->activeMembers()->count();

        return $adding > $free ? "Only " . max(0, $free) . " seats are left in this {$this->group->kind} ({$adding} in the file)." : null;
    }

    // ── Writing ───────────────────────────────────────────────

    /**
     * Writes already-checked rows (call inside a transaction with the group
     * locked). Returns the login details of each row.
     */
    public function import(array $checked): array
    {
        // Temporary passwords are replaced at first sign-in, so a lighter bcrypt
        // cost keeps a whole class within the request time limit
        $rounds = min(10, (int) config('hashing.bcrypt.rounds', 12));
        $nextId = null;
        $results = [];

        foreach ($checked as $row) {
            $d = $row['data'];
            $password = null;

            if ($row['existing']) {
                $profileId = $row['existing']['id'];
                $studentId = $row['existing']['student_id'];
                $name      = $row['existing']['name'];
            } else {
                if ($d['student_id'] === '') {
                    $nextId ??= $this->firstFreeSerial();
                    $studentId = $this->idPrefix() . str_pad((string) $nextId++, 4, '0', STR_PAD_LEFT);
                } else {
                    $studentId = $d['student_id'];
                }
                $password = Str::password(10, symbols: false);
                $name = $d['name'];

                $user = User::create([
                    'name'                 => $d['name'],
                    'email'                => $d['email'] ?: null,
                    'phone'                => $d['phone'] ?: null,
                    'gender'               => $d['gender'] ?: null,
                    'date_of_birth'        => $d['date_of_birth'] ?: null,
                    'password'             => Hash::make($password, ['rounds' => $rounds]),
                    'must_change_password' => true,
                    'student_id'           => $studentId,
                    'status'               => 'active',
                ]);
                $user->assignRole('student');

                $profileId = StudentProfile::create([
                    'user_id'         => $user->id,
                    'student_id'      => $studentId,
                    'batch'           => $this->group->academic_year,
                    'section'         => $this->group->kind === 'section' ? Str::limit($this->group->name, 5, '') : null,
                    'admission_date'  => today(),
                    'academic_status' => 'regular',
                    'blood_group'     => $d['blood_group'] ?: null,
                    'present_address' => $d['present_address'] ?: null,
                ] + array_map(fn ($v) => $v === '' ? null : $v, array_intersect_key($d, array_flip([
                    'father_name', 'father_phone', 'mother_name', 'mother_phone',
                    'guardian_name', 'guardian_relation', 'guardian_phone', 'guardian_email',
                ]))))->id;
            }

            GroupMember::updateOrCreate(
                ['student_group_id' => $this->group->id, 'student_profile_id' => $profileId],
                ['status' => 'active', 'roll_number' => $d['roll'], 'optional_subject_id' => $d['optional_subject_id'], 'joined_on' => today(), 'left_on' => null]
            );

            $results[] = [
                'row'                => $row['row'],
                'name'               => $name,
                'roll'               => $d['roll'],
                'login'              => $studentId,
                'temporary_password' => $password,
                'existing'           => (bool) $row['existing'],
            ];
        }

        return $results;
    }

    /** New IDs look like 260001: two digits of the group's academic year, then a serial. */
    private function idPrefix(): string
    {
        return preg_match('/(\d{4})/', (string) $this->group->academic_year, $m) ? substr($m[1], 2) : now()->format('y');
    }

    private function firstFreeSerial(): int
    {
        $prefix = $this->idPrefix();
        $pattern = '/^' . $prefix . '(\d{4,})$/';

        $highest = StudentProfile::withTrashed()->where('student_id', 'like', "{$prefix}%")->pluck('student_id')
            ->merge(User::withTrashed()->where('student_id', 'like', "{$prefix}%")->pluck('student_id'))
            ->map(fn ($id) => preg_match($pattern, $id, $m) ? (int) $m[1] : 0)
            ->max() ?? 0;

        return $highest + 1;
    }

    // ── Helpers ───────────────────────────────────────────────

    /** Optional (4th) subjects taught in this group. */
    public function optionalSubjects(): Collection
    {
        return Subject::whereIn('id', $this->group->groupSubjects()->pluck('subject_id'))
            ->where('is_optional', true)->orderBy('sort_order')->get();
    }

    private static function gender(string $value): ?string
    {
        return match (Str::lower($value)) {
            'm', 'male', 'boy', 'chele', 'chhele', 'ছেলে', 'পুরুষ' => 'male',
            'f', 'female', 'girl', 'meye', 'ছাত্রী', 'মেয়ে', 'মহিলা' => 'female',
            'o', 'other', 'others' => 'other',
            default => null,
        };
    }

    /** Day-first dates as written in Bangladesh (05/03/2012, 5-3-12, 5 Mar 2012), or ISO. */
    private static function date(string $value): ?string
    {
        if (preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $value)) {
            $formats = ['Y-m-d'];
        } else {
            $value = str_replace(['.', '-'], '/', $value);
            $formats = preg_match('/\d{4}$/', $value) ? ['d/m/Y', 'd/M/Y', 'd M Y', 'd F Y'] : ['d/m/y', 'd/M/y', 'd M y'];
        }

        foreach ($formats as $format) {
            $date = \DateTime::createFromFormat('!' . $format, $value);
            $problems = \DateTime::getLastErrors();
            // Reject overflowing dates such as 31/02
            if (!$date || ($problems && ($problems['warning_count'] || $problems['error_count']))) continue;

            $year = (int) $date->format('Y');
            return $year >= 1950 && $date <= new \DateTime('today') ? $date->format('Y-m-d') : null;
        }

        return null;
    }
}
