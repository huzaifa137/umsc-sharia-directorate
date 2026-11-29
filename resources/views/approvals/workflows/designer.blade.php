@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/umsc-approvals.css') }}">

<div class="container-xxl flex-grow-1 container-p-y ap dz" id="dz">
    <x-ui.hero :title="$moduleLabel . ' approval chain'" lede="Drag steps to reorder. Click a step to edit who approves it, how long they have, and when it applies."
        :crumbs="['Dashboard' => route('user.dashboard'), 'Approvals' => route('approvals.inbox'), 'Workflows' => route('approvals.workflows.index'), $moduleLabel => null]" icon="bx-git-branch" color="#136a3b" />

    <div class="dz-bar" role="toolbar" aria-label="Workflow actions">
        <div class="dz-bar__state" id="dz-state" aria-live="polite"></div>
        <button type="button" class="ap-btn ap-btn--sm ap-btn--ghost" id="dz-discard" hidden><i class="bx bx-trash"></i> Discard draft</button>
        <button type="button" class="ap-btn ap-btn--sm" id="dz-save"><i class="bx bx-save"></i> Save draft</button>
        <button type="button" class="ap-btn ap-btn--sm ap-btn--ok" id="dz-publish"><i class="bx bx-rocket"></i> Publish</button>
    </div>

    <div class="dz-layout">
        <div>
            <div class="dz-notes" id="dz-notes" style="margin-block-end:14px" aria-live="polite"></div>
            <div class="dz-chain" id="dz-chain"></div>
        </div>

        <aside class="dz-side">
            <section class="ap-card">
                <div class="dz-tabs" role="tablist">
                    <button type="button" role="tab" class="is-on" data-pane="step">Step</button>
                    <button type="button" role="tab" data-pane="rules">Rules</button>
                    <button type="button" role="tab" data-pane="sim">Preview</button>
                    <button type="button" role="tab" data-pane="hist">History</button>
                </div>
                <div class="dz-pane" id="pane-step"></div>
                <div class="dz-pane" id="pane-rules" hidden></div>
                <div class="dz-pane" id="pane-sim" hidden></div>
                <div class="dz-pane" id="pane-hist" hidden></div>
            </section>
        </aside>
    </div>
</div>

<dialog class="ap-dialog" id="dz-publish-dlg">
    <form method="dialog" novalidate>
        <div class="ap-dialog__head"><span class="ap-dialog__icon ap-dialog__icon--ok"><i class="bx bx-rocket"></i></span>
            <div><h3 class="ap-dialog__title">Publish this chain</h3><p class="ap-dialog__sub">It becomes the live version for all new {{ strtolower($moduleLabel) }} cases.</p></div>
            <button type="button" class="ap-dialog__x" data-x aria-label="Close">&times;</button></div>
        <div class="ap-dialog__body">
            <div class="ap-field"><label for="pub-note">What changed? <small>(shown in version history)</small></label><input class="ap-input" id="pub-note" maxlength="250" placeholder="e.g. Regional step removed for Nikah"></div>
            <label class="ap-radio" id="pub-reroute-wrap"><input type="checkbox" id="pub-reroute"><span><b>Also move cases already in progress</b><br><small class="ap-muted"><span id="pub-count">0</span> case(s) are mid-chain. Signatures already given are kept; only the remaining steps change. Leave unticked to let them finish on their current chain.</small></span></label>
            <p class="ap-err" id="pub-err" hidden></p>
        </div>
        <div class="ap-dialog__foot"><button type="button" class="ap-btn" data-x>Cancel</button><button type="submit" class="ap-btn ap-btn--ok" id="pub-go">Publish now</button></div>
    </form>
</dialog>

<script type="application/json" id="dz-data">{!! json_encode([
    'state' => $state, 'roles' => $roles, 'fields' => $fields, 'operators' => $operators, 'places' => $places, 'history' => $history,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
<script src="{{ asset('js/umsc-approvals.js') }}" defer></script>
<script src="{{ asset('js/umsc-approval-designer.js') }}" defer></script>
@endsection
