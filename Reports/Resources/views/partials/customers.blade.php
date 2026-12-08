@php
    $max = max(1, max(array_merge([0], array_column($data, 'conversations'))));
@endphp
<section class="rp-card" aria-labelledby="rp-cu-title">
    <div class="rp-card-head">
        <h3 class="rp-card-title" id="rp-cu-title">{{ __('Customers who started the most conversations') }}</h3>
        <p class="rp-card-note">{{ __('Top 10 in this period') }}</p>
    </div>
    @if (!count($data))
        <div class="rp-empty">
            <i class="glyphicon glyphicon-inbox" aria-hidden="true"></i>
            <strong>{{ __('No conversations in this period') }}</strong>
            {{ __('Try a longer period or another mailbox.') }}
        </div>
    @else
        <table class="rp-table">
            <thead><tr><th scope="col" class="rp-rank">#</th><th scope="col" style="width:40%">{{ __('Customer') }}</th><th scope="col">{{ __('Conversations') }}</th></tr></thead>
            <tbody>
            @foreach ($data as $i => $r)
                <tr>
                    <td class="rp-rank">{{ $i + 1 }}</td>
                    <td><a href="{{ route('customers.conversations', ['id' => $r['customer_id']]) }}">{{ $r['name'] }}</a> <span class="rp-sub rp-ellipsis">{{ $r['email'] }}</span></td>
                    <td><span class="rp-bar-cell"><span class="rp-bar" style="width:{{ round($r['conversations'] / $max * 85, 1) }}%" aria-hidden="true"></span><span class="rp-bar-num">{{ number_format($r['conversations']) }}</span></span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</section>
<p class="rp-foot">{{ __('Counts conversations created in the period. Ties are listed in the order the customers were added.') }}</p>
