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

Alpine.start();
