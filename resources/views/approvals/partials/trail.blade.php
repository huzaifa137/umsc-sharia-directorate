{{-- Immutable trail. Expects $case. Optional $limit. --}}
@php
    $events = collect($case['trail']);
    if (!empty($limit)) { $events = $events->take($limit); }
    $cycles = $events->groupBy('cycle');
@endphp
<ol class="ap-trail">
    @foreach ($cycles as $cycle => $group)
        @if ($cycles->count() > 1)<li class="ap-cycle" aria-hidden="true">Round {{ $cycle }}</li>@endif
        @foreach ($group as $e)
            <li class="ap-ev ap-ev--{{ $e['tone'] }}">
                <p class="ap-ev__title">{{ $e['title'] }}</p>
                <p class="ap-ev__by">
                    <b>{{ $e['actor'] }}</b>@if ($e['role']) ({{ $e['role'] }})@endif
                    @if ($e['for']) on behalf of <b>{{ $e['for'] }}</b>@endif
                    · <time title="{{ $e['when'] }}">{{ $e['ago'] }}</time>
                </p>
                @if ($e['comment'])<blockquote class="ap-ev__quote">{{ $e['comment'] }}</blockquote>@endif
                @if (!empty($e['meta']['signatures']))<p class="ap-ev__time">Signatures {{ $e['meta']['signatures'] }}</p>@endif
            </li>
        @endforeach
    @endforeach
</ol>
