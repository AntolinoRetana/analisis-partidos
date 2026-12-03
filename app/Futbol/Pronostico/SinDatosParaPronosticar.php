<?php

namespace App\Futbol\Pronostico;

use RuntimeException;

// El partido no se puede calcular (por ejemplo, un equipo amateur sin liga con datos)
final class SinDatosParaPronosticar extends RuntimeException {}
