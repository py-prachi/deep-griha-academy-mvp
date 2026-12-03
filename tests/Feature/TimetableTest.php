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
 * Class timetables: every class follows the school default timings unless
 * given custom timings (reason required for Class 1–8, optional for
 * pre-primary). Admin edits any class + the default; a Class Teacher edits
 * only their own class — and changing one class never touches another's.
 * Dashboards flag incomplete timetables and Class 1–8 custom timings.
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

    private function makeCustom($classId, $sectionId, $reason = 'Shorter day for exams'): void
    {
        ClassTimetable::materialize($classId, $sectionId, $this->sessionId);
        \App\Models\ClassTiming::create(['class_id' => $classId, 'section_id' => $sectionId, 'session_id' => $this->sessionId, 'reason' => $reason]);
    }

    private function schoolIds()
    {
        return TimetablePeriod::schoolTemplate()->where('weekday', 0)->orderBy('sort_order')->pluck('id')->values();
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

    // ══ 1. Default timings for every class + migration repair ═══════════

    /** @test */
    public function every_class_follows_the_school_default_without_any_setup()
    {
        foreach ([[$this->class3, $this->sec3], [$this->class4, $this->sec4]] as [$c, $sec]) {
            $this->assertFalse(ClassTimetable::hasOwnPeriods($c, $sec, $this->sessionId));
            $this->assertSame(['09:00', '09:40', '10:20', '10:40'],
                ClassTimetable::periodsForDay($c, $sec, $this->sessionId, 2)->pluck('start_time')->all());
        }
    }

    /** @test */
    public function opening_or_saving_a_class_does_not_copy_the_default()
    {
        $this->actingAs($this->ct3)->get($this->editUrl($this->class3, $this->sec3))->assertOk()
            ->assertSee('School default timings')->assertSee('follows the <strong>school default timings</strong>', false);
        $this->actingAs($this->ct3)->post('/timetable/save', [
            'class_id' => $this->class3, 'section_id' => $this->sec3, 'weekday' => 1,
            'slots' => [$this->schoolIds()[0] => $this->maths3],
        ]);
        $this->assertFalse(ClassTimetable::hasOwnPeriods($this->class3, $this->sec3, $this->sessionId));
        $this->assertSame([1 => [1 => $this->maths3]], $this->visible($this->class3, $this->sec3));
    }

    /** @test */
    public function admin_changing_the_default_updates_every_class_on_the_default()
    {
        $p = TimetablePeriod::schoolTemplate()->orderBy('sort_order')->first();
        $this->actingAs($this->admin)->postJson('/timetable/period/update', ['id' => $p->id, 'field' => 'start_time', 'value' => '08:45'])
            ->assertJson(['ok' => true]);

        foreach ([[$this->class3, $this->sec3], [$this->class4, $this->sec4]] as [$c, $sec]) {
            $this->assertSame('08:45', ClassTimetable::periodsForDay($c, $sec, $this->sessionId, 1)->first()->start_time);
        }
    }

    /** @test */
    public function migration_fold_restores_slots_hidden_by_an_identical_school_day_copy()
    {
        // Class 3's Wednesday saved on the every-day periods …
        $p1 = $this->schoolIds()[0];
        $this->slot($this->class3, $this->sec3, 3, $p1, $this->maths3);
        // … then someone "customised Wednesday" school-wide (identical copy) → it vanished;
        // Class 4 then saved Wednesday on the copy.
        $copyIds = [];
        foreach (TimetablePeriod::schoolTemplate()->where('weekday', 0)->orderBy('sort_order')->get() as $p) {
            $copyIds[] = $this->schoolPeriod($p->label, $p->start_time, $p->end_time, $p->sort_order, $p->is_break, 3);
        }
        $this->slot($this->class4, $this->sec4, 3, $copyIds[1], $this->maths4);
        $this->assertSame([], $this->visible($this->class3, $this->sec3), 'precondition: hidden');

        ClassTimetable::foldIdenticalSchoolDays();

        $this->assertSame([3 => [1 => $this->maths3]], $this->visible($this->class3, $this->sec3));
        $this->assertSame([3 => [2 => $this->maths4]], $this->visible($this->class4, $this->sec4));
        $this->assertSame(0, TimetablePeriod::schoolTemplate()->where('weekday', 3)->count());
    }

    /** @test */
    public function migration_fold_keeps_a_genuinely_different_school_day()
    {
        $this->schoolPeriod('Period 1', '08:00', '08:30', 1, false, 5);
        ClassTimetable::foldIdenticalSchoolDays();
        $this->assertSame(1, TimetablePeriod::schoolTemplate()->where('weekday', 5)->count());
    }

    /** @test */
    public function materialize_moves_existing_slots_onto_the_class_copy()
    {
        $ids = $this->schoolIds();
        $this->slot($this->class3, $this->sec3, 3, $ids[0], $this->maths3);
        $this->slot($this->class4, $this->sec4, 3, $ids[3], $this->maths4);
        $before4 = $this->visible($this->class4, $this->sec4);

        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);

        $this->assertSame([3 => [1 => $this->maths3]], $this->visible($this->class3, $this->sec3));
        $this->assertSame($before4, $this->visible($this->class4, $this->sec4));
        $this->assertSame((int) $this->class3, (int) Routine::with('period')->where('class_id', $this->class3)->first()->period->class_id);
        $this->assertNull(Routine::with('period')->where('class_id', $this->class4)->first()->period->class_id);
    }

    // ══ 1b. Custom timings need a reason for Class 1–8 ═══════════════════

    /** @test */
    public function ct_of_class_1_to_8_must_give_a_reason_for_custom_timings()
    {
        $this->actingAs($this->ct3)->post('/timetable/class/custom', ['class_id' => $this->class3, 'section_id' => $this->sec3, 'reason' => ''])
            ->assertSessionHasErrors('reason');
        $this->assertFalse(ClassTimetable::hasOwnPeriods($this->class3, $this->sec3, $this->sessionId));

        $this->actingAs($this->ct3)->post('/timetable/class/custom', ['class_id' => $this->class3, 'section_id' => $this->sec3, 'reason' => 'Sports practice after 2pm'])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertCount(4, $this->periods($this->class3, $this->sec3));
        $this->assertDatabaseHas('class_timings', ['class_id' => $this->class3, 'reason' => 'Sports practice after 2pm', 'set_by' => $this->ct3->id]);

        $this->actingAs($this->ct3)->get($this->editUrl($this->class3, $this->sec3))
            ->assertSee('Custom timings')->assertSee('Sports practice after 2pm')->assertSee('Go back to school default timings');
    }

    /** @test */
    public function pre_primary_ct_can_set_custom_timings_without_a_reason()
    {
        [$nursery, $nSec] = $this->makeClass('Nursery');
        $ctN = $this->makeUser('teacher');
        DB::table('class_teachers')->insert(['teacher_id' => $ctN->id, 'class_id' => $nursery, 'section_id' => $nSec, 'session_id' => $this->sessionId, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($ctN)->post('/timetable/class/custom', ['class_id' => $nursery, 'section_id' => $nSec])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue(ClassTimetable::hasOwnPeriods($nursery, $nSec, $this->sessionId));
    }

    /** @test */
    public function class_on_default_timings_cannot_add_periods_or_customise_a_day_directly()
    {
        $this->actingAs($this->ct3)->postJson('/timetable/period/add', ['weekday' => 0, 'class_id' => $this->class3, 'section_id' => $this->sec3])
            ->assertJson(['ok' => false]);
        $this->actingAs($this->ct3)->postJson('/timetable/period/copy-defaults', ['weekday' => 5, 'class_id' => $this->class3, 'section_id' => $this->sec3])
            ->assertJson(['ok' => false]);
        $this->assertCount(4, TimetablePeriod::schoolTemplate()->get());
        $this->assertFalse(ClassTimetable::hasOwnPeriods($this->class3, $this->sec3, $this->sessionId));
    }

    /** @test */
    public function going_back_to_the_default_keeps_subjects_and_removes_the_note()
    {
        $this->makeCustom($this->class3, $this->sec3);
        $own = $this->periods($this->class3, $this->sec3);
        $this->slot($this->class3, $this->sec3, 2, $own[1]->id, $this->english3);
        $own[1]->update(['start_time' => '09:45']);

        $this->actingAs($this->ct3)->post('/timetable/class/default', ['class_id' => $this->class3, 'section_id' => $this->sec3])
            ->assertRedirect()->assertSessionHas('status');

        $this->assertFalse(ClassTimetable::hasOwnPeriods($this->class3, $this->sec3, $this->sessionId));
        $this->assertDatabaseMissing('class_timings', ['class_id' => $this->class3]);
        $this->assertSame([2 => [2 => $this->english3]], $this->visible($this->class3, $this->sec3));
        $this->assertSame('09:40', ClassTimetable::periodsForDay($this->class3, $this->sec3, $this->sessionId, 2)[1]->start_time);
    }

    // ══ 2. Access: Admin all classes, CT own class only ══════════════════

    /** @test */
    public function admin_sees_every_class_in_the_list_and_the_school_default()
    {
        $res = $this->actingAs($this->admin)->get($this->editUrl())->assertOk();
        $this->assertCount(2, $res->viewData('overview'));
        $res->assertSee('All class timetables')->assertSee('Class 3')->assertSee('Class 4')
            ->assertSee('School default timings')->assertSee('every class on the school default timings', false);
    }

    /** @test */
    public function ct_lands_directly_on_their_own_class_and_cannot_see_school_default()
    {
        $res = $this->actingAs($this->ct3)->get($this->editUrl())->assertOk();
        $this->assertEquals($this->class3, $res->viewData('class_id'));
        $this->assertCount(1, $res->viewData('overview'));
        $res->assertDontSee('every class on the school default timings', false);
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
        $this->makeCustom($this->class4, $this->sec4);
        $p = $this->periods($this->class4, $this->sec4)->first();

        $this->actingAs($this->ct3)->postJson('/timetable/period/update', ['id' => $p->id, 'field' => 'label', 'value' => 'Hacked'])->assertStatus(403);
        $this->actingAs($this->ct3)->postJson('/timetable/period/delete', ['id' => $p->id])->assertStatus(403);
        $this->actingAs($this->ct3)->postJson('/timetable/period/add', ['weekday' => 0, 'class_id' => $this->class4, 'section_id' => $this->sec4])->assertStatus(403);
        $this->actingAs($this->ct3)->postJson('/timetable/period/copy-defaults', ['weekday' => 1, 'class_id' => $this->class4, 'section_id' => $this->sec4])->assertStatus(403);
        $this->actingAs($this->ct3)->post('/timetable/class/custom', ['class_id' => $this->class4, 'section_id' => $this->sec4, 'reason' => 'trying it'])->assertStatus(403);
        $this->actingAs($this->ct3)->post('/timetable/class/default', ['class_id' => $this->class4, 'section_id' => $this->sec4])->assertStatus(403);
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

    // ══ 3. Isolation: one class's custom timings never affect another ═══

    /** @test */
    public function ct_changing_own_custom_time_does_not_change_other_classes_or_the_default()
    {
        $this->makeCustom($this->class3, $this->sec3);
        $p3 = $this->periods($this->class3, $this->sec3)->first();

        $this->actingAs($this->ct3)->postJson('/timetable/period/update', ['id' => $p3->id, 'field' => 'start_time', 'value' => '08:15'])
            ->assertJson(['ok' => true]);

        $this->assertSame('08:15', $p3->fresh()->start_time);
        $this->assertSame('09:00', ClassTimetable::periodsForDay($this->class4, $this->sec4, $this->sessionId, 1)->first()->start_time);
        $this->assertSame('09:00', TimetablePeriod::schoolTemplate()->orderBy('sort_order')->first()->start_time);
        $this->assertSame($this->ct3->id, (int) \App\Models\ClassTiming::where('class_id', $this->class3)->value('set_by'));
    }

    /** @test */
    public function ct_deleting_own_custom_period_removes_only_their_classs_slot()
    {
        $this->makeCustom($this->class3, $this->sec3);
        $p3 = $this->periods($this->class3, $this->sec3)->first();
        $this->slot($this->class3, $this->sec3, 1, $p3->id, $this->maths3);
        $keep = $this->slot($this->class4, $this->sec4, 1, $this->schoolIds()[0], $this->maths4);

        $this->actingAs($this->ct3)->postJson('/timetable/period/delete', ['id' => $p3->id])->assertJson(['ok' => true]);

        $this->assertSame(0, Routine::where('class_id', $this->class3)->count());
        $this->assertNotNull(Routine::find($keep));
        $this->assertCount(4, TimetablePeriod::schoolTemplate()->get());
    }

    /** @test */
    public function admin_changing_school_default_does_not_change_classes_with_custom_timings()
    {
        $this->makeCustom($this->class3, $this->sec3);
        $p = TimetablePeriod::schoolTemplate()->orderBy('sort_order')->first();
        $this->actingAs($this->admin)->postJson('/timetable/period/update', ['id' => $p->id, 'field' => 'start_time', 'value' => '07:30']);

        $this->assertSame('09:00', $this->periods($this->class3, $this->sec3)->first()->start_time);
        $this->assertSame('07:30', ClassTimetable::periodsForDay($this->class4, $this->sec4, $this->sessionId, 1)->first()->start_time);
    }

    /** @test */
    public function ct_adding_a_period_adds_it_only_to_their_class_after_the_last_one()
    {
        $this->makeCustom($this->class3, $this->sec3);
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
        $this->makeCustom($this->class3, $this->sec3);
        $p = $this->periods($this->class3, $this->sec3)->first();
        $this->actingAs($this->ct3)->postJson('/timetable/period/update', ['id' => $p->id, 'field' => 'start_time', 'value' => '9am'])->assertJson(['ok' => false]);
        $this->actingAs($this->ct3)->postJson('/timetable/period/update', ['id' => $p->id, 'field' => 'label', 'value' => ''])->assertJson(['ok' => false]);
        $this->actingAs($this->ct3)->postJson('/timetable/period/update', ['id' => $p->id, 'field' => 'class_id', 'value' => 99])->assertJson(['ok' => false]);
        $this->assertSame('09:00', $p->fresh()->start_time);
    }

    /** @test */
    public function turning_a_period_into_a_break_clears_its_subject()
    {
        $this->makeCustom($this->class3, $this->sec3);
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
        $this->makeCustom($this->class3, $this->sec3);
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
        $this->makeCustom($this->class3, $this->sec3);
        $keep = $this->slot($this->class4, $this->sec4, 2, $this->schoolIds()[0], $this->maths4);

        $this->actingAs($this->ct3)->postJson('/timetable/period/copy-defaults', ['weekday' => 2, 'class_id' => $this->class3, 'section_id' => $this->sec3]);

        $this->assertFalse(ClassTimetable::hasCustomDay($this->class4, $this->sec4, $this->sessionId, 2));
        $this->assertSame([2 => [1 => $this->maths4]], $this->visible($this->class4, $this->sec4));
        $this->assertNotNull(Routine::find($keep));
    }

    // ══ 5. Same timings as another class ═══════════════════════════════

    /** @test */
    public function copying_custom_timings_from_another_class_keeps_subjects_by_position()
    {
        $this->makeCustom($this->class3, $this->sec3);
        // Class 3: short day — only 2 periods, earlier start
        foreach ($this->periods($this->class3, $this->sec3)->where('sort_order', '>', 2) as $p) { $p->delete(); }
        $this->periods($this->class3, $this->sec3)->first()->update(['start_time' => '08:00']);

        $ids = $this->schoolIds();   // Class 4 is on the default
        $this->slot($this->class4, $this->sec4, 1, $ids[0], $this->maths4);  // position 1 → kept
        $this->slot($this->class4, $this->sec4, 1, $ids[3], $this->maths4);  // position 4 → not in source

        $this->actingAs($this->ct4)->post('/timetable/period/copy-from', [
            'class_id' => $this->class4, 'section_id' => $this->sec4, 'source' => $this->sec3, 'reason' => '',
        ])->assertSessionHasErrors('reason');

        $this->actingAs($this->ct4)->post('/timetable/period/copy-from', [
            'class_id' => $this->class4, 'section_id' => $this->sec4, 'source' => $this->sec3, 'reason' => 'Joint exam schedule',
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertSame(['08:00', '09:40'], $this->periods($this->class4, $this->sec4)->pluck('start_time')->all());
        $this->assertSame([1 => [1 => $this->maths4]], $this->visible($this->class4, $this->sec4));
        $this->assertCount(2, $this->periods($this->class3, $this->sec3), 'source untouched');
        $this->assertStringContainsString('Joint exam schedule', \App\Models\ClassTiming::where('class_id', $this->class4)->value('reason'));
    }

    /** @test */
    public function copying_from_a_class_on_the_default_puts_this_class_back_on_the_default()
    {
        $this->makeCustom($this->class3, $this->sec3);
        $this->actingAs($this->admin)->post('/timetable/period/copy-from', [
            'class_id' => $this->class3, 'section_id' => $this->sec3, 'source' => $this->sec4,
        ])->assertRedirect()->assertSessionHas('status');
        $this->assertFalse(ClassTimetable::hasOwnPeriods($this->class3, $this->sec3, $this->sessionId));
    }

    /** @test */
    public function ct_cannot_copy_into_another_class()
    {
        $this->actingAs($this->ct3)->post('/timetable/period/copy-from', [
            'class_id' => $this->class4, 'section_id' => $this->sec4, 'source' => $this->sec3,
        ])->assertStatus(403);
    }

    // ══ 6. Saving subjects ═══════════════════════════════════════════════

    /** @test */
    public function ct_can_save_subjects_for_their_class()
    {
        $ps = ClassTimetable::periodsForDay($this->class3, $this->sec3, $this->sessionId, 2)->values();

        $this->actingAs($this->ct3)->post('/timetable/save', [
            'class_id' => $this->class3, 'section_id' => $this->sec3, 'weekday' => 2,
            'slots' => [$ps[0]->id => $this->maths3, $ps[1]->id => $this->english3, $ps[3]->id => ''],
        ])->assertRedirect()->assertSessionHas('status', 'Tuesday timetable saved.');

        $this->assertSame([2 => [1 => $this->maths3, 2 => $this->english3]], $this->visible($this->class3, $this->sec3));
    }

    /** @test */
    public function save_ignores_periods_and_subjects_that_belong_to_another_class()
    {
        $this->makeCustom($this->class3, $this->sec3);
        $this->makeCustom($this->class4, $this->sec4);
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
        $ps = TimetablePeriod::schoolTemplate()->where('weekday', 0)->orderBy('sort_order')->get();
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
        $ps = TimetablePeriod::schoolTemplate()->where('weekday', 0)->orderBy('sort_order')->get();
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
        $this->makeCustom($this->class3, $this->sec3);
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
        $this->makeCustom($this->class3, $this->sec3);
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
        $this->makeCustom($this->class4, $this->sec4);

        // Class 3 (default) Period 1 at 09:00; Class 4 (custom) runs a slot at 12:00.
        $this->slot($this->class3, $this->sec3, 3, $this->schoolIds()[0], $this->maths3);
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

    // ══ 9. Dashboard flags ═══════════════════════════════════════════════

    /** @test */
    public function ct_dashboard_flags_a_timetable_that_is_not_filled()
    {
        $this->actingAs($this->ct3)->get('/home')->assertOk()
            ->assertSee('Timetable not filled')->assertSee('Fill timetable');
    }

    /** @test */
    public function ct_dashboard_flags_a_partly_filled_timetable_with_progress()
    {
        $this->slot($this->class3, $this->sec3, 1, $this->schoolIds()[0], $this->maths3);
        $this->actingAs($this->ct3)->get('/home')->assertOk()
            ->assertSee('Timetable incomplete')->assertSee('1 of 15 periods have a subject');
    }

    /** @test */
    public function ct_dashboard_has_no_flag_once_every_period_is_filled()
    {
        $teaching = TimetablePeriod::schoolTemplate()->where('weekday', 0)->where('is_break', false)->pluck('id');
        foreach (array_keys(ClassTimetable::DAYS) as $d) {
            foreach ($teaching as $pid) { $this->slot($this->class3, $this->sec3, $d, $pid, $this->maths3); }
        }
        $this->actingAs($this->ct3)->get('/home')->assertOk()
            ->assertDontSee('Timetable incomplete')->assertDontSee('Timetable not filled');
    }

    /** @test */
    public function admin_dashboard_lists_incomplete_timetables_and_class_1_to_8_custom_timings()
    {
        $this->slot($this->class3, $this->sec3, 1, $this->schoolIds()[0], $this->maths3);
        $this->makeCustom($this->class4, $this->sec4, 'Leaves early for bus route');

        $res = $this->actingAs($this->admin)->get('/home')->assertOk();
        $res->assertSee('Timetables not complete')->assertSee('2 of 2 classes')
            ->assertSee('1/15')->assertSee('Not started')
            ->assertSee('Classes 1–8 with custom timings')->assertSee('Leaves early for bus route');
        $this->assertCount(1, $res->viewData('customTimingClasses'));
    }

    /** @test */
    public function admin_dashboard_does_not_list_pre_primary_custom_timings()
    {
        [$nursery, $nSec] = $this->makeClass('Nursery');
        $this->makeCustom($nursery, $nSec, 'Half day');
        $res = $this->actingAs($this->admin)->get('/home')->assertOk();
        $this->assertCount(0, $res->viewData('customTimingClasses'));
        $res->assertDontSee('Half day');
    }

    /** @test */
    public function progress_does_not_count_slots_whose_subject_was_removed_from_the_class()
    {
        $this->slot($this->class3, $this->sec3, 1, $this->schoolIds()[0], $this->maths3);
        $this->slot($this->class3, $this->sec3, 1, $this->schoolIds()[1], 99999); // subject no longer exists
        $row = ClassTimetable::progress(\App\Models\Section::with('schoolClass')->where('id', $this->sec3)->get(), $this->sessionId)->first();
        $this->assertSame(1, $row->filled);
    }

    /** @test */
    public function migration_marks_an_unused_assembly_period_as_no_subject()
    {
        $unused = $this->schoolPeriod('Assembly', '08:50', '09:00', 0);
        ClassTimetable::materialize($this->class3, $this->sec3, $this->sessionId);
        $usedAssembly = $this->periods($this->class3, $this->sec3)->firstWhere('label', 'Assembly');
        $this->slot($this->class3, $this->sec3, 1, $usedAssembly->id, $this->maths3); // someone put a subject in it

        ClassTimetable::markUnusedAssemblyAsNoSubject();

        $this->assertTrue((bool) TimetablePeriod::find($unused)->is_break);
        $this->assertFalse((bool) $usedAssembly->fresh()->is_break, 'left alone when a subject uses it');
        $this->assertFalse((bool) TimetablePeriod::schoolTemplate()->where('label', 'Period 1')->first()->is_break);
    }
}
