<?php

namespace App\Support;

use App\Models\GroupMember;
use App\Models\GuardianStudent;
use App\Models\Notice;
use App\Models\NoticeTarget;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Who sees which notice, and saving them. A notice is for everyone, or for
 * some roles (e.g. teachers, guardians) and sections/batches (their
 * students and those students' guardians).
 */
class Notices
{
    public const MAX_FILES = 5;
    /** KB. Vercel refuses request bodies over 4.5 MB */
    public const MAX_FILE_KB = 4096;

    /** Notices that have started and are meant for this person (old ones included) */
    public static function visibleTo(User $user): Builder
    {
        $roleIds  = $user->roles->pluck('id')->all();
        $groupIds = self::groupIds($user);

        return Notice::query()
            ->where('is_active', true)
            ->where('valid_from', '<=', now())
            ->where(fn (Builder $q) => $q->where('audience', Notice::ALL)
                ->orWhereHas('targets', fn ($t) => $t->where(fn ($w) => $w
                    ->where(fn ($x) => $x->where('type', 'role')->whereIn('target_id', $roleIds ?: [0]))
                    ->orWhere(fn ($x) => $x->where('type', 'group')->whereIn('target_id', $groupIds ?: [0])))));
    }

    public static function isVisibleTo(Notice $notice, User $user): bool
    {
        return self::visibleTo($user)->whereKey($notice->id)->exists();
    }

    /** Sections/batches a person belongs to: their own as a student, their children's as a guardian */
    private static function groupIds(User $user): array
    {
        $students = array_filter([$user->studentProfile?->id]);
        if ($user->hasRole('guardian')) {
            $students = array_merge($students, GuardianStudent::where('guardian_user_id', $user->id)->pluck('student_profile_id')->all());
        }

        return $students
            ? GroupMember::whereIn('student_profile_id', $students)->where('status', 'active')->pluck('student_group_id')->unique()->values()->all()
            : [];
    }

    /**
     * Creates or updates a notice and replaces who it is for.
     *
     * @param  array<string, list<int>>  $targets  type => ids, used when audience is "some"
     */
    public static function save(Notice $notice, array $data, array $targets): Notice
    {
        $targets = $data['audience'] === Notice::SOME
            ? array_filter(array_map(fn ($ids) => array_values(array_unique(array_map('intval', $ids ?? []))), array_intersect_key($targets, array_flip(Notice::TARGET_TYPES))))
            : [];
        if ($data['audience'] === Notice::SOME && ! $targets) {
            throw ValidationException::withMessages(['audience' => 'Choose who this notice is for, or send it to everyone.']);
        }

        return DB::transaction(function () use ($notice, $data, $targets) {
            $notice->fill([
                'title'       => trim($data['title']),
                'body'        => filled($data['body'] ?? null) ? trim($data['body']) : null,
                'audience'    => $data['audience'],
                'valid_from'  => $data['valid_from'] ?? ($notice->valid_from ?? now()),
                'valid_until' => $data['valid_until'] ?? null,
                'popup'       => (bool) ($data['popup'] ?? false),
            ])->save();

            $notice->targets()->delete();
            foreach ($targets as $type => $ids) {
                foreach ($ids as $id) {
                    NoticeTarget::create(['notice_id' => $notice->id, 'type' => $type, 'target_id' => $id]);
                }
            }

            return $notice;
        });
    }

    /** Marks which of these notices this person has opened or hidden */
    public static function withReadState(Collection $notices, User $user): Collection
    {
        $reads = DB::table('notice_reads')->where('user_id', $user->id)->whereIn('notice_id', $notices->pluck('id'))->get()->keyBy('notice_id');

        return $notices->each(function (Notice $n) use ($reads) {
            $n->setAttribute('read', (bool) $reads->get($n->id)?->read_at);
            $n->setAttribute('dismissed', (bool) $reads->get($n->id)?->dismissed_at);
        });
    }

    public static function markRead(Notice $notice, User $user): void
    {
        DB::table('notice_reads')->upsert(
            [['notice_id' => $notice->id, 'user_id' => $user->id, 'read_at' => now()]],
            ['notice_id', 'user_id'],
            ['read_at'],
        );
    }

    public static function dismiss(Notice $notice, User $user): void
    {
        DB::table('notice_reads')->upsert(
            [['notice_id' => $notice->id, 'user_id' => $user->id, 'read_at' => now(), 'dismissed_at' => now()]],
            ['notice_id', 'user_id'],
            ['dismissed_at'],
        );
    }

    /** Everyone a notice reaches today (active accounts) */
    public static function recipients(Notice $notice): Builder
    {
        $targets = $notice->targets->groupBy('type')->map(fn ($t) => $t->pluck('target_id')->all());
        $query   = User::query()->where('status', 'active');
        if ($notice->audience === Notice::ALL) {
            return $query;
        }

        $groupStudents = GroupMember::whereIn('student_group_id', $targets->get('group', [0]))->where('status', 'active')->select('student_profile_id');

        return $query->where(fn ($w) => $w
            ->whereIn('id', DB::table('model_has_roles')->where('model_type', (new User)->getMorphClass())
                ->where('team_id', $notice->institution_id)->whereIn('role_id', $targets->get('role', [0]))->select('model_id'))
            ->orWhereIn('id', DB::table('student_profiles')->whereIn('id', $groupStudents)->select('user_id'))
            ->orWhereIn('id', GuardianStudent::whereIn('student_profile_id', $groupStudents)->select('guardian_user_id')));
    }

    /** The list item: no body */
    public static function summary(Notice $notice): array
    {
        return [
            'id'          => $notice->id,
            'title'       => $notice->title,
            'audience'    => $notice->audience,
            'targets'     => $notice->relationLoaded('targets') ? $notice->targets->map(fn ($t) => ['type' => $t->type, 'id' => $t->target_id])->values() : [],
            'is_active'   => (bool) $notice->is_active,
            'popup'       => (bool) $notice->popup,
            'valid_from'  => $notice->valid_from?->toIso8601String(),
            'valid_until' => $notice->valid_until?->toIso8601String(),
            'status'      => $notice->status(),
            'files_count' => (int) ($notice->files_count ?? 0),
            'author'      => $notice->author?->name,
            'read'        => $notice->getAttribute('read'),
            'dismissed'   => $notice->getAttribute('dismissed'),
            'created_at'  => $notice->created_at?->toIso8601String(),
        ];
    }

    public static function detail(Notice $notice): array
    {
        return [
            ...self::summary($notice),
            'body'        => $notice->body,
            'files'       => $notice->files->map(fn ($m) => ['id' => $m->pivot->id, 'file_name' => $m->file_name, 'mime' => $m->mime, 'size' => $m->size])->values(),
            'files_count' => $notice->files->count(),
        ];
    }
}
