<a class="btn btn-default btn-sm" href="{{ route('reports.csv', array_merge(['report' => $report], $filters->query(), $csvExtra ?? [])) }}">{{ $csvLabel ?? 'Download CSV' }}</a>
