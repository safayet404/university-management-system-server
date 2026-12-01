<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Models\Notice;
use App\Models\StudentGroup;
use App\Support\MediaStore;
use App\Support\Notices;
use App\Traits\LogsPageVisit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

/**
 * Notice board. Everyone sees the notices meant for them (at the top of
 * the app while valid, and on the Notices page); notices.manage posts,
 * edits, switches off and deletes them, and sees who has read them.
 */
class NoticeController extends Controller
{
    use LogsPageVisit;

    private function manages(Request $request): bool
    {
        return $request->user()->can('notices.manage');
    }

    // ── GET /api/notices ──────────────────────────────────────
    // ?manage=1: every notice of the institution (for those who post them)
    public function index(Request $request)
    {
        $manage = $request->boolean('manage') && $this->manages($request);
        $query  = ($manage ? Notice::query() : Notices::visibleTo($request->user()))
            ->with(['targets', 'author:id,name'])->withCount('files')
            ->latest('valid_from')->latest('id');
        if ($manage) {
            $query->withCount(['reads as seen_count' => fn ($q) => $q->whereNotNull('read_at')]);
        }

        $page    = $query->paginate(min(50, (int) $request->get('per_page', 20)));
        $notices = Notices::withReadState(collect($page->items()), $request->user());

        return response()->json([
            'success'    => true,
            'data'       => $notices->map(fn ($n) => Notices::summary($n) + ($manage ? ['seen_count' => (int) $n->seen_count] : []))->values(),
            'pagination' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    // ── GET /api/notices/active ───────────────────────────────
    // Showing now and not hidden by this person: the bar at the top and pop-ups
    public function active(Request $request)
    {
        $notices = Notices::visibleTo($request->user())
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', now()))
            ->withCount('files')->latest('valid_from')->limit(10)->get();
        $notices = Notices::withReadState($notices, $request->user())->reject(fn ($n) => $n->dismissed)->values();

        return response()->json(['success' => true, 'data' => $notices->map(fn ($n) => Notices::summary($n) + ['body' => $n->popup && ! $n->read ? $n->body : null])]);
    }

    // ── GET /api/notices/audience ─────────────────────────────
    // What a notice can be aimed at
    public function audience()
    {
        return response()->json(['success' => true, 'data' => [
            'roles'  => Role::where('team_id', \App\Support\Institution::id())->whereNotIn('name', ['applicant'])->orderBy('name')->get(['id', 'name']),
            'groups' => StudentGroup::with('classLevel')->where('is_active', true)->orderBy('academic_year', 'desc')->get()
                ->map(fn ($g) => ['id' => $g->id, 'name' => $g->display_name, 'kind' => $g->kind])->values(),
        ]]);
    }

    // ── GET /api/notices/{id} ─────────────────────────────────
    // Opening a notice marks it read
    public function show(Request $request, $id)
    {
        $notice = Notice::with(['targets', 'author:id,name', 'files'])->findOrFail($id);
        $this->authorizeView($request, $notice);

        if (Notices::isVisibleTo($notice, $request->user())) {
            Notices::markRead($notice, $request->user());
        }
        Notices::withReadState(collect([$notice]), $request->user());

        $data = Notices::detail($notice);
        if ($this->manages($request)) {
            $reached = Notices::recipients($notice);
            $data['reach'] = [
                'total' => (clone $reached)->count(),
                'read'  => DB::table('notice_reads')->where('notice_id', $notice->id)->whereNotNull('read_at')->whereIn('user_id', (clone $reached)->select('id'))->count(),
            ];
        }

        return response()->json(['success' => true, 'data' => $data]);
    }

    // ── POST /api/notices ─────────────────────────────────────
    public function store(Request $request)
    {
        $notice = Notices::save(new Notice(['created_by' => $request->user()->id]), $this->validated($request), (array) $request->input('targets', []));
        // The person posting it has read it: no pop-up for them
        Notices::markRead($notice, $request->user());
        self::logVisit('notices', 'create', 'created', "Notice posted: {$notice->title}", [], [], Notice::class, $notice->id);

        return response()->json(['success' => true, 'message' => 'Notice posted.', 'data' => Notices::detail($notice->load(['targets', 'files']))], 201);
    }

    // ── PUT /api/notices/{id} ─────────────────────────────────
    public function update(Request $request, $id)
    {
        $notice = Notices::save(Notice::findOrFail($id), $this->validated($request), (array) $request->input('targets', []));
        self::logVisit('notices', 'edit', 'updated', "Notice edited: {$notice->title}", [], [], Notice::class, $notice->id);

        return response()->json(['success' => true, 'message' => 'Notice saved.', 'data' => Notices::detail($notice->load(['targets', 'files']))]);
    }

    // ── POST /api/notices/{id}/active ─────────────────────────
    // Switch a notice off (or on again) without deleting it
    public function toggle($id)
    {
        $notice = Notice::findOrFail($id);
        $notice->update(['is_active' => ! $notice->is_active]);

        return response()->json(['success' => true, 'message' => $notice->is_active ? 'Notice switched on.' : 'Notice switched off.', 'data' => Notices::summary($notice)]);
    }

    // ── DELETE /api/notices/{id} ──────────────────────────────
    public function destroy($id)
    {
        $notice = Notice::with('files')->findOrFail($id);
        DB::transaction(function () use ($notice) {
            $files = $notice->files;
            $notice->delete();
            $files->each(fn (Media $m) => $m->delete());
        });
        self::logVisit('notices', 'delete', 'deleted', "Notice deleted: {$notice->title}");

        return response()->json(['success' => true, 'message' => 'Notice deleted.']);
    }

    // ── POST /api/notices/{id}/dismiss ────────────────────────
    // Hide from the bar at the top (still on the Notices page)
    public function dismiss(Request $request, $id)
    {
        $notice = Notice::findOrFail($id);
        abort_unless(Notices::isVisibleTo($notice, $request->user()), 404, 'Record not found.');
        Notices::dismiss($notice, $request->user());

        return response()->json(['success' => true]);
    }

    // ── POST /api/notices/{id}/files ──────────────────────────
    public function upload(Request $request, $id)
    {
        $notice = Notice::findOrFail($id);
        $request->validate(['file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:' . Notices::MAX_FILE_KB]);
        abort_if(DB::table('notice_files')->where('notice_id', $notice->id)->count() >= Notices::MAX_FILES, 422, 'A notice can have up to ' . Notices::MAX_FILES . ' files.');

        $media = MediaStore::file($request->file('file'), 'notice');
        $notice->files()->attach($media->id);

        return response()->json(['success' => true, 'message' => 'File attached.', 'data' => Notices::detail($notice->load('files'))]);
    }

    // ── DELETE /api/notices/{id}/files/{fileId} ───────────────
    public function removeFile($id, $fileId)
    {
        $notice = Notice::findOrFail($id);
        $row    = DB::table('notice_files')->where('notice_id', $notice->id)->where('id', $fileId)->first();
        abort_unless($row, 404, 'Record not found.');
        Media::find($row->media_id)?->delete();   // the link goes with it

        return response()->json(['success' => true, 'message' => 'File removed.']);
    }

    // ── GET /api/notices/{id}/files/{fileId} ──────────────────
    public function download(Request $request, $id, $fileId)
    {
        $notice = Notice::findOrFail($id);
        $this->authorizeView($request, $notice);
        $row   = DB::table('notice_files')->where('notice_id', $notice->id)->where('id', $fileId)->first();
        $media = $row ? Media::find($row->media_id) : null;
        abort_unless($media, 404, 'Record not found.');

        return response($media->content() ?? '', 200, [
            'Content-Type'           => $media->mime,
            'Content-Disposition'    => 'inline; filename="' . str_replace('"', '', $media->file_name) . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizeView(Request $request, Notice $notice): void
    {
        abort_unless($this->manages($request) || Notices::isVisibleTo($notice, $request->user()), 404, 'Record not found.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title'       => 'required|string|max:160',
            'body'        => 'nullable|string|max:20000',
            'audience'    => ['required', Rule::in([Notice::ALL, Notice::SOME])],
            'valid_from'  => 'nullable|date',
            'valid_until' => 'nullable|date|after:' . ($request->filled('valid_from') ? 'valid_from' : 'now'),
            'popup'       => 'boolean',
            'targets'     => 'array',
            'targets.role'    => 'array',
            'targets.role.*'  => ['integer', Rule::exists('roles', 'id')],
            'targets.group'   => 'array',
            'targets.group.*' => 'integer|exists:student_groups,id',
        ]);
    }
}
