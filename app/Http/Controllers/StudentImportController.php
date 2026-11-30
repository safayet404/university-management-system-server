<?php

namespace App\Http\Controllers;

use App\Exports\StudentImportTemplate;
use App\Models\StudentGroup;
use App\Support\StudentImport;
use App\Traits\LogsPageVisit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Excel / CSV import of students into a section or batch:
 * template → preview (checks the whole file) → import (chunks of checked rows).
 */
class StudentImportController extends Controller
{
    use LogsPageVisit;

    // GET /api/student-groups/{id}/import/template
    public function template(Request $request, $id)
    {
        $this->authorizeImport($request);
        $group = StudentGroup::findOrFail($id);

        return Excel::download(new StudentImportTemplate($group), 'students-' . Str::slug($group->display_name) . '.xlsx');
    }

    // POST /api/student-groups/{id}/import/preview
    public function preview(Request $request, $id)
    {
        $this->authorizeImport($request);
        $group = StudentGroup::findOrFail($id);
        $request->validate(['file' => 'required|file|max:5120|mimes:xlsx,xls,csv,txt']);

        $parsed = StudentImport::parse($request->file('file'));
        if ($parsed['error']) {
            return response()->json(['success' => false, 'message' => $parsed['error']], 422);
        }

        $import = new StudentImport($group);
        $rows = $import->check($parsed['rows']);
        $invalid = collect($rows)->filter(fn ($r) => $r['errors'])->count();

        return response()->json(['success' => true, 'data' => [
            'rows'    => $rows,
            'summary' => [
                'total'    => count($rows),
                'new'      => collect($rows)->whereNull('existing')->count(),
                'existing' => collect($rows)->whereNotNull('existing')->count(),
                'invalid'  => $invalid,
            ],
            'capacity_error' => $import->capacityError(count($rows)),
            'chunk_size'     => StudentImport::MAX_CHUNK,
        ]]);
    }

    // POST /api/student-groups/{id}/import
    public function import(Request $request, $id)
    {
        $this->authorizeImport($request);
        $request->validate([
            'rows'        => 'required|array|min:1|max:' . StudentImport::MAX_CHUNK,
            'rows.*.row'  => 'nullable|integer',
            'rows.*.data' => 'required|array',
        ]);

        $result = DB::transaction(function () use ($request, $id) {
            // Lock the group so concurrent imports cannot overfill it or reuse a roll number
            $group  = StudentGroup::lockForUpdate()->findOrFail($id);
            $import = new StudentImport($group);
            $rows   = $import->check($request->rows);

            $invalid = collect($rows)->filter(fn ($r) => $r['errors'])->values();
            if ($invalid->isNotEmpty() || ($capacity = $import->capacityError(count($rows)))) {
                return ['rows' => $invalid, 'message' => $capacity ?? 'Some rows have problems; nothing in this part was imported.'];
            }

            return ['group' => $group, 'students' => $import->import($rows)];
        });

        if (!isset($result['students'])) {
            return response()->json(['success' => false, 'message' => $result['message'], 'rows' => $result['rows']], 422);
        }

        $created = collect($result['students'])->where('existing', false)->count();
        $added   = count($result['students']);
        self::logVisit('students', 'import', 'created', "Imported {$added} students into {$result['group']->display_name} ({$created} new accounts)", [], [], StudentGroup::class, $result['group']->id);

        return response()->json([
            'success'  => true,
            'message'  => "{$added} students added ({$created} new accounts).",
            // Shown once so the school can hand the logins out; passwords are not stored in plain text
            'students' => $result['students'],
        ]);
    }

    private function authorizeImport(Request $request): void
    {
        abort_unless($request->user()->can('students.create'), 403, 'You cannot create student accounts.');
    }
}
