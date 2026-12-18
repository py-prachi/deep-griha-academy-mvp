<?php

namespace App\Http\Controllers;

use App\Http\Controllers\PrePrimaryController;
use App\Interfaces\SchoolSessionInterface;
use App\Models\ClassTeacher;
use App\Models\SubjectTeacher;
use App\Support\HelpContent;
use App\Traits\SchoolSession;
use Illuminate\Http\Request;

/**
 * In-app Help: a user guide of every feature, grouped by role in tabs.
 * Content lives in App\Support\HelpContent.
 */
class HelpController extends Controller
{
    use SchoolSession;

    protected $schoolSessionRepository;

    public function __construct(SchoolSessionInterface $schoolSessionRepository)
    {
        $this->schoolSessionRepository = $schoolSessionRepository;
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $role = in_array($user->role, ['admin', 'teacher', 'student'], true) ? $user->role : 'student';
        $tabs = HelpContent::forRole($role);

        // Which teacher tabs describe this teacher's own assignments.
        $mine = [];
        if ($role === 'teacher') {
            $sessionId = $this->getSchoolCurrentSession();
            $cts = ClassTeacher::with('schoolClass')->where('teacher_id', $user->id)->where('session_id', $sessionId)->get();
            $isPrePrimary = function ($cls) {
                return (bool) PrePrimaryController::getPrePrimaryType(optional($cls)->class_name ?? '');
            };
            if ($cts->contains(fn ($ct) => !$isPrePrimary($ct->schoolClass))) {
                $mine[] = 'ct';
            }
            if ($cts->contains(fn ($ct) => $isPrePrimary($ct->schoolClass))) {
                $mine[] = 'preprimary';
            }
            $subjects = SubjectTeacher::with('schoolClass')->where('teacher_id', $user->id)->where('session_id', $sessionId)->get();
            if ($subjects->contains(fn ($st) => !$isPrePrimary($st->schoolClass))) {
                $mine[] = 'subject';
            }
            $mine[] = 'teacher';
        } elseif ($role === 'admin') {
            $mine = ['admin'];
        } else {
            $mine = ['student'];
        }

        // Open the tab that matters most to this user (or ?tab=…).
        $active = $request->query('tab');
        if (!$active || !isset($tabs[$active])) {
            $active = $mine[0] ?? 'start';
        }

        // "Open" buttons only where this user can actually use the page.
        $linkTabs = [
            'admin'   => ['start', 'admin', 'faq'],
            'teacher' => ['start', 'teacher', 'ct', 'subject', 'preprimary', 'faq'],
            'student' => ['start', 'student', 'faq'],
        ][$role];

        return view('help.index', [
            'tabs'     => $tabs,
            'active'   => $active,
            'mine'     => $mine,
            'role'     => $role,
            'linkTabs' => $linkTabs,
            'matrix'   => $role === 'student' ? [] : HelpContent::matrix(),
        ]);
    }

    /** URL for a feature's link, or null if it has none. */
    public static function linkUrl(?array $link): ?string
    {
        if (!$link) {
            return null;
        }
        if (isset($link['path'])) {
            return url($link['path']);
        }
        return route($link['route'], $link['params'] ?? []);
    }
}
