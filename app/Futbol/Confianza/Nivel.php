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

    public function menor(self $otro): self
    {
        return $otro->orden() < $this->orden() ? $otro : $this;
    }
}
