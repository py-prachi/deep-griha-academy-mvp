<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Promotion;
use App\Models\Attendance;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Class Teacher attendance edit window (last 5 working days), admin
 * unrestricted editing, and the no-duplicates-on-resubmit fix — across every
 * page that reads or writes attendance.
 *
 * Clock is frozen at Wed 02 Dec 2026. With no holidays the CT window is:
 *   Wed 02 Dec, Tue 01 Dec, Mon 30 Nov, Fri 27 Nov, Thu 26 Nov
 * (Sat 28 / Sun 29 Nov are skipped). Wed 25 Nov is the first locked day.
 */
class AttendanceEditWindowTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;
    protected $teacher;       // CT of class/section
    protected $otherTeacher;  // CT of a different section
    protected $student;
    protected $student2;
    protected $sessionId;
    protected $classId;
    protected $sectionId;
    protected $otherSectionId;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:00:00'));

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        foreach (['take attendances', 'view attendances', 'view users', 'view academic settings'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        foreach (['admin', 'teacher', 'student'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        Role::findByName('admin', 'web')->syncPermissions(Permission::all());

        $this->sessionId = DB::table('school_sessions')->insertGetId([
            'session_name' => '2026-2027', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->classId = DB::table('school_classes')->insertGetId([
            'class_name' => 'Class 3', 'session_id' => $this->sessionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->sectionId = DB::table('sections')->insertGetId([
            'section_name' => 'A', 'room_no' => '101',
            'class_id' => $this->classId, 'session_id' => $this->sessionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->otherSectionId = DB::table('sections')->insertGetId([
            'section_name' => 'B', 'room_no' => '102',
            'class_id' => $this->classId, 'session_id' => $this->sessionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('academic_settings')->insert([
            'attendance_type' => 'section', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->admin = User::factory()->create(['role' => 'admin', 'password' => Hash::make('password')]);
        $this->admin->assignRole('admin');

        $this->teacher = $this->makeTeacher();
        $this->otherTeacher = $this->makeTeacher();
        $this->makeCt($this->teacher, $this->sectionId);
        $this->makeCt($this->otherTeacher, $this->otherSectionId);

        $this->student  = $this->makeStudent('T-001', 1);
        $this->student2 = $this->makeStudent('T-002', 2);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── helpers ───────────────────────────────────────────────────────────

    private function makeTeacher(): User
    {
        $t = User::factory()->create(['role' => 'teacher', 'password' => Hash::make('password')]);
        $t->assignRole('teacher');
        $t->givePermissionTo(['view attendances', 'take attendances', 'view users']);
        return $t;
    }

    private function makeCt(User $teacher, $sectionId): void
    {
        DB::table('class_teachers')->insert([
            'teacher_id' => $teacher->id, 'class_id' => $this->classId,
            'section_id' => $sectionId, 'session_id' => $this->sessionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function makeStudent(string $idCard, int $roll): User
    {
        $s = User::factory()->create(['role' => 'student', 'password' => Hash::make('password')]);
        $s->assignRole('student');
        $s->givePermissionTo(['view attendances']);
        Promotion::create([
            'student_id' => $s->id, 'session_id' => $this->sessionId,
            'class_id' => $this->classId, 'section_id' => $this->sectionId,
            'id_card_number' => $idCard, 'roll_number' => $roll,
        ]);
        return $s;
    }

    private function postClass(User $as, string $date, array $statuses = null, $sectionId = null)
    {
        $statuses = $statuses ?? [$this->student->id => 'on', $this->student2->id => 'on'];
        return $this->actingAs($as)->post('/attendances', [
            'student_ids'     => array_keys($statuses),
            'status'          => $statuses,
            'class_id'        => $this->classId,
            'section_id'      => $sectionId ?? $this->sectionId,
            'session_id'      => $this->sessionId,
            'course_id'       => 0,
            'attendance_date' => $date,
        ]);
    }

    private function record($studentId, string $date, string $status = 'on', $updatedAt = null): Attendance
    {
        $id = DB::table('attendances')->insertGetId([
            'student_id' => $studentId, 'class_id' => $this->classId,
            'section_id' => $this->sectionId, 'session_id' => $this->sessionId,
            'course_id' => 0, 'status' => $status,
            'created_at' => $date . ' 12:00:00',
            'updated_at' => $updatedAt ?? ($date . ' 12:00:00'),
        ]);
        return Attendance::find($id);
    }

    // Recreate the pre-fix schema (no unique rule) so legacy duplicates can be seeded.
    private function allowLegacyDuplicates(): void
    {
        (new \AddUniqueStudentDayIndexToAttendancesTable())->down();
    }

    private function rowsFor($studentId, string $date)
    {
        return Attendance::where('student_id', $studentId)->whereDate('created_at', $date)->get();
    }

    private function holiday(string $date): void
    {
        DB::table('holidays')->insert([
            'date' => $date, 'name' => 'Holiday', 'session_id' => $this->sessionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function specialDay(string $date): void
    {
        DB::table('special_school_days')->insert([
            'date' => $date, 'name' => 'Open Saturday', 'session_id' => $this->sessionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function takeUrl(string $date = null, $sectionId = null): string
    {
        return '/attendances/take?' . http_build_query(array_filter([
            'class_id' => $this->classId,
            'section_id' => $sectionId ?? $this->sectionId,
            'date' => $date,
        ]));
    }

    // ══ 1. WINDOW: Class Teacher, store (Take / Edit page submit) ═════════

    /** @test */
    public function ct_can_take_attendance_for_today()
    {
        $this->postClass($this->teacher, '2026-12-02')->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertCount(1, $this->rowsFor($this->student->id, '2026-12-02'));
    }

    /** @test */
    public function ct_can_take_attendance_for_the_5th_working_day_back_skipping_the_weekend()
    {
        // Thu 26 Nov is the 5th working day (2, 1, 30, 27, 26).
        $this->postClass($this->teacher, '2026-11-26')->assertSessionHas('status');
        $this->assertCount(1, $this->rowsFor($this->student->id, '2026-11-26'));
    }

    /** @test */
    public function ct_cannot_take_attendance_for_the_6th_working_day_back()
    {
        $this->postClass($this->teacher, '2026-11-25')->assertSessionHas('error');
        $this->assertCount(0, $this->rowsFor($this->student->id, '2026-11-25'));
    }

    /** @test */
    public function a_holiday_does_not_use_up_the_window()
    {
        $this->holiday('2026-11-30'); // Monday off → window reaches back to Wed 25 Nov
        $this->postClass($this->teacher, '2026-11-25')->assertSessionHas('status');
        $this->assertCount(1, $this->rowsFor($this->student->id, '2026-11-25'));
    }

    /** @test */
    public function a_special_school_saturday_counts_as_a_working_day()
    {
        $this->specialDay('2026-11-28'); // window: 2, 1, 30, 28(Sat), 27 → 26 now locked
        $this->postClass($this->teacher, '2026-11-28')->assertSessionHas('status');
        $this->assertCount(1, $this->rowsFor($this->student->id, '2026-11-28'));

        $this->postClass($this->teacher, '2026-11-26')->assertSessionHas('error');
        $this->assertCount(0, $this->rowsFor($this->student->id, '2026-11-26'));
    }

    /** @test */
    public function nobody_can_mark_a_plain_weekend()
    {
        foreach ([$this->teacher, $this->admin] as $user) {
            $this->postClass($user, '2026-11-28')->assertSessionHas('error');
        }
        $this->assertCount(0, $this->rowsFor($this->student->id, '2026-11-28'));
    }

    /** @test */
    public function nobody_can_mark_a_future_date()
    {
        foreach ([$this->teacher, $this->admin] as $user) {
            $this->postClass($user, '2026-12-03')->assertSessionHas('error');
        }
        $this->assertCount(0, $this->rowsFor($this->student->id, '2026-12-03'));
    }

    /** @test */
    public function ct_cannot_mark_another_sections_attendance()
    {
        $this->postClass($this->otherTeacher, '2026-12-02')->assertStatus(403);
        $this->assertCount(0, $this->rowsFor($this->student->id, '2026-12-02'));
    }

    // ══ 2. ADMIN: unrestricted past editing ═══════════════════════════════

    /** @test */
    public function admin_can_take_and_edit_attendance_for_any_past_working_day()
    {
        $this->postClass($this->admin, '2026-10-01')->assertSessionHas('status');  // Thu, 2 months ago
        $this->postClass($this->admin, '2026-10-01', [$this->student->id => 'off', $this->student2->id => 'on'])
            ->assertSessionHas('status');

        $rows = $this->rowsFor($this->student->id, '2026-10-01');
        $this->assertCount(1, $rows);
        $this->assertSame('off', $rows->first()->status);
    }

    // ══ 3. BUG FIX: re-submitting updates, never duplicates ═══════════════

    /** @test */
    public function resubmitting_a_day_updates_existing_rows_instead_of_inserting_duplicates()
    {
        $this->postClass($this->teacher, '2026-12-01');
        $this->postClass($this->teacher, '2026-12-01', [$this->student->id => 'off', $this->student2->id => 'on'])
            ->assertSessionHas('status', 'Attendance updated for Tue, 01 Dec 2026.');

        $this->assertSame(2, Attendance::whereDate('created_at', '2026-12-01')->count());
        $this->assertSame('off', $this->rowsFor($this->student->id, '2026-12-01')->first()->status);
        $this->assertSame('on', $this->rowsFor($this->student2->id, '2026-12-01')->first()->status);
    }

    /** @test */
    public function first_submission_says_saved_and_second_says_updated()
    {
        $this->postClass($this->teacher, '2026-12-02')->assertSessionHas('status', 'Attendance saved for Wed, 02 Dec 2026.');
        $this->postClass($this->teacher, '2026-12-02')->assertSessionHas('status', 'Attendance updated for Wed, 02 Dec 2026.');
    }

    /** @test */
    public function resubmitting_collapses_pre_existing_duplicate_rows()
    {
        $this->allowLegacyDuplicates();
        $this->record($this->student->id, '2026-12-01', 'on');
        $this->record($this->student->id, '2026-12-01', 'on');

        $this->postClass($this->teacher, '2026-12-01', [$this->student->id => 'off', $this->student2->id => 'on']);

        $rows = $this->rowsFor($this->student->id, '2026-12-01');
        $this->assertCount(1, $rows);
        $this->assertSame('off', $rows->first()->status);
    }

    /** @test */
    public function resubmitting_fills_in_a_student_who_was_missing_that_day()
    {
        $this->record($this->student->id, '2026-12-01', 'on');   // student2 never marked

        $this->postClass($this->teacher, '2026-12-01', [$this->student->id => 'on', $this->student2->id => 'off']);

        $this->assertCount(1, $this->rowsFor($this->student->id, '2026-12-01'));
        $this->assertSame('off', $this->rowsFor($this->student2->id, '2026-12-01')->first()->status);
    }

    /** @test */
    public function single_student_save_from_student_page_does_not_duplicate_and_returns_there()
    {
        $this->record($this->student->id, '2026-12-01', 'on');

        $this->actingAs($this->teacher)->post('/attendances', [
            'student_ids' => [$this->student->id],
            'status' => [$this->student->id => 'off'],
            'class_id' => $this->classId, 'section_id' => $this->sectionId,
            'session_id' => $this->sessionId, 'course_id' => 0,
            'attendance_date' => '2026-12-01', 'return_to' => 'student',
        ])->assertRedirect(route('student.attendance.show', ['id' => $this->student->id, 'date' => '2026-12-01']));

        $rows = $this->rowsFor($this->student->id, '2026-12-01');
        $this->assertCount(1, $rows);
        $this->assertSame('off', $rows->first()->status);
    }

    // ══ 4. Single-record update (student attendance page buttons) ═════════

    /** @test */
    public function ct_can_flip_a_record_inside_the_window()
    {
        $att = $this->record($this->student->id, '2026-11-26', 'on');
        $this->actingAs($this->teacher)->post(route('attendance.update', $att->id))   // no 'present' → absent
            ->assertSessionHas('status');
        $this->assertSame('off', $att->fresh()->status);
    }

    /** @test */
    public function ct_cannot_flip_a_record_outside_the_window()
    {
        $att = $this->record($this->student->id, '2026-11-25', 'on');
        $this->actingAs($this->teacher)->post(route('attendance.update', $att->id))
            ->assertSessionHas('error');
        $this->assertSame('on', $att->fresh()->status);
    }

    /** @test */
    public function admin_can_flip_an_old_record()
    {
        $att = $this->record($this->student->id, '2026-09-15', 'off');
        $this->actingAs($this->admin)->post(route('attendance.update', $att->id), ['present' => '1'])
            ->assertSessionHas('status');
        $this->assertSame('on', $att->fresh()->status);
    }

    /** @test */
    public function other_sections_ct_cannot_flip_a_record()
    {
        $att = $this->record($this->student->id, '2026-12-02', 'on');
        $this->actingAs($this->otherTeacher)->post(route('attendance.update', $att->id))->assertStatus(403);
        $this->assertSame('on', $att->fresh()->status);
    }

    // ══ 5. Take / Edit Attendance page ════════════════════════════════════

    /** @test */
    public function take_page_shows_five_date_chips_with_marked_flags()
    {
        $this->record($this->student->id, '2026-11-30', 'on');

        $res = $this->actingAs($this->teacher)->get($this->takeUrl())->assertOk();
        $chips = $res->viewData('date_chips');

        $this->assertSame(
            ['2026-12-02', '2026-12-01', '2026-11-30', '2026-11-27', '2026-11-26'],
            $chips->map(fn ($c) => $c['date']->toDateString())->all()
        );
        $this->assertSame([false, false, true, false, false], $chips->pluck('marked')->all());
        $res->assertSee('Take / Edit Attendance');
    }

    /** @test */
    public function take_page_prefills_saved_statuses_and_offers_update()
    {
        $this->record($this->student->id, '2026-12-01', 'off');
        $this->record($this->student2->id, '2026-12-01', 'on');

        $res = $this->actingAs($this->teacher)->get($this->takeUrl('2026-12-01'))->assertOk();
        $res->assertViewHas('can_edit', true);
        $this->assertSame('off', $res->viewData('existing')[$this->student->id]);
        $res->assertSee('Update Attendance');
        $res->assertSee('already saved');
        $res->assertDontSee('Submit Attendance');
    }

    /** @test */
    public function take_page_for_an_unmarked_day_offers_submit()
    {
        $res = $this->actingAs($this->teacher)->get($this->takeUrl('2026-11-27'))->assertOk();
        $res->assertViewHas('can_edit', true);
        $res->assertSee('Submit Attendance');
        $res->assertSee('Not marked yet');
    }

    /** @test */
    public function take_page_is_read_only_for_ct_outside_the_window()
    {
        $this->record($this->student->id, '2026-11-25', 'off');

        $res = $this->actingAs($this->teacher)->get($this->takeUrl('2026-11-25'))->assertOk();
        $res->assertViewHas('can_edit', false);
        $res->assertSee('contact Admin');
        $res->assertDontSee('Update Attendance');
        $res->assertDontSee('Submit Attendance');
        $res->assertDontSee('name="student_ids[]"', false);
    }

    /** @test */
    public function take_page_is_editable_for_admin_on_an_old_date_with_any_date_picker()
    {
        $this->record($this->student->id, '2026-10-01', 'on');
        $res = $this->actingAs($this->admin)->get($this->takeUrl('2026-10-01'))->assertOk();
        $res->assertViewHas('can_edit', true);
        $res->assertSee('Update Attendance');
        $res->assertSee('Any date:');
    }

    /** @test */
    public function ct_does_not_get_the_free_date_picker()
    {
        $this->actingAs($this->teacher)->get($this->takeUrl())->assertOk()->assertDontSee('Any date:');
    }

    /** @test */
    public function take_page_explains_weekends_instead_of_erroring()
    {
        $res = $this->actingAs($this->teacher)->get($this->takeUrl('2026-11-28'))->assertOk();
        $res->assertViewHas('is_working_day', false);
        $res->assertSee('not a school working day');
        $res->assertDontSee('Submit Attendance');
    }

    /** @test */
    public function take_page_on_a_weekend_with_no_date_opens_the_last_working_day()
    {
        Carbon::setTestNow(Carbon::parse('2026-12-05 10:00:00')); // Saturday
        $res = $this->actingAs($this->teacher)->get($this->takeUrl())->assertOk();
        $this->assertSame('2026-12-04', $res->viewData('date')->toDateString());
        $res->assertViewHas('can_edit', true);
    }

    /** @test */
    public function take_page_rejects_future_dates_gracefully()
    {
        $res = $this->actingAs($this->admin)->get($this->takeUrl('2026-12-03'))->assertOk();
        $res->assertViewHas('can_edit', false);
        $res->assertSee('future date');
    }

    /** @test */
    public function take_page_survives_a_garbage_date()
    {
        $res = $this->actingAs($this->teacher)->get($this->takeUrl('not-a-date'))->assertOk();
        $this->assertSame('2026-12-02', $res->viewData('date')->toDateString());
    }

    /** @test */
    public function other_sections_ct_cannot_open_take_page()
    {
        $this->actingAs($this->otherTeacher)->get($this->takeUrl())->assertStatus(403);
    }

    // ══ 6. Attendance History grid ═══════════════════════════════════════

    /** @test */
    public function history_marks_only_window_days_editable_for_ct()
    {
        $res = $this->actingAs($this->teacher)
            ->get('/attendances/history?' . http_build_query([
                'class_id' => $this->classId, 'section_id' => $this->sectionId,
                'from' => '2026-11-23', 'to' => '2026-12-02',
            ]))->assertOk();

        $state = $res->viewData('column_state');
        $editable = collect($state)->filter(fn ($c) => $c['editable'])->keys()->all();
        $this->assertSame(['2026-11-26', '2026-11-27', '2026-11-30', '2026-12-01', '2026-12-02'], $editable);
        $this->assertFalse($state['2026-11-28']['working']);
        $res->assertSee('click <strong>Edit</strong>', false);
    }

    /** @test */
    public function history_marks_all_past_working_days_editable_for_admin()
    {
        $res = $this->actingAs($this->admin)
            ->get('/attendances/history?' . http_build_query([
                'class_id' => $this->classId, 'section_id' => $this->sectionId,
                'from' => '2026-11-23', 'to' => '2026-12-02',
            ]))->assertOk();

        $state = $res->viewData('column_state');
        $this->assertTrue($state['2026-11-23']['editable']);
        $this->assertTrue($state['2026-11-25']['editable']);
        $this->assertFalse($state['2026-11-29']['editable']); // Sunday
    }

    /** @test */
    public function history_edit_links_point_to_take_page_for_that_date()
    {
        $this->record($this->student->id, '2026-12-01', 'on');
        $res = $this->actingAs($this->teacher)->get('/attendances/history?class_id=' . $this->classId . '&section_id=' . $this->sectionId)->assertOk();
        $res->assertSee('date=2026-12-01', false);
        $res->assertDontSee('date=2026-11-25', false);
    }

    // ══ 7. Student attendance page ═══════════════════════════════════════

    /** @test */
    public function student_page_shows_change_buttons_inside_window_and_lock_outside()
    {
        $this->record($this->student->id, '2026-12-01', 'on');
        $this->record($this->student->id, '2026-11-20', 'on');

        $res = $this->actingAs($this->teacher)->get('/students/view/attendance/' . $this->student->id)->assertOk();
        $res->assertSee('Mark Absent');
        $res->assertSee('Contact Admin to edit');
        $this->assertCount(5, $res->viewData('editableDates'));
    }

    /** @test */
    public function student_page_offers_inline_mark_only_inside_window()
    {
        $in = $this->actingAs($this->teacher)->get('/students/view/attendance/' . $this->student->id . '?date=2026-11-27')->assertOk();
        $in->assertViewHas('canMarkSelected', true);
        $in->assertSee('Mark attendance for');

        $out = $this->actingAs($this->teacher)->get('/students/view/attendance/' . $this->student->id . '?date=2026-11-20')->assertOk();
        $out->assertViewHas('canMarkSelected', false);
        $out->assertDontSee('Mark attendance for');
        $out->assertSee('contact Admin');
    }

    /** @test */
    public function student_page_inline_mark_post_outside_window_is_rejected_server_side()
    {
        $this->actingAs($this->teacher)->post('/attendances', [
            'student_ids' => [$this->student->id],
            'status' => [$this->student->id => 'on'],
            'class_id' => $this->classId, 'section_id' => $this->sectionId,
            'session_id' => $this->sessionId, 'course_id' => 0,
            'attendance_date' => '2026-11-20', 'return_to' => 'student',
        ])->assertSessionHas('error');
        $this->assertCount(0, $this->rowsFor($this->student->id, '2026-11-20'));
    }

    // ══ 8. Dedupe command ════════════════════════════════════════════════

    /** @test */
    public function dedupe_dry_run_deletes_nothing()
    {
        $this->allowLegacyDuplicates();
        $this->record($this->student->id, '2026-11-02', 'on');
        $this->record($this->student->id, '2026-11-02', 'on');

        $this->artisan('attendance:dedupe')->assertExitCode(0);
        $this->assertCount(2, $this->rowsFor($this->student->id, '2026-11-02'));
    }

    /** @test */
    public function dedupe_force_keeps_the_most_recently_updated_row()
    {
        $this->allowLegacyDuplicates();
        $this->record($this->student->id, '2026-11-02', 'on', '2026-11-02 12:00:00');
        $this->record($this->student->id, '2026-11-02', 'off', '2026-11-03 09:00:00'); // later correction
        $this->record($this->student->id, '2026-11-03', 'on');                         // not a duplicate
        $this->record($this->student2->id, '2026-11-02', 'on');                        // different student

        $this->artisan('attendance:dedupe', ['--force' => true])->assertExitCode(0);

        $rows = $this->rowsFor($this->student->id, '2026-11-02');
        $this->assertCount(1, $rows);
        $this->assertSame('off', $rows->first()->status);
        $this->assertCount(1, $this->rowsFor($this->student->id, '2026-11-03'));
        $this->assertCount(1, $this->rowsFor($this->student2->id, '2026-11-02'));
    }

    /** @test */
    public function dedupe_reports_nothing_when_clean()
    {
        $this->record($this->student->id, '2026-11-02', 'on');
        $this->artisan('attendance:dedupe')->expectsOutput('No duplicate attendance records found.')->assertExitCode(0);
    }

    // ══ 9. Teacher dashboard card ═══════════════════════════════════════

    /** @test */
    public function dashboard_card_lists_recent_unmarked_days_with_links()
    {
        $this->record($this->student->id, '2026-12-01', 'on');
        $this->record($this->student->id, '2026-11-27', 'on');

        $res = $this->actingAs($this->teacher)->get('/home')->assertOk();
        $unmarked = collect($res->viewData('unmarkedDaysByCt'))->first();
        // Today is excluded (it has its own status); 30 Nov and 26 Nov are missing.
        $this->assertSame(['2026-11-30', '2026-11-26'], $unmarked->map->toDateString()->all());
        $res->assertSee('Not marked:');
        $res->assertSee('date=2026-11-30', false);
        $res->assertSee('You can correct the last 5 working days');
    }

    /** @test */
    public function dashboard_card_says_no_school_on_weekends()
    {
        Carbon::setTestNow(Carbon::parse('2026-12-05 10:00:00')); // Saturday
        $this->actingAs($this->teacher)->get('/home')->assertOk()
            ->assertSee('No school today')
            ->assertDontSee('Attendance not taken yet for today.');
    }

    // ══ 10. Double-submit protection ════════════════════════════════════

    /** @test */
    public function submitting_the_same_form_twice_saves_one_set_of_rows()
    {
        $this->postClass($this->teacher, '2026-12-02');
        $this->postClass($this->teacher, '2026-12-02');

        $this->assertSame(2, Attendance::whereDate('created_at', '2026-12-02')->count()); // 2 students, 1 row each
    }

    /** @test */
    public function database_refuses_a_second_row_for_the_same_student_and_day()
    {
        $this->record($this->student->id, '2026-12-01', 'on');

        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->record($this->student->id, '2026-12-01', 'on');
    }

    /** @test */
    public function a_simultaneous_duplicate_submission_is_retried_as_an_update()
    {
        // Simulate the race: the other request's rows are already saved, but
        // this request's "does a row exist?" check ran just before that and
        // saw nothing — so it tries to INSERT and hits the unique index.
        $this->record($this->student->id, '2026-12-01', 'on');

        $repo = new class extends \App\Repositories\AttendanceRepository {
            public $calls = 0;
            protected function findExistingForDay(array $row)
            {
                return $this->calls++ === 0 ? collect() : parent::findExistingForDay($row);
            }
        };

        $repo->saveAttendance([
            'student_ids' => [$this->student->id],
            'status' => [$this->student->id => 'off'],
            'class_id' => $this->classId, 'section_id' => $this->sectionId,
            'session_id' => $this->sessionId, 'course_id' => 0,
            'attendance_date' => '2026-12-01',
        ]);

        $rows = $this->rowsFor($this->student->id, '2026-12-01');
        $this->assertCount(1, $rows);
        $this->assertSame('off', $rows->first()->status);
        $this->assertGreaterThan(1, $repo->calls, 'should have retried after the unique-index clash');
    }

    /** @test */
    public function migration_removes_existing_duplicates_before_adding_the_unique_rule()
    {
        $migration = new \AddUniqueStudentDayIndexToAttendancesTable();
        $migration->down(); // back to the pre-fix schema, where duplicates were possible

        $this->record($this->student->id, '2026-07-28', 'on', '2026-07-28 12:00:00');
        $this->record($this->student->id, '2026-07-28', 'off', '2026-07-29 08:00:00'); // latest correction
        $this->record($this->student2->id, '2026-07-28', 'on');
        $this->record($this->student->id, '2026-07-31', 'on');

        $migration->up();

        $rows = $this->rowsFor($this->student->id, '2026-07-28');
        $this->assertCount(1, $rows);
        $this->assertSame('off', $rows->first()->status);
        $this->assertCount(1, $this->rowsFor($this->student2->id, '2026-07-28'));
        $this->assertCount(1, $this->rowsFor($this->student->id, '2026-07-31'));

        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->record($this->student->id, '2026-07-31', 'on'); // rule is in place again
    }

    /** @test */
    public function attendance_forms_block_a_second_click()
    {
        $this->actingAs($this->teacher)->get($this->takeUrl())->assertOk()
            ->assertSee('id="attendanceForm" data-submit-once', false);

        $this->record($this->student->id, '2026-12-01', 'on');
        $this->actingAs($this->teacher)->get('/students/view/attendance/' . $this->student->id . '?date=2026-11-27')->assertOk()
            ->assertSee('data-submit-once', false)
            ->assertSee("form.hasAttribute('data-submit-once')", false); // handler present in layout
    }

    // ══ 11. Downstream: report no longer double counts ═══════════════════

    /** @test */
    public function attendance_report_counts_a_resubmitted_day_once()
    {
        DB::table('school_sessions')->where('id', $this->sessionId)->update(['start_date' => '2026-11-30']);
        $this->postClass($this->teacher, '2026-12-01');
        $this->postClass($this->teacher, '2026-12-01');

        $res = $this->actingAs($this->admin)->get('/students/view/attendance-report/' . $this->student->id)->assertOk();
        $this->assertSame(1, $res->viewData('totalPresent'));
        $this->assertSame(3, $res->viewData('totalWorkingDays')); // 30 Nov, 1 Dec, 2 Dec
    }
}
