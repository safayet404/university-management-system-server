<?php

namespace Database\Seeders;

use App\Models\BookIssue;
use App\Models\Department;
use App\Models\LibraryBook;
use App\Models\LibraryMember;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class LibrarySeeder extends Seeder
{
    public function run(): void
    {
        $faker       = \Faker\Factory::create();
        $departments = Department::all();
        $admin       = User::role('super-admin')->first();

        // ── Books ────────────────────────────────────────────
        $bookData = [
            // CSE
            ['title' => 'Introduction to Algorithms',         'author' => 'Cormen et al.',       'category' => 'textbook',  'dept' => 'CSE', 'isbn' => '978-0262033848'],
            ['title' => 'Clean Code',                         'author' => 'Robert C. Martin',    'category' => 'reference', 'dept' => 'CSE', 'isbn' => '978-0132350884'],
            ['title' => 'The Pragmatic Programmer',           'author' => 'Hunt & Thomas',       'category' => 'reference', 'dept' => 'CSE', 'isbn' => '978-0135957059'],
            ['title' => 'Computer Networks',                  'author' => 'Tanenbaum',           'category' => 'textbook',  'dept' => 'CSE', 'isbn' => '978-0132126953'],
            ['title' => 'Operating System Concepts',          'author' => 'Silberschatz',        'category' => 'textbook',  'dept' => 'CSE', 'isbn' => '978-1119800361'],
            ['title' => 'Database System Concepts',           'author' => 'Silberschatz',        'category' => 'textbook',  'dept' => 'CSE', 'isbn' => '978-0078022159'],
            ['title' => 'Artificial Intelligence',            'author' => 'Russell & Norvig',    'category' => 'textbook',  'dept' => 'CSE', 'isbn' => '978-0134610993'],
            // EEE
            ['title' => 'Electric Circuits',                  'author' => 'Nilsson & Riedel',    'category' => 'textbook',  'dept' => 'EEE', 'isbn' => '978-0134746968'],
            ['title' => 'Microelectronic Circuits',           'author' => 'Sedra & Smith',       'category' => 'textbook',  'dept' => 'EEE', 'isbn' => '978-0190853464'],
            ['title' => 'Power Electronics',                  'author' => 'Mohan et al.',        'category' => 'textbook',  'dept' => 'EEE', 'isbn' => '978-0471226932'],
            // BBA
            ['title' => 'Principles of Management',           'author' => 'Robbins & Coulter',   'category' => 'textbook',  'dept' => 'BBA', 'isbn' => '978-0134527604'],
            ['title' => 'Financial Management',               'author' => 'Brigham & Ehrhardt',  'category' => 'textbook',  'dept' => 'BBA', 'isbn' => '978-0357129456'],
            ['title' => 'Marketing Management',               'author' => 'Philip Kotler',       'category' => 'textbook',  'dept' => 'BBA', 'isbn' => '978-0133856460'],
            // General
            ['title' => 'The Great Gatsby',                   'author' => 'F. Scott Fitzgerald', 'category' => 'fiction',   'dept' => null,  'isbn' => '978-0743273565'],
            ['title' => 'To Kill a Mockingbird',              'author' => 'Harper Lee',          'category' => 'fiction',   'dept' => null,  'isbn' => '978-0061935466'],
            ['title' => 'A Brief History of Time',            'author' => 'Stephen Hawking',     'category' => 'reference', 'dept' => null,  'isbn' => '978-0553380163'],
        ];

        // Schools and coaching centres: NCTB textbooks, guide and question books, story books
        if (! \App\Support\Institution::isUniversity()) {
            $bookData = \App\Support\Institution::isCoaching() ? [
                ['title' => 'Physics (HSC) Part 1',                  'author' => 'Dr. Shahjahan Tapan',     'category' => 'textbook',  'dept' => null, 'isbn' => '978-984-8988-01-1'],
                ['title' => 'Physics (HSC) Part 2',                  'author' => 'Dr. Shahjahan Tapan',     'category' => 'textbook',  'dept' => null, 'isbn' => '978-984-8988-02-8'],
                ['title' => 'Chemistry (HSC) First Paper',           'author' => 'Dr. Hajari & Nag',        'category' => 'textbook',  'dept' => null, 'isbn' => '978-984-8988-03-5'],
                ['title' => 'Higher Mathematics (HSC) First Paper',  'author' => 'S. U. Ahmed',             'category' => 'textbook',  'dept' => null, 'isbn' => '978-984-8988-04-2'],
                ['title' => 'Engineering Admission Question Bank',   'author' => 'Pathshala Editorial Board','category' => 'reference', 'dept' => null, 'isbn' => '978-984-8988-05-9'],
                ['title' => 'Medical Admission Question Bank',       'author' => 'Pathshala Editorial Board','category' => 'reference', 'dept' => null, 'isbn' => '978-984-8988-06-6'],
                ['title' => 'SSC Test Papers (All Boards)',          'author' => 'Panjeree Publications',   'category' => 'reference', 'dept' => null, 'isbn' => '978-984-8988-07-3'],
                ['title' => 'General Mathematics (Class 9-10)',      'author' => 'NCTB',                    'category' => 'textbook',  'dept' => null, 'isbn' => '978-984-8988-08-0'],
                ['title' => 'Physics (Class 9-10)',                  'author' => 'NCTB',                    'category' => 'textbook',  'dept' => null, 'isbn' => '978-984-8988-09-7'],
                ['title' => 'English Grammar and Composition',       'author' => 'Chowdhury & Hossain',     'category' => 'reference', 'dept' => null, 'isbn' => '978-984-8988-10-3'],
                ['title' => 'Monthly Science Magazine – Bigyan Chinta', 'author' => 'Bigyan Chinta',        'category' => 'magazine',  'dept' => null, 'isbn' => '978-984-8988-11-0'],
            ] : [
                ['title' => 'Amar Boi (Class 1)',                    'author' => 'NCTB',                    'category' => 'textbook',  'dept' => null, 'isbn' => '978-984-8977-01-6'],
                ['title' => 'English for Today (Class 6)',           'author' => 'NCTB',                    'category' => 'textbook',  'dept' => null, 'isbn' => '978-984-8977-02-3'],
                ['title' => 'Mathematics (Class 6)',                 'author' => 'NCTB',                    'category' => 'textbook',  'dept' => null, 'isbn' => '978-984-8977-03-0'],
                ['title' => 'Science (Class 7)',                     'author' => 'NCTB',                    'category' => 'textbook',  'dept' => null, 'isbn' => '978-984-8977-04-7'],
                ['title' => 'Physics (Class 9-10)',                  'author' => 'NCTB',                    'category' => 'textbook',  'dept' => null, 'isbn' => '978-984-8977-05-4'],
                ['title' => 'Chemistry (Class 9-10)',                'author' => 'NCTB',                    'category' => 'textbook',  'dept' => null, 'isbn' => '978-984-8977-06-1'],
                ['title' => 'Bangladesh and Global Studies (Class 8)', 'author' => 'NCTB',                  'category' => 'textbook',  'dept' => null, 'isbn' => '978-984-8977-07-8'],
                ['title' => 'Oxford Advanced Learner\'s Dictionary', 'author' => 'Oxford University Press', 'category' => 'reference', 'dept' => null, 'isbn' => '978-0194798488'],
                ['title' => 'Bangla Academy Bangla Dictionary',      'author' => 'Bangla Academy',          'category' => 'reference', 'dept' => null, 'isbn' => '978-984-07-5000-3'],
                ['title' => 'Thakurmar Jhuli',                       'author' => 'Dakshinaranjan Mitra Majumder', 'category' => 'fiction', 'dept' => null, 'isbn' => '978-984-8977-10-8'],
                ['title' => 'Deepu Number Two',                      'author' => 'Muhammed Zafar Iqbal',    'category' => 'fiction',   'dept' => null, 'isbn' => '978-984-8977-11-5'],
                ['title' => 'Feluda Samagra',                        'author' => 'Satyajit Ray',            'category' => 'fiction',   'dept' => null, 'isbn' => '978-984-8977-12-2'],
                ['title' => 'Kishore Alo',                           'author' => 'Prothoma',                'category' => 'magazine',  'dept' => null, 'isbn' => '978-984-8977-13-9'],
            ];
        }

        $bookCount = 0;
        foreach ($bookData as $b) {
            $dept = $b['dept'] ? $departments->where('code', $b['dept'])->first() : null;
            if (LibraryBook::where('isbn', $b['isbn'])->exists()) continue;
            $copies = $faker->numberBetween(2, 5);
            LibraryBook::create([
                'title'            => $b['title'],
                'author'           => $b['author'],
                'isbn'             => $b['isbn'],
                'publisher'        => \App\Support\Institution::isUniversity() ? $faker->company() : ($b['author'] === 'NCTB' ? 'NCTB' : $faker->randomElement(['Anupam Prokashoni', 'Panjeree Publications', 'Prothoma Prokashon', 'Ananya'])),
                'edition'          => $faker->randomElement(['1st', '2nd', '3rd', '4th', '5th']),
                'publish_year'     => (string)$faker->numberBetween(2015, 2023),
                'category'         => $b['category'],
                'department_id'    => $dept?->id,
                'total_copies'     => $copies,
                'available_copies' => $copies,
                'price'            => $faker->randomElement([500, 800, 1200, 1500, 2000]),
                'shelf_location'   => strtoupper($faker->randomLetter()) . '-' . $faker->numberBetween(1, 50),
                'status'           => 'available',
            ]);
            $bookCount++;
        }

        // ── Members ──────────────────────────────────────────
        $users   = \App\Support\Institution::isUniversity()
            ? User::take(15)->get()
            // Teachers and students borrow books at a school or coaching centre
            : User::role('faculty')->orderBy('id')->take(5)->get()->merge(User::role('student')->orderBy('id')->take(10)->get());
        $memberCount = 0;
        foreach ($users as $user) {
            if (LibraryMember::where('user_id', $user->id)->exists()) continue;
            $type = $user->hasRole('faculty') ? 'faculty' : ($user->hasRole('student') ? 'student' : 'staff');
            LibraryMember::create([
                'user_id'          => $user->id,
                'member_id'        => 'LIB-' . strtoupper(Str::random(6)),
                'member_type'      => $type,
                'max_books'        => $type === 'faculty' ? 5 : 3,
                'membership_start' => now()->subMonths(6)->format('Y-m-d'),
                'membership_end'   => now()->addMonths(6)->format('Y-m-d'),
                'status'           => 'active',
            ]);
            $memberCount++;
        }

        // ── Issues ───────────────────────────────────────────
        $books   = LibraryBook::all();
        $members = LibraryMember::with('user')->take(8)->get();
        $issueCount = 0;

        foreach ($members->take(5) as $member) {
            $numBooks = rand(1, 2);
            $issuedBooks = $books->random(min($numBooks, $books->count()));

            foreach ($issuedBooks as $book) {
                if ($book->available_copies < 1) continue;

                $issueDate = now()->subDays(rand(5, 25));
                $dueDate   = $issueDate->copy()->addDays(14);
                $isReturned = rand(0, 1);

                $status = 'issued';
                $returnDate = null;
                $fineDays = 0;
                $fineAmount = 0;

                if ($isReturned) {
                    $returnDate = $dueDate->copy()->addDays(rand(-3, 5))->format('Y-m-d');
                    $overdue    = max(0, $dueDate->diffInDays($returnDate, false) * -1);
                    $fineDays   = $overdue > 0 ? (int)$dueDate->diffInDays($returnDate) : 0;
                    $fineAmount = $fineDays * 5;
                    $status     = 'returned';
                } elseif ($dueDate->lt(now())) {
                    $status = 'overdue';
                }

                BookIssue::create([
                    'library_book_id'   => $book->id,
                    'library_member_id' => $member->id,
                    'issued_by'         => $admin->id,
                    'issue_date'        => $issueDate->format('Y-m-d'),
                    'due_date'          => $dueDate->format('Y-m-d'),
                    'return_date'       => $returnDate,
                    'fine_days'         => $fineDays,
                    'fine_amount'       => $fineAmount,
                    'fine_paid'         => $fineAmount > 0 ? rand(0, 1) : false,
                    'status'            => $status,
                    'returned_to'       => $isReturned ? $admin->id : null,
                ]);

                if (!$isReturned) $book->decrement('available_copies');
                $issueCount++;
            }
        }

        $this->command->info("✅ LibrarySeeder: {$bookCount} books, {$memberCount} members, {$issueCount} issues");
    }
}
