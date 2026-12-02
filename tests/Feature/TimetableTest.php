<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Routine;
use App\Models\Promotion;
use App\Models\TimetablePeriod;
use App\Support\ClassTimetable;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Per-class timetable periods: every class-section owns its periods, Admin
 * edits any class + the school default, a Class Teacher edits only their own
 * class — and changing one class can never move, hide or delete another's.
 */
class TimetableTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;
    protected $ct3;        // CT of Class 3 A
    protected $ct4;        // CT of Class 4 A
    protected $subjectTeacher;
    protected $student3;
    protected $sessionId;
    protected $class3; protected $sec3;
    protected $class4; protected $sec4;
    protected $maths3; protected $english3; protected $maths4;
    protected $mathsSubjectId;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:00:00')); // Wednesday

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        foreach (['view attendances', 'view users'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        foreach (['admin', 'teacher', 'student'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        Role::findByName('admin', 'web')->syncPermissions(Permission::all());

        $this->sessionId = DB::table('school_sessions')->insertGetId(['session_name' => '2026-2027', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('academic_settings')->insert(['attendance_type' => 'section', 'created_at' => now(), 'updated_at' => now()]);

        [$this->class3, $this->sec3] = $this->makeClass('Class 3');
        [$this->class4, $this->sec4] = $this->makeClass('Class 4');

        $this->mathsSubjectId = DB::table('subjects')->insertGetId(['name' => 'Mathematics', 'created_at' => now(), 'updated_at' => now()]);
        $englishId = DB::table('subjects')->insertGetId(['name' => 'English', 'created_at' => now(), 'updated_at' => now()]);
        $this->maths3   = $this->classSubject($this->class3, $this->mathsSubjectId);
        $this->english3 = $this->classSubject($this->class3, $englishId);
        $this->maths4   = $this->classSubject($this->class4, $this->mathsSubjectId);

        $this->admin = $this->makeUser('admin');
        $this->ct3 = $this->makeUser('teacher');
        $this->ct4 = $this->makeUser('teacher');
        $this->subjectTeacher = $this->makeUser('teacher');
        foreach ([[$this->ct3, $this->class3, $this->sec3], [$this->ct4, $this->class4, $this->sec4]] as [$t, $c, $s]) {
            DB::table('class_teachers')->insert(['teacher_id' => $t->id, 'class_id' => $c, 'section_id' => $s,
                'session_id' => $this->sessionId, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->student3 = $this->makeUser('student');
        Promotion::create(['student_id' => $this->student3->id, 'session_id' => $this->sessionId,
            'class_id' => $this->class3, 'section_id' => $this->sec3, 'id_card_number' => 'S-1']);

        // Known school default template: P1, P2, Break, P3
        DB::table('timetable_periods')->delete();
        $this->schoolPeriod('Period 1', '09:00', '09:40', 1);
        $this->schoolPeriod('Period 2', '09:40', '10:20', 2);
        $this->schoolPeriod('Break',    '10:20', '10:40', 3, true);
        $this->schoolPeriod('Period 3', '10:40', '11:20', 4);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── helpers ───────────────────────────────────────────────────────────

    private function makeClass(string $name): array
    {
        $c = DB::table('school_classes')->insertGetId(['class_name' => $name, 'session_id' => $this->sessionId, 'created_at' => now(), 'updated_at' => now()]);
        $s = DB::table('sections')->insertGetId(['section_name' => 'A', 'room_no' => '1', 'class_id' => $c, 'session_id' => $this->sessionId, 'created_at' => now(), 'updated_at' => now()]);
        return [$c, $s];
    }

    private function classSubject($classId, $subjectId): int
    {
        return DB::table('class_subjects')->insertGetId(['class_id' => $classId, 'subject_id' => $subjectId, 'session_id' => $this->sessionId, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function makeUser(string $role): User
    {
        $u = User::factory()->create(['role' => $role, 'password' => Hash::make('password')]);
        $u->assignRole($role);
        return $u;
    }

    private function schoolPeriod($label, $start, $end, $sort, $break = false, $weekday = 0): int
    {
        return DB::table('timetable_periods')->insertGetId([
            'label' => $label, 'start_time' => $start, 'end_time' => $end, 'sort_order' => $sort,
            'is_break' => $break, 'weekday' => $weekday, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function slot($classId, $sectionId, $weekday, $periodId, $classSubjectId): int
    {
        return DB::table('routines')->insertGetId([
            'class_id' => $classId, 'section_id' => $sectionId, 'session_id' => $this->sessionId,
            'weekday' => $weekday, 'period_id' => $periodId, 'course_id' => $classSubjectId,
            'start' => '', 'end' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function periods($classId, $sectionId, $weekday = 0)
    {
        return ClassTimetable::classSet($classId, $sectionId, $this->sessionId, $weekday);
    }

    private function editUrl($classId = null, $sectionId = null): string
    {
        return '/timetable/edit' . ($classId ? "?class_id=$classId&section_id=$sectionId" : '');
    }

    /** Visible subject per [weekday][sort_order] for a class, as the pages see it. */
    private function visible($classId, $sectionId): array
    {
        $out = [];
        foreach (array_keys(ClassTimetable::DAYS) as $d) {
            $ids = ClassTimetable::periodsForDay($classId, $sectionId, $this->sessionId, $d)->keyBy('id');
            foreach (Routine::where('class_id', $classId)->where('section_id', $sectionId)->where('weekday', $d)->get() as $r) {
                if (isset($ids[$r->period_id])) {
                    $out[$d][$ids[$r->period_id]->sort_order] = (int) $r->course_id;
                }
            }
        }
        return $out;
    }

    // ══ 1. Migration / first-use copy of the shared schedule ═════════════

    /** @test */
    public function materialize_gives_each_class_its_own_periods_and_keeps_every_slot()
    {
        $p1 = TimetablePeriod::schoolTemplate()->where('sort_order', 1)->value('id');
        $p3 = TimetablePeriod::schoolTemplate()->where('sort_order', 4)->value('id');
        $this->slot($this->class3, $this->sec3, 3, $p1, $this->maths3);
        $this->slot($this->class4, $this->sec4, 3, $p3, $this->maths4);
        $before3 = $this->visible($this->class3, $this->sec3);
        $before4 = $this->visible($this->class4, $this->sec4);

        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);
        ClassTimetable::materialize($this->class4, $this->sec4, $this->sessionId);

        $this->assertCount(4, $this->periods($this->class3, $this->sec3));
        $this->assertCount(4, $this->periods($this->class4, $this->sec4));
        $this->assertSame($before3, $this->visible($this->class3, $this->sec3));
        $this->assertSame($before4, $this->visible($this->class4, $this->sec4));
        // every slot now points at a period owned by its own class
        foreach (Routine::with('period')->get() as $r) {
            $this->assertSame((int) $r->class_id, (int) $r->period->class_id);
        }
    }

    /** @test */
    public function materialize_restores_slots_hidden_by_an_old_school_wide_day_customisation()
    {
        // Class 3's Wednesday saved on the every-day periods …
        $p1 = TimetablePeriod::schoolTemplate()->where('weekday', 0)->where('sort_order', 1)->value('id');
        $this->slot($this->class3, $this->sec3, 3, $p1, $this->maths3);
        // … then someone "customised Wednesday" school-wide (identical copy) → the slot vanished.
        foreach (TimetablePeriod::schoolTemplate()->where('weekday', 0)->get() as $p) {
            $this->schoolPeriod($p->label, $p->start_time, $p->end_time, $p->sort_order, $p->is_break, 3);
        }
        $this->assertSame([], $this->visible($this->class3, $this->sec3), 'precondition: slot hidden');

        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);

        $this->assertSame([3 => [1 => $this->maths3]], $this->visible($this->class3, $this->sec3));
    }

    /** @test */
    public function materialize_keeps_a_genuinely_different_school_day_as_the_classs_own_day()
    {
        // School Friday is a half day: only Period 1 & 2, different times.
        $f1 = $this->schoolPeriod('Period 1', '08:00', '08:30', 1, false, 5);
        $this->schoolPeriod('Period 2', '08:30', '09:00', 2, false, 5);
        $this->slot($this->class3, $this->sec3, 5, $f1, $this->english3);

        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);

        $friday = $this->periods($this->class3, $this->sec3, 5);
        $this->assertSame(['08:00', '08:30'], $friday->pluck('start_time')->all());
        $this->assertSame([5 => [1 => $this->english3]], $this->visible($this->class3, $this->sec3));
    }

    /** @test */
    public function opening_a_class_in_the_editor_gives_it_its_own_copy()
    {
        $this->assertFalse(ClassTimetable::hasOwnPeriods($this->class4, $this->sec4, $this->sessionId));
        $this->actingAs($this->admin)->get($this->editUrl($this->class4, $this->sec4))->assertOk();
        $this->assertCount(4, $this->periods($this->class4, $this->sec4));
    }

    // ══ 2. Access: Admin all classes, CT own class only ══════════════════

    /** @test */
    public function admin_sees_every_class_in_the_list_and_the_school_default()
    {
        $res = $this->actingAs($this->admin)->get($this->editUrl())->assertOk();
        $this->assertCount(2, $res->viewData('overview'));
        $res->assertSee('All class timetables')->assertSee('Class 3')->assertSee('Class 4')
            ->assertSee('School default period schedule');
    }

    /** @test */
    public function ct_lands_directly_on_their_own_class_and_cannot_see_school_default()
    {
        $res = $this->actingAs($this->ct3)->get($this->editUrl())->assertOk();
        $this->assertEquals($this->class3, $res->viewData('class_id'));
        $this->assertCount(1, $res->viewData('overview'));
        $res->assertDontSee('School default period schedule');
    }

    /** @test */
    public function ct_who_teaches_two_classes_gets_both_in_the_list()
    {
        DB::table('class_teachers')->where('teacher_id', $this->ct4->id)->update(['teacher_id' => $this->ct3->id]);
        $res = $this->actingAs($this->ct3)->get($this->editUrl())->assertOk();
        $this->assertCount(2, $res->viewData('overview'));
        $this->assertNull($res->viewData('class_id'));
    }

    /** @test */
    public function ct_cannot_open_or_save_another_classs_timetable()
    {
        $this->actingAs($this->ct3)->get($this->editUrl($this->class4, $this->sec4))->assertStatus(403);
        $this->actingAs($this->ct3)->post('/timetable/save', [
            'class_id' => $this->class4, 'section_id' => $this->sec4, 'weekday' => 1, 'slots' => [],
        ])->assertStatus(403);
    }

    /** @test */
    public function non_ct_teacher_cannot_edit_timetables()
    {
        $this->actingAs($this->subjectTeacher)->get($this->editUrl())->assertStatus(403);
    }

    /** @test */
    public function ct_cannot_touch_another_classs_periods()
    {
        ClassTimetable::materialize($this->class4, $this->sec4, $this->sessionId);
        $p = $this->periods($this->class4, $this->sec4)->first();

        $this->actingAs($this->ct3)->postJson('/timetable/period/update', ['id' => $p->id, 'field' => 'label', 'value' => 'Hacked'])->assertStatus(403);
        $this->actingAs($this->ct3)->postJson('/timetable/period/delete', ['id' => $p->id])->assertStatus(403);
        $this->actingAs($this->ct3)->postJson('/timetable/period/add', ['weekday' => 0, 'class_id' => $this->class4, 'section_id' => $this->sec4])->assertStatus(403);
        $this->actingAs($this->ct3)->postJson('/timetable/period/copy-defaults', ['weekday' => 1, 'class_id' => $this->class4, 'section_id' => $this->sec4])->assertStatus(403);
        $this->assertSame('Period 1', $p->fresh()->label);
    }

    /** @test */
    public function only_admin_can_change_the_school_default()
    {
        $p = TimetablePeriod::schoolTemplate()->first();
        $this->actingAs($this->ct3)->postJson('/timetable/period/update', ['id' => $p->id, 'field' => 'label', 'value' => 'X'])->assertStatus(403);
        $this->actingAs($this->ct3)->postJson('/timetable/period/add', ['weekday' => 0])->assertStatus(403);
        $this->actingAs($this->admin)->postJson('/timetable/period/update', ['id' => $p->id, 'field' => 'label', 'value' => 'Prayer'])->assertJson(['ok' => true]);
        $this->assertSame('Prayer', $p->fresh()->label);
    }

    // ══ 3. Isolation: one class's edits never affect another ═════════════

    /** @test */
    public function ct_changing_own_period_time_does_not_change_other_classes()
    {
        $this->actingAs($this->ct3)->get($this->editUrl($this->class3, $this->sec3));
        $this->actingAs($this->ct4)->get($this->editUrl($this->class4, $this->sec4));
        $p3 = $this->periods($this->class3, $this->sec3)->first();

        $this->actingAs($this->ct3)->postJson('/timetable/period/update', ['id' => $p3->id, 'field' => 'start_time', 'value' => '08:15'])
            ->assertJson(['ok' => true]);

        $this->assertSame('08:15', $p3->fresh()->start_time);
        $this->assertSame('09:00', $this->periods($this->class4, $this->sec4)->first()->start_time);
        $this->assertSame('09:00', TimetablePeriod::schoolTemplate()->orderBy('sort_order')->first()->start_time);
    }

    /** @test */
    public function ct_deleting_own_period_removes_only_their_classs_slot()
    {
        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);
        ClassTimetable::materialize($this->class4, $this->sec4, $this->sessionId);
        $p3 = $this->periods($this->class3, $this->sec3)->first();
        $p4 = $this->periods($this->class4, $this->sec4)->first();
        $this->slot($this->class3, $this->sec3, 1, $p3->id, $this->maths3);
        $keep = $this->slot($this->class4, $this->sec4, 1, $p4->id, $this->maths4);

        $this->actingAs($this->ct3)->postJson('/timetable/period/delete', ['id' => $p3->id])->assertJson(['ok' => true]);

        $this->assertSame(0, Routine::where('class_id', $this->class3)->count());
        $this->assertNotNull(Routine::find($keep));
        $this->assertCount(4, $this->periods($this->class4, $this->sec4));
    }

    /** @test */
    public function admin_changing_school_default_does_not_change_classes_with_their_own_periods()
    {
        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);
        $p = TimetablePeriod::schoolTemplate()->orderBy('sort_order')->first();
        $this->actingAs($this->admin)->postJson('/timetable/period/update', ['id' => $p->id, 'field' => 'start_time', 'value' => '07:30']);

        $this->assertSame('09:00', $this->periods($this->class3, $this->sec3)->first()->start_time);
        // a class that hasn't been set up yet follows the default
        $this->assertSame('07:30', ClassTimetable::periodsForDay($this->class4, $this->sec4, $this->sessionId, 1)->first()->start_time);
    }

    /** @test */
    public function ct_adding_a_period_adds_it_only_to_their_class_after_the_last_one()
    {
        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);
        $this->actingAs($this->ct3)->postJson('/timetable/period/add', ['weekday' => 0, 'class_id' => $this->class3, 'section_id' => $this->sec3])
            ->assertJson(['ok' => true]);

        $periods = $this->periods($this->class3, $this->sec3);
        $this->assertCount(5, $periods);
        $this->assertSame('11:20', $periods->last()->start_time);
        $this->assertSame('11:55', $periods->last()->end_time);
        $this->assertSame('Period 4', $periods->last()->label);
        $this->assertCount(4, TimetablePeriod::schoolTemplate()->get());
    }

    /** @test */
    public function period_update_rejects_bad_values()
    {
        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);
        $p = $this->periods($this->class3, $this->sec3)->first();
        $this->actingAs($this->ct3)->postJson('/timetable/period/update', ['id' => $p->id, 'field' => 'start_time', 'value' => '9am'])->assertJson(['ok' => false]);
        $this->actingAs($this->ct3)->postJson('/timetable/period/update', ['id' => $p->id, 'field' => 'label', 'value' => ''])->assertJson(['ok' => false]);
        $this->actingAs($this->ct3)->postJson('/timetable/period/update', ['id' => $p->id, 'field' => 'class_id', 'value' => 99])->assertJson(['ok' => false]);
        $this->assertSame('09:00', $p->fresh()->start_time);
    }

    /** @test */
    public function turning_a_period_into_a_break_clears_its_subject()
    {
        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);
        $p = $this->periods($this->class3, $this->sec3)->first();
        $this->slot($this->class3, $this->sec3, 1, $p->id, $this->maths3);
        $this->actingAs($this->ct3)->postJson('/timetable/period/update', ['id' => $p->id, 'field' => 'is_break', 'value' => 1])->assertJson(['ok' => true]);
        $this->assertTrue($p->fresh()->is_break);
        $this->assertSame(0, Routine::where('period_id', $p->id)->count());
    }

    // ══ 4. Day-specific timings for one class ════════════════════════════

    /** @test */
    public function customising_a_day_keeps_that_days_subjects_and_resetting_brings_them_back()
    {
        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);
        $every = $this->periods($this->class3, $this->sec3);
        $this->slot($this->class3, $this->sec3, 5, $every[0]->id, $this->maths3);
        $this->slot($this->class3, $this->sec3, 5, $every[3]->id, $this->english3);
        $this->slot($this->class3, $this->sec3, 1, $every[0]->id, $this->english3);
        $expected = $this->visible($this->class3, $this->sec3);

        $this->actingAs($this->ct3)->postJson('/timetable/period/copy-defaults', ['weekday' => 5, 'class_id' => $this->class3, 'section_id' => $this->sec3])
            ->assertJson(['ok' => true]);
        $this->assertCount(4, $this->periods($this->class3, $this->sec3, 5));
        $this->assertSame($expected, $this->visible($this->class3, $this->sec3), 'customise keeps subjects');

        // Friday-only change doesn't touch the other days
        $fri = $this->periods($this->class3, $this->sec3, 5)->first();
        $this->actingAs($this->ct3)->postJson('/timetable/period/update', ['id' => $fri->id, 'field' => 'start_time', 'value' => '08:00']);
        $this->assertSame('09:00', ClassTimetable::periodsForDay($this->class3, $this->sec3, $this->sessionId, 1)->first()->start_time);
        $this->assertSame('08:00', ClassTimetable::periodsForDay($this->class3, $this->sec3, $this->sessionId, 5)->first()->start_time);

        $this->actingAs($this->ct3)->postJson('/timetable/period/reset-day', ['weekday' => 5, 'class_id' => $this->class3, 'section_id' => $this->sec3])
            ->assertJson(['ok' => true]);
        $this->assertCount(0, $this->periods($this->class3, $this->sec3, 5));
        $this->assertSame($expected, $this->visible($this->class3, $this->sec3), 'reset keeps subjects');
    }

    /** @test */
    public function customising_a_day_for_one_class_does_not_customise_it_for_others()
    {
        ClassTimetable::materialize($this->class4, $this->sec4, $this->sessionId);
        $p4 = $this->periods($this->class4, $this->sec4)->first();
        $keep = $this->slot($this->class4, $this->sec4, 2, $p4->id, $this->maths4);

        $this->actingAs($this->ct3)->postJson('/timetable/period/copy-defaults', ['weekday' => 2, 'class_id' => $this->class3, 'section_id' => $this->sec3]);

        $this->assertFalse(ClassTimetable::hasCustomDay($this->class4, $this->sec4, $this->sessionId, 2));
        $this->assertSame([2 => [1 => $this->maths4]], $this->visible($this->class4, $this->sec4));
        $this->assertNotNull(Routine::find($keep));
    }

    // ══ 5. Copy periods from another class ═══════════════════════════════

    /** @test */
    public function copying_periods_from_another_class_keeps_subjects_by_position()
    {
        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);
        ClassTimetable::materialize($this->class4, $this->sec4, $this->sessionId);
        // Class 3: short day — only 2 periods, earlier times
        foreach ($this->periods($this->class3, $this->sec3)->where('sort_order', '>', 2) as $p) { $p->delete(); }
        $this->periods($this->class3, $this->sec3)->first()->update(['start_time' => '08:00']);

        $c4 = $this->periods($this->class4, $this->sec4);
        $this->slot($this->class4, $this->sec4, 1, $c4[0]->id, $this->maths4);  // position 1 → kept
        $this->slot($this->class4, $this->sec4, 1, $c4[3]->id, $this->maths4);  // position 4 → gone in source

        $this->actingAs($this->ct4)->post('/timetable/period/copy-from', [
            'class_id' => $this->class4, 'section_id' => $this->sec4, 'source' => $this->sec3,
        ])->assertRedirect()->assertSessionHas('status');

        $after = $this->periods($this->class4, $this->sec4);
        $this->assertSame(['08:00', '09:40'], $after->pluck('start_time')->all());
        $this->assertSame([1 => [1 => $this->maths4]], $this->visible($this->class4, $this->sec4));
        $this->assertCount(2, $this->periods($this->class3, $this->sec3), 'source untouched');
    }

    /** @test */
    public function copying_from_school_default_resets_a_class()
    {
        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);
        $this->periods($this->class3, $this->sec3)->first()->update(['start_time' => '07:00']);

        $this->actingAs($this->admin)->post('/timetable/period/copy-from', [
            'class_id' => $this->class3, 'section_id' => $this->sec3, 'source' => 'school',
        ])->assertRedirect();

        $this->assertSame('09:00', $this->periods($this->class3, $this->sec3)->first()->start_time);
    }

    /** @test */
    public function ct_cannot_copy_into_another_class()
    {
        $this->actingAs($this->ct3)->post('/timetable/period/copy-from', [
            'class_id' => $this->class4, 'section_id' => $this->sec4, 'source' => 'school',
        ])->assertStatus(403);
    }

    // ══ 6. Saving subjects ═══════════════════════════════════════════════

    /** @test */
    public function ct_can_save_subjects_for_their_class()
    {
        $this->actingAs($this->ct3)->get($this->editUrl($this->class3, $this->sec3));
        $ps = $this->periods($this->class3, $this->sec3);

        $this->actingAs($this->ct3)->post('/timetable/save', [
            'class_id' => $this->class3, 'section_id' => $this->sec3, 'weekday' => 2,
            'slots' => [$ps[0]->id => $this->maths3, $ps[1]->id => $this->english3, $ps[3]->id => ''],
        ])->assertRedirect()->assertSessionHas('status', 'Tuesday timetable saved.');

        $this->assertSame([2 => [1 => $this->maths3, 2 => $this->english3]], $this->visible($this->class3, $this->sec3));
    }

    /** @test */
    public function save_ignores_periods_and_subjects_that_belong_to_another_class()
    {
        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);
        ClassTimetable::materialize($this->class4, $this->sec4, $this->sessionId);
        $mine  = $this->periods($this->class3, $this->sec3);
        $other = $this->periods($this->class4, $this->sec4);
        $break = $mine->firstWhere('is_break', true);

        $this->actingAs($this->ct3)->post('/timetable/save', [
            'class_id' => $this->class3, 'section_id' => $this->sec3, 'weekday' => 1,
            'slots' => [
                $other[0]->id => $this->maths3,   // other class's period
                $mine[0]->id  => $this->maths4,   // other class's subject
                $break->id    => $this->maths3,   // a break
                $mine[1]->id  => $this->english3, // valid
            ],
        ]);

        $this->assertSame(1, Routine::where('class_id', $this->class3)->count());
        $this->assertSame([1 => [2 => $this->english3]], $this->visible($this->class3, $this->sec3));
    }

    /** @test */
    public function saving_one_day_leaves_other_days_alone()
    {
        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);
        $ps = $this->periods($this->class3, $this->sec3);
        $this->slot($this->class3, $this->sec3, 1, $ps[0]->id, $this->maths3);

        $this->actingAs($this->ct3)->post('/timetable/save', [
            'class_id' => $this->class3, 'section_id' => $this->sec3, 'weekday' => 2, 'slots' => [$ps[0]->id => $this->english3],
        ]);

        $this->assertSame([1 => [1 => $this->maths3], 2 => [1 => $this->english3]], $this->visible($this->class3, $this->sec3));
    }

    // ══ 7. Overview progress ═════════════════════════════════════════════

    /** @test */
    public function overview_shows_filled_slots_per_class()
    {
        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);
        $ps = $this->periods($this->class3, $this->sec3);
        $this->slot($this->class3, $this->sec3, 1, $ps[0]->id, $this->maths3);
        $this->slot($this->class3, $this->sec3, 2, $ps[1]->id, $this->maths3);

        $rows = $this->actingAs($this->admin)->get($this->editUrl())->viewData('overview')->keyBy('section_id');
        $this->assertSame(2, $rows[$this->sec3]->filled);
        $this->assertSame(15, $rows[$this->sec3]->total);   // 3 teaching periods × 5 days
        $this->assertSame(0, $rows[$this->sec4]->filled);
    }

    // ══ 8. Read-only pages use each class's own timings ══════════════════

    /** @test */
    public function full_week_view_and_student_view_show_the_classs_own_times()
    {
        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);
        $p = $this->periods($this->class3, $this->sec3)->first();
        $p->update(['start_time' => '08:05', 'label' => 'Zero Period']);
        $this->slot($this->class3, $this->sec3, 3, $p->id, $this->maths3);

        $this->actingAs($this->admin)->get("/timetable/view?class_id={$this->class3}&section_id={$this->sec3}")
            ->assertOk()->assertSee('Zero Period')->assertSee('08:05')->assertSee('Mathematics')
            ->assertSee('Class 3')->assertSee('Edit timetable');

        $this->actingAs($this->student3)->get('/timetable/student')
            ->assertOk()->assertSee('Zero Period')->assertSee('Mathematics');
    }

    /** @test */
    public function full_week_view_hides_edit_button_from_ct_of_another_class()
    {
        $this->actingAs($this->ct4)->get("/timetable/view?class_id={$this->class3}&section_id={$this->sec3}")
            ->assertOk()->assertDontSee('Edit timetable');
    }

    /** @test */
    public function student_dashboard_uses_the_classs_own_periods()
    {
        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);
        $p = $this->periods($this->class3, $this->sec3)->first();
        $p->update(['start_time' => '08:05']);
        $this->slot($this->class3, $this->sec3, 3, $p->id, $this->maths3); // Wednesday = today

        $res = $this->actingAs($this->student3)->get('/home')->assertOk();
        $this->assertSame('08:05', $res->viewData('todayPeriods')->first()->start_time);
        $res->assertSee('Mathematics');
    }

    /** @test */
    public function teacher_timetable_lines_up_classes_with_different_timings_by_time()
    {
        DB::table('subject_teachers')->insert([
            ['teacher_id' => $this->subjectTeacher->id, 'subject_id' => $this->mathsSubjectId, 'class_id' => $this->class3, 'section_id' => $this->sec3, 'session_id' => $this->sessionId, 'created_at' => now(), 'updated_at' => now()],
            ['teacher_id' => $this->subjectTeacher->id, 'subject_id' => $this->mathsSubjectId, 'class_id' => $this->class4, 'section_id' => $this->sec4, 'session_id' => $this->sessionId, 'created_at' => now(), 'updated_at' => now()],
        ]);
        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);
        ClassTimetable::materialize($this->class4, $this->sec4, $this->sessionId);

        // Class 3 Period 1 at the school time (09:00); Class 4 runs a different slot at 12:00.
        $this->slot($this->class3, $this->sec3, 3, $this->periods($this->class3, $this->sec3)[0]->id, $this->maths3);
        $odd = $this->periods($this->class4, $this->sec4)[3];
        $odd->update(['start_time' => '12:00', 'end_time' => '12:40']);
        $this->slot($this->class4, $this->sec4, 3, $odd->id, $this->maths4);

        $res = $this->actingAs($this->subjectTeacher)->get('/timetable/teacher')->assertOk();
        $rows = $res->viewData('periodsByDay')[3];
        $grid = $res->viewData('grid')[3];

        $this->assertSame(['09:00', '09:40', '10:20', '10:40', '12:00'], $rows->pluck('start_time')->all());
        $this->assertSame((int) $this->class3, (int) $grid[$rows[0]->id]->class_id);
        $this->assertSame((int) $this->class4, (int) $grid[$rows[4]->id]->class_id);

        // Dashboard "Today's Timetable" (Wednesday) shows both too
        $home = $this->actingAs($this->subjectTeacher)->get('/home')->assertOk();
        $this->assertCount(2, $home->viewData('todayTeacherRoutines'));
        $home->assertSee('12:00');
    }
}
