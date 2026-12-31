<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
@foreach(['cpu'=>'CPU','ram'=>'RAM','disk'=>'Disk (/)'] as $key=>$label)
<div><small>{{ $label }}</small>
<b>{{ $row[$key] === null ? 'Unknown' : $row[$key].'%' }}</b>
@if($row[$key] !== null)
<div class="mt-2 h-1.5 rounded bg-slate-100"><div class="h-full rounded {{ $row[$key]>=($key==='disk'?90:95)?'bg-rose-500':($row[$key]>=80?'bg-amber-500':'bg-teal-600') }}" style="width:{{ $row[$key] }}%"></div></div>
@endif</div>
@endforeach
<div><small>Uptime</small><b>{{ $row['uptime'] === null ? 'Unknown' : $row['uptime'].($row['uptime'] == 1 ? ' day' : ' days') }}</b></div>
</div>
<div class="mt-4 flex flex-wrap gap-x-5 text-xs text-slate-600">
<span>Availability · {{ $row['status']==='Unknown'?'Unknown':'Online' }}</span>
<span>Scrape · {{ $row['scrape'] }}</span>
<span>Last success · {{ $row['last']?->format('d M H:i:s') ?? 'Unknown' }}</span>
</div>
