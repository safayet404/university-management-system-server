<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Someone opened a notice, or hid it from the bar at the top */
class NoticeRead extends Model
{
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = null;
    protected $fillable = ['notice_id', 'user_id', 'read_at', 'dismissed_at'];
    protected $casts = ['read_at' => 'datetime', 'dismissed_at' => 'datetime'];
}
