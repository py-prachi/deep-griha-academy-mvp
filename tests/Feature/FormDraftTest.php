<?php

namespace Tests\Feature;

use App\Models\LessonPlan;
use App\Models\Promotion;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Auto-save / restore of unsaved entries (public/js/form-draft.js).
 *
 * The saving and restoring itself happens in the browser; these tests check
 * the server side of it: which forms opt in (and that view-only ones don't),
 * that the layout tells the script whether the last save succeeded, the
 * keep-alive endpoint, and the friendly "session expired" page.
 */
class FormDraftTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;
    protected $teacher;
    protected $student;
    protected $sessionId;
    protected $classId;
    protected $sectionId;
    protected $ppClassId;
    protected $ppSectionId;
    protected $subject;

    protected function setUp(): void
    {
        parent::setUp();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        foreach (['view users', 'save marks', 'view exams', 'view academic settings'] as $p) {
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
            'class_name' => 'Class 3', 'session_id' => $this->sessionId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->sectionId = DB::table('sections')->insertGetId([
            'section_name' => 'A', 'room_no' => '101', 'class_id' => $this->classId,
            'session_id' => $this->sessionId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->ppClassId = DB::table('school_classes')->insertGetId([
            'class_name' => 'Nursery', 'session_id' => $this->sessionId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->ppSectionId = DB::table('sections')->insertGetId([
            'section_name' => 'A', 'room_no' => '1', 'class_id' => $this->ppClassId,
            'session_id' => $this->sessionId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->admin = User::factory()->create(['role' => 'admin', 'password' => Hash::make('password')]);
        $this->admin->assignRole('admin');
        $this->teacher = User::factory()->create(['role' => 'teacher', 'password' => Hash::make('password')]);
        $this->teacher->assignRole('teacher');
        $this->teacher->givePermissionTo(['view users', 'save marks', 'view exams']);
        $this->student = User::factory()->create(['role' => 'student', 'password' => Hash::make('password')]);
        $this->student->assignRole('student');

        Promotion::create([
            'student_id' => $this->student->id, 'session_id' => $this->sessionId,
            'class_id' => $this->classId, 'section_id' => $this->sectionId, 'id_card_number' => 'T-1',
        ]);

        $this->subject = Subject::create([
            'name' => 'Mathematics', 'code' => 'MATH', 'sort_order' => 1, 'is_active' => true, 'mark_type' => 'marks',
        ]);
        DB::table('subject_teachers')->insert([
            'teacher_id' => $this->teacher->id, 'subject_id' => $this->subject->id,
            'class_id' => $this->classId, 'section_id' => $this->sectionId, 'session_id' => $this->sessionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('class_subjects')->insert([
            'class_id' => $this->classId, 'subject_id' => $this->subject->id, 'session_id' => $this->sessionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // Same teacher is CT of Class 3 A and Nursery A in these tests.
        foreach ([[$this->classId, $this->sectionId], [$this->ppClassId, $this->ppSectionId]] as [$c, $s]) {
            DB::table('class_teachers')->insert([
                'teacher_id' => $this->teacher->id, 'class_id' => $c, 'section_id' => $s,
                'session_id' => $this->sessionId, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function marksEntryUrl(): string
    {
        return '/marks2/entry?' . http_build_query([
            'subject_id' => $this->subject->id, 'class_id' => $this->classId,
            'section_id' => $this->sectionId, 'term' => 1,
        ]);
    }

    private function marksDraftKey(): string
    {
        return 'data-draft="marks_' . $this->subject->id . '_' . $this->classId . '_' . $this->sectionId . '_t1"';
    }

    // ── Layout wiring ─────────────────────────────────────────────────────

    /** @test */
    public function logged_in_pages_load_the_draft_script_with_the_users_id()
    {
        $html = $this->actingAs($this->teacher)->get($this->marksEntryUrl())->assertOk()->getContent();

        $this->assertStringContainsString('js/form-draft.js', $html);
        $this->assertStringContainsString('userId: ' . $this->teacher->id, $html);
        $this->assertStringContainsString(json_encode(route('keep-alive')), $html);
    }

    /** @test */
    public function a_normal_page_load_does_not_confirm_any_draft_as_saved()
    {
        $html = $this->actingAs($this->teacher)->get($this->marksEntryUrl())->getContent();
        $this->assertStringContainsString('FormDraft.afterSubmit(false)', $html);
    }

    /** @test */
    public function the_page_after_a_successful_save_confirms_the_draft_as_saved()
    {
        $this->actingAs($this->teacher)->from($this->marksEntryUrl())->post('/marks2/store', [
            'subject_id' => $this->subject->id, 'class_id' => $this->classId,
            'section_id' => $this->sectionId, 'term' => 1,
            'marks' => [$this->student->id => ['test' => 10]],
        ])->assertRedirect($this->marksEntryUrl());

        $html = $this->get($this->marksEntryUrl())->getContent();
        $this->assertStringContainsString('Marks saved successfully', $html);
        $this->assertStringContainsString('FormDraft.afterSubmit(true)', $html);
    }

    /** @test */
    public function a_validation_error_does_not_confirm_the_draft_as_saved()
    {
        $this->actingAs($this->teacher)
            ->from('/learning-standard/create')
            ->post('/learning-standard', [
                'class_id' => $this->classId, 'section_id' => $this->sectionId, 'subject_id' => $this->subject->id,
            ])->assertSessionHasErrors();

        $html = $this->get('/learning-standard/create?' . http_build_query([
            'class_id' => $this->classId, 'section_id' => $this->sectionId, 'subject_id' => $this->subject->id,
        ]))->getContent();
        $this->assertStringContainsString('FormDraft.afterSubmit(false)', $html);
    }

    // ── Keep-alive ────────────────────────────────────────────────────────

    /** @test */
    public function keep_alive_answers_logged_in_users_with_no_content()
    {
        $this->actingAs($this->teacher)->get('/keep-alive')->assertNoContent();
    }

    /** @test */
    public function keep_alive_does_not_log_anyone_in()
    {
        $this->get('/keep-alive')->assertRedirect('/login');
    }

    // ── Which forms auto-save ─────────────────────────────────────────────

    /** @test */
    public function marks_entry_auto_saves_for_the_subject_teacher()
    {
        $html = $this->actingAs($this->teacher)->get($this->marksEntryUrl())->getContent();
        $this->assertStringContainsString($this->marksDraftKey(), $html);
        $this->assertStringContainsString('data-submit-once', $html);
    }

    /** @test */
    public function view_only_marks_entry_does_not_auto_save()
    {
        $html = $this->actingAs($this->admin)->get($this->marksEntryUrl())->assertOk()->getContent();
        $this->assertStringContainsString('View only', $html);
        $this->assertStringNotContainsString('data-draft=', $html);
    }

    /** @test */
    public function marks_drafts_are_kept_separately_per_term()
    {
        $html = $this->actingAs($this->teacher)->get(str_replace('term=1', 'term=2', $this->marksEntryUrl()))->getContent();
        $this->assertStringContainsString('_t2"', $html);
        $this->assertStringNotContainsString($this->marksDraftKey(), $html);
    }

    /** @test */
    public function ct_remarks_form_auto_saves()
    {
        $html = $this->actingAs($this->teacher)->get('/marks2/observations?' . http_build_query([
            'class_id' => $this->classId, 'section_id' => $this->sectionId, 'term' => 1,
        ]))->assertOk()->getContent();
        $this->assertStringContainsString(
            'data-draft="observations_' . $this->classId . '_' . $this->sectionId . '_t1"', $html);
    }

    /** @test */
    public function learning_standard_new_entry_auto_saves_per_subject()
    {
        $html = $this->actingAs($this->teacher)->get('/learning-standard/create?' . http_build_query([
            'class_id' => $this->classId, 'section_id' => $this->sectionId, 'subject_id' => $this->subject->id,
        ]))->assertOk()->getContent();
        $this->assertStringContainsString(
            'data-draft="learning_standard_new_' . $this->classId . '_' . $this->sectionId . '_' . $this->subject->id . '"', $html);
        $this->assertStringContainsString('data-submit-once', $html);
    }

    /** @test */
    public function learning_standard_edit_auto_saves_per_entry()
    {
        $plan = LessonPlan::create([
            'session_id' => $this->sessionId, 'teacher_id' => $this->teacher->id,
            'class_id' => $this->classId, 'section_id' => $this->sectionId, 'subject_id' => $this->subject->id,
            'month' => 'june', 'days_allocated' => 5, 'chapter_name' => 'Fractions', 'status' => 'planned',
        ]);
        $html = $this->actingAs($this->teacher)->get("/learning-standard/{$plan->id}/edit")->assertOk()->getContent();
        $this->assertStringContainsString('data-draft="learning_standard_' . $plan->id . '"', $html);
    }

    /** @test */
    public function pre_primary_skill_grades_auto_save_per_page()
    {
        Promotion::create([
            'student_id' => User::factory()->create(['role' => 'student'])->id, 'session_id' => $this->sessionId,
            'class_id' => $this->ppClassId, 'section_id' => $this->ppSectionId, 'id_card_number' => 'N-1',
        ]);
        $html = $this->actingAs($this->teacher)->get('/preprimary/entry?' . http_build_query([
            'class_id' => $this->ppClassId, 'section_id' => $this->ppSectionId, 'term' => 1,
        ]))->assertOk()->getContent();
        $this->assertStringContainsString(
            'data-draft="preprimary_' . $this->ppClassId . '_' . $this->ppSectionId . '_t1_p1"', $html);
    }

    /** @test */
    public function pre_primary_remarks_auto_save()
    {
        $html = $this->actingAs($this->teacher)->get('/preprimary/narratives?' . http_build_query([
            'class_id' => $this->ppClassId, 'section_id' => $this->ppSectionId, 'term' => 1,
        ]))->assertOk()->getContent();
        $this->assertStringContainsString(
            'data-draft="narratives_' . $this->ppClassId . '_' . $this->ppSectionId . '_t1"', $html);
    }

    /** @test */
    public function saving_pre_primary_grades_returns_to_the_same_page_of_students()
    {
        $this->actingAs($this->teacher)->post('/preprimary/entry', [
            'class_id' => $this->ppClassId, 'section_id' => $this->ppSectionId, 'term' => 1, 'page' => 2,
            'grades' => [],
        ])->assertRedirect(route('preprimary.entry', [
            'class_id' => $this->ppClassId, 'section_id' => $this->ppSectionId, 'term' => 1, 'page' => 2,
        ]));
    }

    /** @test */
    public function event_log_activity_form_auto_saves_and_cannot_be_closed_by_a_stray_click()
    {
        $html = $this->actingAs($this->teacher)->get('/calendar-event')->assertOk()->getContent();
        $this->assertStringContainsString("FormDraft.attach(document.getElementById('createEventForm'), { key: 'event_new', manual: true })", $html);
        $this->assertStringContainsString('id="createEventModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static"', $html);
        $this->assertStringContainsString('eventDraft.clear()', $html);
    }

    /** @test */
    public function lesson_planning_forms_use_the_shared_draft_script()
    {
        $html = view('lesson-planning._draft-autosave', ['formId' => 'lesson-form', 'draftKey' => 'dga_draft_x'])->render();
        $this->assertStringContainsString('FormDraft.attach(form, { key: key })', $html);
        $this->assertStringContainsString('"dga_draft_x"', $html);
    }

    // ── Session expired ───────────────────────────────────────────────────

    /** @test */
    public function session_expired_page_reassures_that_entries_are_kept()
    {
        $html = view('errors.419')->render();
        $this->assertStringContainsString('Your entries are not lost', $html);
        $this->assertStringContainsString('Restore', $html);
    }
}
