<?php

namespace Database\Seeders;

use App\Models\Admission;
use App\Models\Department;
use App\Models\Program;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AdmissionSeeder extends Seeder
{
    public function run(): void
    {
        if (! \App\Support\Institution::isUniversity()) {
            $this->local();
            return;
        }

        $faker       = \Faker\Factory::create();
        $departments = Department::all();
        $semester    = 'Spring 2025';
        $acadYear    = '2024-2025';
        $count       = 0;

        $statuses  = ['applied', 'applied', 'under_review', 'under_review', 'shortlisted', 'accepted', 'accepted', 'rejected'];
        $groups    = ['Science', 'Science', 'Science', 'Commerce', 'Arts'];
        $boards    = ['Dhaka', 'Chittagong', 'Rajshahi', 'Sylhet', 'Comilla'];
        $quotas    = ['general', 'general', 'general', 'freedom_fighter', 'tribal'];

        foreach ($departments as $dept) {
            $program = Program::where('department_id', $dept->id)->first();
            $numApps = rand(4, 8);

            for ($i = 0; $i < $numApps; $i++) {
                $gender    = $faker->randomElement(['male', 'female']);
                $firstName = $gender === 'male' ? $faker->firstNameMale() : $faker->firstNameFemale();
                $lastName  = $faker->lastName();
                $email     = strtolower(str_replace(["'", ' '], ['', '.'], $firstName)) . '.' . strtolower($lastName) . $count . '@gmail.com';

                if (Admission::where('email', $email)->exists()) {
                    $email = 'app' . $count . rand(100, 999) . '@gmail.com';
                }

                $sscGpa = round($faker->randomFloat(2, 3.0, 5.0), 2);
                $hscGpa = round($faker->randomFloat(2, 3.0, 5.0), 2);
                $merit  = round(($sscGpa * 40) + ($hscGpa * 60), 2);

                Admission::create([
                    'application_number' => 'APP-2025-' . strtoupper(Str::random(6)),
                    'first_name'         => $firstName,
                    'last_name'          => $lastName,
                    'email'              => $email,
                    'phone'              => '+8801' . rand(10, 99) . str_pad(rand(0, 9999999), 7, '0', STR_PAD_LEFT),
                    'gender'             => $gender,
                    'date_of_birth'      => $faker->dateTimeBetween('-22 years', '-17 years')->format('Y-m-d'),
                    'nationality'        => 'Bangladeshi',
                    'religion'           => $faker->randomElement(['Islam', 'Hinduism', 'Christianity', 'Buddhism']),
                    'blood_group'        => $faker->randomElement(['A+', 'A-', 'B+', 'B-', 'O+', 'O-', 'AB+']),
                    'present_address'    => $faker->address(),
                    'ssc_board'          => $faker->randomElement($boards),
                    'ssc_year'           => (string) rand(2020, 2022),
                    'ssc_gpa'            => $sscGpa,
                    'hsc_board'          => $faker->randomElement($boards),
                    'hsc_year'           => (string) rand(2022, 2024),
                    'hsc_gpa'            => $hscGpa,
                    'hsc_group'          => $faker->randomElement($groups),
                    'department_id'      => $dept->id,
                    'program_id'         => $program?->id,
                    'semester'           => $semester,
                    'academic_year'      => $acadYear,
                    'quota'              => $faker->randomElement($quotas),
                    'father_name'        => $faker->name('male'),
                    'mother_name'        => $faker->name('female'),
                    'guardian_phone'     => '+8801' . rand(10, 99) . str_pad(rand(0, 9999999), 7, '0', STR_PAD_LEFT),
                    'family_income'      => $faker->randomElement([30000, 50000, 75000, 100000, 150000]),
                    'merit_score'        => $merit,
                    'status'             => $faker->randomElement($statuses),
                ]);
                $count++;
            }
        }

        $this->command->info("✅ AdmissionSeeder: {$count} applications created");
    }

    /**
     * Schools and coaching centres: parents apply for a class (as on the
     * online form), mostly without email, with the previous school in remarks
     */
    private function local(): void
    {
        $coaching = \App\Support\Institution::isCoaching();
        $levels = \App\Models\ClassLevel::whereIn('code', $coaching ? ['C8', 'C9', 'C10', 'C11', 'C12'] : ['PLAY', 'KG', 'C1', 'C6', 'C9'])->get()->values();
        if ($levels->isEmpty()) {
            return;
        }
        $statuses = ['applied', 'applied', 'applied', 'under_review', 'under_review', 'shortlisted', 'accepted', 'accepted', 'rejected'];
        $schools  = ['Motijheel Govt. Boys\' High School', 'Ideal School and College', 'Viqarunnisa Noon School', 'Monipur High School', 'Dhanmondi Govt. Boys\' High School', 'Shaheed Bir Uttam Lt. Anwar Girls\' College'];
        $year = (string) now()->year;
        $count = 0;

        for ($n = 1; $n <= 18; $n++) {
            $gender = $n % 2 ? 'male' : 'female';
            [$first, $last] = explode(' ', SchoolPeopleSeeder::name($gender, $n * 19 + 1), 2) + [1 => ''];
            $level = $levels[$n % $levels->count()];
            $age = $coaching ? 13 + $n % 5 : 4 + $level->sort_order;
            $science = $level->has_streams ? ['Science', 'Science', 'Commerce', 'Arts'][$n % 4] : null;

            Admission::create([
                'application_number' => 'APP-' . $year . '-' . strtoupper(Str::random(6)),
                'first_name'      => $first,
                'last_name'       => $last,
                'email'           => null,
                'phone'           => null,
                'gender'          => $gender,
                'date_of_birth'   => now()->subYears($age)->subDays($n * 29)->toDateString(),
                'nationality'     => 'Bangladeshi',
                'religion'        => $n % 7 === 3 ? 'Hinduism' : 'Islam',
                'blood_group'     => ['A+', 'B+', 'O+', 'AB+', 'B-'][$n % 5],
                'present_address' => SchoolPeopleSeeder::address($n + 40),
                'class_level_id'  => $level->id,
                'hsc_group'       => $science,
                'academic_year'   => $year,
                'father_name'     => SchoolPeopleSeeder::name('male', $n * 7 + 4),
                'father_occupation' => ['Businessman', 'Service holder', 'Teacher', 'Doctor', 'Farmer'][$n % 5],
                'mother_name'     => SchoolPeopleSeeder::name('female', $n * 5 + 9),
                'mother_occupation' => ['Housewife', 'Service holder', 'Teacher'][$n % 3],
                'guardian_phone'  => '0191' . str_pad((string) (3000000 + $n * 137), 7, '0', STR_PAD_LEFT),
                'remarks'         => $level->sort_order > 3 ? 'Previous school: ' . $schools[$n % count($schools)] : null,
                'status'          => $statuses[$n % count($statuses)],
            ])->forceFill(['source' => $n % 3 ? 'online' : 'office', 'created_at' => now()->subDays(30 - $n)])->save();
            $count++;
        }

        $this->command?->info("✅ AdmissionSeeder: {$count} applications created");
    }
}
