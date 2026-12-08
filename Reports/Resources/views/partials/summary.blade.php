{{-- Headline numbers for the period. Same figures as the Volume and Response times reports. --}}
<ul class="rp-tiles" aria-label="{{ __('Summary for this period') }}">
    <li class="rp-tile">
        <span class="rp-tile-label">{{ __('Conversations created') }}</span>
        <span class="rp-tile-value">{{ number_format($summary['created']) }}</span>
        <span class="rp-tile-note">{{ __('started in this period') }}</span>
    </li>
    <li class="rp-tile">
        <span class="rp-tile-label">{{ __('Closed') }}</span>
        <span class="rp-tile-value">{{ number_format($summary['closed']) }}</span>
        <span class="rp-tile-note">{{ __('closed in this period and still closed') }}</span>
    </li>
    <li class="rp-tile">
        <span class="rp-tile-label">{{ __('Median first reply') }}</span>
        @if ($summary['median_first_reply'] === null)
            <span class="rp-tile-value rp-tile-none">{{ __('None yet') }}</span>
            <span class="rp-tile-note">{{ __('no replies to new conversations in this period') }}</span>
        @else
            <span class="rp-tile-value">{{ number_format($summary['median_first_reply'], 2) }}<span class="rp-unit"> {{ __('hours') }}</span></span>
            <span class="rp-tile-note">{{ $summary['replied'] === 1 ? __('based on 1 conversation') : __('based on :n conversations', ['n' => number_format($summary['replied'])]) }}</span>
        @endif
    </li>
    <li class="rp-tile">
        <span class="rp-tile-label">{{ __('Still waiting for a first reply') }}</span>
        <span class="rp-tile-value">{{ number_format($summary['awaiting']) }}</span>
        <span class="rp-tile-note">{{ __('customer emails from this period with no reply yet') }}</span>
    </li>
</ul>
