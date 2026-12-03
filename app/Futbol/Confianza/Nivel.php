<?php

namespace App\Futbol\Confianza;

// Niveles de confianza, de menor a mayor
enum Nivel: string
{
    case Baja = 'baja';
    case Media = 'media';
    case MediaAlta = 'media_alta';
    case Alta = 'alta';

    public function orden(): int
    {
        return array_search($this, self::cases(), true);
    }

    public function nombre(): string
    {
        return ['baja' => 'Baja', 'media' => 'Media', 'media_alta' => 'Media-alta', 'alta' => 'Alta'][$this->value];
    }

    // Un nivel menos (Baja se queda en Baja)
    public function unoMenos(): self
    {
        return self::cases()[max(0, $this->orden() - 1)];
    }

    public function menor(self $otro): self
    {
        return $otro->orden() < $this->orden() ? $otro : $this;
    }
}
