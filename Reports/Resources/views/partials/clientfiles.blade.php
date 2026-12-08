@if (!empty($data['unavailable']))
    <div class="rp-empty">
        <i class="glyphicon glyphicon-folder-close" aria-hidden="true"></i>
        <strong>{{ __('Nothing to report') }}</strong>
        {{ __('The Client Files module is not installed, so there is nothing to report here.') }}
    </div>
@elseif (!empty($data['missing']))
    <div class="rp-callout rp-callout-warn" role="status">
        <i class="glyphicon glyphicon-exclamation-sign" aria-hidden="true"></i>
        <span>{{ __('The Client Files tables in this database do not have the columns this report needs, so it cannot be shown. Missing: :cols. The Client Files module may be a version this report does not know.', ['cols' => implode(', ', $data['missing'])]) }}</span>
    </div>
@else
    @php
        $maxOpen = max(1, max(array_merge([0], array_column($data['stages'], 'open_files'))));
        $longest = $data['stuck'] ? max(array_column($data['stuck'], 'days')) : null;
        $limit = $data['stuck_days'];
        $daysText = function ($n) { return $n === 1 ? __('1 day') : __(':n days', ['n' => $n]); };
    @endphp
    @if (!$data['has_owner'])
        <div class="rp-callout rp-callout-warn" role="status">
            <i class="glyphicon glyphicon-exclamation-sign" aria-hidden="true"></i>
            <span>{{ __('The column cf_files.owner_user_id is missing, so the Owner column below is empty.') }}</span>
        </div>
    @endif
    @if (!$data['has_stage_changed'])
        <div class="rp-callout rp-callout-info">
            <i class="glyphicon glyphicon-info-sign" aria-hidden="true"></i>
            <span>{{ __('The column cf_files.stage_changed_at is missing, so days in stage are counted from when each file was created.') }}</span>
        </div>
    @endif

    <ul class="rp-tiles rp-mt" aria-label="{{ __('Summary') }}">
        <li class="rp-tile">
            <span class="rp-tile-label">{{ __('Open files') }}</span>
            <span class="rp-tile-value">{{ number_format($data['open_files']) }}</span>
            <span class="rp-tile-note">{{ __('across :n stages', ['n' => count($data['stages'])]) }}</span>
        </li>
        <li class="rp-tile">
            <span class="rp-tile-label">{{ __('Stuck files') }}</span>
            <span class="rp-tile-value">{{ number_format(count($data['stuck'])) }}</span>
            <span class="rp-tile-note">{{ __('in the same stage for :days or more', ['days' => $daysText($limit)]) }}</span>
        </li>
        <li class="rp-tile">
            <span class="rp-tile-label">{{ __('Longest wait in one stage') }}</span>
            @if ($longest === null)
                <span class="rp-tile-value rp-tile-none">{{ __('None stuck') }}</span>
                <span class="rp-tile-note">{{ __('every open file is moving') }}</span>
            @else
                <span class="rp-tile-value">{{ number_format($longest) }}<span class="rp-unit"> {{ $longest === 1 ? __('day') : __('days') }}</span></span>
                <span class="rp-tile-note">{{ __('among the stuck files below') }}</span>
            @endif
        </li>
    </ul>

    <section class="rp-card" aria-labelledby="rp-cf-stages">
        <div class="rp-card-head">
            <h3 class="rp-card-title" id="rp-cf-stages">{{ __('Open files in each stage') }}</h3>
            @include('reports::partials.csv_link', ['csvLabel' => __('Download stage counts (CSV)')])
        </div>
        @if (!count($data['stages']))
            <div class="rp-empty">
                <i class="glyphicon glyphicon-folder-open" aria-hidden="true"></i>
                <strong>{{ __('No stages yet') }}</strong>
                {{ __('Client Files has no stages set up.') }}
            </div>
        @else
            <table class="rp-table rp-funnel">
                <thead><tr><th scope="col" class="rp-stage">{{ __('Stage') }}</th><th scope="col">{{ __('Open files') }}</th><th scope="col" class="rp-avg">{{ __('Average days in stage') }}</th></tr></thead>
                <tbody>
                @foreach ($data['stages'] as $s)
                    <tr>
                        <td class="rp-stage">{{ $s['stage'] }}</td>
                        <td><span class="rp-bar-cell">
                            @if ($s['open_files'] > 0)<span class="rp-bar" style="width:{{ round($s['open_files'] / $maxOpen * 80, 1) }}%" aria-hidden="true"></span>@endif
                            <span class="rp-bar-num {{ $s['open_files'] ? '' : 'rp-bar-zero' }}">{{ number_format($s['open_files']) }}</span>
                        </span></td>
                        <td class="rp-avg rp-n">
                            @if ($s['avg_days'] === null)
                                <span class="rp-muted" aria-label="{{ __('no open files') }}">-</span>
                            @else
                                {{ number_format($s['avg_days'], 1) }}
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section class="rp-card" aria-labelledby="rp-cf-stuck">
        <div class="rp-card-head">
            <h3 class="rp-card-title" id="rp-cf-stuck">{{ __('In their stage for :n days or more', ['n' => $limit]) }}</h3>
            @include('reports::partials.csv_link', ['csvLabel' => __('Download stuck files (CSV)'), 'csvExtra' => ['part' => 'stuck', 'stuck_days' => $limit]])
        </div>
        @if (!count($data['stuck']))
            <div class="rp-empty">
                <i class="glyphicon glyphicon-ok-circle" aria-hidden="true"></i>
                <strong>{{ __('No stuck files') }}</strong>
                {{ __('No open file has been in its stage for :days or more.', ['days' => $daysText($limit)]) }}
            </div>
        @else
            <table class="rp-table">
                <thead><tr><th scope="col">{{ __('File') }}</th><th scope="col">{{ __('Customer') }}</th><th scope="col">{{ __('Stage') }}</th><th scope="col">{{ __('Owner') }}</th><th scope="col" class="rp-n">{{ __('Days in stage') }}</th></tr></thead>
                <tbody>
                @foreach ($data['stuck'] as $r)
                    @php $late = $r['days'] >= $limit * 2; @endphp
                    <tr>
                        <td>{{ $r['label'] }}</td>
                        <td>{{ $r['customer'] }}</td>
                        <td>{{ $r['stage'] }}</td>
                        <td>
                            @if ($r['owner'] !== '')
                                {{ $r['owner'] }}
                            @else
                                <span class="rp-chip rp-chip-ghost">{{ __('Unassigned') }}</span>
                            @endif
                        </td>
                        <td class="rp-n">
                            @if ($late)
                                <span class="rp-chip rp-chip-danger" title="{{ __('Twice the limit or more') }}"><i class="glyphicon glyphicon-warning-sign" aria-hidden="true"></i>{{ $daysText($r['days']) }}<span class="sr-only">, {{ __('twice the limit or more') }}</span></span>
                            @else
                                <span class="rp-chip rp-chip-warn">{{ $daysText($r['days']) }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="rp-foot">{{ __('A warning sign marks files that have waited twice the limit or more (:n days).', ['n' => $limit * 2]) }}</p>
        @endif
    </section>
@endif
