<?php

namespace Tests\Feature;

use App\Models\Approval\ApprovalRequest;
use App\Models\NikkahApplication;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Approvals\ApprovalEngine;
use App\Services\Approvals\WorkflowManager;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Needs MySQL/MariaDB: DB_CONNECTION=mysql DB_DATABASE=umsc_test php artisan test --filter=ApprovalHttpTest */
class ApprovalHttpTest extends TestCase
{
    use RefreshDatabase;

    private array $u = [];
    private NikkahApplication $rec;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        \App\Services\Approvals\ApprovalPermissions::install();
        app(WorkflowManager::class)->installDefaults();

        $this->u['imaam'] = $this->user('imaam', 'Kampala', 'Central', 'Kawempe');
        $this->u['sheikh'] = $this->user('county_sheikh', 'Kampala', 'Central', 'Kawempe');
        $this->u['other'] = $this->user('county_sheikh', 'Wakiso', 'Central', 'Busiro');
        $this->u['khadhi'] = $this->user('district_khadhi', 'Kampala', 'Central');
        $this->u['director'] = $this->user('director');

        $by = $this->u['imaam'];
        $this->rec = NikkahApplication::create([
            'application_id' => 'NK-1', 'status' => 'submitted', 'groom_given_name' => 'Ali', 'groom_surname' => 'Musa',
            'bride_given_name' => 'Aisha', 'bride_surname' => 'Nabirye', 'created_by' => $by->id,
            'officer_region' => $by->region, 'officer_district' => $by->district, 'officer_county' => $by->county,
        ]);
    }

    private function user(string $slug, ?string $district = null, ?string $region = null, ?string $county = null): User
    {
        static $n = 100;
        $n++;

        return User::create(['username' => "h{$n}", 'email' => "h{$n}@t.test", 'password' => 'x', 'firstname' => ucfirst($slug), 'lastname' => (string) $n,
            'role_id' => Role::where('slug', $slug)->value('id'), 'account_status' => 10, 'registration_status' => 1, 'district' => $district,
            'region' => $region, 'county' => $county, 'user_role' => 1, 'gender' => 'male', 'phonenumber' => '0700', 'country' => 'Uganda']);
    }

    private function as(string $who)
    {
        (function () { self::$resolved = false; self::$cachedUser = null; })->bindTo(null, AccessControl::class)();

        return $this->withSession(['LoggedAdmin' => $this->u[$who]->id]);
    }

    private function req(): ApprovalRequest
    {
        return app(ApprovalEngine::class)->requestFor($this->rec);
    }

    public function test_inbox_shows_only_my_jurisdiction(): void
    {
        $this->as('sheikh')->get('/approvals')->assertOk()->assertSee('Awaiting me')->assertSee('Ali');
        $this->as('other')->get('/approvals')->assertOk()->assertDontSee('NK-1');
    }

    public function test_case_page_visibility(): void
    {
        $id = $this->req()->id;
        $this->as('sheikh')->get("/approvals/{$id}")->assertOk()->assertSee('Approval chain')->assertSee('Full trail')->assertSee('County Sheikh review');
        $this->as('other')->get("/approvals/{$id}")->assertNotFound();
        $this->as('director')->get("/approvals/{$id}")->assertOk();
    }

    public function test_act_endpoint_approve_and_refuse(): void
    {
        $id = $this->req()->id;
        $this->as('other')->postJson("/approvals/{$id}/act", ['action' => 'approve'])->assertStatus(404);
        $this->as('khadhi')->postJson("/approvals/{$id}/act", ['action' => 'approve'])->assertStatus(403)->assertJson(['success' => false]);

        $res = $this->as('sheikh')->postJson("/approvals/{$id}/act", ['action' => 'approve', 'comment' => 'Looks right', 'lock_version' => $this->req()->lock_version])->assertOk();
        $this->assertTrue($res->json('success'));
        $this->assertSame('District Khadhi verification', $res->json('case.current_step.name'));

        // stale page
        $this->as('khadhi')->postJson("/approvals/{$id}/act", ['action' => 'comment', 'comment' => 'hello', 'lock_version' => 0])->assertStatus(409);
        $this->as('khadhi')->postJson("/approvals/{$id}/act", ['action' => 'return', 'target' => 'originator', 'comment' => 'x'])->assertStatus(422);
        $this->as('khadhi')->postJson("/approvals/{$id}/act", ['action' => 'return', 'target' => 'originator', 'reason' => 'other', 'comment' => 'Photo is unreadable'])->assertOk();
    }

    public function test_record_page_shows_approval_panel(): void
    {
        $this->as('director')->get("/records/nikah/{$this->rec->id}")->assertOk()->assertSee('Approval')->assertSee('County Sheikh review')->assertSee('Override')->assertDontSee('rec-decide__btn');
        $this->as('sheikh')->get("/records/nikah/{$this->rec->id}")->assertOk()->assertSee('data-ap-act="approve"', false)->assertSee('Send back');
    }

    public function test_pages_render(): void
    {
        $this->as('director')->get('/approvals/monitor')->assertOk()->assertSee('Approval monitor');
        $this->as('director')->get('/approvals/delegations')->assertOk()->assertSee('Delegate my approvals');
        $this->as('director')->get('/approvals/workflows')->assertOk()->assertSee('Nikah')->assertSee('Reasons');
        $this->as('director')->get('/approvals/workflows/nikah')->assertOk()->assertSee('dz-chain', false)->assertSee('County Sheikh review');
        $this->as('director')->get('/users/dashboard')->assertOk()->assertSee('Approvals');
        $this->as('sheikh')->get('/approvals/workflows')->assertStatus(403);
        $this->as('sheikh')->get('/approvals/monitor')->assertStatus(403);
    }

    public function test_designer_save_simulate_publish(): void
    {
        $state = fn () => app(WorkflowManager::class)->draftFor(\App\Models\Approval\ApprovalWorkflow::where('module', 'nikah')->first())->steps->map->toArray()->all();
        $steps = $state();
        $steps[0]['name'] = 'Renamed first step';

        $this->as('director')->postJson('/approvals/workflows/nikah/save', ['steps' => [['name' => '', 'approver_type' => 'role']], 'settings' => []])->assertStatus(422);
        $this->as('director')->postJson('/approvals/workflows/nikah/save', ['steps' => $steps, 'settings' => ['resubmit_mode' => 'restart']])->assertOk()->assertJson(['success' => true]);

        $sim = $this->as('director')->postJson('/approvals/workflows/nikah/simulate', ['steps' => $steps, 'settings' => [], 'officer_county' => 'Kawempe', 'officer_district' => 'Kampala', 'officer_region' => 'Central', 'submitter_role_id' => $this->u['imaam']->role_id])->assertOk();
        $this->assertSame('Renamed first step', $sim->json('rows.0.name'));
        $this->assertNotEmpty($sim->json('rows.0.people'));

        $this->as('director')->postJson('/approvals/workflows/nikah/publish', ['note' => 'rename', 'reroute' => true])->assertOk()->assertJson(['success' => true, 'version' => 2]);
        $this->assertSame('Renamed first step', $this->req()->fresh()->steps->first()->name);
        $this->as('director')->postJson('/approvals/workflows/nikah/toggle', ['active' => false])->assertOk();
    }

    public function test_delegation_flow(): void
    {
        $body = ['delegate_id' => $this->u['khadhi']->id, 'starts_at' => now()->subHour()->toDateTimeString(), 'ends_at' => now()->addDay()->toDateTimeString()];
        $this->as('sheikh')->postJson('/approvals/delegations', $body)->assertOk();
        $this->as('sheikh')->postJson('/approvals/delegations', ['delegate_id' => $this->u['sheikh']->id] + $body)->assertStatus(422);
        $this->assertSame(1, app(\App\Services\Approvals\ApproverResolver::class)->awaiting($this->u['khadhi'])->count());
        $this->as('khadhi')->get('/approvals')->assertOk()->assertSee('covering for');
    }

    public function test_legacy_status_endpoint_is_bridged(): void
    {
        $url = "/applications/{$this->rec->id}/update-status";
        $this->as('director')->postJson($url, ['status' => 'approved'])->assertStatus(403)->assertJsonStructure(['message', 'redirect']);
        $this->assertSame('submitted', $this->rec->fresh()->status);

        $this->as('sheikh')->postJson($url, ['status' => 'approved'])->assertOk()->assertJson(['success' => true]);
        $this->assertSame('District Khadhi verification', $this->req()->fresh()->currentStep->name);
        $this->assertSame('submitted', $this->rec->fresh()->status);
    }
}
