<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A class-section that runs on custom timings instead of the school default,
 * with the reason given and who last changed it.
 */
class ClassTiming extends Model
{
    protected $fillable = ['class_id', 'section_id', 'session_id', 'reason', 'set_by'];

    public function setBy()
    {
        return $this->belongsTo(User::class, 'set_by');
    }
}
