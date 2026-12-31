<x-layout title="Active alerts">
@if(config('monitoring.mode') === 'mock')
<p class="mb-5 text-slate-600">Simulated alerts only. No notifications are sent.</p>
@endif
@if($alerts === null)
<p role="status">Unknown · Alert information unavailable.</p>
@else
<div class="space-y-3">
@forelse($alerts as $alert)
<article class="panel flex flex-wrap items-center gap-4">
<x-status :value="$alert['severity']"/><b>{{ $alert['name'] }}</b><span>{{ $alert['message'] }}</span>
</article>
@empty<p>No active alerts for configured targets.</p>@endforelse
</div>
@endif
</x-layout>
