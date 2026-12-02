<?php

namespace App\Services\Equipos;

use App\Models\Team;
use App\Models\TeamAlias;
use Illuminate\Support\Str;

// Decide qué equipo propio corresponde al nombre que usa cada fuente
class Equivalencias
{
    // Siglas y palabras que no distinguen a un equipo
    private const RELLENO = ['fc', 'cf', 'sc', 'ac', 'afc', 'cd', 'ec', 'se', 'ca', 'cr', 'rc', 'as', 'fk', 'sk',
        'ssc', 'club', 'de', 'fbpa', 'fbc', 'fr', 'af'];

    private ?array $base = null;

    // $otros son nombres alternativos que dé la fuente (por ejemplo, el corto)
    public function equipo(string $fuente, string $idExterno, string $nombre, ?string $pais = null, array $otros = []): Team
    {
        $alias = TeamAlias::where(['source' => $fuente, 'external_id' => $idExterno])->first();

        if ($alias) {
            return $alias->team;
        }

        $equipo = $this->buscar([$nombre, ...$otros], $pais);
        $estado = $equipo ? 'auto' : 'nuevo';

        $equipo ??= Team::create([
            'name' => $nombre,
            'country' => $pais,
            'csv_name' => $fuente === 'csv' ? $nombre : null,
        ]);

        // El CSV manda en cómo se llama el equipo dentro de sus archivos
        if ($fuente === 'csv') {
            $equipo->update(['csv_name' => $nombre, 'country' => $equipo->country ?? $pais]);
        }

        TeamAlias::create([
            'source' => $fuente, 'external_id' => $idExterno, 'name' => $nombre,
            'team_id' => $equipo->id, 'status' => $estado,
        ]);
        $this->anotarIdDeApi($fuente, $idExterno, $equipo);

        return $equipo;
    }

    // Corrección hecha por el admin
    public function asignar(TeamAlias $alias, Team $nuevo): void
    {
        if ($alias->source === 'api_football') {
            Team::where('api_football_id', $alias->external_id)->update(['api_football_id' => null]);
        }

        $alias->update(['team_id' => $nuevo->id, 'status' => 'manual']);
        $this->anotarIdDeApi($alias->source, $alias->external_id, $nuevo->fresh());
    }

    public function normalizar(string $nombre): string
    {
        $limpio = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($nombre))));
        $palabras = array_diff(explode(' ', $limpio), self::RELLENO);

        return $palabras ? implode(' ', $palabras) : $limpio;
    }

    private function clave(string $nombre): string
    {
        if ($this->base === null) {
            $this->base = [];

            foreach (config('equipos.equivalencias') as $principal => $variantes) {
                foreach ($variantes as $variante) {
                    $this->base[$this->normalizar($variante)] = $this->normalizar($principal);
                }
            }
        }

        $normal = $this->normalizar($nombre);

        return $this->base[$normal] ?? $normal;
    }

    // Solo empareja si hay exactamente un candidato
    private function buscar(array $nombres, ?string $pais): ?Team
    {
        $claves = array_map(fn ($n) => $this->clave($n), array_filter($nombres));

        $candidatos = Team::query()
            ->when($pais, fn ($q) => $q->where(fn ($q) => $q->where('country', $pais)->orWhereNull('country')))
            ->get()
            ->filter(fn (Team $t) => in_array($this->clave($t->name), $claves, true)
                || ($t->csv_name && in_array($this->clave($t->csv_name), $claves, true)));

        return $candidatos->count() === 1 ? $candidatos->first() : null;
    }

    private function anotarIdDeApi(string $fuente, string $idExterno, Team $equipo): void
    {
        if ($fuente === 'api_football' && ! $equipo->api_football_id) {
            $equipo->update(['api_football_id' => (int) $idExterno]);
        }
    }
}
