@extends('admin.shell',['section'=>'accounts'])
@section('title','Manage membership')
@section('content')
<div class="heading"><div><p class="eyebrow">Membership</p><h1>{{ $account->name }}</h1><p class="muted">{{ $account->email }}</p></div><a class="button outline" href="/admin/accounts">Back to users</a></div>
<div class="metrics"><div class="card"><div class="metric-label">Current plan</div><div class="metric">{{ \App\Support\Pilot::premium($account)?'Premium':'Basic' }}</div></div><div class="card"><div class="metric-label">Test access until</div><div class="metric">{{ $account->premium_until?->format('d M Y') ?? '—' }}</div><p class="small">Server timezone: {{ config('app.timezone') }}</p></div></div>
<div class="card"><h2>Change test membership</h2><p class="muted">Complimentary test access only. No payment is collected. Maximum one year ahead.</p>
@foreach(['grant'=>'Set Premium expiry','extend'=>'Extend Premium','revoke'=>'Return to Basic'] as $action=>$label)
<details><summary>{{ $label }}</summary><form method="post" action="/admin/accounts/{{ $account->id }}/membership">@csrf<input type="hidden" name="action" value="{{ $action }}">
@if($action==='grant')<label>Expiry date<input name="expiry" type="date" min="{{ now()->toDateString() }}" max="{{ now()->addYear()->toDateString() }}" required></label>@elseif($action==='extend')<label>Additional days<input name="days" type="number" min="1" max="365" required></label>@endif
<label>Administrative reason (no health information)<input name="reason" maxlength="200" required></label><label class="check"><input type="checkbox" name="confirmation" value="1" required> Confirm membership change</label><button>{{ $label }}</button></form></details>
@endforeach</div>
<div class="card"><h2>Membership history</h2><div class="table-wrap"><table><thead><tr><th>Date</th><th>Action</th><th>Previous expiry</th><th>New expiry</th><th>Administrator</th><th>Reason</th></tr></thead><tbody>@forelse($history as $event)<tr><td>{{ $event->created_at }}</td><td>{{ ucfirst($event->action) }}</td><td>{{ $event->previous_until ?? '—' }}</td><td>{{ $event->new_until ?? '—' }}</td><td>{{ $event->actor_id ?? 'Removed' }}</td><td>{{ $event->reason }}</td></tr>@empty<tr><td colspan="6">No V11 changes recorded yet.</td></tr>@endforelse</tbody></table></div>@include('admin.pagination',['rows'=>$history])</div>
@endsection
