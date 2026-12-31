<?php

namespace App\Http\Controllers;

use App\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ServerController extends Controller
{
    public function index()
    {
        return view('inventory', ['servers' => Server::orderBy('name')->get()]);
    }

    public function create()
    {
        return $this->edit(new Server);
    }

    public function edit(Server $server)
    {
        return view('form', compact('server'));
    }

    public function store(Request $request)
    {
        return $this->update($request, new Server);
    }

    public function update(Request $request, Server $server)
    {
        $server->fill($request->validate([
            'name' => 'required|string|max:80',
            'environment' => ['required', 'string', Rule::in(Server::ENVIRONMENTS)],
            'target' => ['required', 'string', Rule::in(config('monitoring.targets')), Rule::unique('servers')->ignore($server)],
            'enabled' => 'required|boolean',
        ]))->save();

        return to_route('servers.index')->with('notice', 'Server saved.');
    }

    public function destroy(Server $server)
    {
        $server->delete();

        return to_route('servers.index')->with('notice', 'Server removed from inventory.');
    }
}
