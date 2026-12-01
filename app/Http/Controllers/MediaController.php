<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Models\Scopes\InstitutionScope;

/**
 * Logos and photos for <img> tags, which cannot send a sign-in token. The
 * link's token is unguessable and changes with every upload. Notice
 * attachments are not served here: they go through the notice, which
 * checks who may see it.
 */
class MediaController extends Controller
{
    public const PUBLIC_KINDS = ['logo', 'avatar'];

    // ── GET /api/media/{token} ────────────────────────────────
    public function show(string $token)
    {
        $media = Media::withoutGlobalScope(InstitutionScope::class)
            ->where('token', $token)->whereIn('kind', self::PUBLIC_KINDS)->firstOrFail();

        return response($media->content() ?? '', 200, [
            'Content-Type'           => $media->mime,
            'Cache-Control'          => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
