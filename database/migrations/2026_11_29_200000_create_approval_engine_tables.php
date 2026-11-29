<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Approval Engine: dynamic, versioned, fully traceable approval chains.
 *
 *  approval_workflows          one per module (nikah, divorce ...), points at the live version
 *  approval_workflow_versions  immutable once published; settings live here
 *  approval_workflow_steps     the ordered chain of a version
 *  approval_reasons            admin-managed reason codes (return / reject / cancel)
 *  approval_requests           one per record going through approval
 *  approval_request_steps      the chain as resolved for THAT record (jurisdiction, SLA, state)
 *  approval_actions            append-only, hash-chained ledger of everything that happened
 *  approval_delegations        "I am away, my approvals go to X" between two dates
 */
return new class extends Migration
{
    public function up(): void
    {
        // MySQL cannot roll back table creation. If an earlier attempt died half-way, clear its leftovers
        // so this migration can simply be run again. (Nothing else uses these tables before this runs.)
        $this->down();

        Schema::create('approval_workflows', function (Blueprint $t) {
            $t->id();
            $t->string('module', 40)->unique();
            $t->string('name', 120);
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('current_version_id')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });

        Schema::create('approval_workflow_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workflow_id')->constrained('approval_workflows')->cascadeOnDelete();
            $t->unsignedInteger('version');
            $t->string('status', 12)->default('draft'); // draft | published | archived
            $t->string('change_note', 255)->nullable();
            $t->json('settings')->nullable();
            $t->dateTime('published_at')->nullable();
            $t->unsignedBigInteger('published_by')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();

            $t->unique(['workflow_id', 'version']);
            $t->index(['workflow_id', 'status']);
        });

        Schema::create('approval_workflow_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('version_id')->constrained('approval_workflow_versions')->cascadeOnDelete();
            $t->string('step_key', 40);                       // stable across versions, used to carry progress over
            $t->unsignedSmallInteger('position');
            $t->string('name', 120);
            $t->text('description')->nullable();
            $t->string('approver_type', 10)->default('role'); // role | user
            $t->unsignedBigInteger('role_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('scope', 10)->default('auto');         // auto | county | district | region | national
            $t->unsignedTinyInteger('required_approvals')->default(1);
            $t->unsignedInteger('sla_hours')->nullable();
            $t->unsignedBigInteger('escalate_to_role_id')->nullable();
            $t->boolean('can_return')->default(true);
            $t->boolean('can_reject')->default(true);
            $t->boolean('require_comment')->default(false);
            $t->string('if_no_approver', 8)->default('block'); // block | skip
            $t->json('conditions')->nullable();
            $t->timestamps();

            $t->unique(['version_id', 'step_key']);
            $t->index(['version_id', 'position']);
        });

        Schema::create('approval_reasons', function (Blueprint $t) {
            $t->id();
            $t->string('type', 10);                            // return | reject | cancel
            $t->string('code', 40);
            $t->string('label', 160);
            $t->boolean('requires_comment')->default(false);
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();

            $t->unique(['type', 'code']);
        });

        Schema::create('approval_requests', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 24)->unique();             // APR-2026-000123
            $t->unsignedBigInteger('workflow_id');
            $t->unsignedBigInteger('version_id');
            $t->string('module', 40);
            $t->string('approvable_type');
            $t->unsignedBigInteger('approvable_id');
            $t->string('subject_reference', 80)->nullable();
            $t->string('subject_title', 255)->nullable();
            $t->string('status', 12)->default('in_progress');  // in_progress | returned | approved | rejected | cancelled
            $t->string('priority', 8)->default('normal');      // normal | high | urgent
            $t->unsignedBigInteger('current_step_id')->nullable();
            $t->unsignedSmallInteger('cycle')->default(1);
            $t->unsignedBigInteger('requested_by')->nullable();
            $t->string('officer_region', 120)->nullable();
            $t->string('officer_district', 120)->nullable();
            $t->string('officer_county', 120)->nullable();

            // Rules snapshotted from the version, so a request never changes behaviour mid-flight.
            $t->string('resubmit_mode', 8)->default('resume');
            $t->boolean('allow_requester_cancel')->default(true);
            $t->boolean('allow_self_approval')->default(false);
            $t->boolean('separation_of_duties')->default(true);
            $t->boolean('suspended')->default(false);          // record is in the recycle bin: hidden from every queue

            $t->dateTime('submitted_at')->nullable();
            $t->dateTime('due_at')->nullable();
            $t->dateTime('completed_at')->nullable();
            $t->unsignedBigInteger('completed_by')->nullable();
            $t->text('outcome_reason')->nullable();
            $t->unsignedInteger('lock_version')->default(0);
            $t->dateTime('last_action_at')->nullable();
            $t->char('last_hash', 64)->nullable();
            $t->json('meta')->nullable();
            $t->timestamps();

            $t->unique(['approvable_type', 'approvable_id'], 'approval_requests_subject_unique');
            $t->index(['status', 'module']);
            $t->index('current_step_id');
            $t->index('requested_by');
            $t->index(['officer_district', 'status']);
            $t->index(['suspended', 'status']);
        });

        Schema::create('approval_request_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('request_id')->constrained('approval_requests')->cascadeOnDelete();
            $t->unsignedBigInteger('workflow_step_id')->nullable();
            $t->string('step_key', 40);
            $t->unsignedSmallInteger('position');
            $t->string('name', 120);
            $t->string('approver_type', 10)->default('role');
            $t->unsignedBigInteger('role_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('assigned_user_id')->nullable();   // set by "reassign"
            $t->string('scope_type', 10)->default('national');        // county | district | region | national
            $t->string('scope_value', 120)->nullable();
            $t->unsignedTinyInteger('required_approvals')->default(1);
            $t->unsignedTinyInteger('approvals_count')->default(0);
            $t->string('status', 10)->default('waiting');             // waiting | active | approved | skipped | returned | rejected | cancelled
            $t->string('skip_reason', 160)->nullable();
            $t->boolean('carried_over')->default(false);
            $t->unsignedInteger('sla_hours')->nullable();
            $t->unsignedBigInteger('escalate_to_role_id')->nullable();
            $t->unsignedBigInteger('escalation_role_id')->nullable(); // set when SLA is breached
            $t->boolean('can_return')->default(true);
            $t->boolean('can_reject')->default(true);
            $t->boolean('require_comment')->default(false);
            $t->string('if_no_approver', 8)->default('block');
            $t->boolean('no_approver')->default(false);               // active but nobody is eligible
            $t->dateTime('activated_at')->nullable();
            $t->dateTime('due_at')->nullable();
            $t->dateTime('completed_at')->nullable();
            $t->unsignedBigInteger('completed_by')->nullable();
            $t->dateTime('escalated_at')->nullable();
            $t->timestamps();

            $t->index(['request_id', 'position']);
            $t->index(['status', 'role_id']);
            $t->index(['status', 'user_id']);
            $t->index(['status', 'assigned_user_id']);
            $t->index(['status', 'due_at']);
        });

        Schema::create('approval_actions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('request_id');
            $t->unsignedInteger('seq');
            $t->unsignedSmallInteger('cycle')->default(1);
            $t->unsignedBigInteger('request_step_id')->nullable();
            $t->string('action', 20);
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('actor_name', 160)->nullable();
            $t->string('actor_role', 120)->nullable();
            $t->unsignedBigInteger('acting_for_id')->nullable();      // delegation
            $t->string('acting_for_name', 160)->nullable();
            $t->string('from_status', 12)->nullable();
            $t->string('to_status', 12)->nullable();
            $t->string('step_name', 120)->nullable();
            $t->unsignedSmallInteger('step_position')->nullable();
            $t->string('reason_code', 40)->nullable();
            $t->text('comment')->nullable();
            $t->unsignedBigInteger('target_user_id')->nullable();
            $t->json('meta')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->char('prev_hash', 64)->nullable();
            $t->char('hash', 64);
            $t->dateTime('created_at')->nullable();

            $t->unique(['request_id', 'seq']);
            $t->index(['actor_id', 'created_at']);
            $t->index(['action', 'created_at']);
        });

        Schema::create('approval_delegations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('delegator_id');
            $t->unsignedBigInteger('delegate_id');
            $t->string('module', 40)->nullable();                    // null = every module
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->string('reason', 255)->nullable();
            $t->dateTime('revoked_at')->nullable();
            $t->unsignedBigInteger('revoked_by')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();

            $t->index(['delegate_id', 'starts_at', 'ends_at']);
            $t->index('delegator_id');
        });
    }

    public function down(): void
    {
        foreach ([
            'approval_delegations', 'approval_actions', 'approval_request_steps', 'approval_requests',
            'approval_reasons', 'approval_workflow_steps', 'approval_workflow_versions', 'approval_workflows',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
