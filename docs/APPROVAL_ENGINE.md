# Approval Engine

A dynamic, versioned, fully traceable approval chain for every service
(Nikah, Divorce, Inheritance, Guardianship, Converts). Replaces the old
"Approve / Reject" buttons.

## Install (existing system)

    git apply approval-engine.patch
    php artisan migrate
    php artisan approvals:install --inactive    # permissions + standard chains, switched OFF
    # review each chain in  Approvals > Workflows, then switch it ON
    php artisan approvals:backfill              # bring already-pending records into the chain

Make sure the Laravel scheduler runs (`* * * * * php artisan schedule:run`): it
escalates overdue steps hourly and verifies every trail nightly.

Run `approvals:install` without `--inactive` to switch the chains on immediately.

## What officers see
* **Approvals** (sidebar, live badge): Awaiting me / Sent back / Lodged by me / I decided / All in my area.
* **Record page**: the old Decision buttons are replaced by the chain, the actions you may take, and recent activity.
* **Case page** `/approvals/{id}`: full chain, full trail, integrity seal, print.
* **I am away** `/approvals/delegations`: delegate to another officer for a period.

## What administrators see (permission `approvals.manage`)
* **Workflows** `/approvals/workflows`: one chain per service, ON/OFF switch, reason lists.
* **Designer**: drag to reorder; per step: role or named officer, jurisdiction, signatures needed,
  deadline, escalation role, can send back / reject, comment required, skip if nobody, conditions.
  Rules tab, **Preview** (who would approve a case from X, lodged by Y, unsaved changes included), version history.
* **Monitor** `/approvals/monitor` (`approvals.monitor`): bottlenecks, overdue, unassigned, turnaround.

## Rules the engine enforces
* Approver = role + the jurisdiction of the officer who lodged the record (county / district / region), or a named officer.
* The lodger cannot approve their own record; one person signs one step of a case (both switchable).
* Officers who outrank a step skip it automatically; the last step is never skipped.
* Send back: previous step, any earlier step, or the originator (who corrects and resubmits).
* Reject / cancel / send back need a reason and a note. Director override and reopen need a 10+ character reason.
* Changing a chain creates a new **version**. Cases in progress keep their chain unless you tick
  "also move cases already in progress" when publishing (signatures already given are kept).
* Every action goes into an append-only, hash-chained ledger. `php artisan approvals:verify` proves nothing was altered.
* Cancelled cases read as "Rejected" in the old dashboards (the modules have no cancelled status);
  the approval trail records the truth. See `ModuleRegistry::CANCELLED`.

## Permissions
`approvals.view` `approvals.delegate` `approvals.monitor` `approvals.manage` `approvals.override`
(the Director has all). Roles that can already approve something get `view` + `delegate`.
Acting on a case still requires the service's own `<module>.approve` permission.

## Adding another module
1. Add it to `ModuleRegistry::MODULES`.
2. Add `use HasApprovalWorkflow;` to its model.
3. Call `ApprovalBridge::handle()` at the top of its status endpoint, and add the `officer_*` columns if missing.
4. `php artisan approvals:install`.

## Tests
Need MySQL/MariaDB (the existing migrations are not SQLite-compatible):

    DB_CONNECTION=mysql DB_DATABASE=umsc_test php artisan test --filter=Approval
