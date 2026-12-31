<x-layout title="Server inventory">
<div class="mb-5 flex justify-end"><a class="primary" href="{{ route('servers.create') }}">+ Add server</a></div>
<section class="panel divide-y divide-slate-200">
@forelse($servers as $server)
<div class="flex flex-wrap items-center justify-between gap-4 py-4">
<div><b>{{ $server->name }}</b> · {{ $server->enabled?'Enabled':'Disabled' }}
<small>{{ $server->environment }} · {{ $server->target }}</small>
<small>ID {{ $server->id }}</small></div>
<div class="flex gap-5">
@if($server->enabled)<a href="{{ route('servers.show',$server) }}">History</a>@endif
<a href="{{ route('servers.edit',$server) }}">Edit</a>
<form method="post" action="{{ route('servers.destroy',$server) }}" x-data @submit="if(!confirm('Remove this server from inventory?')) $event.preventDefault()">
@csrf @method('DELETE')
<button class="text-rose-700">Remove</button></form></div></div>
@empty<p>No inventory entries.</p>@endforelse
</section></x-layout>
