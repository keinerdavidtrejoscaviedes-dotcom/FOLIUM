<x-talentohumano::layouts.master title="Mi formato de entrevista">
    {{-- Breadcrumbs y Título (Mockup INS-08) --}}
    <div>
        <nav class="flex items-center gap-2 text-xs font-semibold text-slate-500 mb-1">
            <a href="{{ route('talentohumano.panel') }}" class="hover:text-[#001A29] hover:underline flex items-center gap-1">
                <i class="fas fa-home"></i> Panel
            </a>
            <i class="fas fa-chevron-right text-[10px] text-slate-400"></i>
            <a href="{{ route('talentohumano.entrevistas.index') }}" class="hover:text-[#001A29] hover:underline">
                Mis entrevistas
            </a>
            <i class="fas fa-chevron-right text-[10px] text-slate-400"></i>
            <span class="text-[#001A29]">Mi formato</span>
        </nav>

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-[#001A29] sm:text-3xl">
                    Mi formato de entrevista
                </h1>
                <p class="mt-1 text-xs text-slate-500 sm:text-sm">
                    Tus propias preguntas para la entrevista <strong>técnica</strong>, cada una con su puntaje. Solo se usan en las entrevistas que tú califiques (HU-040 · RF-009 · RN-016).
                </p>
            </div>
            <span class="rounded-full bg-emerald-100 px-3.5 py-1 text-xs font-bold text-emerald-800">
                Versión {{ $cuestionario->version }} · {{ ucfirst($cuestionario->estado) }}
            </span>
        </div>
    </div>

    {{-- Mensajes de validación del formato (HU-040A esc. 3 y 4) --}}
    <div class="mt-4">
        <x-talentohumano::errores />
    </div>

    {{-- Aviso de formato usado con calificaciones si aplica --}}
    @if ($totalCalificaciones > 0)
        <div class="mt-4 flex flex-wrap items-center gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <i class="fas fa-lock text-amber-500 text-lg"></i>
            <span class="flex-1">
                Este formato ya tiene <strong>{{ $totalCalificaciones }} calificaciones</strong> registradas. Al modificarlo y guardar, el sistema creará automáticamente la <strong>Versión {{ $cuestionario->version + 1 }}</strong> para proteger el histórico.
            </span>
        </div>
    @endif

    {{-- Formulario interactivo de preguntas y puntajes (Mockup INS-08) --}}
    <form method="POST" action="{{ route('talentohumano.entrevistas.formato.guardar') }}" class="mt-6 space-y-4" id="formFormato">
        @csrf
        <input type="hidden" name="cuestionario_id" value="{{ $cuestionario->id }}">

        <section class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200/70">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <h2 class="font-bold text-base text-[#001A29] flex items-center gap-2">
                    <i class="fas fa-list-ol text-emerald-600"></i>
                    <span>Preguntas de evaluación</span>
                </h2>
                <p class="text-xs sm:text-sm text-slate-600">
                    Puntaje acumulado: <strong id="total-puntaje" class="text-lg text-[#001A29] font-extrabold">{{ (int)$puntajeTotal }}</strong>
                    <span class="text-xs text-slate-400">· escala 0 a 100</span>
                </p>
            </div>

            {{-- Estado del puntaje: la suma de las preguntas debe ser exactamente 100 --}}
            <div class="mt-3">
                <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100">
                    <div id="barra-puntaje" class="h-full rounded-full bg-emerald-500 transition-all duration-300" style="width: 0%"></div>
                </div>
                <p id="msg-puntaje" class="mt-2 flex items-center gap-1.5 text-xs font-semibold" role="status" aria-live="polite"></p>
            </div>

            <ol id="lista-preguntas" class="mt-4 space-y-2.5">
                @foreach ($cuestionario->preguntas as $idx => $preg)
                    @php
                        $esBase = $idx < 4;
                    @endphp
                    <li class="item-pregunta flex flex-col gap-2 rounded-2xl p-3 ring-1 ring-slate-200 sm:flex-row sm:items-center hover:bg-slate-50/50 transition">
                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-[#001A29] text-xs font-bold text-white">
                            {{ $idx + 1 }}
                        </span>
                        <input type="text" name="preguntas[{{ $idx }}][enunciado]" value="{{ $preg->enunciado }}" required
                               class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#001A29] focus:ring-1 focus:ring-[#62E31D]">

                        @if ($esBase)
                            <span class="w-fit rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-500 uppercase">
                                Ítem base
                            </span>
                        @endif

                        <label class="flex items-center gap-1.5 text-xs text-slate-500 shrink-0">
                            Puntaje:
                            <input type="number" name="preguntas[{{ $idx }}][puntaje]" min="1" max="100" step="1"
                                   value="{{ (int)$preg->puntaje_maximo }}" required
                                   oninput="alCambiarPuntaje(this)"
                                   class="input-puntaje w-16 rounded-xl border border-slate-200 bg-white px-2 py-1.5 text-center text-xs font-bold text-[#001A29] focus:border-[#001A29] focus:ring-1 focus:ring-[#62E31D]">
                        </label>

                        <button type="button" onclick="eliminarPregunta(this)"
                                class="self-end rounded-lg p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600 sm:self-auto" title="Quitar pregunta">
                            <i class="fas fa-trash-can text-xs"></i>
                        </button>
                    </li>
                @endforeach
            </ol>

            <button type="button" id="btn-agregar" onclick="agregarPregunta()"
                    class="mt-4 rounded-xl bg-[#E9F5E1] px-4 py-2 text-xs font-bold text-[#001A29] hover:bg-emerald-100 transition flex items-center gap-1.5">
                <i class="fas fa-plus"></i>
                <span>Agregar nueva pregunta</span>
            </button>
            <p id="msg-agregar" class="mt-2 hidden text-xs text-amber-700"></p>
        </section>

        <div class="flex justify-end gap-2 pb-4">
            <button type="submit" id="btn-guardar"
                    class="disabled:cursor-not-allowed disabled:opacity-50 rounded-full bg-[#001A29] px-6 py-2.5 text-xs font-bold text-white shadow-lg shadow-[#001A29]/20 hover:bg-[#00131E] flex items-center gap-1.5 transition">
                <i class="fas fa-floppy-disk text-[#62E31D]"></i>
                <span>Guardar formato</span>
            </button>
        </div>
    </form>

    @push('scripts')
        <script>
            let indexPregunta = {{ $cuestionario->preguntas->count() }};

            const PUNTAJE_TOTAL = 100;

            function sumaPuntajes(excepto = null) {
                let total = 0;
                document.querySelectorAll('.input-puntaje').forEach(input => {
                    if (input !== excepto) total += parseInt(input.value, 10) || 0;
                });
                return total;
            }

            // Evita que la suma pase de 100: si el valor escrito supera lo que queda, se recorta
            function alCambiarPuntaje(input) {
                const previo = parseInt(input.dataset.previo ?? input.defaultValue, 10) || 0;
                let valor = parseInt(input.value, 10);
                if (!isNaN(valor)) {
                    if (valor < 0) valor = 0;
                    const limite = Math.max(PUNTAJE_TOTAL - sumaPuntajes(input), 0);
                    if (valor > limite) {
                        // Si ya estaba pasado de 100, deja bajar pero no subir
                        valor = Math.max(limite, Math.min(previo, valor));
                        avisoCampo(input, limite > 0 ? `Máximo ${limite} puntos en esta pregunta` : 'No quedan puntos: baja el puntaje de otra pregunta');
                    }
                    input.value = valor;
                    input.dataset.previo = valor;
                }
                recalcularTotal();
            }

            function avisoCampo(input, texto) {
                input.classList.add('border-red-400', 'ring-1', 'ring-red-300');
                input.title = texto;
                mostrarMsgAgregar(texto);
                clearTimeout(input._timer);
                input._timer = setTimeout(() => {
                    input.classList.remove('border-red-400', 'ring-1', 'ring-red-300');
                    input.title = '';
                }, 1800);
            }

            function mostrarMsgAgregar(texto) {
                const msg = document.getElementById('msg-agregar');
                msg.textContent = texto;
                msg.classList.toggle('hidden', !texto);
            }

            function recalcularTotal() {
                const total = sumaPuntajes();
                const restante = PUNTAJE_TOTAL - total;
                const totalEl = document.getElementById('total-puntaje');
                const barra = document.getElementById('barra-puntaje');
                const msg = document.getElementById('msg-puntaje');
                const btnGuardar = document.getElementById('btn-guardar');

                totalEl.textContent = total;
                barra.style.width = Math.min(total, PUNTAJE_TOTAL) + '%';
                barra.classList.remove('bg-emerald-500', 'bg-amber-400', 'bg-red-500');
                totalEl.classList.remove('text-[#001A29]', 'text-amber-600', 'text-red-600');
                msg.classList.remove('text-emerald-700', 'text-amber-700', 'text-red-600');

                if (restante === 0) {
                    barra.classList.add('bg-emerald-500');
                    totalEl.classList.add('text-[#001A29]');
                    msg.classList.add('text-emerald-700');
                    msg.innerHTML = '<i class="fas fa-circle-check"></i> El puntaje suma 100. Ya puedes guardar el formato.';
                } else if (restante > 0) {
                    barra.classList.add('bg-amber-400');
                    totalEl.classList.add('text-amber-600');
                    msg.classList.add('text-amber-700');
                    msg.innerHTML = `<i class="fas fa-circle-exclamation"></i> Faltan ${restante} punto${restante === 1 ? '' : 's'} por asignar para llegar a 100.`;
                } else {
                    barra.classList.add('bg-red-500');
                    totalEl.classList.add('text-red-600');
                    msg.classList.add('text-red-600');
                    msg.innerHTML = `<i class="fas fa-triangle-exclamation"></i> Te pasaste por ${-restante} punto${restante === -1 ? '' : 's'}. Baja el puntaje de alguna pregunta.`;
                }

                btnGuardar.disabled = restante !== 0;
                btnGuardar.title = restante !== 0 ? 'La suma de los puntajes debe ser exactamente 100' : '';
                if (restante > 0) mostrarMsgAgregar('');
            }

            // No deja enviar el formulario si no suma 100
            document.getElementById('formFormato').addEventListener('submit', function (e) {
                const total = sumaPuntajes();
                if (total !== PUNTAJE_TOTAL) {
                    e.preventDefault();
                    recalcularTotal();
                    document.getElementById('msg-puntaje').scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            });

            document.addEventListener('DOMContentLoaded', recalcularTotal);

            function agregarPregunta() {
                const restante = PUNTAJE_TOTAL - sumaPuntajes();
                if (restante <= 0) {
                    mostrarMsgAgregar('Ya asignaste los 100 puntos. Baja el puntaje de otra pregunta para poder agregar una nueva.');
                    return;
                }
                mostrarMsgAgregar('');
                indexPregunta++;
                const lista = document.getElementById('lista-preguntas');
                const nuevoItem = document.createElement('li');
                nuevoItem.className = 'item-pregunta flex flex-col gap-2 rounded-2xl p-3 ring-1 ring-slate-200 sm:flex-row sm:items-center hover:bg-slate-50/50 transition';
                nuevoItem.innerHTML = `
                    <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-[#001A29] text-xs font-bold text-white">+</span>
                    <input type="text" name="preguntas[${indexPregunta}][enunciado]" placeholder="Escribe el enunciado de la pregunta..." required
                           class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#001A29] focus:ring-1 focus:ring-[#62E31D]">
                    <label class="flex items-center gap-1.5 text-xs text-slate-500 shrink-0">
                        Puntaje:
                        <input type="number" name="preguntas[${indexPregunta}][puntaje]" min="1" max="100" step="1" value="${restante}" required
                               oninput="alCambiarPuntaje(this)"
                               class="input-puntaje w-16 rounded-xl border border-slate-200 bg-white px-2 py-1.5 text-center text-xs font-bold text-[#001A29] focus:border-[#001A29] focus:ring-1 focus:ring-[#62E31D]">
                    </label>
                    <button type="button" onclick="eliminarPregunta(this)"
                            class="self-end rounded-lg p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600 sm:self-auto" title="Quitar pregunta">
                        <i class="fas fa-trash-can text-xs"></i>
                    </button>
                `;
                lista.appendChild(nuevoItem);
                recalcularTotal();
            }

            function eliminarPregunta(btn) {
                const items = document.querySelectorAll('.item-pregunta');
                if (items.length <= 1) {
                    alert('Debes mantener al menos una pregunta en el formato.');
                    return;
                }
                btn.closest('.item-pregunta').remove();
                recalcularTotal();
            }
        </script>
    @endpush
</x-talentohumano::layouts.master>
