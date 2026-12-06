<?php

namespace App\Services\Operacion;

use Illuminate\Support\Carbon;
use RuntimeException;
use Symfony\Component\Process\Process;

// Copias de seguridad de PostgreSQL con pg_dump (formato comprimido -Fc) en una carpeta fuera del proyecto.
// La clave sale de la configuración de la base (.env), nunca del código. Nada se sube a internet.
class CopiaDeLaBase
{
    private const DIARIA = '/^diaria-\d{4}-\d{2}-\d{2}\.dump$/';

    private const SEMANAL = '/^semanal-\d{4}-\d{2}-\d{2}\.dump$/';

    // Copia diaria (y semanal los domingos) y borra las viejas. Devuelve ['archivo' => , 'bytes' => , 'semanal' => ].
    // Si algo falla, lanza una excepción y no deja el archivo a medias.
    public function copiaDiaria(?Carbon $ahora = null): array
    {
        $this->comprobarCarpeta();
        $hoy = ($ahora ?? now())->copy()->local();
        $destino = $this->ruta('diaria-'.$hoy->toDateString().'.dump');
        $bytes = $this->volcar(config('database.connections.pgsql.database'), $destino);
        $semanal = $hoy->isSunday();

        if ($semanal && ! copy($destino, $this->ruta('semanal-'.$hoy->toDateString().'.dump'))) {
            throw new RuntimeException('No se pudo guardar la copia semanal.');
        }

        $this->limpiar();

        return ['archivo' => basename($destino), 'bytes' => $bytes, 'semanal' => $semanal];
    }

    // Copia completa de una base antes de restaurar encima. Devuelve el nombre del archivo.
    public function copiaAntesDeRestaurar(string $base, ?Carbon $ahora = null): string
    {
        $this->comprobarCarpeta();
        $nombre = 'antes-de-restaurar-'.($ahora ?? now())->copy()->local()->format('Y-m-d-Hi').'.dump';
        // Completa (también examen_*): es lo que se pierde si la restauración sale mal
        $this->volcar($base, $this->ruta($nombre), minimo: 1, sinDatos: []);

        return $nombre;
    }

    // Restaura un archivo de la carpeta en la base indicada (borra lo que haya en las tablas que trae la copia)
    public function restaurar(string $archivo, string $base): void
    {
        $ruta = $this->archivo($archivo);
        $this->correr(['pg_restore', ...$this->conexion($base), '--clean', '--if-exists', '--no-owner', '--single-transaction', $ruta]);
    }

    // Nombre de un archivo de la carpeta (solo el nombre, sin rutas) que exista y se pueda leer como copia
    public function archivo(string $archivo): string
    {
        if (basename($archivo) !== $archivo || ! is_file($this->ruta($archivo))) {
            throw new RuntimeException("No existe {$archivo} en la carpeta de copias.");
        }

        $this->comprobarArchivo($this->ruta($archivo));

        return $this->ruta($archivo);
    }

    // La última copia buena (diaria o semanal): ['archivo' => , 'bytes' => , 'fecha' => Carbon] o null
    public function ultima(): ?array
    {
        if (! is_dir(config('respaldos.carpeta'))) {
            return null;
        }

        $copias = collect(scandir(config('respaldos.carpeta')) ?: [])
            ->filter(fn ($f) => preg_match(self::DIARIA, $f) || preg_match(self::SEMANAL, $f))
            ->map(fn ($f) => ['archivo' => $f, 'bytes' => filesize($this->ruta($f)), 'fecha' => Carbon::createFromTimestamp(filemtime($this->ruta($f)))])
            ->filter(fn ($c) => $c['bytes'] >= config('respaldos.minimo_bytes'))
            ->sortByDesc(fn ($c) => $c['fecha']->getTimestamp());

        return $copias->first();
    }

    // Deja las últimas N diarias y N semanales. Solo toca archivos con esos nombres; nunca otra cosa.
    public function limpiar(): array
    {
        $borrados = [];

        foreach ([self::DIARIA => config('respaldos.diarias'), self::SEMANAL => config('respaldos.semanales')] as $patron => $quedan) {
            $archivos = collect(scandir(config('respaldos.carpeta')) ?: [])->filter(fn ($f) => preg_match($patron, $f))->sortDesc()->values();

            foreach ($archivos->slice($quedan) as $viejo) {
                unlink($this->ruta($viejo));
                $borrados[] = $viejo;
            }
        }

        return $borrados;
    }

    // pg_dump a un archivo temporal; si pesa lo suficiente y pg_restore lo puede leer, se queda con su nombre
    private function volcar(string $base, string $destino, ?int $minimo = null, ?array $sinDatos = null): int
    {
        $parcial = $destino.'.parcial';
        $excluir = array_map(fn ($t) => "--exclude-table-data={$t}", $sinDatos ?? config('respaldos.sin_datos'));

        try {
            $this->correr(['pg_dump', ...$this->conexion($base), '-Fc', ...$excluir, '-f', $parcial]);
            $bytes = (int) filesize($parcial);

            if ($bytes < ($minimo ?? config('respaldos.minimo_bytes'))) {
                throw new RuntimeException("La copia pesa muy poco ({$bytes} bytes): algo salió mal.");
            }

            $this->comprobarArchivo($parcial);
            rename($parcial, $destino);

            return $bytes;
        } finally {
            if (is_file($parcial)) {
                unlink($parcial);
            }
        }
    }

    // pg_restore --list: si no puede leer el índice, la copia no sirve
    private function comprobarArchivo(string $ruta): void
    {
        $this->correr(['pg_restore', '--list', $ruta]);
    }

    private function comprobarCarpeta(): void
    {
        if (! config('respaldos.configurada')) {
            throw new RuntimeException('Falta BACKUP_DIR en .env: la carpeta de copias (fuera del proyecto).');
        }

        if (! is_dir(config('respaldos.carpeta')) || ! is_writable(config('respaldos.carpeta'))) {
            throw new RuntimeException('No se puede escribir en la carpeta de copias ('.config('respaldos.carpeta').').');
        }
    }

    private function conexion(string $base): array
    {
        $c = config('database.connections.pgsql');

        return ['-h', $c['host'], '-p', (string) $c['port'], '-U', $c['username'], '-d', $base];
    }

    // Corre pg_dump o pg_restore con la clave en el entorno (no en la línea de comandos)
    private function correr(array $comando): string
    {
        $proceso = new Process($comando, null, ['PGPASSWORD' => (string) config('database.connections.pgsql.password')], null, 1800);
        $proceso->run();

        if (! $proceso->isSuccessful()) {
            throw new RuntimeException($comando[0].' falló: '.trim($proceso->getErrorOutput() ?: $proceso->getOutput()));
        }

        return $proceso->getOutput();
    }

    private function ruta(string $archivo): string
    {
        return rtrim(config('respaldos.carpeta'), '/').'/'.$archivo;
    }
}
