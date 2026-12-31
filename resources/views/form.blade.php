<x-layout :title="$server->exists?'Edit server':'Add server'">
<form class="panel max-w-lg space-y-5" method="post" action="{{ $server->exists?route('servers.update',$server):route('servers.store') }}">
@csrf
@if($server->exists) @method('PUT') @endif
<label>Display name<input name="name" required maxlength="80" value="{{ old('name',$server->name) }}"></label>
@foreach(['environment'=>\App\Models\Server::ENVIRONMENTS,'target'=>config('monitoring.targets')] as $field=>$options)
<label>{{ $field==='target'?'Approved monitoring target':'Environment' }}
<select required name="{{ $field }}"><option value="">Choose…</option>
@foreach($options as $option)<option @selected(old($field,$server->$field)===$option)>{{ $option }}</option>@endforeach
</select></label>
@endforeach
<input type="hidden" name="enabled" value="0">
<label><input type="checkbox" name="enabled" value="1" @checked(old('enabled',$server->enabled??true))> Enabled</label>
<button class="primary mr-4">Save server</button><a href="{{ route('servers.index') }}">Cancel</a>
</form></x-layout>
