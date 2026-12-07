{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title', 'Client file stages')

@section('content')
<div class="container" style="max-width:1000px">
    <h2>Stages</h2>
    <p class="text-muted">Order is top to bottom. The final stage completes the file. When a file enters a stage (or opens at the first stage) the stage's assignment mode picks its owner:</p>
    <ul class="text-muted small">
        <li><strong>Pool</strong>: nobody. The next available person clicks "Take file".</li>
        <li><strong>Named person</strong>: always the person picked.</li>
        <li><strong>Round robin</strong>: the people ticked, in turn.</li>
        <li><strong>Least loaded</strong>: whichever ticked person owns the fewest open files. Ties go to whoever was handed a file longest ago.</li>
    </ul>
    <p class="text-muted small">Round robin and least loaded skip people who are disabled or cannot see the file's mailbox. If nobody is left the file stays in the pool and its history says so.</p>
    <form method="POST" action="{{ route('clientfiles.stages.save') }}" class="cf-stages-form">
        {{ csrf_field() }}
        <table class="table">
            <tr><th>Name</th><th style="width:170px">Assignment</th><th>Person / people</th><th>Final</th><th>Delete</th></tr>
            @foreach ($stages->concat([null]) as $i => $s)
            @php $mode = $s ? $s->mode() : 'pool'; $list = $s ? $s->userIds() : []; @endphp
            <tr class="cf-stage-row">
                <td>
                    @if ($s)<input type="hidden" name="stages[{{ $i }}][id]" value="{{ $s->id }}">@endif
                    <input class="form-control" name="stages[{{ $i }}][name]" value="{{ $s ? $s->name : '' }}" @if (!$s) placeholder="New stage" @endif maxlength="100">
                </td>
                <td>
                    <select class="form-control cf-mode" name="stages[{{ $i }}][assign_mode]">
                        @foreach (\Modules\ClientFiles\Entities\Stage::$modes as $value => $label)
                            <option value="{{ $value }}" @if ($mode === $value) selected @endif>{{ $label }}</option>
                        @endforeach
                    </select>
                </td>
                <td>
                    <select class="form-control cf-named" name="stages[{{ $i }}][owner_user_id]" @if ($mode !== 'named') style="display:none" @endif>
                        <option value="">Pick a person</option>
                        @foreach ($users as $u)<option value="{{ $u->id }}" @if ($s && $s->owner_user_id == $u->id) selected @endif>{{ $u->getFullName() }}</option>@endforeach
                    </select>
                    <input type="hidden" name="stages[{{ $i }}][users][]" value="">
                    <div class="cf-list" style="max-height:110px;overflow:auto;border:1px solid #ddd;border-radius:3px;padding:2px 8px;@if (!in_array($mode, ['round_robin', 'least_loaded'])) display:none; @endif">
                        @foreach ($users as $u)
                            <label style="display:block;font-weight:normal;margin:2px 0"><input type="checkbox" name="stages[{{ $i }}][users][]" value="{{ $u->id }}" @if (in_array((int) $u->id, $list, true)) checked @endif> {{ $u->getFullName() }}@if ($u->status != \App\User::STATUS_ACTIVE) <span class="text-muted">(disabled)</span>@endif</label>
                        @endforeach
                    </div>
                    <span class="text-muted small cf-pool-note" @if ($mode !== 'pool') style="display:none" @endif>Unassigned until someone takes it</span>
                </td>
                <td><input type="checkbox" name="stages[{{ $i }}][is_final]" value="1" @if ($s && $s->is_final) checked @endif></td>
                <td>@if ($s)<input type="checkbox" name="stages[{{ $i }}][delete]" value="1">@endif</td>
            </tr>
            @endforeach
        </table>
        <button class="btn btn-primary">Save</button> <a href="{{ route('clientfiles.board') }}" class="btn btn-link">Back to board</a>
    </form>
</div>
<script {!! \Helper::cspNonceAttr() !!}>
(function () {
    var rows = document.querySelectorAll('.cf-stages-form .cf-stage-row');
    function sync(row) {
        var mode = row.querySelector('.cf-mode').value;
        row.querySelector('.cf-named').style.display = mode === 'named' ? '' : 'none';
        row.querySelector('.cf-list').style.display = (mode === 'round_robin' || mode === 'least_loaded') ? '' : 'none';
        row.querySelector('.cf-pool-note').style.display = mode === 'pool' ? '' : 'none';
    }
    for (var i = 0; i < rows.length; i++) {
        (function (row) {
            row.querySelector('.cf-mode').addEventListener('change', function () { sync(row); });
        })(rows[i]);
    }
})();
</script>
@endsection
