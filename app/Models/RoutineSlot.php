<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What a section has in one period on one day. */
class RoutineSlot extends Model
{
    use \App\Models\Concerns\BelongsToInstitution;
    protected $fillable = ['student_group_id', 'class_period_id', 'day', 'subject_id', 'faculty_profile_id', 'room'];

    public function group()   { return $this->belongsTo(StudentGroup::class, 'student_group_id'); }
    public function period()  { return $this->belongsTo(ClassPeriod::class, 'class_period_id'); }
    public function subject() { return $this->belongsTo(Subject::class); }
    public function teacher() { return $this->belongsTo(FacultyProfile::class, 'faculty_profile_id'); }
}
