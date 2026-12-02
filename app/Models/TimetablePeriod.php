<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A period (or break) in a timetable.
 *
 * Two kinds of rows live in this table:
 *  - School default template: class_id / section_id / session_id are NULL.
 *    New classes start from a copy of it. Only Admin edits it.
 *  - Class periods: class_id + section_id + session_id set. Each class-section
 *    owns its own schedule, so changing one class never affects another.
 *
 * weekday = 0 is the "every day" schedule; 1–5 (Mon–Fri) is a day that has
 * been customised and overrides weekday 0 for that day.
 *
 * Use App\Support\ClassTimetable to look up which periods apply to a class.
 */
class TimetablePeriod extends Model
{
    protected $fillable = [
        'label',
        'start_time',
        'end_time',
        'sort_order',
        'is_break',
        'weekday',
        'class_id',
        'section_id',
        'session_id',
    ];

    protected $casts = [
        'is_break' => 'boolean',
    ];

    public function scopeOrdered($q)
    {
        return $q->orderBy('sort_order');
    }

    public function scopeSchoolTemplate($q)
    {
        return $q->whereNull('class_id');
    }

    public function scopeForClass($q, $classId, $sectionId, $sessionId)
    {
        return $q->where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->where('session_id', $sessionId);
    }

    public function isSchoolTemplate(): bool
    {
        return $this->class_id === null;
    }

    /**
     * School default template periods for a weekday (falls back to weekday 0).
     * For a specific class use ClassTimetable::periodsForDay() instead.
     */
    public static function getForDay($weekday)
    {
        $daySpecific = static::schoolTemplate()->where('weekday', $weekday)->orderBy('sort_order')->get();
        if ($daySpecific->isNotEmpty()) {
            return $daySpecific;
        }
        return static::schoolTemplate()->where('weekday', 0)->orderBy('sort_order')->get();
    }
}
