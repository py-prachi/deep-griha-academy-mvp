<?php

namespace Tests\Feature;

use App\Models\Promotion;
use App\Models\Subject;
use App\Models\User;
use App\Support\HelpContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class HelpPageTest extends TestCase
{
    use RefreshDatabase;

    protected $sessionId;
    protected $classId;
    protected $sectionId;
    protected $ppClassId;
    protected $ppSectionId;

    protected function setUp(): void
    {
        parent::setUp();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        foreach (['admin', 'teacher', 'student'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        $this->sessionId = DB::table('school_sessions')->insertGetId([
            'session_name' => '2026-2027', 'created_at' => now(), 'updated_at' => now(),
        ]);
        [$this->classId, $this->sectionId] = $this->makeClass('Class 3');
        [$this->ppClassId, $this->ppSectionId] = $this->makeClass('Nursery');
    }

    private function makeClass(string $name): array
    {
        $c = DB::table('school_classes')->insertGetId([
            'class_name' => $name, 'session_id' => $this->sessionId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $s = DB::table('sections')->insertGetId([
            'section_name' => 'A', 'room_no' => '1', 'class_id' => $c,
            'session_id' => $this->sessionId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return [$c, $s];
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['role' => $role]);
        $u->assignRole($role);
        return $u;
    }

    private function makeCt(User $t, $classId, $sectionId): void
    {
        DB::table('class_teachers')->insert([
            'teacher_id' => $t->id, 'class_id' => $classId, 'section_id' => $sectionId,
            'session_id' => $this->sessionId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function activeTab(string $html): ?string
    {
        return preg_match('/class="nav-link active" id="tab-([a-z]+)"/', $html, $m) ? $m[1] : null;
    }

    private function tabKeys(string $html): array
    {
        preg_match_all('/id="tab-([a-z]+)"/', $html, $m);
        return $m[1];
    }

    // ── Access ────────────────────────────────────────────────────────────

    /** @test */
    public function guests_are_sent_to_login()
    {
        $this->get('/help')->assertRedirect('/login');
    }

    /** @test */
    public function admin_sees_every_tab_and_starts_on_admin()
    {
        $html = $this->actingAs($this->user('admin'))->get('/help')->assertOk()->getContent();

        $this->assertSame(['start', 'admin', 'teacher', 'ct', 'subject', 'preprimary', 'student', 'faq'], $this->tabKeys($html));
        $this->assertSame('admin', $this->activeTab($html));
        $this->assertStringContainsString('Who can do what', $html);
        $this->assertStringContainsString('Collect Fee', $html);
        $this->assertStringContainsString('href="' . route('fees.collect') . '"', $html);
    }

    /** @test */
    public function class_teacher_sees_teacher_tabs_only_and_starts_on_class_teacher()
    {
        $t = $this->user('teacher');
        $this->makeCt($t, $this->classId, $this->sectionId);

        $html = $this->actingAs($t)->get('/help')->assertOk()->getContent();

        $this->assertSame(['start', 'teacher', 'ct', 'subject', 'preprimary', 'faq'], $this->tabKeys($html));
        $this->assertSame('ct', $this->activeTab($html));
        $this->assertMatchesRegularExpression('/id="tab-ct".*?badge-mine[^>]*>You</s', $html);
        $this->assertStringNotContainsString('Collect Fee', $html);
        $this->assertStringContainsString('href="' . route('attendance.index') . '"', $html);
    }

    /** @test */
    public function pre_primary_class_teacher_starts_on_pre_primary()
    {
        $t = $this->user('teacher');
        $this->makeCt($t, $this->ppClassId, $this->ppSectionId);

        $html = $this->actingAs($t)->get('/help')->getContent();
        $this->assertSame('preprimary', $this->activeTab($html));
    }

    /** @test */
    public function subject_teacher_starts_on_subject_teacher()
    {
        $t = $this->user('teacher');
        $subject = Subject::create(['name' => 'Maths', 'code' => 'M', 'sort_order' => 1, 'is_active' => true, 'mark_type' => 'marks']);
        DB::table('subject_teachers')->insert([
            'teacher_id' => $t->id, 'subject_id' => $subject->id, 'class_id' => $this->classId,
            'section_id' => $this->sectionId, 'session_id' => $this->sessionId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $html = $this->actingAs($t)->get('/help')->getContent();
        $this->assertSame('subject', $this->activeTab($html));
    }

    /** @test */
    public function teacher_without_assignments_starts_on_all_teachers()
    {
        $html = $this->actingAs($this->user('teacher'))->get('/help')->getContent();
        $this->assertSame('teacher', $this->activeTab($html));
        $this->assertStringNotContainsString('badge-mine ms-1">You', $html);
    }

    /** @test */
    public function student_sees_only_student_material()
    {
        $s = $this->user('student');
        $html = $this->actingAs($s)->get('/help')->assertOk()->getContent();

        $this->assertSame(['start', 'student', 'faq'], $this->tabKeys($html));
        $this->assertSame('student', $this->activeTab($html));
        $this->assertStringNotContainsString('Collect Fee', $html);
        $this->assertStringNotContainsString('Enter Marks', $html);
        $this->assertStringNotContainsString('Who can do what', $html);
        // Teacher-only FAQ entries are filtered out; shared ones stay.
        $this->assertStringNotContainsString('I can’t edit attendance', str_replace("'", '’', html_entity_decode($html, ENT_QUOTES)));
        $this->assertStringContainsString('I forgot my password.', $html);
    }

    /** @test */
    public function a_tab_can_be_opened_from_the_address()
    {
        $html = $this->actingAs($this->user('admin'))->get('/help?tab=faq')->getContent();
        $this->assertSame('faq', $this->activeTab($html));

        $html = $this->actingAs($this->user('student'))->get('/help?tab=admin')->getContent();
        $this->assertSame('student', $this->activeTab($html), 'a tab the user cannot see is ignored');
    }

    // ── Content stays in step with the app ───────────────────────────────

    /** @test */
    public function every_help_link_points_at_a_real_page()
    {
        foreach (HelpContent::tabs() as $key => $tab) {
            foreach ($tab['sections'] as $section) {
                foreach ($section['features'] as $f) {
                    if (empty($f['link']['route'])) {
                        continue;
                    }
                    $this->assertTrue(Route::has($f['link']['route']), "Help tab '$key', feature '{$f['title']}' links to missing route '{$f['link']['route']}'");
                }
            }
        }
    }

    /** @test */
    public function every_feature_has_a_title_and_an_explanation()
    {
        foreach (HelpContent::tabs() as $key => $tab) {
            $this->assertNotEmpty($tab['sections'], "Tab $key has no sections");
            foreach ($tab['sections'] as $section) {
                foreach ($section['features'] as $f) {
                    $this->assertNotEmpty($f['title']);
                    $this->assertTrue(!empty($f['summary']) || !empty($f['steps']), "'{$f['title']}' explains nothing");
                }
            }
        }
    }

    // ── Reachable from the dashboard ─────────────────────────────────────

    /** @test */
    public function help_is_on_the_dashboard_and_in_the_menu()
    {
        $html = $this->actingAs($this->user('admin'))->get('/home')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#href="' . preg_quote(route('help'), '#') . '"[^>]*>\s*<i class="bi bi-question-circle me-1"></i> Help#', $html);
        $this->assertStringContainsString('<span class="ms-2 d-inline d-sm-none d-md-none d-xl-inline">Help</span>', $html);
    }

    /** @test */
    public function help_is_in_the_teacher_menu_too()
    {
        $t = $this->user('teacher');
        $this->makeCt($t, $this->classId, $this->sectionId);
        $html = $this->actingAs($t)->get('/home')->assertOk()->getContent();
        $this->assertStringContainsString('href="' . route('help') . '"', $html);
    }
}
