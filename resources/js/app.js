import './bootstrap';

import Alpine from 'alpinejs';

// Lista de partidos: días que se abren y se cierran, con la barra de días fija arriba.
// Lo abierto se guarda en el navegador solo para el día de hoy; al día siguiente vuelve a lo de siempre.
const GUARDADO = 'partidos-dias-abiertos';

Alpine.data('diasDeLaLista', (hoy, porDefecto) => ({
    abiertos: [...porDefecto],
    activo: null,
    pausa: 0,

    init() {
        try {
            const guardado = JSON.parse(localStorage.getItem(GUARDADO));
            if (guardado && guardado.hoy === hoy && Array.isArray(guardado.abiertos)) {
                this.abiertos = guardado.abiertos;
            }
        } catch (e) {
            // Sin acceso al almacenamiento: se queda lo de siempre
        }

        this.marcar();
        window.addEventListener('scroll', () => this.marcar(), { passive: true });
    },

    dias() {
        return [...this.$root.querySelectorAll('section[data-dia]')].map((s) => s.dataset.dia);
    },

    abierto(dia) {
        return this.abiertos.includes(dia);
    },

    guardar() {
        try {
            localStorage.setItem(GUARDADO, JSON.stringify({ hoy, abiertos: this.abiertos }));
        } catch (e) {
            // Si no se puede guardar, no pasa nada
        }
    },

    alternar(dia) {
        this.abiertos = this.abierto(dia) ? this.abiertos.filter((d) => d !== dia) : [...this.abiertos, dia];
        this.guardar();
    },

    abrirTodos() {
        this.abiertos = this.dias();
        this.guardar();
    },

    cerrarTodos() {
        this.abiertos = [];
        this.guardar();
    },

    // Chip: abre el día y baja hasta él
    ir(dia) {
        // Cierra el menú de filtros que esté abierto
        window.dispatchEvent(new CustomEvent('cerrar-menus'));
        if (!this.abierto(dia)) {
            this.abiertos = [...this.abiertos, dia];
            this.guardar();
        }
        this.activo = dia;
        this.mostrarChip(dia);
        // Mientras baja, el chip tocado queda marcado
        this.pausa = Date.now() + 3000;
        window.addEventListener('scrollend', () => { this.pausa = 0; }, { once: true });
        this.$nextTick(() => document.getElementById(`dia-${dia}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    },

    // El día que se está viendo: el último cuyo encabezado ya pasó por debajo de la barra
    marcar() {
        if (Date.now() < this.pausa) {
            return;
        }
        const borde = this.$refs.chips.getBoundingClientRect().bottom + 16;
        let visto = null;
        for (const s of this.$root.querySelectorAll('section[data-dia]')) {
            if (visto === null || s.getBoundingClientRect().top <= borde) {
                visto = s.dataset.dia;
            }
        }
        if (visto !== this.activo) {
            this.activo = visto;
            this.mostrarChip(visto);
        }
    },

    // En el celular, desliza la barra para que el chip marcado se vea (sin mover la página)
    mostrarChip(dia) {
        const barra = this.$refs.chips;
        const chip = barra.querySelector(`[data-chip="${dia}"]`);
        if (!chip) {
            return;
        }
        const izquierda = chip.offsetLeft - barra.offsetLeft;
        if (izquierda < barra.scrollLeft || izquierda + chip.offsetWidth > barra.scrollLeft + barra.clientWidth) {
            barra.scrollTo({ left: izquierda - 16, behavior: 'smooth' });
        }
    },
}));

window.Alpine = Alpine;

// Crear apuesta: condiciones (mercado, Más/Menos, línea) con el esperado y la probabilidad del modelo al momento.
// La tabla viene calculada del servidor (LineaLibre::tabla); aquí solo se busca, nada se calcula del modelo.
Alpine.data('crearApuesta', (d) => ({
    condiciones: d.inicio.map((c, i) => ({ id: i, dato: c.dato, lado: c.lado, linea: String(c.linea) })),
    maximo: d.maximo,
    siguiente: d.inicio.length,
    clave(l) {
        // Misma forma que LineaLibre::linea: 6, 6.5
        const n = Math.round(Number(l) * 2) / 2;
        return Number.isInteger(n) ? String(n) : n.toFixed(1);
    },
    dato(c) {
        const t = d.tabla[c.dato];
        const l = Number(c.linea);
        if (! t || c.linea === '' || isNaN(l) || l < 0 || (l * 2) % 1 !== 0) return null;
        const k = this.clave(l);
        const g = (d.guardadas[c.dato] || {})[c.lado + '|' + k];
        const p = g ? g.p : t[c.lado][k];
        if (p === undefined) return null;
        // "Más de 6" = 7 o más; "Menos de 6" = 5 o menos
        const rango = c.lado === 'mas' ? `${Math.floor(l) + 1} o más` : `${Math.ceil(l) - 1} o menos`;
        return { esperado: t.esperado.toFixed(1), local: t.local.toFixed(1), visita: t.visita.toFixed(1),
            p: Math.round(p * 100) + ' %', valor: p, nivel: g ? d.niveles[g.nivel] : null, rango };
    },
    todas() {
        const v = this.condiciones.map((c) => this.dato(c));
        if (v.some((x) => ! x)) return null;
        return Math.round(v.reduce((a, x) => a * x.valor, 1) * 100) + ' %';
    },
    mover(c, paso) {
        c.linea = String(Math.max(0, (Number(c.linea) || 0) + paso));
    },
    agregar() {
        if (this.condiciones.length >= this.maximo) return;
        // Una fila nueva: el primer mercado que aún no está, con la línea .5 más cercana a su esperado
        const usados = this.condiciones.map((c) => c.dato);
        const dato = Object.keys(d.nombres).find((x) => ! usados.includes(x) && d.tabla[x]) || 'goles';
        const e = d.tabla[dato] ? d.tabla[dato].esperado : 1.5;
        this.condiciones.push({ id: this.siguiente++, dato, lado: 'mas', linea: String(Math.max(0.5, Math.floor(e) - 0.5)) });
    },
    quitar(i) {
        this.condiciones.splice(i, 1);
    },
}));

// Baja: buscador con la plantilla del equipo ("kan" → "Harry Kane · DEL"). Al elegir, el tipo se llena solo según la
// posición (se puede cambiar). Solo ayuda a elegir: el cálculo de la baja lo hace el servidor como siempre.
Alpine.data('buscadorDeJugadores', (d) => ({
    plantilla: d.plantilla,
    q: d.nombre,
    id: null,
    puesto: d.puesto,
    abierto: false,
    plantillaAbierta: false,
    limpio(x) {
        return String(x).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    },
    resultados() {
        const q = this.limpio(this.q.trim());
        if (q.length < 2 || this.id) return [];
        return this.plantilla.filter((j) => this.limpio(j.nombre).includes(q)).slice(0, 12);
    },
    elegir(j) {
        this.q = j.nombre;
        this.id = j.id;
        this.abierto = false;
        // Portero y defensa: "defensa o portero"; medio y delantero: "atacante o mediocampista"
        if (j.pos) this.puesto = ['POR', 'DEF'].includes(j.pos) ? 'defensa' : 'ataque';
    },
    elegido() {
        return this.id ? this.plantilla.find((j) => j.id === this.id) : null;
    },
    parte(j) {
        return j.parte === null ? 'sin G+A' : (100 * j.parte).toFixed(1) + ' % de G+A';
    },
}));

Alpine.start();
