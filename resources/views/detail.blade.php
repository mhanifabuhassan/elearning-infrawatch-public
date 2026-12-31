<x-layout :title="$server->name">
<section class="panel">
<div class="mb-5 flex flex-wrap justify-between gap-2"><x-status :value="$row['status']"/><a href="{{ route('dashboard') }}">← Overview</a></div>
<x-readings :row="$row"/>
@if(isset($row['filesystems']))
<h2 class="mt-5">Filesystems</h2>
@foreach($row['filesystems'] as $mount=>$usage)
<p>{{ $mount }} · {{ $usage === null ? 'Unknown' : $usage.'%' }}</p>
@endforeach
@endif
</section>
<section class="panel mt-5">
<div class="mb-5 flex flex-wrap items-center justify-between gap-4"><h2>Resource usage</h2>
<div>@foreach(array_keys(\App\Monitoring\MetricsProvider::RANGES) as $period)
<a class="rounded-md px-3 py-2 {{ $range===$period?'bg-teal-100':'' }}" href="?range={{ $period }}">{{ $period }}</a>
@endforeach</div></div>
@if($chart)<div class="relative h-80"><canvas data-chart="{{ json_encode($chart) }}" aria-label="CPU, RAM and root filesystem usage in percent"></canvas></div>
@else<p>Unknown · No history available for this range.</p>@endif
</section></x-layout>
