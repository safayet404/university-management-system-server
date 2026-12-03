<?php

namespace Database\Seeders;

use App\Models\FacultyProfile;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\Institution;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Teachers and students for a school or coaching centre demo, in place of the
 * university seeders (no departments, programs, semesters, CGPA, publications
 * or "Dr." professors). Each teacher has the subject they teach as their
 * specialization; SchoolDemoSeeder then gives them sections or batches.
 * The demo teacher and student accounts (AdminSeeder) get profiles too.
 */
class SchoolPeopleSeeder extends Seeder
{
    private const MALE = ['Md. Abdul', 'Md. Rakib', 'Tanvir', 'Mahmudul', 'Shahidul', 'Arif', 'Imran', 'Sabbir', 'Nazmul', 'Rasel', 'Sohel', 'Fahim', 'Ashraful', 'Mehedi', 'Rezaul', 'Sajid', 'Tamim', 'Rifat', 'Shakil', 'Anisur'];
    private const FEMALE = ['Nasrin', 'Sharmin', 'Tahmina', 'Fatema', 'Sadia', 'Ayesha', 'Rumana', 'Sumaiya', 'Jannatul', 'Moushumi', 'Nadia', 'Tasnim', 'Lamia', 'Farhana', 'Shirin', 'Mitu', 'Sanjida', 'Afroza', 'Rokeya', 'Maliha'];
    private const LAST = ['Hossain', 'Rahman', 'Islam', 'Ahmed', 'Karim', 'Uddin', 'Chowdhury', 'Sarker', 'Akter', 'Begum', 'Khan', 'Mia', 'Talukder', 'Haque', 'Alam', 'Biswas', 'Das', 'Saha'];
    private const AREAS = ['Mirpur 10, Dhaka', 'Dhanmondi 27, Dhaka', 'Uttara Sector 7, Dhaka', 'Mohammadpur, Dhaka', 'Farmgate, Dhaka', 'Badda, Dhaka', 'Shyamoli, Dhaka', 'Rampura, Dhaka', 'Malibagh, Dhaka', 'Jatrabari, Dhaka'];

    /** [designation, subject they teach, employment type] — the demo teacher teaches Mathematics (school) or Physics (coaching) */
    private const SCHOOL_TEACHERS = [
        ['Head Teacher', 'Bangla', 'full-time'], ['Assistant Head Teacher', 'English', 'full-time'],
        ['Senior Teacher', 'Bangla', 'full-time'], ['Senior Teacher', 'English', 'full-time'],
        ['Senior Teacher', 'Physics', 'full-time'], ['Senior Teacher', 'Chemistry', 'full-time'],
        ['Assistant Teacher', 'Biology', 'full-time'], ['Assistant Teacher', 'Higher Mathematics', 'full-time'],
        ['Assistant Teacher', 'Science', 'full-time'], ['Assistant Teacher', 'ICT', 'full-time'],
        ['Assistant Teacher', 'Bangladesh and Global Studies', 'full-time'], ['Assistant Teacher', 'Religion', 'full-time'],
        ['Assistant Teacher', 'Agriculture Studies', 'part-time'], ['Assistant Teacher', 'Mathematics', 'full-time'],
    ];
    private const COACHING_TEACHERS = [
        ['Senior Teacher', 'Mathematics', 'full-time'], ['Senior Teacher', 'Higher Mathematics', 'full-time'],
        ['Teacher', 'Chemistry', 'part-time'], ['Teacher', 'General Science', 'part-time'],
        ['Teacher', 'English', 'part-time'], ['Guest Teacher', 'Biology', 'part-time'],
    ];

    public function run(): void
    {
        if (Institution::isUniversity() || FacultyProfile::where('employee_id', 'T-002')->exists()) {
            return;
        }
        $coaching = Institution::isCoaching();
        $password = Hash::make(config('app.seed_password'));   // hashing is slow: once for everyone

        // The demo accounts first
        if ($teacher = User::where('email', 'faculty@unicore.edu')->first()) {
            $this->teacherProfile($teacher, 'T-001', $coaching ? ['Senior Teacher', 'Physics', 'full-time'] : ['Senior Teacher', 'Mathematics', 'full-time'], 0);
        }
        if ($student = User::where('email', 'student@unicore.edu')->first()) {
            $this->studentProfile($student, 1, $coaching);
        }

        foreach ($coaching ? self::COACHING_TEACHERS : self::SCHOOL_TEACHERS as $i => $row) {
            $n = $i + 2;
            $gender = $i % 3 === 1 ? 'female' : 'male';
            $user = User::create([
                'name'        => self::name($gender, $n * 7),
                'email'       => 'teacher' . str_pad((string) $n, 2, '0', STR_PAD_LEFT) . '@unicore.edu',
                'password'    => $password,
                'phone'       => '0171' . str_pad((string) (2000000 + $n), 7, '0', STR_PAD_LEFT),
                'gender'      => $gender,
                'date_of_birth' => now()->subYears(26 + ($n * 3) % 25)->subDays($n * 37)->toDateString(),
                'city'        => 'Dhaka',
                'country'     => 'Bangladesh',
                'address'     => self::address($n),
                'status'      => 'active',
                'employee_id' => 'T-' . str_pad((string) $n, 3, '0', STR_PAD_LEFT),
            ]);
            $user->assignRole('faculty');
            $this->teacherProfile($user, $user->employee_id, $row, $n);
        }

        // Enough students for SchoolDemoSeeder's sections or batches
        $count = $coaching ? 36 : 30;
        for ($n = 2; $n <= $count + 1; $n++) {
            $gender = $n % 2 ? 'female' : 'male';
            $id = self::studentId($n);
            $user = User::create([
                'name'       => self::name($gender, $n * 11 + 3),
                // Students sign in with their student ID; guardians with their mobile number
                'email'      => null,
                'password'   => $password,
                'gender'     => $gender,
                'city'       => 'Dhaka',
                'country'    => 'Bangladesh',
                'address'    => self::address($n),
                'status'     => 'active',
                'student_id' => $id,
                'date_of_birth' => now()->subYears($coaching ? 15 + $n % 3 : 11 + $n % 4)->subDays($n * 23)->toDateString(),
            ]);
            $user->assignRole('student');
            $this->studentProfile($user, $n, $coaching);
        }

        $this->command?->info('✅ SchoolPeopleSeeder: teachers and ' . $count . ' students created');
    }

    /** IDs like 2026-0001: admission year and a serial, as AdmissionController gives new students */
    public static function studentId(int $n): string
    {
        return now()->year . '-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    /** A Bangladeshi name, the same one for the same seed */
    public static function name(string $gender, int $seed): string
    {
        $first = $gender === 'female' ? self::FEMALE : self::MALE;
        $last = $gender === 'female' ? array_values(array_diff(self::LAST, ['Mia'])) : array_values(array_diff(self::LAST, ['Akter', 'Begum']));

        return $first[$seed % count($first)] . ' ' . $last[($seed * 7 + intdiv($seed, count($first))) % count($last)];
    }

    public static function address(int $seed): string
    {
        return 'House ' . (10 + $seed % 80) . ', Road ' . (1 + $seed % 12) . ', ' . self::AREAS[$seed % count(self::AREAS)];
    }

    private function teacherProfile(User $user, string $employeeId, array $row, int $n): void
    {
        [$designation, $subject, $type] = $row;
        $science = in_array($subject, ['Physics', 'Chemistry', 'Biology', 'Mathematics', 'Higher Mathematics', 'Science', 'General Science', 'ICT'], true);

        FacultyProfile::updateOrCreate(['user_id' => $user->id], [
            'employee_id'       => $employeeId,
            'department_id'     => null,
            'designation'       => $designation,
            'employment_type'   => $type,
            'employment_status' => $n % 9 === 5 ? 'on-leave' : 'active',
            'specialization'    => $subject,
            'highest_degree'    => $science ? ($n % 2 ? 'M.Sc' : 'B.Sc') : ($n % 2 ? 'M.A' : 'B.A'),
            'joining_date'      => (now()->year - 1 - $n % 12) . '-' . str_pad((string) (1 + $n % 12), 2, '0', STR_PAD_LEFT) . '-01',
            'blood_group'       => ['A+', 'B+', 'O+', 'AB+', 'B-', 'O-'][$n % 6],
            'nationality'       => 'Bangladeshi',
        ]);
    }

    private function studentProfile(User $user, int $n, bool $coaching): void
    {
        $father = self::name('male', $n * 13 + 5);
        StudentProfile::updateOrCreate(['user_id' => $user->id], [
            'student_id'       => $user->student_id ?: self::studentId($n),
            'shift'            => $coaching ? null : 'morning',
            'admission_type'   => 'regular',
            'admission_date'   => now()->startOfYear()->toDateString(),
            'academic_status'  => 'regular',
            'blood_group'      => ['A+', 'B+', 'O+', 'AB+', 'A-', 'B-', 'O-'][$n % 7],
            'nationality'      => 'Bangladeshi',
            'religion'         => $n % 9 === 4 ? 'Hinduism' : 'Islam',
            'father_name'      => $father,
            'mother_name'      => self::name('female', $n * 17 + 2),
            'present_address'  => self::address($n),
            'permanent_address' => self::address($n),
            // SchoolDemoSeeder fills in the guardian (name, relation, mobile)
        ]);
    }
}
