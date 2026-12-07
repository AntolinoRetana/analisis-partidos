<?php

use App\Futbol\Confianza\Nivel;
use App\Futbol\Conteos\MercadosDeConteo;
use App\Futbol\Goles\MatrizDeMarcadores;
use App\Futbol\Goles\MercadosDeGoles;
use App\Futbol\Pronostico\VersionDelModelo;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\Team;
use App\Models\User;
use App\Services\Presentacion\RangoDeLineas;
use Illuminate\Support\Facades\File;

// Rango completo de líneas: solo para ver, con los esperados guardados y las fórmulas del modelo
beforeEach(function () {
    $this->travelTo('2026-12-01 12:00');
    $liga = Competition::create(['name' => 'La Liga', 'country' => 'Spain', 'type' => 'liga', 'csv_code' => 'SP1', 'active' => true]);
    $temporada = $liga->seasons()->create(['year' => 2026, 'current' => true]);
    $f = Fixture::create(['season_id' => $temporada->id, 'home_team_id' => Team::create(['name' => 'Frosinone', 'country' => 'Italy'])->id,
        'away_team_id' => Team::create(['name' => 'Inter', 'country' => 'Italy'])->id, 'kickoff_at' => '2026-12-02 20:00', 'status' => 'NS']);
    $this->p = Prediction::create(['fixture_id' => $f->id, 'model_version' => '2.6.1', 'fingerprint' => 'x', 'model' => 'liga',
        'data_until' => now(), 'expected_home' => 0.9, 'expected_away' => 2.1, 'missing' => [], 'details' => ['conteos' => [
            'corners' => ['local' => 3.9, 'visita' => 6.4], 'remates' => ['local' => 15.3, 'visita' => 20.8]]]]);

    // Líneas que el modelo guarda (probabilidades a mano: deben salir tal cual, no recalculadas)
    foreach ([['goles', 'mas_2.5', 0.61, 'media'], ['goles', 'menos_2.5', 0.39, 'baja'],
        ['goles_visita', 'marca', 0.86, 'alta'], ['goles_visita', 'no_marca', 0.14, 'baja'],
        ['corners_visita', 'mas_5.5', 0.62, 'media'], ['corners_visita', 'menos_5.5', 0.38, 'baja']] as [$mercado, $opcion, $prob, $nivel]) {
        $this->p->markets()->create(['market' => $mercado, 'selection' => $opcion, 'probability' => $prob, 'confidence' => $nivel, 'usual' => 0.5]);
    }
});

it('elige las líneas: fijas, alrededor del esperado y con un mínimo', function () {
    expect(RangoDeLineas::lineas([0.5, 5.5], 2.4))->toBe([0.5, 1.5, 2.5, 3.5, 4.5, 5.5])
        // Remates: esperado ±5
        ->and(RangoDeLineas::lineas(['alrededor' => 5], 36.1))->toBe([31.5, 32.5, 33.5, 34.5, 35.5, 36.5, 37.5, 38.5, 39.5, 40.5, 41.5])
        // Córners: esperado ±4, con al menos 6.5 a 13.5
        ->and(RangoDeLineas::lineas(['alrededor' => 4, 'minimo' => [6.5, 13.5]], 10.3))->toBe([6.5, 7.5, 8.5, 9.5, 10.5, 11.5, 12.5, 13.5, 14.5])
        ->and(RangoDeLineas::lineas(['alrededor' => 4, 'minimo' => [6.5, 13.5]], 9.0))->toBe([5.5, 6.5, 7.5, 8.5, 9.5, 10.5, 11.5, 12.5, 13.5])
        // Nunca por debajo de 0.5
        ->and(RangoDeLineas::lineas(['alrededor' => 3], 1.2))->toBe([0.5, 1.5, 2.5, 3.5, 4.5]);
});

it('usa lo guardado en las líneas del modelo y la misma fórmula, sin nivel, en las demás', function () {
    $r = RangoDeLineas::de($this->p->fresh('markets'));
    $fila = fn (array $tabla, float $linea) => collect($tabla['filas'])->firstWhere('linea', $linea);

    // Sin conteos de tarjetas ni de remates al arco: no hay tabla
    expect(array_keys($r))->toBe(['goles', 'corners', 'remates'])
        // Guardada: su probabilidad y su nivel
        ->and($fila($r['goles']['total'], 2.5))->toMatchArray(['mas' => 0.61, 'menos' => 0.39, 'del_modelo' => true,
            'nivel_mas' => Nivel::Media, 'nivel_menos' => Nivel::Baja])
        // "Más de 0.5" de un equipo es "anotará"
        ->and($fila($r['goles']['visita'], 0.5))->toMatchArray(['mas' => 0.86, 'del_modelo' => true, 'nivel_mas' => Nivel::Alta])
        ->and($fila($r['corners']['visita'], 5.5))->toMatchArray(['mas' => 0.62, 'del_modelo' => true]);

    // Nueva: la fórmula del modelo con los esperados guardados, sin nivel
    $goles = new MercadosDeGoles(new MatrizDeMarcadores(0.9, 2.1, (float) config('modelo.parametros.rho')));
    $corners = new MercadosDeConteo(3.9, 6.4, config('modelo.conteos.corners.dispersion'));
    expect($fila($r['goles']['total'], 4.5))->toMatchArray(['del_modelo' => false, 'nivel_mas' => null, 'nivel_menos' => null])
        ->and($fila($r['goles']['total'], 4.5)['mas'])->toEqualWithDelta($goles->masDe(4.5), 1e-12)
        ->and($fila($r['corners']['visita'], 7.5)['mas'])->toEqualWithDelta($corners->visitaMasDe(7.5), 1e-12)
        ->and($fila($r['corners']['total'], 12.5)['menos'])->toEqualWithDelta(1 - $corners->totalMasDe(12.5), 1e-12)
        // Rangos de la configuración: remates 36.1 ±5
        ->and(array_column($r['remates']['total']['filas'], 'linea'))->toBe(range(31.5, 41.5, 1.0))
        ->and(round($r['remates']['total']['esperado'], 1))->toBe(36.1);

    // La fila más pareja (cerca de 50 %) y las líneas alrededor: 5 en el celular y 7 en PC
    $remates = $r['remates']['total'];
    $pareja = $remates['filas'][$remates['cercana']];
    foreach ($remates['filas'] as $f) {
        expect(abs($pareja['mas'] - 0.5))->toBeLessThanOrEqual(abs($f['mas'] - 0.5));
    }
    foreach (['en_el_celular' => 5, 'en_pc' => 7] as $donde => $cuantas) {
        [$desde, $hasta] = $remates[$donde];
        expect($hasta - $desde + 1)->toBe($cuantas)
            ->and($remates['cercana'])->toBeGreaterThanOrEqual($desde)->toBeLessThanOrEqual($hasta);
    }
});

it('en la tabla, el chip de nivel solo va con Media o más', function () {
    $r = RangoDeLineas::de($this->p->fresh('markets'));
    $html = view('partidos._rango_de_lineas', ['tabla' => $r['goles']['total'], 'titulo' => 'Total del partido', 'mercado' => 'goles'])->render();

    // Más de 2.5 guardada en Media: lleva chip. Menos de 2.5 guardada en Baja: sin chip. Las nuevas: "sin nivel".
    expect($html)->toContain('>Media</span>')
        ->not->toContain('>Baja</span>')
        ->toContain('sin nivel')
        // 6 líneas: caben en PC (7), en el celular se ven 5 y el botón solo en el celular
        ->toContain('Ver todas las líneas (6)')
        ->toContain('md:hidden');
});

it('no se guarda, no cambia la huella y no llega a la lista, el fantasma, el historial ni dinero_real', function () {
    $filas = PredictionMarket::count();
    $huella = VersionDelModelo::huella();

    RangoDeLineas::de($this->p->fresh('markets'));
    config(['presentacion.rango_de_lineas.goles.total' => [0.5, 9.5]]);
    RangoDeLineas::de($this->p->fresh('markets'));

    // Nada nuevo en prediction_markets (de ahí leen la lista, el fantasma, el historial y el avance hacia dinero_real)
    expect(PredictionMarket::count())->toBe($filas)
        ->and(PredictionMarket::where('selection', 'mas_4.5')->exists())->toBeFalse()
        // Los rangos viven en config/presentacion.php, fuera de la huella del modelo
        ->and(VersionDelModelo::huella())->toBe($huella);

    // La lista (también con nivel Baja y las casi seguras) no muestra las líneas nuevas
    $this->actingAs(User::factory()->create())->get('/dashboard?vista=opciones&nivel=baja&casi=0')
        ->assertOk()->assertSee('Más de 2.5')->assertDontSee('Más de 4.5')->assertDontSee('Más de 31.5');

    // Solo la presentación los usa: ni el modelo, ni el fantasma, ni el historial, ni los comandos. En las apuestas, solo
    // LineaLibre (Crear apuesta, 2026-12-06): copia el esperado y la probabilidad de la línea en la apuesta, sin nivel.
    foreach (['app/Futbol', 'app/Evaluacion', 'app/Apuestas', 'app/Services/Historial', 'app/Console', 'app/Jobs'] as $carpeta) {
        foreach (File::allFiles(base_path($carpeta)) as $archivo) {
            if ($archivo->getRelativePathname() === 'LineaLibre.php' && $carpeta === 'app/Apuestas') {
                expect(File::get($archivo))->not->toMatch('/prediction_markets|PredictionMarket|->(create|update|save|insert)\\(/');

                continue;
            }

            expect(File::get($archivo))->not->toContain('RangoDeLineas')->not->toContain('rango_de_lineas', $archivo->getRelativePathname());
        }
    }
});
