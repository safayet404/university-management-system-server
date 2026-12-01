<?php

namespace App\Models;

use App\Support\BinaryContent;
use Illuminate\Database\Eloquent\Model;

/** A file kept in the database; its bytes are in media_contents */
class Media extends Model
{
    use \App\Models\Concerns\BelongsToInstitution;

    protected $fillable = ['token', 'kind', 'file_name', 'mime', 'size'];

    protected $casts = ['size' => 'integer'];

    public function content(): ?string
    {
        return BinaryContent::get('media_contents', 'media_id', $this->id);
    }

    /** Public link (no sign-in needed; the token cannot be guessed) */
    public function url(): string
    {
        return url('/api/media/' . $this->token);
    }

    /** For PDFs: the file inline, so the PDF needs no network */
    public function dataUri(): ?string
    {
        $bytes = $this->content();

        return $bytes === null ? null : "data:{$this->mime};base64," . base64_encode($bytes);
    }
}
