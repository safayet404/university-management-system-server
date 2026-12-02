<?php

namespace App\Http\Controllers;

use App\Models\Institution as InstitutionModel;
use App\Support\Institution;
use App\Support\MediaStore;
use App\Traits\LogsPageVisit;
use Illuminate\Http\Request;

/**
 * The institution's logo: on the sign-in page, the sidebar and every PDF
 * (report cards, admit and ID cards, receipts). Set by the institution
 * (settings.edit) or by the platform admin.
 */
class InstitutionLogoController extends Controller
{
    use LogsPageVisit;

    // ── POST /api/settings/logo ───────────────────────────────
    public function upload(Request $request)
    {
        return $this->save($request, Institution::current());
    }

    // ── DELETE /api/settings/logo ─────────────────────────────
    public function remove()
    {
        return $this->clear(Institution::current());
    }

    // ── POST /api/platform/institutions/{institution}/logo ────
    public function platformUpload(Request $request, InstitutionModel $institution)
    {
        return Institution::run($institution, fn () => $this->save($request, $institution));
    }

    // ── DELETE /api/platform/institutions/{institution}/logo ──
    public function platformRemove(InstitutionModel $institution)
    {
        return Institution::run($institution, fn () => $this->clear($institution));
    }

    private function save(Request $request, InstitutionModel $institution)
    {
        $request->validate(['logo' => 'required|image|mimes:jpg,jpeg,png,webp|max:4096']);

        $old = $institution->logo;
        $new = MediaStore::image($request->file('logo'), 'logo', 600);
        $institution->update(['logo_media_id' => $new->id]);
        MediaStore::delete($old);
        self::logVisit('settings', 'logo', 'updated', 'Institution logo changed');

        return response()->json(['success' => true, 'message' => 'Logo saved.', 'logo_url' => $new->url()]);
    }

    private function clear(InstitutionModel $institution)
    {
        $old = $institution->logo;
        $institution->update(['logo_media_id' => null]);
        MediaStore::delete($old);
        self::logVisit('settings', 'logo', 'deleted', 'Institution logo removed');

        return response()->json(['success' => true, 'message' => 'Logo removed.']);
    }
}
