<?php

namespace Tests\Feature;

use App\Models\Approval\ApprovalAction;
use App\Models\Approval\ApprovalWorkflow;
use App\Models\NikkahApplication;
use App\Models\Role;
use App\Models\User;
use App\Services\Approvals\ApprovalEngine;
use App\Services\Approvals\ApprovalException;
use App\Services\Approvals\WorkflowManager;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Needs MySQL/MariaDB: DB_CONNECTION=mysql DB_DATABASE=umsc_test php artisan test --filter=ApprovalEngineTest */
class ApprovalEngineTest extends TestCase
{
    use RefreshDatabase;

    private ApprovalEngine $engine;
    private array $u = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        \App\Services\Approvals\ApprovalPermissions::install();
        app(WorkflowManager::class)->installDefaults();
        $this->engine = app(ApprovalEngine::class);

        $this->u['imaam'] = $this->user('imaam', 'Kampala', 'Central', 'Kawempe');
        $this->u['sheikh'] = $this->user('county_sheikh', 'Kampala', 'Central', 'Kawempe');
        $this->u['khadhi'] = $this->user('district_khadhi', 'Kampala', 'Central');
        $this->u['regional'] = $this->user('regional_assistant', null, 'Central');
        $this->u['director'] = $this->user('director');
        $this->u['otherSheikh'] = $this->user('county_sheikh', 'Wakiso', 'Central', 'Busiro');
    }

    private function user(string $slug, ?string $district = null, ?string $region = null, ?string $county = null): User
    {
        static $n = 0;
        $n++;

        return User::create([
            'username' => "u{$n}", 'email' => "u{$n}@t.test", 'password' => 'x', 'firstname' => ucfirst($slug), 'lastname' => (string) $n,
            'role_id' => Role::where('slug', $slug)->value('id'), 'account_status' => 10, 'registration_status' => 1,
            'district' => $district, 'region' => $region, 'county' => $county, 'user_role' => 1, 'gender' => 'male',
            'phonenumber' => '0700', 'country' => 'Uganda',
        ]);
    }

    private function record(?User $by = null): NikkahApplication
    {
        $by ??= $this->u['imaam'];

        return NikkahApplication::create(array_merge([
            'application_id' => 'NK-' . uniqid(), 'status' => 'submitted',
            'groom_given_name' => 'A', 'groom_surname' => 'B', 'bride_given_name' => 'C', 'bride_surname' => 'D',
        ], ['created_by' => $by->id, 'officer_region' => $by->region, 'officer_district' => $by->district, 'officer_county' => $by->county]));
    }

    private function request(NikkahApplication $r)
    {
        return $this->engine->requestFor($r->fresh());
    }

    public function test_new_record_enters_chain_at_county_sheikh(): void
    {
        $rec = $this->record();
        $req = $this->request($rec);

        $this->assertSame('in_progress', $req->status);
        $this->assertSame('County Sheikh review', $req->currentStep->name);
        $this->assertSame('county', $req->currentStep->scope_type);
        $this->assertSame('Kawempe', $req->currentStep->scope_value);
    }

    public function test_full_chain_finalises_the_record(): void
    {
        $rec = $this->record();
        $req = $this->request($rec);

        foreach (['sheikh', 'khadhi', 'regional', 'director'] as $who) {
            $req = $this->engine->approve($req, $this->u[$who], 'ok');
        }

        $this->assertSame('approved', $req->status);
        $this->assertSame('approved', $rec->fresh()->status);
        $this->assertNotNull($rec->fresh()->approved_at);
        $this->assertTrue($this->engine->verifyChain($req)['valid']);
    }

    public function test_decided_records_are_adopted_as_closed_cases(): void
    {
        $by = $this->u['imaam'];
        $rec = NikkahApplication::create([
            'application_id' => 'NK-' . uniqid(), 'status' => 'approved', 'approved_at' => now()->subDays(3),
            'groom_given_name' => 'A', 'groom_surname' => 'B', 'bride_given_name' => 'C', 'bride_surname' => 'D',
            'created_by' => $by->id, 'officer_region' => $by->region, 'officer_district' => $by->district, 'officer_county' => $by->county,
        ]);
        $this->assertNull($this->engine->requestFor($rec));

        $req = $this->engine->adopt($rec->fresh());

        $this->assertSame('approved', $req->status);
        $this->assertSame('approved', $rec->fresh()->status);
        $this->assertSame($req->id, $this->engine->adopt($rec->fresh())->id);
        $this->assertTrue($this->engine->verifyChain($req)['valid']);

        $req = $this->engine->reopen($req, $this->u['director'], 'Corrected after a complaint from the family');
        $this->assertSame('in_progress', $req->status);
        $this->assertSame('submitted', $rec->fresh()->status);
    }

    public function test_wrong_jurisdiction_and_wrong_role_are_refused(): void
    {
        $req = $this->request($this->record());

        $this->expectException(ApprovalException::class);
        $this->engine->approve($req, $this->u['otherSheikh']);
    }

    public function test_director_cannot_skip_the_chain_without_override(): void
    {
        $req = $this->request($this->record());
        $caps = $this->engine->capabilities($req, $this->u['director']);

        $this->assertFalse($caps['approve']);
        $this->assertTrue($caps['override']);
    }

    public function test_lodger_cannot_approve_own_record_and_higher_lodger_skips_levels(): void
    {
        $rec = $this->record($this->u['khadhi']);
        $req = $this->request($rec);

        $this->assertSame('Regional Assistant verification', $req->currentStep->name);
        $skipped = $req->steps->where('status', 'skipped')->pluck('name')->all();
        $this->assertContains('County Sheikh review', $skipped);
        $this->assertContains('District Khadhi verification', $skipped);
    }

    public function test_send_back_to_previous_and_to_originator_then_resubmit(): void
    {
        $rec = $this->record();
        $req = $this->request($rec);
        $req = $this->engine->approve($req, $this->u['sheikh']);
        $this->assertSame('District Khadhi verification', $req->currentStep->name);

        $req = $this->engine->returnBack($req, $this->u['khadhi'], 'previous', 'Check the witness NIN', 'id_mismatch');
        $this->assertSame('County Sheikh review', $req->currentStep->name);
        $this->assertSame('waiting', $req->steps->firstWhere('name', 'District Khadhi verification')->status);

        $req = $this->engine->returnBack($req, $this->u['sheikh'], 'originator', 'Photo is blurry', 'incomplete_documents');
        $this->assertSame('returned', $req->status);
        $this->assertSame('submitted', $rec->fresh()->status);

        $req = $this->engine->resubmit($req, $this->u['imaam'], 'Fixed');
        $this->assertSame('in_progress', $req->status);
        $this->assertSame('County Sheikh review', $req->currentStep->name);
        $this->assertSame(2, $req->cycle);
    }

    public function test_return_needs_a_comment_and_reject_needs_a_reason(): void
    {
        $req = $this->request($this->record());

        try {
            $this->engine->returnBack($req, $this->u['sheikh'], 'originator', '', 'other');
            $this->fail('expected exception');
        } catch (ApprovalException $e) {
            $this->assertStringContainsString('note', $e->getMessage());
        }

        $this->expectException(ApprovalException::class);
        $this->engine->reject($req, $this->u['sheikh'], null, 'not good');
    }

    public function test_reject_closes_case_and_cancels_remaining_steps(): void
    {
        $rec = $this->record();
        $req = $this->engine->reject($this->request($rec), $this->u['sheikh'], 'duplicate', 'Already registered in 2024');

        $this->assertSame('rejected', $req->status);
        $this->assertSame('rejected', $rec->fresh()->status);
        $this->assertStringContainsString('Already registered', $rec->fresh()->rejection_reason);
        $this->assertSame(3, $req->steps->where('status', 'cancelled')->count());
    }

    public function test_cancel_by_lodger_and_reopen_by_director(): void
    {
        $rec = $this->record();
        $req = $this->engine->cancel($this->request($rec), $this->u['imaam'], 'withdrawn', null);
        $this->assertSame('cancelled', $req->status);

        $req = $this->engine->reopen($req, $this->u['director'], 'Applicant came back with documents');
        $this->assertSame('in_progress', $req->status);
        $this->assertSame('submitted', $rec->fresh()->status);
        $this->assertSame('County Sheikh review', $req->currentStep->name);
    }

    public function test_override_requires_reason_and_is_logged(): void
    {
        $rec = $this->record();
        $req = $this->request($rec);

        try {
            $this->engine->override($req, $this->u['director'], 'approve', 'short');
            $this->fail('expected exception');
        } catch (ApprovalException) {
        }

        $req = $this->engine->override($req, $this->u['director'], 'approve', 'Urgent court order on file');
        $this->assertSame('approved', $rec->fresh()->status);
        $this->assertTrue($req->actions->contains('action', 'overridden'));
    }

    public function test_quorum_needs_two_different_people(): void
    {
        $wf = ApprovalWorkflow::where('module', 'nikah')->first();
        $m = app(WorkflowManager::class);
        $draft = $m->draftFor($wf);
        $steps = $draft->steps->map->toArray()->all();
        $steps[0]['required_approvals'] = 2;
        $this->assertSame([], $m->saveDraft($draft, $draft->allSettings(), $steps)['errors']);
        $m->publish($draft, $this->u['director']);

        $second = $this->user('county_sheikh', 'Kampala', 'Central', 'Kawempe');
        $req = $this->request($this->record());
        $req = $this->engine->approve($req, $this->u['sheikh']);
        $this->assertSame('County Sheikh review', $req->currentStep->name);

        try {
            $this->engine->approve($req, $this->u['sheikh']);
            $this->fail('same person signed twice');
        } catch (ApprovalException) {
        }

        $req = $this->engine->approve($req, $second);
        $this->assertSame('District Khadhi verification', $req->currentStep->name);
    }

    public function test_separation_of_duties(): void
    {
        $wf = ApprovalWorkflow::where('module', 'nikah')->first();
        $m = app(WorkflowManager::class);
        $draft = $m->draftFor($wf);
        $steps = $draft->steps->map->toArray()->all();
        $steps[1]['role_id'] = $steps[0]['role_id']; // same role twice
        $m->saveDraft($draft, $draft->allSettings(), $steps);
        $m->publish($draft, $this->u['director']);

        $req = $this->engine->approve($this->request($this->record()), $this->u['sheikh']);
        $this->assertFalse($this->engine->capabilities($req, $this->u['sheikh'])['approve']);
    }

    public function test_publishing_new_version_does_not_change_in_flight_cases_unless_rerouted(): void
    {
        $rec = $this->record();
        $req = $this->request($rec);
        $req = $this->engine->approve($req, $this->u['sheikh']);

        $wf = ApprovalWorkflow::where('module', 'nikah')->first();
        $m = app(WorkflowManager::class);
        $draft = $m->draftFor($wf);
        $steps = array_values(array_filter($draft->steps->map->toArray()->all(), fn ($s) => $s['name'] !== 'Regional Assistant verification'));
        $m->saveDraft($draft, $draft->allSettings(), $steps);
        $result = $m->publish($draft, $this->u['director'], 'Drop regional step', true);

        $this->assertSame(1, $result['rerouted']);
        $req = $this->request($rec);
        $this->assertSame(2, $req->version->version);
        $this->assertSame('approved', $req->steps->firstWhere('step_key', $steps[0]['step_key'])->status);
        $this->assertCount(3, $req->steps);
        $this->assertSame('District Khadhi verification', $req->currentStep->name);
    }

    public function test_delegation_lets_delegate_act_and_is_recorded(): void
    {
        $deputy = $this->user('county_sheikh', 'Kampala', 'Central', 'Kawempe');
        \App\Models\Approval\ApprovalDelegation::create([
            'delegator_id' => $this->u['sheikh']->id, 'delegate_id' => $this->u['imaam']->id,
            'starts_at' => now()->subHour(), 'ends_at' => now()->addDay(),
        ]);
        // Imaam lacks nikah.approve -> cannot act even with delegation
        $req = $this->request($this->record());
        $this->assertFalse($this->engine->capabilities($req, $this->u['imaam'])['approve']);

        $delegate = $this->user('county_sheikh', 'Elsewhere', 'North', 'Gulu');
        \App\Models\Approval\ApprovalDelegation::create([
            'delegator_id' => $this->u['sheikh']->id, 'delegate_id' => $delegate->id,
            'starts_at' => now()->subHour(), 'ends_at' => now()->addDay(),
        ]);
        $req = $this->engine->approve($req, $delegate);
        $last = $req->actions()->where('action', 'approved')->first();
        $this->assertSame($this->u['sheikh']->id, $last->acting_for_id);
    }

    public function test_tampering_is_detected(): void
    {
        $req = $this->request($this->record());
        $this->engine->approve($req, $this->u['sheikh'], 'fine');
        $this->assertTrue($this->engine->verifyChain($req->fresh())['valid']);

        \Illuminate\Support\Facades\DB::table('approval_actions')->where('request_id', $req->id)->where('action', 'approved')->update(['comment' => 'edited later']);
        $this->assertFalse($this->engine->verifyChain($req->fresh())['valid']);

        $this->expectException(\LogicException::class);
        ApprovalAction::first()->delete();
    }

    public function test_optimistic_lock_rejects_stale_page(): void
    {
        $req = $this->request($this->record());
        $this->engine->approve($req, $this->u['sheikh']);

        $this->expectException(ApprovalException::class);
        $this->engine->expecting((int) $req->lock_version)->comment($req, $this->u['khadhi'], 'late comment');
    }

    public function test_inbox_query_matches_jurisdiction(): void
    {
        $this->record();
        $resolver = app(\App\Services\Approvals\ApproverResolver::class);

        $this->assertSame(1, $resolver->awaiting($this->u['sheikh'])->count());
        $this->assertSame(0, $resolver->awaiting($this->u['otherSheikh'])->count());
        $this->assertSame(0, $resolver->awaiting($this->u['khadhi'])->count());
    }

    public function test_recycle_bin_hides_request_and_restore_brings_it_back(): void
    {
        $rec = $this->record();
        $rec->delete();
        $this->assertTrue((bool) $this->request($rec->fresh() ?? $rec)?->suspended ?? \App\Models\Approval\ApprovalRequest::first()->suspended);
        $rec->restore();
        $this->assertFalse((bool) \App\Models\Approval\ApprovalRequest::first()->suspended);
    }

    public function test_sla_escalation_opens_step_to_escalation_role(): void
    {
        $req = $this->request($this->record());
        \Illuminate\Support\Facades\DB::table('approval_request_steps')->where('id', $req->current_step_id)->update(['due_at' => now()->subHour()]);

        $this->assertSame(1, $this->engine->escalateOverdue());
        $this->assertTrue($this->engine->capabilities($this->request(NikkahApplication::first()), $this->u['khadhi'])['approve']);
    }
}
