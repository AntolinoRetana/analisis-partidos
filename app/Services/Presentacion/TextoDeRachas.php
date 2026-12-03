<?php

namespace App\Services\Presentacion;

use App\Futbol\Patrones\Eventos;

// Escribe una racha fuerte en español: "Chelsea ganó en 9 de sus últimos 10 en casa"
class TextoDeRachas
{
    public static function texto(array $racha, string $local, string $visita): string
    {
        $evento = Eventos::catalogo(config('modelo.lineas'))[$racha['evento']];
        $veces = "{$racha['pasaron']} de";
        $n = $racha['partidos'];

        // En el H2H, el "rival" del local es el visitante
        if ($racha['sujeto'] === 'h2h') {
            return match ($evento['quien']) {
                'propio' => "{$local} {$evento['texto']} en {$veces} los últimos {$n} contra {$visita}",
                'rival' => "{$visita} {$evento['texto']} en {$veces} los últimos {$n} contra {$local}",
                default => "En {$veces} los últimos {$n} {$local}–{$visita} {$evento['texto']}",
            };
        }

        $equipo = $racha['sujeto'] === 'local' ? $local : $visita;
        $donde = ['casa' => ' en casa', 'fuera' => ' fuera', 'todos' => ''][$racha['condicion']];

        return match ($evento['quien']) {
            'propio' => "{$equipo} {$evento['texto']} en {$veces} sus últimos {$n}{$donde}",
            'rival' => "En {$veces} los últimos {$n} partidos de {$equipo}{$donde}, su rival {$evento['texto']}",
            default => "En {$veces} los últimos {$n} partidos de {$equipo}{$donde} {$evento['texto']}",
        };
    }
}
