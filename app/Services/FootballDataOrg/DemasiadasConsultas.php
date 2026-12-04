<?php

namespace App\Services\FootballDataOrg;

use RuntimeException;

// football-data.org respondió 429: hay que esperar un rato antes de volver a consultar
class DemasiadasConsultas extends RuntimeException {}
