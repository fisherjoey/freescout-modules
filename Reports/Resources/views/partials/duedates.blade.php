{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@if (!empty($data['unavailable']) || !empty($data['missing']))
    @include('reports::partials.file_needs')
@else
    @php
        $names = [
            'late' => __('Late'),
            'week' => __('Due in 7 days'),
            'month' => __('Due in 8 to 30 days'),
            'later' => __('Later'),
            'none' => __('No due date'),
        ];
        $t = $data['totals'];
        $maxTotal = max(1, max(array_merge([0], array_column($data['stages'], 'total'))));
        $due = function ($days) { return \Modules\Reports\Http\Controllers\ReportsController::dueText($days); };
    @endphp

    @if ($data['scoped'])
        <div class="rp-callout rp-callout-info">
            <i class="glyphicon glyphicon-info-sign" aria-hidden="true"></i>
            <span>
                {{ __('Only files you can open are counted: files whose conversations are all ones you can see.') }}
                @if ($filters->onlyAssignedUserId !== null)
                    {{ __('Your account can see only assigned conversations, so that means conversations assigned to you or started by you.') }}
                @endif
            </span>
        </div>
    @endif

    <ul class="rp-tiles rp-mt" aria-label="{{ __('Summary') }}">
        <li class="rp-tile">
            <span class="rp-tile-label"><span class="rp-key rp-key-late" aria-hidden="true"></span>{{ __('Late') }}</span>
            <span class="rp-tile-value">{{ number_format($t['late']) }}</span>
            <span class="rp-tile-note">{{ __('the due date has passed') }}</span>
        </li>
        <li class="rp-tile">
            <span class="rp-tile-label"><span class="rp-key rp-key-week" aria-hidden="true"></span>{{ __('Due in 7 days') }}</span>
            <span class="rp-tile-value">{{ number_format($t['week']) }}</span>
            <span class="rp-tile-note">{{ __('due today or in the next 7 days') }}</span>
        </li>
        <li class="rp-tile">
            <span class="rp-tile-label"><span class="rp-key rp-key-month" aria-hidden="true"></span>{{ __('Due in 8 to 30 days') }}</span>
            <span class="rp-tile-value">{{ number_format($t['month']) }}</span>
            <span class="rp-tile-note">{{ __('and :n due after 30 days', ['n' => number_format($t['later'])]) }}</span>
        </li>
        <li class="rp-tile">
            <span class="rp-tile-label"><span class="rp-key rp-key-none" aria-hidden="true"></span>{{ __('No due date') }}</span>
            <span class="rp-tile-value">{{ number_format($t['none']) }}</span>
            <span class="rp-tile-note">{{ __('of :n open files', ['n' => number_format($data['open_files'])]) }}</span>
        </li>
    </ul>

    <section class="rp-card" aria-labelledby="rp-dd-title">
        <div class="rp-card-head">
            <h3 class="rp-card-title" id="rp-dd-title">{{ __('Open files by due date, in each stage') }}</h3>
            @include('reports::partials.csv_link', ['csvLabel' => __('Download counts by stage (CSV)')])
        </div>
        @if (!count($data['stages']))
            <div class="rp-empty">
                <i class="glyphicon glyphicon-folder-open" aria-hidden="true"></i>
                <strong>{{ __('No stages yet') }}</strong>
                {{ __('Client Files has no stages set up.') }}
            </div>
        @elseif ($data['open_files'] === 0)
            <div class="rp-empty">
                <i class="glyphicon glyphicon-calendar" aria-hidden="true"></i>
                <strong>{{ __('No open files') }}</strong>
                {{ $data['scoped'] ? __('There are no open files you can open right now.') : __('There are no open files right now.') }}
            </div>
        @else
            <ul class="rp-legend rp-mb" aria-label="{{ __('Legend') }}">
                @foreach ($names as $k => $label)
                    <li><span class="rp-key rp-key-{{ $k }}" aria-hidden="true"></span>{{ $label }}</li>
                @endforeach
            </ul>
            <div class="rp-scroll">
            <table class="rp-table rp-dd">
                <caption class="sr-only">{{ __('Open files in each stage, by how soon they are due') }}</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ __('Stage') }}</th>
                        <th scope="col" class="rp-dd-barcol"><span class="sr-only">{{ __('Chart') }}</span></th>
                        @foreach ($names as $k => $label)
                            <th scope="col" class="rp-n">{{ $label }}</th>
                        @endforeach
                        <th scope="col" class="rp-n">{{ __('Total') }}</th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($data['stages'] as $s)
                    <tr>
                        <th scope="row" class="rp-rowhead">{{ $s['stage'] }}</th>
                        <td class="rp-dd-barcol">
                            <span class="rp-stack" style="width:{{ round($s['total'] / $maxTotal * 100, 1) }}%" aria-hidden="true">
                                @foreach ($names as $k => $label)
                                    @if ($s['counts'][$k] > 0)<span class="rp-seg-{{ $k }}" style="flex-grow:{{ $s['counts'][$k] }}" title="{{ $label }}: {{ $s['counts'][$k] }}"></span>@endif
                                @endforeach
                            </span>
                        </td>
                        @foreach ($names as $k => $label)
                            <td class="rp-n {{ $s['counts'][$k] ? '' : 'rp-bar-zero' }}">{{ number_format($s['counts'][$k]) }}</td>
                        @endforeach
                        <td class="rp-n"><strong>{{ number_format($s['total']) }}</strong></td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row">{{ __('Total') }}</th>
                        <td></td>
                        @foreach ($names as $k => $label)
                            <th class="rp-n">{{ number_format($t[$k]) }}</th>
                        @endforeach
                        <th class="rp-n">{{ number_format($data['open_files']) }}</th>
                    </tr>
                </tfoot>
            </table>
            </div>
        @endif
    </section>

    <section class="rp-card" aria-labelledby="rp-dd-urgent">
        <div class="rp-card-head">
            <h3 class="rp-card-title" id="rp-dd-urgent">{{ __('Most urgent open files') }}</h3>
            @include('reports::partials.csv_link', ['csvLabel' => __('Download urgent files (CSV)'), 'csvExtra' => ['part' => 'urgent']])
        </div>
        <p class="rp-card-note">{{ __('The :n open files with the earliest due dates, late ones first.', ['n' => \Modules\Reports\Services\FileReports::URGENT_LIMIT]) }}</p>
        @if (!count($data['urgent']))
            <div class="rp-empty rp-mt">
                <i class="glyphicon glyphicon-ok-circle" aria-hidden="true"></i>
                <strong>{{ __('No due dates set') }}</strong>
                {{ __('None of the open files has a due date yet.') }}
            </div>
        @else
            <div class="rp-scroll">
            <table class="rp-table rp-mt">
                <thead>
                    <tr>
                        <th scope="col">{{ __('Client') }}</th>
                        <th scope="col">{{ __('Stage') }}</th>
                        <th scope="col">{{ __('Owner') }}</th>
                        <th scope="col">{{ __('Due date') }}</th>
                        <th scope="col" class="rp-n">{{ __('Days left') }}</th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($data['urgent'] as $r)
                    <tr>
                        <td>{{ $r['customer'] }} <span class="rp-sub">{{ $r['label'] }}</span></td>
                        <td>{{ $r['stage'] }}</td>
                        <td>
                            @if ($r['owner'] !== '')
                                {{ $r['owner'] }}
                            @else
                                <span class="rp-chip rp-chip-ghost">{{ __('Unassigned') }}</span>
                            @endif
                        </td>
                        <td class="rp-nowrap">{{ \Carbon\Carbon::parse($r['due'])->format('D, M j, Y') }}</td>
                        <td class="rp-n">
                            @if ($r['bucket'] === 'late')
                                <span class="rp-chip rp-chip-danger"><i class="glyphicon glyphicon-warning-sign" aria-hidden="true"></i>{{ $due($r['days']) }}</span>
                            @elseif ($r['bucket'] === 'week')
                                <span class="rp-chip rp-chip-warn"><i class="glyphicon glyphicon-time" aria-hidden="true"></i>{{ $due($r['days']) }}</span>
                            @else
                                <span class="rp-chip rp-chip-neutral">{{ $due($r['days']) }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </section>
    <p class="rp-foot">
        {{ __('Counts open client files (not closed and not in a final stage). Late means the due date is before today; a file due today is "Due today", not late. Days are counted in your time zone.') }}
    </p>
@endif
