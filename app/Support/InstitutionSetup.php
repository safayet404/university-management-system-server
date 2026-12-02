<?php

namespace App\Support;

use App\Models\Institution as InstitutionModel;
use App\Models\Setting;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * What a new institution starts with: the standard roles, its settings and,
 * for schools and coaching centres, the Bangladeshi class levels and subjects.
 * Used by the platform admin (new institution) and by the seeders; safe to rerun.
 */
class InstitutionSetup
{
    /** Every permission in the system; shared by all institutions */
    public const PERMISSIONS = [
            // Dashboard
            'dashboard.read',

            // Users
            'users.read', 'users.create', 'users.edit', 'users.delete',
            'users.export', 'users.import',

            // Students
            'students.read', 'students.create', 'students.edit', 'students.delete',
            'students.export', 'students.import',

            // Faculty
            'faculty.read', 'faculty.create', 'faculty.edit', 'faculty.delete',
            'faculty.export',

            // Staff
            'staff.read', 'staff.create', 'staff.edit', 'staff.delete',

            // Departments
            'departments.read', 'departments.create', 'departments.edit', 'departments.delete',

            // Programs
            'programs.read', 'programs.create', 'programs.edit', 'programs.delete',

            // Courses
            'courses.read', 'courses.create', 'courses.edit', 'courses.delete',

            // Enrollment
            'enrollments.read', 'enrollments.create', 'enrollments.edit', 'enrollments.delete',
            'enrollments.approve', 'enrollments.reject',

            // Timetable
            'timetable.read', 'timetable.create', 'timetable.edit', 'timetable.delete',

            // Attendance
            'attendance.read', 'attendance.create', 'attendance.edit',
            'attendance.export', 'attendance.own',

            // Exams
            'exams.read', 'exams.create', 'exams.edit', 'exams.delete',
            'exams.schedule',

            // Grades
            'grades.read', 'grades.create', 'grades.edit',
            'grades.publish', 'grades.export', 'grades.own',

            // Fees
            'fees.read', 'fees.create', 'fees.edit', 'fees.delete',
            'fees.export', 'fees.collect', 'fees.own',

            // Admissions
            'admissions.read', 'admissions.create', 'admissions.edit',
            'admissions.approve', 'admissions.reject', 'admissions.export',
            'admissions.delete',

            // Library
            'library.read', 'library.create', 'library.edit', 'library.delete',
            'library.issue', 'library.return',

            // Roles & Permissions
            'roles.read', 'roles.create', 'roles.edit', 'roles.delete',
            'permissions.read', 'permissions.create', 'permissions.edit', 'permissions.delete',

            // Reports
            'reports.read', 'reports.generate', 'reports.export',

            // Activity Logs
            'activity-logs.read',

            // Notifications
            'notifications.read', 'notifications.create',

            // Personal emails from inside the system
            'communications.send', 'communications.read',

            // Schools and coaching centres: classes, sections, batches, subjects
            'classes.read', 'classes.manage',

            // Settings
            'settings.read', 'settings.edit',

            // Notice board
            'notices.manage',

            // Income and expenses
            'accounts.read', 'accounts.manage',
    ];

    public static function provision(InstitutionModel $institution): void
    {
        self::permissions();

        Institution::run($institution, function (InstitutionModel $institution) {
            self::roles();
            self::settings($institution);
            if ($institution->type !== 'university') {
                SchoolStructure::apply();
            }
        });
    }

    public static function permissions(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** The standard roles of the current institution, with their permissions */
    public static function roles(): void
    {
        // ── Create roles and assign permissions ───────────────

        // Super Admin — all permissions
        $superAdmin = Role::findOrCreate('super-admin', 'web');
        $superAdmin->syncPermissions(Permission::all());

        // Admin — most permissions except super-admin only
        $admin = Role::findOrCreate('admin', 'web');
        $admin->syncPermissions(Permission::whereNotIn('name', [
            'roles.delete', 'permissions.delete', 'settings.edit',
        ])->get());

        // Faculty
        $faculty = Role::findOrCreate('faculty', 'web');
        $faculty->syncPermissions([
            'dashboard.read',
            'courses.read',
            'timetable.read',
            'attendance.read', 'attendance.create', 'attendance.edit', 'attendance.export',
            'grades.read', 'grades.create', 'grades.edit', 'grades.publish',
            'exams.read', 'exams.schedule',
            'students.read',
            'library.read',
            'notifications.read',
            'classes.read',
        ]);

        // Student
        $student = Role::findOrCreate('student', 'web');
        $student->syncPermissions([
            'dashboard.read',
            'courses.read',
            'timetable.read',
            'attendance.own',
            'grades.own',
            'fees.own',
            'library.read',
            'notifications.read',
        ]);

        // Staff
        $staff = Role::findOrCreate('staff', 'web');
        $staff->syncPermissions([
            'dashboard.read',
            'students.read',
            'faculty.read',
            'attendance.read',
            'library.read', 'library.issue', 'library.return',
            'notifications.read',
        ]);

        // Librarian
        $librarian = Role::findOrCreate('librarian', 'web');
        $librarian->syncPermissions([
            'dashboard.read',
            'library.read', 'library.create', 'library.edit', 'library.delete',
            'library.issue', 'library.return',
            'students.read',
            'notifications.read',
        ]);

        // Accountant
        $accountant = Role::findOrCreate('accountant', 'web');
        $accountant->syncPermissions([
            'dashboard.read',
            'fees.read', 'fees.create', 'fees.edit', 'fees.collect', 'fees.export',
            'students.read',
            'reports.read', 'reports.generate', 'reports.export',
            'notifications.read',
            'accounts.read', 'accounts.manage',
        ]);

        // Admission Officer
        $admissionOfficer = Role::findOrCreate('admission-officer', 'web');
        $admissionOfficer->syncPermissions([
            'dashboard.read',
            'admissions.read', 'admissions.create', 'admissions.edit',
            'admissions.approve', 'admissions.reject', 'admissions.export',
            'students.read', 'students.create',
            'notifications.read',
            'communications.send',
        ]);

        // Guardian: their children's portal (see GuardianAccounts)
        Role::findOrCreate('guardian', 'web')->syncPermissions(GuardianAccounts::PERMISSIONS);

        // Applicant (external user applying for admission)
        $applicant = Role::findOrCreate('applicant', 'web');
        $applicant->syncPermissions([
            'admissions.create',
            'notifications.read',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * A new institution's settings, with its own name and contact details.
     * Settings it already has keep their values.
     */
    public static function settings(InstitutionModel $institution): void
    {
        $own = [
            'university_name'    => $institution->name,
            'university_short'   => self::initials($institution->name),
            'university_tagline' => '',
            'university_address' => (string) $institution->address,
            'university_email'   => (string) $institution->email,
            'university_phone'   => (string) $institution->phone,
            'university_website' => '',
            'established_year'   => '',
        ];

        foreach (self::DEFAULT_SETTINGS as $s) {
            if (array_key_exists($s['key'], $own)) {
                $s['value'] = $own[$s['key']];
            }
            Setting::firstOrCreate(['key' => $s['key']], $s + ['is_public' => false]);
        }
    }

    private static function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name)) ?: [];

        return mb_strtoupper(implode('', array_map(fn ($w) => mb_substr($w, 0, 1), array_slice($words, 0, 4))));
    }

    /** Settings with sample values (the demo seeder uses them as they are) */
    public const DEFAULT_SETTINGS = [
        // ── General ──────────────────────────────────────
        ['group' => 'general', 'key' => 'university_name',     'value' => 'UniCore University',              'type' => 'string',  'label' => 'University Name',         'is_public' => true],
        ['group' => 'general', 'key' => 'university_short',    'value' => 'UCU',                             'type' => 'string',  'label' => 'Short Name / Abbreviation','is_public' => true],
        ['group' => 'general', 'key' => 'university_tagline',  'value' => 'Excellence in Education',         'type' => 'string',  'label' => 'Tagline',                 'is_public' => true],
        ['group' => 'general', 'key' => 'university_address',  'value' => 'Dhaka, Bangladesh',               'type' => 'string',  'label' => 'Address',                 'is_public' => true],
        ['group' => 'general', 'key' => 'university_email',    'value' => 'info@unicore.edu',                'type' => 'string',  'label' => 'Contact Email',           'is_public' => true],
        ['group' => 'general', 'key' => 'university_phone',    'value' => '+880-2-1234567',                  'type' => 'string',  'label' => 'Contact Phone',           'is_public' => true],
        ['group' => 'general', 'key' => 'university_website',  'value' => 'https://unicore.edu',             'type' => 'string',  'label' => 'Website',                 'is_public' => true],
        ['group' => 'general', 'key' => 'established_year',    'value' => '2005',                            'type' => 'string',  'label' => 'Established Year',        'is_public' => true],
        ['group' => 'general', 'key' => 'timezone',            'value' => 'Asia/Dhaka',                      'type' => 'string',  'label' => 'Timezone',                'is_public' => false],
        ['group' => 'general', 'key' => 'date_format',         'value' => 'd M Y',                           'type' => 'string',  'label' => 'Date Format',             'is_public' => false],
        ['group' => 'general', 'key' => 'currency',            'value' => 'BDT',                             'type' => 'string',  'label' => 'Currency',                'is_public' => true],
        ['group' => 'general', 'key' => 'currency_symbol',     'value' => '৳',                               'type' => 'string',  'label' => 'Currency Symbol',         'is_public' => true],

        // ── Academic ─────────────────────────────────────
        ['group' => 'academic', 'key' => 'current_semester',    'value' => 'Spring 2025',   'type' => 'string',  'label' => 'Current Semester',         'is_public' => true],
        ['group' => 'academic', 'key' => 'current_academic_year','value' => '2024-2025',    'type' => 'string',  'label' => 'Current Academic Year',    'is_public' => true],
        ['group' => 'academic', 'key' => 'max_credit_load',     'value' => '21',            'type' => 'integer', 'label' => 'Max Credit Load Per Semester', 'is_public' => false],
        ['group' => 'academic', 'key' => 'min_attendance_pct',  'value' => '75',            'type' => 'integer', 'label' => 'Minimum Attendance %',     'is_public' => true],
        ['group' => 'academic', 'key' => 'passing_grade_point', 'value' => '2.0',           'type' => 'string',  'label' => 'Minimum Passing GPA',      'is_public' => true],
        ['group' => 'academic', 'key' => 'grading_scale',       'value' => 'A+=4.0,A=3.75,A-=3.5,B+=3.25,B=3.0,B-=2.75,C+=2.5,C=2.25,D=2.0,F=0.0', 'type' => 'string', 'label' => 'Grading Scale', 'is_public' => true],
        ['group' => 'academic', 'key' => 'registration_open',   'value' => '1',             'type' => 'boolean', 'label' => 'Course Registration Open', 'is_public' => true],
        ['group' => 'academic', 'key' => 'result_publication',  'value' => '1',             'type' => 'boolean', 'label' => 'Allow Result Publication', 'is_public' => false],

        // ── Security ─────────────────────────────────────
        ['group' => 'security', 'key' => 'min_password_length', 'value' => '8',    'type' => 'integer', 'label' => 'Minimum Password Length',    'is_public' => false],
        ['group' => 'security', 'key' => 'session_timeout',     'value' => '120',  'type' => 'integer', 'label' => 'Session Timeout (minutes)',  'is_public' => false],
        ['group' => 'security', 'key' => 'max_login_attempts',  'value' => '5',    'type' => 'integer', 'label' => 'Max Login Attempts',         'is_public' => false],
        ['group' => 'security', 'key' => 'require_2fa',         'value' => '0',    'type' => 'boolean', 'label' => 'Require Two-Factor Auth',    'is_public' => false],
        ['group' => 'security', 'key' => 'password_expiry_days','value' => '0',    'type' => 'integer', 'label' => 'Password Expiry (days, 0=never)', 'is_public' => false],
        ['group' => 'security', 'key' => 'allow_registration',  'value' => '0',    'type' => 'boolean', 'label' => 'Allow Public Registration',  'is_public' => false],

        // ── Notifications ─────────────────────────────────
        ['group' => 'notifications', 'key' => 'notify_enrollment',  'value' => '1', 'type' => 'boolean', 'label' => 'Enrollment Notifications'],
        ['group' => 'notifications', 'key' => 'notify_fee_due',     'value' => '1', 'type' => 'boolean', 'label' => 'Fee Due Reminders'],
        ['group' => 'notifications', 'key' => 'notify_exam_results','value' => '1', 'type' => 'boolean', 'label' => 'Exam Result Notifications'],
        ['group' => 'notifications', 'key' => 'notify_attendance',  'value' => '1', 'type' => 'boolean', 'label' => 'Low Attendance Alerts'],
        ['group' => 'notifications', 'key' => 'notify_admission',   'value' => '1', 'type' => 'boolean', 'label' => 'Admission Status Updates'],
        ['group' => 'notifications', 'key' => 'notify_library',     'value' => '1', 'type' => 'boolean', 'label' => 'Library Return Reminders'],
        ['group' => 'notifications', 'key' => 'fee_reminder_days',  'value' => '7', 'type' => 'integer', 'label' => 'Fee Reminder Days Before Due'],
        ['group' => 'notifications', 'key' => 'attendance_threshold','value' => '75','type' => 'integer','label' => 'Attendance Alert Threshold %'],

        // ── Appearance ────────────────────────────────────
        ['group' => 'appearance', 'key' => 'primary_color',    'value' => '#4f46e5', 'type' => 'string',  'label' => 'Primary Color',       'is_public' => true],
        ['group' => 'appearance', 'key' => 'sidebar_style',    'value' => 'default', 'type' => 'string',  'label' => 'Sidebar Style',       'is_public' => false],
        ['group' => 'appearance', 'key' => 'items_per_page',   'value' => '15',      'type' => 'integer', 'label' => 'Items Per Page',      'is_public' => false],
        ['group' => 'appearance', 'key' => 'show_breadcrumbs', 'value' => '1',       'type' => 'boolean', 'label' => 'Show Breadcrumbs',    'is_public' => false],
    ];
}
