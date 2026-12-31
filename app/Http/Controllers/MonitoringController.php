<?php

namespace App\Http\Controllers;

use App\Models\Server;
use App\Monitoring\MetricsProvider;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MonitoringController extends Controller
{
    public function overview(MetricsProvider $provider)
    {
        $servers = Server::where('enabled', true)->orderBy('name')->get();
        $rows = $provider->readings($servers);
        $counts = array_count_values(array_column($rows, 'status'));

        return view('overview', compact('servers', 'rows', 'counts'));
    }

    public function show(Request $request, Server $server, MetricsProvider $provider)
    {
        abort_unless($server->enabled, 404);
        $range = $request->validate(['range' => ['sometimes', 'string', Rule::in(array_keys(MetricsProvider::RANGES))]])['range'] ?? '1h';
        $row = $provider->readings([$server])[$server->id];
        $chart = $provider->history($server->target, $range);

        return view('detail', compact('server', 'range', 'row', 'chart'));
    }

    public function websites(MetricsProvider $provider)
    {
        return view('websites', ['sites' => $provider->websites()]);
    }

    public function alerts(MetricsProvider $provider)
    {
        return view('alerts', ['alerts' => $provider->alerts(Server::where('enabled', true)->get())]);
    }
}
