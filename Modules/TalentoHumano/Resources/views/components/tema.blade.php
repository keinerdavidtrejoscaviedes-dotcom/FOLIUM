{{-- Tema FOLIUM: paleta de Tailwind del ERP. Va después del script de Tailwind en el <head> de cada layout (la fuente Nunito se carga en el propio layout). --}}
<style type="text/tailwindcss">
        /* Paleta FOLIUM = la del ERP (como SIGE): azul noche #001A29 · verde SENA #39A900 · verde neón #62E31D
           · blanco hueso #F4F5F7 · gris oscuro #343A40 · cian #00BCD4.
           Se reasignan las escalas de Tailwind: emerald = verde SENA, sky = cian, slate = grises, indigo/purple = azul noche.
           amber y red se conservan: la paleta no tiene colores de advertencia ni de error. */
        @theme {
            --font-sans: 'Nunito', 'Open Sans', ui-sans-serif, system-ui, sans-serif;
            --font-display: 'Poppins', 'Nunito', ui-sans-serif, system-ui, sans-serif;

            --color-emerald-50: #F0F9E8; --color-emerald-100: #DDF1CC; --color-emerald-200: #BCE39B; --color-emerald-300: #93D064;
            --color-emerald-400: #6BBF2F; --color-emerald-500: #4DB410; --color-emerald-600: #39A900; --color-emerald-700: #2F8A00;
            --color-emerald-800: #256E00; --color-emerald-900: #1B5200; --color-emerald-950: #0E2E00;

            --color-sky-50: #E6F8FB; --color-sky-100: #C2EEF4; --color-sky-200: #8FE0EB; --color-sky-300: #57CEDF;
            --color-sky-400: #22C5DB; --color-sky-500: #00BCD4; --color-sky-600: #00A3B9; --color-sky-700: #00869A;
            --color-sky-800: #006B7B; --color-sky-900: #00515D; --color-sky-950: #00343C;

            --color-slate-50: #F4F5F7; --color-slate-100: #E9ECEF; --color-slate-200: #DEE2E6; --color-slate-300: #CED4DA;
            --color-slate-400: #ADB5BD; --color-slate-500: #6C757D; --color-slate-600: #565E66; --color-slate-700: #495057;
            --color-slate-800: #343A40; --color-slate-900: #212529; --color-slate-950: #14171A;

            --color-indigo-50: #E6EEF2; --color-indigo-100: #CCDCE4; --color-indigo-200: #99B8C8; --color-indigo-300: #6694AD;
            --color-indigo-400: #337091; --color-indigo-500: #0F4F6F; --color-indigo-600: #0A3A53; --color-indigo-700: #001A29;
            --color-indigo-800: #00131E; --color-indigo-900: #000D14; --color-indigo-950: #00070B;
            --color-purple-50: #E6EEF2; --color-purple-100: #CCDCE4; --color-purple-200: #99B8C8; --color-purple-300: #6694AD;
            --color-purple-400: #337091; --color-purple-500: #0F4F6F; --color-purple-600: #0A3A53; --color-purple-700: #001A29;
            --color-purple-800: #00131E; --color-purple-900: #000D14; --color-purple-950: #00070B;
        }
        /* Títulos con Poppins, como en el resto del ERP; el texto va en Nunito. */
        @layer base {
            h1, h2, h3 { font-family: var(--font-display); }
        }
</style>
