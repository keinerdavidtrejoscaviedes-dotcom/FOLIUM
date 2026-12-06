@props(['title' => null, 'activo' => 'tablero'])

<x-talentohumano::layouts.master :title="$title" :full-width="true">
    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:grid lg:grid-cols-[250px_minmax(0,1fr)] lg:gap-8 lg:py-8">
        {{-- Menú del submódulo --}}        <x-talentohumano::menu-lider :activo="$activo" />

        <section class="min-w-0">
            {{ $slot }}
        </section>
    </div>

    {{-- Cuadro de confirmación: formularios con data-confirmar y enlaces con data-confirmar-salida --}}
    <dialog id="confirmacion" aria-labelledby="confirmacion-titulo"
            class="m-auto w-[min(92vw,26rem)] rounded-3xl p-0 shadow-2xl backdrop:bg-slate-900/50">
        <form method="dialog" class="p-6">
            <h2 id="confirmacion-titulo" class="text-lg font-bold text-slate-900">¿Confirmar?</h2>
            <p id="confirmacion-texto" class="mt-2 text-sm text-slate-600"></p>
            <div class="mt-6 flex justify-end gap-2">
                <button value="cancelar" class="rounded-full px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100">Cancelar</button>
                <button value="confirmar" id="confirmacion-aceptar" class="rounded-full bg-[#001A29] px-4 py-2 text-sm font-semibold text-white hover:bg-[#00131E]">Confirmar</button>
            </div>
        </form>
    </dialog>

    @push('scripts')
        <script>
            (() => {
                const dialogo = document.getElementById('confirmacion');
                const preguntar = (titulo, texto, peligro, alConfirmar) => {
                    dialogo.querySelector('#confirmacion-titulo').textContent = titulo;
                    dialogo.querySelector('#confirmacion-texto').textContent = texto;
                    dialogo.querySelector('#confirmacion-aceptar').className = 'rounded-full px-4 py-2 text-sm font-semibold text-white '
                        + (peligro ? 'bg-red-600 hover:bg-red-700' : 'bg-[#001A29] hover:bg-[#00131E]');
                    dialogo.onclose = () => dialogo.returnValue === 'confirmar' && alConfirmar();
                    dialogo.showModal();
                };

                document.addEventListener('submit', (e) => {
                    const form = e.target;
                    if (!form.dataset.confirmar || form.dataset.confirmado) return;
                    e.preventDefault();
                    preguntar(form.dataset.titulo || '¿Confirmar?', form.dataset.confirmar, 'peligro' in form.dataset, () => {
                        form.dataset.confirmado = '1';
                        form.requestSubmit();
                    });
                });

                // Ventanas de las secciones: [data-abrir="#id"] la abre y le pasa sus data-* (id, nombre, …);
                // el formulario con data-accion recibe la dirección con el id, y [data-campo-x] muestra el dato x.
                const abrirVentana = (ventana, datos) => {
                    const form = ventana.querySelector('form[data-accion]');
                    if (form && datos.id) {
                        form.action = form.dataset.accion.replace('__ID__', datos.id);
                        form.querySelectorAll('[data-campo-id]').forEach((c) => { c.value = datos.id; });
                    }
                    Object.entries(datos).forEach(([clave, valor]) => {
                        ventana.querySelectorAll(`[data-campo-${clave}]:not(input)`).forEach((e) => { e.textContent = valor; });
                        ventana.querySelectorAll(`[data-valor-${clave}]`).forEach((e) => { if (!e.dataset.conservar) e.value = valor; });
                    });
                    ventana.querySelectorAll('[data-solo-tipo]').forEach((e) => { e.hidden = e.dataset.soloTipo !== datos.tipo; });
                    if (datos.marcar) ventana.querySelector(`input[value="${datos.marcar}"]`)?.click();
                    ventana.showModal();
                };
                document.addEventListener('click', (e) => {
                    const abrir = e.target.closest('[data-abrir]');
                    if (abrir) abrirVentana(document.querySelector(abrir.dataset.abrir), abrir.dataset);
                    if (e.target.closest('[data-cerrar]')) e.target.closest('dialog').close();
                });
                // Después de enviar con errores, se reabre la ventana con los datos de la fila que la abrió
                document.querySelectorAll('dialog[data-abrir-al-cargar]').forEach((ventana) => {
                    const fila = ventana.dataset.id && document.querySelector(`[data-abrir="#${ventana.id}"][data-id="${ventana.dataset.id}"]`);
                    abrirVentana(ventana, fila ? fila.dataset : ventana.dataset);
                });

                document.addEventListener('click', (e) => {
                    const enlace = e.target.closest('[data-confirmar-salida]');
                    const form = enlace && document.querySelector(enlace.dataset.confirmarSalida);
                    if (!form || !form.dataset.modificado) return;
                    e.preventDefault();
                    preguntar('¿Salir sin guardar?', 'Los datos que diligenciaste no se guardarán.', true, () => { window.location = enlace.href; });
                });
            })();
        </script>
    @endpush
</x-talentohumano::layouts.master>
