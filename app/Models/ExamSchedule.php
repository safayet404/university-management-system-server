<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** When one subject of a term exam is sat. */
class ExamSchedule extends Model
{
    use \App\Models\Concerns\BelongsToInstitution;
    protected $fillable = ['term_exam_id', 'subject_id', 'exam_date', 'start_time', 'end_time'];

    protected $casts = ['exam_date' => 'date'];

    public function exam()    { return $this->belongsTo(TermExam::class, 'term_exam_id'); }
    public function subject() { return $this->belongsTo(Subject::class); }

    public function getStartAttribute(): ?string { return $this->start_time ? substr((string) $this->start_time, 0, 5) : null; }
    public function getEndAttribute(): ?string   { return $this->end_time ? substr((string) $this->end_time, 0, 5) : null; }
}
