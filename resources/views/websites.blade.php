<x-layout title="Website availability">
<div class="grid gap-4 lg:grid-cols-3">
@forelse($sites as $site)
<article class="panel space-y-4">
<h2>{{ $site['host'] }}</h2>
<x-status :value="$site['status']"/>
<div><small>HTTP response</small>{{ $site['ms']===null?'Unknown':$site['ms'].' ms' }}</div>
<div><small>SSL / TLS expiry</small>
@if($site['days']===null) Unknown
@else
{{ ($site['expires'] ?? now()->addDays($site['days']))->format('d M Y') }} · {{ $site['days'] }} days
<x-status :value="$site['days']<=7?'Critical':($site['days']<=30?'Warning':'Healthy')"/>
@endif</div></article>
@empty<p>No website targets configured.</p>@endforelse</div></x-layout>
