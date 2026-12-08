#!/bin/sh
# Un solo servicio para las tareas (ahorra crédito): el scheduler (ponerse-al-dia cada hora) y la cola, juntos.
# Si uno de los dos se cae, se apaga todo para que Railway reinicie el servicio. No corre migraciones (eso lo hace web).

php artisan config:cache

# Al arrancar, ponerse al día una vez (como el contenedor scheduler de docker-compose); suelta el candado si quedó puesto
php artisan ponerse-al-dia --al-arrancar &
PONER=$!

php artisan queue:work --tries=3 &
COLA=$!
php artisan schedule:work &
RELOJ=$!

# Avisa a todos que paren y espera solo a la cola y al scheduler (la cola termina el trabajo que tenga en curso)
parar() {
    kill -TERM $COLA $RELOJ $PONER 2>/dev/null
    wait $COLA $RELOJ 2>/dev/null
}

# Al detener el servicio (Railway manda TERM)
trap 'parar; exit 0' TERM INT

# Revisa cada 10 segundos que los dos sigan vivos ("& wait": así el aviso de parar se atiende al momento)
while kill -0 $COLA 2>/dev/null && kill -0 $RELOJ 2>/dev/null; do
    sleep 10 &
    wait $!
done

echo "La cola o el scheduler se detuvo: se reinicia el servicio."
parar
exit 1
