<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} · {{ config('app.name') }}</title>
@vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="bg-slate-50 text-slate-900 antialiased">
<header class="bg-slate-950 text-white" x-data="{open:false}">
<div class="wrap flex flex-wrap items-center gap-5 py-5">
<a href="{{ route('dashboard') }}" class="flex items-center gap-2 text-lg font-bold tracking-tight">
<svg class="size-9 rounded-xl bg-teal-400 p-1.5" viewBox="0 0 24 24" fill="none" stroke="#020617" stroke-width="2.5" stroke-linejoin="round"><path d="M0 12h6l4-9 4 18 4-9h6"/></svg>
eLearning InfraWatch</a>
@auth
<button class="ml-auto md:hidden" @click="open=!open" :aria-expanded="open">Menu</button>
<nav class="w-full flex-col gap-1 md:ml-auto md:flex md:w-auto md:flex-row" :class="open?'flex':'hidden'" x-cloak>
@foreach(['/' => 'Overview','servers'=>'Inventory','websites'=>'Websites','alerts'=>'Alerts'] as $path=>$label)
<a href="{{ url($path) }}" class="rounded-lg px-3 py-2 text-sm font-medium hover:bg-slate-800 {{ request()->is($path,$path.'/*') ? 'bg-slate-800 text-teal-300':'text-slate-300' }}">{{ $label }}</a>
@endforeach
<form action="{{ route('logout') }}" method="post">@csrf<button class="px-3 py-2 text-sm text-slate-300">Sign out</button></form>
</nav>
@endauth
</div></header>
<main class="wrap py-8">
@auth
<div class="mb-7 flex flex-wrap items-center justify-between gap-3">
<h1 class="text-3xl font-bold tracking-tight">{{ $title }}</h1>
<div class="flex flex-wrap items-center gap-3 text-xs text-slate-600">
@if(config('monitoring.mode') === 'mock')
<strong class="rounded-md bg-amber-100 px-3 py-1.5 text-amber-900">Mock data · Simulated</strong>
@else
<strong class="rounded-md bg-blue-100 px-3 py-1.5 text-blue-900">{{ config('monitoring.mode') === 'prometheus' ? 'Prometheus · Live mode' : 'Source unknown' }}</strong>
@endif
{{ now()->format('d M Y · H:i:s') }} Asia/Kuala_Lumpur</div></div>
@endauth
@if(session('notice'))<p class="mb-4 text-teal-800" role="status">{{ session('notice') }}</p>@endif
@if($errors->any())<p role="alert" class="mb-4 text-center text-rose-700">{{ $errors->first() }}</p>@endif
{{ $slot }}
</main></body></html>
