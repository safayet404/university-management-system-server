<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Who a notice is for, when it is not for everyone: a role, or a section/batch */
class NoticeTarget extends Model
{
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = null;
    protected $fillable = ['notice_id', 'type', 'target_id'];
    protected $casts = ['target_id' => 'integer'];
}
