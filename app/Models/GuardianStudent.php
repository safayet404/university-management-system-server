<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A guardian account looking after one student */
class GuardianStudent extends Model
{
    use \App\Models\Concerns\BelongsToInstitution;

    protected $fillable = ['guardian_user_id', 'student_profile_id', 'relation'];

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guardian_user_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_profile_id');
    }
}
