<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\TeamAlias;
use App\Services\Equipos\Equivalencias;
use App\Services\Sincronizacion\ReaplicarGuardados;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EquivalenciaController extends Controller
{
    public function index(Request $request): View
    {
        $buscar = trim((string) $request->query('buscar'));
        $todas = $request->boolean('todas') || $buscar !== '';

        return view('admin.equipos', [
            // Los nombres de los CSV son la base: no se corrigen
            'alias' => TeamAlias::with('team')
                ->where('source', '!=', 'csv')
                ->when(! $todas, fn ($q) => $q->where('status', 'nuevo'))
                ->when($buscar !== '', fn ($q) => $q->whereRaw('lower(name) like ?', ['%'.mb_strtolower($buscar).'%']))
                ->orderBy('name')
                ->paginate(20)
                ->withQueryString(),
            'equipos' => Team::orderBy('name')->get(['id', 'name', 'country']),
            'buscar' => $buscar,
            'todas' => $todas,
        ]);
    }

    public function update(Request $request, TeamAlias $alias, Equivalencias $equivalencias, ReaplicarGuardados $guardados): RedirectResponse
    {
        abort_if($alias->source === 'csv', 403);

        $request->validate(['equipo' => ['required', 'string']]);

        // El campo llega como "Nombre #12"
        $equipo = preg_match('/#(\d+)\s*$/', $request->input('equipo'), $m) ? Team::find($m[1]) : null;

        if (! $equipo) {
            return back()->withErrors(['equipo' => 'Elige un equipo de la lista.']);
        }

        $cambio = $equipo->id !== $alias->team_id;
        $equivalencias->asignar($alias, $equipo);

        if ($cambio) {
            $guardados->todo();
        }

        return back()->with('aviso', "Guardado: {$alias->name} es {$equipo->name}.");
    }
}
