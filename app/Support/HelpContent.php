<?php

namespace App\Support;

/**
 * Content of the in-app Help page (/help).
 *
 * Each tab is a role (or a kind of teacher assignment); each tab has sections,
 * each section has features. A feature:
 *   title    — what it is called on screen
 *   where    — how to reach it from the left menu
 *   link     — ['route' => name, 'params' => [...]] or ['path' => 'url/path'],
 *              shown as an "Open" button to users whose role can use it
 *   summary  — one or two sentences: what it is for
 *   steps    — how to use it
 *   tips     — rules, gotchas, good to know
 *
 * When a feature changes, update its entry here — tests/Feature/HelpPageTest
 * checks that every link still points at a real page.
 */
class HelpContent
{
    /** Tabs in display order. `roles` = who sees the tab. */
    public static function tabs(): array
    {
        return [
            'start' => [
                'label' => 'Getting Started',
                'icon'  => 'bi-signpost-2',
                'roles' => ['admin', 'teacher', 'student'],
                'intro' => 'How the app is organised, what every user can do, and a few things that work the same on every page.',
                'sections' => self::start(),
            ],
            'admin' => [
                'label' => 'Admin',
                'icon'  => 'bi-shield-lock',
                'roles' => ['admin'],
                'intro' => 'The school office: people, admissions, fees, reports, academic setup and year-end. Admin can also view (and in most places correct) everything teachers enter.',
                'sections' => self::admin(),
            ],
            'teacher' => [
                'label' => 'All Teachers',
                'icon'  => 'bi-person-workspace',
                'roles' => ['admin', 'teacher'],
                'intro' => 'Features every teacher has, whatever classes or subjects they are assigned. What appears in your menu depends on your assignments for the current year — if something is missing, ask the admin to check Teachers → Class Assignments.',
                'sections' => self::teacher(),
            ],
            'ct' => [
                'label' => 'Class Teacher',
                'icon'  => 'bi-person-check',
                'roles' => ['admin', 'teacher'],
                'intro' => 'Extra responsibilities of a Class Teacher (CT) of Class 1–8. Pre-primary Class Teachers: see the Pre-Primary tab as well.',
                'sections' => self::classTeacher(),
            ],
            'subject' => [
                'label' => 'Subject Teacher',
                'icon'  => 'bi-book',
                'roles' => ['admin', 'teacher'],
                'intro' => 'For teachers assigned to teach a subject in Class 1–8 (including specialist subjects like PE and Agriculture).',
                'sections' => self::subjectTeacher(),
            ],
            'preprimary' => [
                'label' => 'Pre-Primary',
                'icon'  => 'bi-stars',
                'roles' => ['admin', 'teacher'],
                'intro' => 'For Class Teachers of Nursery, Lower KG and Upper KG. Pre-primary is assessed on skills (not marks) and planned with daily activity plans.',
                'sections' => self::prePrimary(),
            ],
            'student' => [
                'label' => 'Student',
                'icon'  => 'bi-mortarboard',
                'roles' => ['admin', 'student'],
                'intro' => 'What a student (or parent using the student login) can see.',
                'sections' => self::student(),
            ],
            'faq' => [
                'label' => 'FAQ',
                'icon'  => 'bi-question-circle',
                'roles' => ['admin', 'teacher', 'student'],
                'intro' => 'Common questions and what to do.',
                'sections' => self::faq(),
            ],
        ];
    }

    /** "Who can do what" overview, shown on the Getting Started tab. */
    public static function matrix(): array
    {
        // [feature, admin, class teacher, subject teacher, student]
        return [
            ['Dashboard with today\'s summary',            'All classes', 'Own class', 'Own periods', 'Own'],
            ['Attendance',                                 'Take / edit any day', 'Take; edit last 5 working days', '—', 'View own'],
            ['Students list & profiles',                   'All, add / edit', 'Own classes (view)', 'Own classes (view)', '—'],
            ['Timetable',                                  'All classes + school timings', 'Fill / edit own class', 'View own periods', 'View own class'],
            ['Marks (Class 1–8)',                          'View all, publish report cards', 'Review, remarks, print', 'Enter own subject', 'View when published'],
            ['Pre-primary skills & remarks',               'View all', 'Enter (pre-primary CT)', '—', 'View when published'],
            ['Learning Standard',                          'View all, add remarks', 'Own entries', 'Own entries', '—'],
            ['Lesson & Module Planning',                   'View all, add remarks', 'Own subjects', 'Own subjects', '—'],
            ['Pre-School daily plans',                     'View all', 'Pre-primary CT', '—', '—'],
            ['Diagnostic results',                         'View all', 'Own subjects', 'Own subjects', '—'],
            ['Events / activities',                        'All + report', 'Log own', 'Log own', '—'],
            ['Admissions, fees, reports, settings',        'Yes', '—', '—', '—'],
        ];
    }

    // ── Getting started ──────────────────────────────────────────────────

    private static function start(): array
    {
        return [
            [
                'title' => 'Finding your way around',
                'features' => [
                    [
                        'title'   => 'Dashboard',
                        'where'   => 'Left menu → Dashboard (the first page after login)',
                        'link'    => ['route' => 'home'],
                        'summary' => 'Your starting point. It shows what needs your attention today, and is different for each role.',
                        'steps'   => [
                            'Admin: student numbers, timetables not yet complete, classes with custom timings, the events calendar, notices and quick links.',
                            'Class Teacher: your class card (attendance today, days still to mark, timetable status, marks progress, subject teachers) and today\'s timetable.',
                            'Subject Teacher: your classes and subjects, and today\'s periods.',
                            'Student: attendance summary, today\'s timetable and school notices.',
                        ],
                        'tips'    => [
                            'Red or yellow messages on the dashboard are reminders (e.g. "Attendance not marked", "Timetable incomplete"). They never block anything — they disappear once the work is done.',
                        ],
                    ],
                    [
                        'title'   => 'The left menu',
                        'where'   => 'Left side of every page',
                        'summary' => 'Only shows what you can use. A teacher\'s menu depends on their assignments for the current year (Class Teacher, subject teacher, pre-primary).',
                        'steps'   => [
                            'Click a heading with a small arrow (e.g. Marks, Timetable, Events) to open its sub-menu.',
                            'On a small screen the menu shows only icons — hover or tap an icon.',
                        ],
                        'tips'    => [
                            'Something missing from your menu? Your assignment for this year may not be set. Ask the admin to check Teachers → Class Assignments.',
                        ],
                    ],
                    [
                        'title'   => 'Academic session (school year)',
                        'where'   => 'Top bar: "Current Academic Session 2026-2027"',
                        'summary' => 'Everything — classes, students, attendance, marks, fees — belongs to an academic session. The app always works in the current session unless the admin is browsing an older one.',
                        'tips'    => [
                            'If the top bar says "Browsing as Academic Session …", you are looking at an older year. Admin: use Settings → Return to Current Session.',
                        ],
                    ],
                    [
                        'title'   => 'Change your password / log out',
                        'where'   => 'Top-right: click your name',
                        'link'    => ['route' => 'password.edit'],
                        'summary' => 'Change your own password at any time. Use Logout on shared computers.',
                    ],
                    [
                        'title'   => 'This Help page',
                        'where'   => 'Left menu → Help, or the Help button on the dashboard',
                        'summary' => 'Tabs for each role, with the tab that matches you opened first. Type in the search box to find a feature by name.',
                        'tips'    => ['Print / Save as PDF prints the tabs you can see.'],
                    ],
                ],
            ],
            [
                'title' => 'Works the same on every page',
                'features' => [
                    [
                        'title'   => 'Auto-save and Restore (never lose what you typed)',
                        'where'   => 'Marks, remarks, skill grades, Learning Standard, Lesson Planning, Log Activity',
                        'summary' => 'While you type, your entries are kept on this device. If they never reach the server — connection dropped, login expired, tab closed, wrong link clicked — reopening the page shows a yellow "Unsaved entries found" message.',
                        'steps'   => [
                            'Click Restore to put your entries back, check them, then click Save as usual.',
                            'Click Discard if you don\'t want them.',
                        ],
                        'tips'    => [
                            'Unsaved entries are kept on the device where you typed them (marks started on a phone can only be restored on that phone).',
                            'If you try to leave a page with unsaved entries, the browser asks first.',
                            'While a page has unsaved entries your login is kept alive, so long marks entry doesn\'t time out.',
                        ],
                    ],
                    [
                        'title'   => '"Your login session expired"',
                        'where'   => 'Appears if a page was left open for a long time before saving',
                        'summary' => 'For safety you are logged out after a long idle time. Your entries are not lost.',
                        'steps'   => [
                            'Click "Go back to the page" and log in again if asked.',
                            'Click Restore on the yellow message, then Save.',
                        ],
                    ],
                    [
                        'title'   => 'Saving only once',
                        'where'   => 'All Save buttons',
                        'summary' => 'After you click Save the button shows "Saving…" and can\'t be clicked again, so a double-click never saves twice. Wait for the page to reload.',
                    ],
                    [
                        'title'   => 'Holidays and Special School Days',
                        'where'   => 'Set by the admin under Settings',
                        'summary' => 'Holidays and weekends are skipped by attendance reminders and the "last 5 working days" edit window. A Special School Day (e.g. a working Saturday) counts as a working day.',
                    ],
                ],
            ],
        ];
    }

    // ── Admin ────────────────────────────────────────────────────────────

    private static function admin(): array
    {
        return [
            [
                'title' => 'People',
                'features' => [
                    [
                        'title'   => 'Teachers',
                        'where'   => 'Teachers → All Teachers / Add Teacher',
                        'link'    => ['route' => 'teacher.list.show'],
                        'summary' => 'Create and edit teacher accounts (name, contact, login email and password).',
                        'tips'    => ['A new teacher sees almost nothing until they are given a class or subject in Class Assignments.'],
                    ],
                    [
                        'title'   => 'Class Assignments (who teaches what)',
                        'where'   => 'Teachers → Class Assignments',
                        'link'    => ['route' => 'academics.teacher-assignments'],
                        'summary' => 'Assign one Class Teacher per class/section and the subject teachers for each subject. This drives each teacher\'s menu, dashboard, attendance, marks and timetable access.',
                        'steps'   => [
                            'Class Teachers: pick the class, section and teacher.',
                            'Subject Teachers: pick the teacher, class/section and the subjects they teach.',
                        ],
                        'tips'    => [
                            'Assignments are per academic year and are not copied to a new session — reassign after promoting students.',
                            'A class with no Class Teacher shows "No Class Teacher" on the admin dashboard.',
                        ],
                    ],
                    [
                        'title'   => 'Admissions',
                        'where'   => 'Admissions → All Admissions / New Inquiry / Cancelled',
                        'link'    => ['route' => 'admissions.index'],
                        'summary' => 'Track a child from first inquiry to confirmed admission.',
                        'steps'   => [
                            'New Inquiry: fill in the child\'s and parents\' details (use sibling search to copy family details).',
                            'Open the admission to tick documents received, set the fee category (General, RTE, COC, discount) and any fee override.',
                            'Confirm: this creates the student account and places the child in the class. Missing details or documents are listed — you can still confirm and collect them later.',
                            'Cancel: archives the inquiry (see Cancelled).',
                        ],
                        'tips'    => ['Download the blank inquiry form from the admissions list for parents to fill by hand.'],
                    ],
                    [
                        'title'   => 'Import Students',
                        'where'   => 'Admissions → Import Students',
                        'link'    => ['route' => 'import.students'],
                        'summary' => 'Add many students at once from Excel.',
                        'steps'   => ['Download the official template.', 'Fill it in (one row per student) and upload.', 'Check the preview — rows with errors are shown — then confirm.'],
                        'tips'    => ['Only the official template is accepted.'],
                    ],
                    [
                        'title'   => 'Students',
                        'where'   => 'Students → All Students',
                        'link'    => ['route' => 'student.list.show'],
                        'summary' => 'Search and filter students by class; open a profile to edit details, see attendance, fees and history.',
                    ],
                    [
                        'title'   => 'Counselling',
                        'where'   => 'Students → Counselling / Counselling Report',
                        'link'    => ['route' => 'counselling.index'],
                        'summary' => 'Keep a private record of students receiving counselling: reason, dated session notes, and when counselling ended.',
                        'steps'   => ['Search a student and add them with a reason.', 'Add a remark after each session.', 'Mark as ended when done — it moves to past records.'],
                        'tips'    => ['The report shows active and closed cases and can be downloaded as PDF.'],
                    ],
                    [
                        'title'   => 'Student Exits',
                        'where'   => 'Exit Formalities → Student Exits',
                        'link'    => ['route' => 'exits.index'],
                        'summary' => 'Record a student leaving the school, with the parent\'s exit feedback (reason for leaving, likes, dislikes, suggestions).',
                        'tips'    => [
                            'Marking a student as exited removes them from the active student list.',
                            'Genuine exits count as attrition in reports. Use "Correction" for a confirmed admission that was a mistake (duplicate, wrong record) — it doesn\'t count as an exit.',
                            'Fee dues can still be recorded for an exited student until a Leaving Certificate is issued.',
                        ],
                    ],
                    [
                        'title'   => 'Leaving Certificates',
                        'where'   => 'Exit Formalities → Leaving Certificates',
                        'link'    => ['route' => 'lc.index'],
                        'summary' => 'Issue and print a Leaving Certificate (LC) as PDF.',
                        'tips'    => ['The LC number is permanent once issued, and the student\'s fee record is closed.'],
                    ],
                ],
            ],
            [
                'title' => 'Finance',
                'features' => [
                    [
                        'title'   => 'Collect Fee',
                        'where'   => 'Fees → Collect Fee',
                        'link'    => ['route' => 'fees.collect'],
                        'summary' => 'Record a payment and print a receipt (challan).',
                        'steps'   => [
                            'Type the student\'s name and open them — the ledger shows fees due, paid and balance.',
                            'Click to record a payment: choose School Fee or Misc items (uniform, stationery…), the amount, date and mode (Cash, QR/UPI, Cheque).',
                            'Save, then print or download the receipt.',
                        ],
                    ],
                    [
                        'title'   => 'Fee Structures',
                        'where'   => 'Fees → Fee Structures / Import Fee Structure / Fee Overview',
                        'link'    => ['route' => 'fee-structures.index'],
                        'summary' => 'The fee for each class and category for the year. Students\' dues are calculated from it.',
                        'steps'   => ['Add or edit per class, or import all at once from the Excel template.', 'Fee Overview gives a print-ready summary of all classes and categories.'],
                        'tips'    => ['A "!" next to Fees in the menu means no fee structure exists yet for the current session — set it up first.'],
                    ],
                    [
                        'title'   => 'Category Receipts (RTE / COC)',
                        'where'   => 'Fees → Category Receipts',
                        'link'    => ['route' => 'fees.categoryReceipts'],
                        'summary' => 'Record lump-sum reimbursements received from the Government (RTE) and COC, which cover those students\' fees.',
                    ],
                    [
                        'title'   => 'Reports',
                        'where'   => 'Reports',
                        'link'    => ['route' => 'reports.fees.defaulters'],
                        'summary' => 'Most reports can be filtered and downloaded as PDF.',
                        'steps'   => [
                            'Admissions — all inquiries with status and class.',
                            'Student Info — pick the fields you need and download.',
                            'Class Strength — headcount per class and section.',
                            'Special Categories — RTE, COC and discount students.',
                            'Collection Report — fees collected in a date range.',
                            'Defaulters — students with an outstanding balance.',
                            'Carried Forward — unpaid fees brought over from a previous year.',
                            'Category Summary — collection by category (General, RTE, COC).',
                            'Misc Sales — uniform, stationery and other items sold.',
                        ],
                    ],
                ],
            ],
            [
                'title' => 'Academic',
                'features' => [
                    [
                        'title'   => 'Classes and Sections',
                        'where'   => 'Classes',
                        'link'    => ['path' => 'classes'],
                        'summary' => 'Classes (Nursery to Class 8) and their sections for the current session.',
                    ],
                    [
                        'title'   => 'Subjects',
                        'where'   => 'Marks & Assessment → Subjects',
                        'link'    => ['route' => 'subjects.index'],
                        'summary' => 'Which subjects exist, which classes each is taught in, and how it is assessed: Marks (internal + written), Grade Only (Library, Computer, Tabla…), or component marks (PE, Agriculture).',
                        'tips'    => ['Pre-primary classes are assessed on skills and are skipped here.'],
                    ],
                    [
                        'title'   => 'Marks Review and publishing report cards',
                        'where'   => 'Marks & Assessment → Marks Review',
                        'link'    => ['route' => 'marks.review'],
                        'summary' => 'Pick a class to see which subjects are complete for each term, check marks, and print report cards.',
                        'steps'   => ['When a term\'s marks are final, click Publish for that term — students can then see their marks under My Marks.', 'Unpublish to hide them again.'],
                        'tips'    => ['Admin can view marks but only the assigned subject teacher can enter them.'],
                    ],
                    [
                        'title'   => 'Pre-Primary Entry (view)',
                        'where'   => 'Marks & Assessment → Pre-Primary Entry',
                        'link'    => ['route' => 'preprimary.entry'],
                        'summary' => 'View skill grades entered by pre-primary Class Teachers and print report cards.',
                    ],
                    [
                        'title'   => 'Learning Standard, Lesson & Module Planning, Pre-School Plans, Diagnostic Results',
                        'where'   => 'Academic section of the menu',
                        'link'    => ['route' => 'lesson-plans.index'],
                        'summary' => 'See everything teachers have entered, filter by class/subject/teacher, add remarks for the teacher, and print. Details of each are in the teacher tabs.',
                    ],
                    [
                        'title'   => 'Timetable and school timings',
                        'where'   => 'Communication → Timetable',
                        'link'    => ['route' => 'timetable.edit'],
                        'summary' => 'All classes follow the school default timings. Admin edits the default timings (every class on the default updates together) and can fill or edit any class\'s timetable.',
                        'tips'    => [
                            'A Class 1–8 teacher may switch their class to custom timings but must give a reason; these appear on the dashboard under "Classes 1–8 with custom timings". Pre-primary can set their own timings without a reason.',
                            '"Timetables not complete" on the dashboard lists classes where any teaching period still has no subject.',
                        ],
                    ],
                ],
            ],
            [
                'title' => 'Communication',
                'features' => [
                    [
                        'title'   => 'Notices',
                        'where'   => 'Communication → Notice',
                        'link'    => ['route' => 'notice.create'],
                        'summary' => 'Post a notice. Notices appear on teacher and student dashboards.',
                    ],
                    [
                        'title'   => 'Events and Event Report',
                        'where'   => 'Communication → Events / Event Report',
                        'link'    => ['route' => 'events.report'],
                        'summary' => 'The school calendar of activities logged by teachers and admin. The Event Report lists all activities with filters and a PDF download.',
                        'tips'    => ['Activities ticked "Publish to school calendar" are visible to all teachers and students.'],
                    ],
                    [
                        'title'   => 'Syllabus',
                        'where'   => 'Communication → Syllabus',
                        'link'    => ['route' => 'class.syllabus.create'],
                        'summary' => 'Upload a syllabus file (with a name) for a class.',
                    ],
                ],
            ],
            [
                'title' => 'Settings and year-end',
                'features' => [
                    [
                        'title'   => 'Academic Setup',
                        'where'   => 'Settings → Academic Setup',
                        'link'    => ['path' => 'academics/settings'],
                        'summary' => 'Create the next academic session, set session start/end dates, copy last year\'s classes, sections, subjects and fee structures into the new session, and browse an older session.',
                        'tips'    => [
                            'Before a new session can be created, every outstanding fee balance must be settled on the Year-End screen (waived, paid offline, carried forward, or other, with a remark). RTE/COC fees covered by category receipts are excluded.',
                            'Teacher assignments are not copied — reassign after promotions.',
                        ],
                    ],
                    [
                        'title'   => 'Promotions',
                        'where'   => 'Settings → Promotions',
                        'link'    => ['route' => 'promotions.index'],
                        'summary' => 'Move students into next year\'s classes after the new session is created.',
                        'steps'   => ['Pick a class.', 'Choose the target class and section; untick students who are repeating and give them a class.', 'Use Graduate All for a passing-out class.'],
                        'tips'    => ['A "!" next to Settings means some students have not been promoted yet.'],
                    ],
                    [
                        'title'   => 'Holidays',
                        'where'   => 'Settings → Holidays',
                        'link'    => ['route' => 'holidays.index'],
                        'summary' => 'Add one day or a date range (e.g. Diwali vacation). Holidays show on the calendar and are skipped by attendance.',
                    ],
                    [
                        'title'   => 'Special School Days',
                        'where'   => 'Settings → Special School Days',
                        'link'    => ['route' => 'special-school-days.index'],
                        'summary' => 'Mark a weekend or holiday as a working day (e.g. a make-up Saturday) so attendance can be taken and it counts as a working day.',
                    ],
                    [
                        'title'   => 'Admin can correct attendance',
                        'where'   => 'Attendance (from a class or student page)',
                        'summary' => 'Admin can take or edit attendance for any past date, for example when the Class Teacher was absent. Teachers are limited to the last 5 working days.',
                    ],
                ],
            ],
        ];
    }

    // ── All teachers ─────────────────────────────────────────────────────

    private static function teacher(): array
    {
        return [
            [
                'title' => 'Everyday',
                'features' => [
                    [
                        'title'   => 'Students',
                        'where'   => 'Students',
                        'link'    => ['route' => 'student.list.show'],
                        'summary' => 'Students of the classes you teach (as Class Teacher or subject teacher). Open a profile to see details and attendance.',
                    ],
                    [
                        'title'   => 'My Timetable',
                        'where'   => 'Timetable → My Timetable',
                        'link'    => ['route' => 'timetable.teacher'],
                        'summary' => 'Your periods for the whole week across all your classes. Today\'s periods are also on your dashboard.',
                    ],
                    [
                        'title'   => 'Log Activity (Events)',
                        'where'   => 'Events → Log Activity / My Activities',
                        'link'    => ['route' => 'events.show'],
                        'summary' => 'Record activities and events: name, grade, date, description, purpose, place, duration, attendees, DGS core values, photo link and remarks.',
                        'steps'   => [
                            'Click Log Activity (or click a date on the calendar), fill in the details and click Save Activity.',
                            'Tick "Publish to school calendar" to show it to all teachers and students.',
                            'My Activities lists what you have logged, with PDF download.',
                        ],
                        'tips'    => [
                            'The box doesn\'t close if you click outside it by mistake; use Cancel. What you typed is kept until it is saved.',
                            'You can delete your own activities; admin can delete any.',
                        ],
                    ],
                ],
            ],
            [
                'title' => 'Planning',
                'features' => [
                    [
                        'title'   => 'Learning Standard',
                        'where'   => 'Learning Standard',
                        'link'    => ['route' => 'lesson-plans.index'],
                        'summary' => 'A month-by-month plan of chapters for each subject you teach: month, days allocated, chapter number and name, learning standards / outcome, and status (Planned or Completed).',
                        'steps'   => ['Pick your class and subject, click Add.', 'Update the status as you teach.', 'Admin can add a remark; it shows on your entry.'],
                        'tips'    => ['Can be written in English, Hindi or Marathi. Print gives a clean copy.'],
                    ],
                    [
                        'title'   => 'Lesson & Module Planning (Class 1–8 and specialist subjects)',
                        'where'   => 'Lesson & Module Planning',
                        'link'    => ['route' => 'lesson-planning.index'],
                        'summary' => 'Detailed planning per subject. A Module covers a topic or chapter (learning outcome, assessment, rubric, objectives, flow of days, materials). A Lesson Plan is for one period (hook, teach, guided and independent practice, closure, homework…).',
                        'steps'   => [
                            'Add a Module, then add Lesson Plans (optionally linked to the module).',
                            'Give each lesson its scheduled teaching date, or link it to a timetable period.',
                            'Mark a lesson complete after teaching it.',
                        ],
                        'tips'    => [
                            'Agriculture and Sports have their own simpler forms.',
                            'A pre-primary Class Teacher sees the plans of specialist teachers for their class (read-only); their own planning is in Pre-School Plan and Learning Standard.',
                        ],
                    ],
                    [
                        'title'   => 'Diagnostic Results',
                        'where'   => 'Diagnostic Results',
                        'link'    => ['route' => 'diagnostics.index'],
                        'summary' => 'Enter results for your subjects per assessment: Diagnostic Test, Unit Tests 1–4, First Term, Second Term.',
                        'steps'   => ['Pick the class, subject and assessment.', 'Enter each student\'s result and save.'],
                    ],
                ],
            ],
        ];
    }

    // ── Class Teacher ────────────────────────────────────────────────────

    private static function classTeacher(): array
    {
        return [
            [
                'title' => 'Your class',
                'features' => [
                    [
                        'title'   => 'Take and edit attendance',
                        'where'   => 'Attendance, or the "Take / Edit Attendance" button on your dashboard',
                        'link'    => ['route' => 'attendance.index'],
                        'summary' => 'Mark each student Present or Absent once a day.',
                        'steps'   => [
                            'Open Attendance for your class — today is selected.',
                            'Everyone is ticked Present by default — untick the students who are absent and click Save.',
                            'To correct a day, click its date chip at the top (days already marked show a tick), change and Save again.',
                        ],
                        'tips'    => [
                            'You can take or correct attendance for the last 5 working days (holidays and weekends are skipped). Older days: ask the admin.',
                            'Your dashboard lists recent working days that are still unmarked — click a date to mark it.',
                            'No attendance on weekends and holidays unless the admin has made it a Special School Day.',
                        ],
                    ],
                    [
                        'title'   => 'Fill in your class timetable',
                        'where'   => 'Timetable → Enter Timetable',
                        'link'    => ['route' => 'timetable.edit'],
                        'summary' => 'Choose a subject for every teaching period, Monday to Friday. Periods marked "No subject" (Break, Assembly, Wind-up) are skipped.',
                        'steps'   => [
                            'Step 1 shows your class\'s timings — normally the school default timings.',
                            'Step 2: pick a day tab and choose the subject for each period, then Save. The tab shows how many periods are filled.',
                        ],
                        'tips'    => [
                            'Your dashboard shows "Timetable not filled / incomplete" until every teaching period has a subject. It is only a reminder.',
                            'Need different timings? Click "Use different timings for this class" and give a reason (required for Class 1–8; shown to the admin). Changes then affect only your class. "Go back to school default timings" undoes it and keeps the subjects.',
                            '"Same timings as another class?" copies another class\'s timings.',
                        ],
                    ],
                    [
                        'title'   => 'Marks Review and report cards',
                        'where'   => 'Marks → Marks Review',
                        'link'    => ['route' => 'marks.review'],
                        'summary' => 'See, for each subject and term, whether the subject teacher has finished entering marks, and view the marks (read-only).',
                        'steps'   => ['Print one student\'s report card or the whole class from here (also in Quick Links on your dashboard).'],
                        'tips'    => ['Students see marks only after the admin publishes the term.'],
                    ],
                    [
                        'title'   => 'Descriptive remarks',
                        'where'   => 'Marks → Marks Review → Remarks',
                        'link'    => ['route' => 'marks.observations'],
                        'summary' => 'Write a descriptive remark for each student for the term; it prints on the report card.',
                        'tips'    => ['Type **word** to make a word bold. Entries are auto-saved on your device until you click Save.'],
                    ],
                    [
                        'title'   => 'Your class card on the dashboard',
                        'where'   => 'Dashboard',
                        'link'    => ['route' => 'home'],
                        'summary' => 'Students in your class (boys/girls), attendance today, unmarked days, timetable status, marks progress and the list of subject teachers for your class.',
                    ],
                ],
            ],
        ];
    }

    // ── Subject teacher ──────────────────────────────────────────────────

    private static function subjectTeacher(): array
    {
        return [
            [
                'title' => 'Marks',
                'features' => [
                    [
                        'title'   => 'Enter Marks',
                        'where'   => 'Marks → Enter Marks',
                        'link'    => ['route' => 'marks.index'],
                        'summary' => 'Enter Term 1 and Term 2 marks for the subjects you are assigned. Only the assigned subject teacher can enter marks; the Class Teacher and admin can view them.',
                        'steps'   => [
                            'Pick the subject, class and term.',
                            'Enter the exam dates once (they apply to all students).',
                            'Marks subjects: enter each component (internal: oral, activity, test, homework; written: oral, activity, writing). Internal, written, total and grade are calculated automatically.',
                            'Grade Only subjects: choose the grade. PE / Agriculture: enter each component and an optional remark.',
                            'Tick AB under a mark if the student was absent for that component. Click Save Marks.',
                        ],
                        'tips'    => [
                            'You can save part-way and come back; a mark box with a yellow border is still empty for a student who has other marks.',
                            'Typing a number above the maximum is corrected to the maximum.',
                            'To remove marks entered for the wrong student, clear the whole row (and untick AB) and save — the student goes back to "not entered". Clearing an exam date removes it.',
                            'Entries are auto-saved on your device until you click Save.',
                        ],
                    ],
                    [
                        'title'   => 'Grades',
                        'where'   => 'Calculated automatically',
                        'summary' => 'A1 91–100%, A2 81–90, B1 71–80, B2 61–70, C1 51–60, C2 41–50, D 33–40, E below 33.',
                    ],
                ],
            ],
            [
                'title' => 'Also for subject teachers',
                'features' => [
                    [
                        'title'   => 'Learning Standard, Lesson Planning, Diagnostic Results',
                        'where'   => 'See the All Teachers tab',
                        'summary' => 'Plan and record each subject you teach. Each is per class and subject.',
                    ],
                    [
                        'title'   => 'Your periods',
                        'where'   => 'Timetable → My Timetable, and your dashboard',
                        'link'    => ['route' => 'timetable.teacher'],
                        'summary' => 'Your periods come from the timetables that Class Teachers fill in. If a period is missing or wrong, ask that class\'s Class Teacher.',
                    ],
                ],
            ],
        ];
    }

    // ── Pre-primary ──────────────────────────────────────────────────────

    private static function prePrimary(): array
    {
        return [
            [
                'title' => 'Assessment',
                'features' => [
                    [
                        'title'   => 'Skill Entry',
                        'where'   => 'Marks → Skill Entry',
                        'link'    => ['route' => 'preprimary.entry'],
                        'summary' => 'Grade each child on each skill for Term 1 and Term 2: E, S, I or D.',
                        'steps'   => ['Pick the term.', 'Choose a grade for each skill and child (10 children per page).', 'Click Save Grades on each page — it saves only that page.'],
                        'tips'    => ['After saving you stay on the same page of children.', 'Entries are auto-saved on your device until you click Save.'],
                    ],
                    [
                        'title'   => 'Remarks',
                        'where'   => 'Marks → Remarks',
                        'link'    => ['route' => 'preprimary.narratives'],
                        'summary' => 'For each child: Does well in, Needs to improve in, and Observations / Remarks. These print on the report card.',
                    ],
                    [
                        'title'   => 'Print report cards',
                        'where'   => 'Skill Entry page → Print',
                        'summary' => 'Print one child\'s report card or the whole class.',
                    ],
                ],
            ],
            [
                'title' => 'Planning and class work',
                'features' => [
                    [
                        'title'   => 'Pre-School Plan (daily plans)',
                        'where'   => 'Pre-School Plan',
                        'link'    => ['route' => 'preschool-plans.index'],
                        'summary' => 'Daily activity plans for your class: date, and for each activity its name, material, objective, what was actually taught, and assessment.',
                        'tips'    => ['Admin can view all plans. Each plan can be printed.'],
                    ],
                    [
                        'title'   => 'Attendance and timetable',
                        'where'   => 'See the Class Teacher tab',
                        'summary' => 'Same as Class 1–8 Class Teachers, except pre-primary classes may set their own timings without giving a reason.',
                    ],
                    [
                        'title'   => 'Specialist teachers\' plans',
                        'where'   => 'Lesson & Module Planning',
                        'link'    => ['route' => 'lesson-planning.index'],
                        'summary' => 'Read-only view of plans written by specialist subject teachers (e.g. PE) for your class.',
                    ],
                ],
            ],
        ];
    }

    // ── Student ──────────────────────────────────────────────────────────

    private static function student(): array
    {
        return [
            [
                'title' => 'What students can see',
                'features' => [
                    [
                        'title'   => 'Dashboard',
                        'where'   => 'Dashboard',
                        'link'    => ['route' => 'home'],
                        'summary' => 'Attendance summary, today\'s timetable and school notices.',
                    ],
                    [
                        'title'   => 'Attendance',
                        'where'   => 'Attendance',
                        'summary' => 'Day-by-day attendance for the year, as marked by the Class Teacher.',
                    ],
                    [
                        'title'   => 'Timetable',
                        'where'   => 'Timetable',
                        'link'    => ['route' => 'timetable.student'],
                        'summary' => 'The class timetable for the week.',
                    ],
                    [
                        'title'   => 'My Marks (report card)',
                        'where'   => 'My Marks',
                        'link'    => ['route' => 'marks.reportCard'],
                        'summary' => 'Marks, grades and remarks for each term — visible only after the school publishes that term\'s report cards.',
                    ],
                ],
            ],
        ];
    }

    // ── FAQ ──────────────────────────────────────────────────────────────

    private static function faq(): array
    {
        return [
            [
                'title' => 'Common questions',
                'features' => [
                    [
                        'title'   => 'I can\'t see a menu item another teacher has.',
                        'summary' => 'Menus follow your assignments for the current year. Ask the admin to check Teachers → Class Assignments (Class Teacher and subjects).',
                        'roles'   => ['admin', 'teacher'],
                    ],
                    [
                        'title'   => 'I can\'t edit attendance for an older day.',
                        'summary' => 'Class Teachers can correct the last 5 working days. For older days, ask the admin — admin can edit any day.',
                        'roles'   => ['admin', 'teacher'],
                    ],
                    [
                        'title'   => 'My internet went off while saving. Did I lose my entries?',
                        'summary' => 'No. Open the same page again on the same device and click Restore on the yellow message, then Save.',
                        'roles'   => ['admin', 'teacher'],
                    ],
                    [
                        'title'   => 'The page says "Your login session expired".',
                        'summary' => 'Click "Go back to the page", log in again, click Restore, then Save.',
                    ],
                    [
                        'title'   => 'I entered marks for the wrong student.',
                        'summary' => 'Correct the marks and save. To remove them completely, clear every box in that student\'s row (and untick AB) and save.',
                        'roles'   => ['admin', 'teacher'],
                    ],
                    [
                        'title'   => 'Why can\'t I enter marks for my class?',
                        'summary' => 'Marks are entered by the subject teacher of each subject. A Class Teacher can view them in Marks Review and write remarks.',
                        'roles'   => ['admin', 'teacher'],
                    ],
                    [
                        'title'   => 'A period in my timetable is wrong.',
                        'summary' => 'Timetables are filled in by each class\'s Class Teacher (or the admin). Ask the Class Teacher of that class to correct it.',
                        'roles'   => ['admin', 'teacher'],
                    ],
                    [
                        'title'   => 'I can\'t see my marks.',
                        'summary' => 'Marks are visible only after the school publishes the term\'s report cards.',
                        'roles'   => ['admin', 'student'],
                    ],
                    [
                        'title'   => 'I forgot my password.',
                        'summary' => 'Ask the school office (admin) to reset it, then change it yourself from your name (top-right) → Change Password.',
                    ],
                ],
            ],
        ];
    }

    /**
     * Tabs visible to a role, with FAQ entries filtered by role too.
     */
    public static function forRole(string $role): array
    {
        $tabs = [];
        foreach (self::tabs() as $key => $tab) {
            if (!in_array($role, $tab['roles'], true)) {
                continue;
            }
            foreach ($tab['sections'] as $si => $section) {
                $tab['sections'][$si]['features'] = array_values(array_filter($section['features'], function ($f) use ($role) {
                    return empty($f['roles']) || in_array($role, $f['roles'], true);
                }));
            }
            $tabs[$key] = $tab;
        }
        return $tabs;
    }
}
