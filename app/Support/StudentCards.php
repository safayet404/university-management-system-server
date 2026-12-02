<?php

namespace App\Support;

use App\Models\FeeInvoice;
use App\Models\GroupMember;
use App\Models\Setting;
use App\Models\StudentGroup;
use App\Models\TermExam;
use Illuminate\Support\Collection;

/**
 * Printable student cards of one section or batch: exam admit cards (two per
 * A4 page) and photo ID cards (credit-card size, ten per A4 sheet to cut out).
 */
class StudentCards
{
    private const OPEN = ['unpaid', 'partial', 'overdue'];

    /**
     * Active members of a group with their fee dues (invoices already past their due date).
     *
     * @return Collection<int, array> sorted by roll
     */
    public static function roster(StudentGroup $group, ?int $studentProfileId = null): Collection
    {
        $members = $group->activeMembers()
            ->with(['student.user', 'optionalSubject'])
            ->when($studentProfileId, fn ($q, $id) => $q->where('student_profile_id', $id))
            ->get()
            ->sortBy(fn ($m) => [$m->roll_number === null ? 1 : 0, $m->roll_number, $m->student?->user?->name])
            ->values();

        $dues = FeeInvoice::whereIn('student_profile_id', $members->pluck('student_profile_id'))
            ->whereIn('status', self::OPEN)
            ->where(fn ($q) => $q->whereNull('due_date')->orWhereDate('due_date', '<=', today()))
            ->get()
            ->groupBy('student_profile_id')
            ->map(fn ($invoices) => round($invoices->sum(fn ($i) => max(0, $i->due_amount)), 2));

        return $members->map(fn (GroupMember $m) => [
            'member'             => $m,
            'student_profile_id' => $m->student_profile_id,
            'roll_number'        => $m->roll_number,
            'name'               => $m->student?->user?->name,
            'student_id'         => $m->student?->student_id,
            'due'                => (float) ($dues[$m->student_profile_id] ?? 0),
        ]);
    }

    /** Admit cards of the given roster rows for one exam. */
    public static function admitCards(TermExam $exam, StudentGroup $group, Collection $rows)
    {
        $group->loadMissing('groupSubjects.subject', 'classLevel');
        $subjects = ExamResults::groupSubjects($group);
        $schedule = $exam->schedules()->get()->keyBy('subject_id');

        $cards = $rows->map(fn ($r) => $r + [
            // In exam-routine order when dates are set; subjects without a date come last
            'subjects' => ExamResults::subjectsFor($subjects, $r['member'])->map(fn ($s) => [
                'code'      => $s->code,
                'name'      => $s->name,
                'is_fourth' => (bool) $s->is_optional,
                'date'      => $schedule->get($s->id)?->exam_date,
                'start'     => $schedule->get($s->id)?->start,
                'end'       => $schedule->get($s->id)?->end,
            ])->sortBy(fn ($s) => $s['date'] ? $s['date']->format('Ymd') . ($s['start'] ?? '') : '99999999')->values()->all(),
            'photo' => self::photo($r['member']),
        ]);

        return PdfDocument::make('cards.admit-card', self::common() + [
            'exam'  => $exam,
            'group' => $group,
            'cards' => $cards->values(),
        ]);
    }

    /** ID cards of the given roster rows, ten per A4 sheet. */
    public static function idCards(StudentGroup $group, Collection $rows)
    {
        $group->loadMissing('classLevel');

        $cards = $rows->map(fn ($r) => $r + [
            'blood_group'    => $r['member']->student?->blood_group,
            'guardian_phone' => $r['member']->student?->guardian_phone ?: ($r['member']->student?->father_phone ?: $r['member']->student?->mother_phone),
            'photo'          => self::photo($r['member']),
        ]);

        return PdfDocument::make('cards.id-card', self::common() + [
            'group'      => $group,
            'pages'      => $cards->values()->chunk(10),
            'valid_till' => self::validTill($group),
        ]);
    }

    /** "December 2026" for a school year, the batch's end month for coaching. */
    public static function validTill(StudentGroup $group): ?string
    {
        if ($group->ends_on) {
            return $group->ends_on->locale(app()->getLocale())->translatedFormat('F Y');
        }
        if (preg_match('/(\d{4})\D*$/', (string) $group->academic_year, $m)) {
            return __('December') . " {$m[1]}";
        }

        return null;
    }

    private static function common(): array
    {
        return [
            'institution'  => \App\Support\Institution::name(),
            'address'      => Setting::get('university_address'),
            'phone'        => Setting::get('university_phone'),
            'generated_at' => now()->locale(app()->getLocale())->translatedFormat('d M Y'),
        ];
    }

    /** The student's uploaded photo as a data URI, or null (the card shows a box to paste one). */
    private static function photo(GroupMember $member): ?string
    {
        $path = $member->student?->user?->avatar;
        if ($media = MediaStore::fromReference($path)) {
            return $media->dataUri();
        }
        if (! $path || ! config('app.avatar_uploads')) {
            return null;
        }
        $file = storage_path('app/public/' . ltrim($path, '/'));
        if (! is_file($file) || filesize($file) > 2 * 1024 * 1024) {
            return null;
        }
        $mime = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'png'         => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            default       => null,
        };

        return $mime ? "data:{$mime};base64," . base64_encode(file_get_contents($file)) : null;
    }
}
