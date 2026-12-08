{{-- Shown instead of a client file report when Client Files is missing or lacks what the report reads. --}}
@if (!empty($data['unavailable']))
    <div class="rp-empty">
        <i class="glyphicon glyphicon-folder-close" aria-hidden="true"></i>
        <strong>{{ __('Nothing to report') }}</strong>
        {{ __('The Client Files module is not installed, so there is nothing to report here.') }}
    </div>
@else
    <div class="rp-callout rp-callout-warn rp-needs" role="status">
        <i class="glyphicon glyphicon-exclamation-sign" aria-hidden="true"></i>
        <div>
            <p class="rp-needs-lead">{{ __('This report cannot be shown yet. It needs parts of the Client Files module that this database does not have:') }}</p>
            <ul class="rp-needs-list">
                @foreach ($data['missing'] as $m)
                    <li><code>{{ $m }}</code></li>
                @endforeach
            </ul>
            <p class="rp-needs-help">{{ __('Due dates and the stage history come with Client Files 0.4.0 or later. Update Client Files and run its database updates, then open this page again.') }}</p>
        </div>
    </div>
@endif
