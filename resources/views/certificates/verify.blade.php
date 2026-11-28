@extends('layouts.public')

@section('title', 'Check a certificate | Directorate of Sharia')

@push('head')
<style>
    .vf { padding: clamp(40px, 8vw, 88px) 0; }
    .vf-card { max-width: 640px; margin: 0 auto; background: #fff; border: 1px solid #dfe5e1; border-radius: 8px; overflow: hidden; }
    .vf-top { padding: 28px 32px; border-inline-start: 6px solid var(--tone, #55635b); }
    .vf-top h1 { margin: 0 0 6px; font: 600 1.6rem/1.2 'Source Serif 4', Georgia, serif; color: var(--tone, #14241b); }
    .vf-top p { margin: 0; color: #4a5a50; line-height: 1.55; }
    .vf-ok { --tone: #136a3b; } .vf-info { --tone: #1f6283; } .vf-bad { --tone: #a8322a; } .vf-warn { --tone: #8a6100; }
    .vf-list { margin: 0; padding: 4px 32px 20px; }
    .vf-list div { display: grid; grid-template-columns: 160px 1fr; gap: 12px; padding: 12px 0; border-top: 1px solid #edf1ef; }
    .vf-list dt { margin: 0; font-size: .85rem; color: #66756c; }
    .vf-list dd { margin: 0; font-weight: 500; color: #14241b; }
    .vf-foot { padding: 18px 32px; background: #f3f5f4; font-size: .88rem; color: #4a5a50; }
    .vf-form { display: flex; flex-wrap: wrap; gap: 10px; padding: 20px 32px 28px; border-top: 1px solid #edf1ef; }
    .vf-form select, .vf-form input { height: 42px; padding: 0 .8rem; border: 1.5px solid #cfd6d2; border-radius: 6px; font: inherit; }
    .vf-form input { flex: 1 1 200px; }
    .vf-hints { margin: 12px 0 0; padding-inline-start: 1.1rem; color: #4a5a50; line-height: 1.55; }
    .vf-hints li + li { margin-top: 4px; }
    .vf-track { list-style: none; margin: 0; padding: 20px 32px 8px; border-top: 1px solid #edf1ef; }
    .vf-track li { position: relative; padding: 0 0 18px 34px; }
    .vf-track li::before { content: ''; position: absolute; inset-inline-start: 9px; top: 22px; bottom: 0; width: 2px; background: #dfe5e1; }
    .vf-track li:last-child { padding-bottom: 8px; } .vf-track li:last-child::before { display: none; }
    .vf-dot { position: absolute; inset-inline-start: 0; top: 2px; width: 20px; height: 20px; border-radius: 50%; border: 2px solid #cfd6d2; background: #fff; display: grid; place-items: center; font-size: 11px; line-height: 1; color: #fff; }
    .vf-track .done .vf-dot { background: #136a3b; border-color: #136a3b; }
    .vf-track .current .vf-dot { border-color: #8a6100; box-shadow: 0 0 0 4px rgba(138,97,0,.15); background: #fff; }
    .vf-track .current .vf-dot::after { content: ''; width: 8px; height: 8px; border-radius: 50%; background: #8a6100; }
    .vf-track .stopped .vf-dot { background: #a8322a; border-color: #a8322a; }
    .vf-track .todo { color: #8a978f; }
    .vf-step-label { font-weight: 600; color: #14241b; } .vf-track .todo .vf-step-label { color: #8a978f; }
    .vf-step-meta { font-size: .85rem; color: #66756c; margin-top: 2px; }
    .vf-next { margin: 0; padding: 16px 32px; border-top: 1px solid #edf1ef; background: #fafbfa; font-size: .95rem; line-height: 1.55; color: #2c3d33; }
    .vf-next strong { display: block; font-size: .8rem; letter-spacing: .04em; text-transform: uppercase; color: #66756c; margin-bottom: 2px; }
    .vf-stamp { padding: 10px 32px; font-size: .8rem; color: #66756c; border-top: 1px solid #edf1ef; }
    @media (max-width: 520px) { .vf-list div { grid-template-columns: 1fr; gap: 2px; } .vf-top, .vf-list, .vf-track, .vf-next, .vf-foot, .vf-form, .vf-stamp { padding-inline: 20px; } }
</style>
@endpush

@section('content')
@php
    $tone = ['ok' => 'vf-ok', 'info' => 'vf-info', 'bad' => 'vf-bad', 'warn' => 'vf-warn'][$view['tone']] ?? 'vf-info';
    $mark = ['done' => '✓', 'stopped' => '✕', 'current' => '', 'todo' => ''];
@endphp

<section class="vf">
    <div class="u-wrap">
        <div class="vf-card" role="status" aria-live="polite">
            <div class="vf-top {{ $tone }}">
                <h1>{{ $view['head'] }}</h1>
                <p>{{ $view['text'] }}</p>
                @if (count($view['hints']))
                    <ul class="vf-hints">
                        @foreach ($view['hints'] as $hint)
                            <li>{{ $hint }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>

            @if ($view['show_details'] && $result)
                <dl class="vf-list">
                    <div><dt>Type</dt><dd>{{ $result['label'] }}</dd></div>
                    <div><dt>Reference</dt><dd>{{ $result['reference'] }}</dd></div>
                    @if (count($result['parties']))
                        <div><dt>Named on record</dt><dd>{{ implode('  and  ', $result['parties']) }}</dd></div>
                    @endif
                    <div><dt>Stage</dt><dd>{{ ['verified' => 'Certificate issued', 'on_record' => 'Certificate issued', 'in_review' => 'Waiting for a decision', 'rejected' => 'Not approved'][$view['state']] ?? '' }}</dd></div>
                    @if ($result['submitted_on'])
                        <div><dt>Registered</dt><dd>{{ $result['submitted_on']->format('j F Y') }}</dd></div>
                    @endif
                    @if ($result['decided_on'])
                        <div><dt>{{ $result['issued'] ? 'Issued' : 'Decided' }}</dt><dd>{{ $result['decided_on']->format('j F Y') }}</dd></div>
                    @endif
                    @if ($result['office'])
                        <div><dt>Registered at</dt><dd>{{ $result['office'] }}</dd></div>
                    @endif
                </dl>
            @endif

            @if (count($view['steps']))
                <ol class="vf-track" aria-label="Progress">
                    @foreach ($view['steps'] as $step)
                        <li class="{{ $step['state'] }}">
                            <span class="vf-dot" aria-hidden="true">{{ $mark[$step['state']] ?? '' }}</span>
                            <div class="vf-step-label">{{ $step['label'] }}@if ($step['state'] === 'current') <span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)">(current stage)</span>@endif</div>
                            @if ($step['date'] || $step['note'])
                                <div class="vf-step-meta">{{ $step['date'] ? $step['date']->format('j F Y') : '' }}{{ $step['date'] && $step['note'] ? ' · ' : '' }}{{ $step['note'] }}</div>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif

            @if ($view['next'])
                <p class="vf-next"><strong>What to do next</strong>{{ $view['next'] }}</p>
            @endif

            @if ($view['show_details'] && count($result['parties'] ?? []))
                <div class="vf-foot">Names are partly hidden to protect the people named. The Directorate can confirm full details on request.</div>
            @endif

            <div class="vf-stamp">Checked {{ $checkedAt->format('j F Y, H:i') }}. This result reflects the register at that moment.</div>

            <form class="vf-form" method="get" action="{{ route('certificates.verify.lookup') }}">
                <select name="type" aria-label="Certificate type">
                    @foreach (['nikah', 'divorce', 'inheritance', 'guardianship', 'convert', 'consultancy'] as $t)
                        <option value="{{ $t }}" {{ $type === $t ? 'selected' : '' }}>{{ \App\Services\CertificateVerifier::shortLabel($t) }}</option>
                    @endforeach
                </select>
                <input type="text" name="reference" value="{{ $reference }}" placeholder="Reference number" autocomplete="off" autocapitalize="characters" spellcheck="false" aria-label="Reference number">
                <button type="submit" class="u-btn u-btn--solid">Check another</button>
            </form>
        </div>
    </div>
</section>
@endsection
