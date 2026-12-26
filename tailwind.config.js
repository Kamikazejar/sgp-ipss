import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    // Sin './storage/framework/views/*.php' (venía con Breeze): con `npm run dev`, cada vez que
    // Laravel compilaba una vista al abrir una página por primera vez, Vite recargaba la pestaña
    // y cancelaba el clic (había que hacer clic dos veces). Esas vistas salen de resources/views,
    // que ya se revisa aquí, así que no se pierde ninguna clase.
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './resources/views/**/*.blade.php',
    ],

    // Los componentes de Breeze traen clases `dark:`, que por defecto se aplican cuando el sistema
    // operativo está en modo oscuro: las ventanas (x-modal) quedaban con fondo gris oscuro y el
    // texto de sgp.css, pensado para fondo blanco, no se leía. La aplicación no tiene modo oscuro,
    // así que `dark:` solo valdría con la clase «dark» en la página, que nunca se pone.
    darkMode: 'class',

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
        },
    },

    plugins: [forms],
};
