import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

// Estilo oscuro aprobado por el usuario (maqueta del 2026-12-04). Guía completa en CLAUDE.md, "Guía de estilo".
/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            colors: {
                // Superficies
                fondo: '#0E1116',
                tarjeta: '#171B22',
                borde: '#222832',
                fila: '#1F242D',
                menu: '#12161C',
                // Texto. "apagado" solo sobre fondo, tarjeta o menú (sobre "fila" no llega a 4.5:1)
                texto: '#E8EAED',
                secundario: '#9AA3AE',
                apagado: '#7C8591',
                // Acento turquesa y ámbar (avisos, fallos, visita en la barra 1X2)
                acento: '#5EEAD4',
                ambar: '#FBBF24',
                // Niveles de confianza
                nivel: {
                    'media-fondo': '#3A2F14',
                    'media-texto': '#FBBF24',
                    'baja-fondo': '#262B33',
                },
                // Barra 1X2
                barra: {
                    local: '#5EEAD4',
                    empate: '#4B5563',
                    visita: '#F59E0B',
                },
                // Errores (rojo claro: 6.2:1 sobre tarjeta)
                peligro: '#F87171',
            },
            fontFamily: {
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
                titulo: ['"Space Grotesk"', 'Inter', ...defaultTheme.fontFamily.sans],
            },
            borderRadius: {
                tarjeta: '14px',
                fila: '10px',
            },
            minHeight: {
                boton: '44px',
            },
            minWidth: {
                nivel: '78px',
            },
            // Ancho de la lista y del reporte en la PC (con 32 px a cada lado)
            maxWidth: {
                pagina: '1680px',
            },
        },
    },

    plugins: [forms],
};
