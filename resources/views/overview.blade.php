<x-layout title="Infrastructure overview">
<div class="mb-6 grid grid-cols-2 gap-3 md:grid-cols-5">
@foreach(['Total','Healthy','Warning','Critical','Unknown'] as $state)
<div class="panel {{ $loop->first?'col-span-2 md:col-span-1':'' }}">
<x-status :value="$state"/>
<div class="mt-3 text-3xl font-semibold tabular-nums">{{ $state==='Total'?$servers->count():($counts[$state]??0) }}</div>
</div>
@endforeach
</div>
<div class="mb-4 flex items-center justify-between"><h2>Enabled servers</h2><a href="{{ route('servers.index') }}">Manage inventory →</a></div>
<div class="grid gap-4 xl:grid-cols-2">
@forelse($servers as $server)
<article class="panel">
<div class="mb-5 flex flex-wrap items-center justify-between gap-2">
<div><a class="text-lg" href="{{ route('servers.show',$server) }}">{{ $server->name }} →</a>
<small>{{ $server->environment }} · {{ $server->target }}</small></div>
<x-status :value="$rows[$server->id]['status']"/></div>
<x-readings :row="$rows[$server->id]"/>
</article>
@empty<p>No enabled servers.</p>@endforelse
</div>
</x-layout>
