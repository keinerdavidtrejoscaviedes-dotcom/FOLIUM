@php
    $marcadas = array_map('intval', old('fichas', $seleccionadas));
    $campo = 'w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm focus:border-[#001A29] focus:outline-none focus:ring-2 focus:ring-[#62E31D]/40';
    $opcionesPrograma = $fichas->pluck('programa')->filter()->unique()->sort()->values();
    $opcionesTrimestre = $fichas->reject(fn ($f) => $f->sin_trimestre)->pluck('trimestre')->unique()->sort()->values();
@endphp
<x-talentohumano::layouts.master title="Fichas de la fase {{ $fase->numero }}">
    <x-talentohumano::encabezado titulo="Fichas de la fase {{ $fase->numero }}" :volver="route('talentohumano.fases.show', $fase->id)" hu="HU-017 · RF-018 · RN-038"
        subtitulo="Marque las fichas que ingresan a la fase. Solo se muestran las fichas activas de nivel tecnólogo y modalidad presencial; sus aprendices serán los que vean la convocatoria." />

    @if ($soloConsulta)
        <div class="mb-6 rounded-2xl bg-sky-50 p-4 text-sm text-sky-900 ring-1 ring-sky-200" role="status">
            <i class="fas fa-eye mr-1" aria-hidden="true"></i> {{ $avisoConsulta }}
        </div>
    @endif


    @if ($bloqueada)
        <div class="mb-6 rounded-2xl bg-amber-50 p-4 text-sm text-amber-800 ring-1 ring-amber-200">
            <i class="fas fa-lock mr-1" aria-hidden="true"></i>
            La convocatoria ya fue publicada; no se pueden modificar las fichas de la fase.
        </div>
    @endif

    <x-talentohumano::errores />

    @if ($fichas->isEmpty())
        <div class="rounded-2xl bg-white p-10 text-center text-slate-500 shadow-sm ring-1 ring-slate-200">
            No hay fichas tecnólogo presenciales disponibles en SICEFA.
        </div>
    @else
        <form method="POST" action="{{ route('talentohumano.fases.fichas.update', $fase->id) }}" id="form-fichas"
              data-iniciales="{{ json_encode(array_map('intval', $seleccionadas)) }}">
            @csrf
            @method('PUT')

            {{-- Filtros, con el estilo del catálogo de cargos. No llevan name: no se envían con la selección --}}
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap gap-2" role="group" aria-label="Fichas que se muestran">
                    @foreach (['todas' => 'Todas', 'marcadas' => 'Marcadas', 'sin-marcar' => 'Sin marcar'] as $clave => $etiqueta)
                        <button type="button" data-ver="{{ $clave }}" aria-pressed="{{ $clave === 'todas' ? 'true' : 'false' }}"
                                class="rounded-full bg-white px-4 py-1.5 text-sm font-semibold text-slate-600 ring-1 ring-slate-200 transition hover:ring-[#001A29] aria-pressed:bg-[#001A29] aria-pressed:text-white">
                            {{ $etiqueta }} <span class="ml-1 text-xs opacity-70" data-conteo="{{ $clave }}"></span>
                        </button>
                    @endforeach
                </div>
                <p class="text-sm text-slate-600"><strong id="contador">{{ count($marcadas) }}</strong> fichas marcadas</p>
            </div>

            <div class="my-4 flex flex-wrap gap-3 rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70">
                <label class="relative min-w-64 flex-1">
                    <span class="sr-only">Buscar ficha</span>
                    <i class="fas fa-magnifying-glass pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-slate-400" aria-hidden="true"></i>
                    <input type="search" id="buscar" placeholder="Buscar por número de ficha o programa" class="{{ $campo }} pl-8">
                </label>
                <label>
                    <span class="sr-only">Programa de formación</span>
                    <select id="filtro-programa" class="{{ $campo }} sm:!w-64">
                        <option value="">Todos los programas</option>
                        @foreach ($opcionesPrograma as $nombre)
                            <option value="{{ $nombre }}">{{ $nombre }}</option>
                        @endforeach
                        @if ($fichas->contains('sin_programa', true))
                            <option value="sin">Sin programa de formación</option>
                        @endif
                    </select>
                </label>
                <label>
                    <span class="sr-only">Trimestre</span>
                    <select id="filtro-trimestre" class="{{ $campo }} sm:!w-48">
                        <option value="">Todos los trimestres</option>
                        @foreach ($opcionesTrimestre as $numero)
                            <option value="{{ $numero }}">{{ $numero ? $numero . '.º trimestre' : 'Sin iniciar' }}</option>
                        @endforeach
                        @if ($fichas->contains('sin_trimestre', true))
                            <option value="sin">Sin trimestre</option>
                        @endif
                    </select>
                </label>
                <button type="button" id="limpiar" hidden class="rounded-xl px-3 py-2 text-sm font-semibold text-slate-500 hover:bg-slate-100">Limpiar</button>
            </div>

            <div class="overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="w-12 px-4 py-3"><span class="sr-only">Seleccionar</span></th>
                            <th class="px-4 py-3">Ficha</th>
                            <th class="px-4 py-3">Programa de formación</th>
                            <th class="px-4 py-3">Trimestre</th>
                            <th class="px-4 py-3">Inicio</th>
                            <th class="px-4 py-3">Aprendices</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($fichas as $ficha)
                            <tr class="hover:bg-slate-50/60" data-fila data-busqueda="{{ $ficha->code . ' ' . $ficha->programa }}"
                                data-programa="{{ $ficha->sin_programa ? 'sin' : $ficha->programa }}" data-trimestre="{{ $ficha->sin_trimestre ? 'sin' : $ficha->trimestre }}">
                                <td class="px-4 py-3">
                                    <input type="checkbox" name="fichas[]" value="{{ $ficha->id }}" id="ficha-{{ $ficha->id }}"
                                           class="h-4 w-4 rounded border-slate-300 text-[#001A29] focus:ring-[#001A29]"
                                           @checked(in_array($ficha->id, $marcadas)) @disabled($bloqueada)>
                                </td>
                                <td class="px-4 py-3 font-bold text-slate-900"><label for="ficha-{{ $ficha->id }}">{{ $ficha->code }}</label></td>
                                <td class="px-4 py-3">
                                    @if ($ficha->sin_programa)
                                        {{-- HU-018 esc. 3 --}}
                                        <span class="font-semibold text-amber-700">Sin programa de formación</span>
                                        @unless ($bloqueada || $soloConsulta)
                                            <span class="mt-1 flex gap-1">
                                                <select form="datos-ficha-{{ $ficha->id }}" name="program_id" data-filtros="red:Red de conocimiento" aria-label="Programa de formación de la ficha {{ $ficha->code }}" class="max-w-56 rounded-lg border-0 px-2 py-1 text-xs ring-1 ring-amber-300">
                                                    <option value="">Programa de formación…</option>
                                                    @foreach ($programas as $programa)
                                                        <option value="{{ $programa->id }}" data-f-red="{{ $programa->red }}">{{ $programa->name }}</option>
                                                    @endforeach
                                                </select>
                                                <button type="submit" form="datos-ficha-{{ $ficha->id }}" class="rounded-lg bg-[#001A29] px-2 py-1 text-xs font-semibold text-white">Guardar</button>
                                            </span>
                                        @endunless
                                    @else
                                        {{ $ficha->programa }}
                                        <span class="block text-xs text-slate-400">Código SOFIA {{ $ficha->sofia_code }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if ($ficha->sin_trimestre)
                                        {{-- HU-018 esc. 1 y 2 --}}
                                        <span class="font-semibold text-amber-700">Sin trimestre</span>
                                        @unless ($bloqueada || $soloConsulta || $ficha->sin_programa)
                                            <span class="mt-1 flex gap-1">
                                                <input form="datos-ficha-{{ $ficha->id }}" type="number" name="trimestre" min="1" max="{{ $ficha->quarter_number ?: 8 }}" placeholder="N.º" aria-label="Trimestre de la ficha {{ $ficha->code }}" class="w-16 rounded-lg border-0 px-2 py-1 text-xs ring-1 ring-amber-300">
                                                <button type="submit" form="datos-ficha-{{ $ficha->id }}" class="rounded-lg bg-[#001A29] px-2 py-1 text-xs font-semibold text-white">Guardar</button>
                                            </span>
                                        @endunless
                                    @else
                                        {{ $ficha->trimestre ? $ficha->trimestre . '.º' : 'Sin iniciar' }}
                                        @if ($ficha->trimestre_manual && !$ficha->start_date)<span class="block text-xs text-slate-400">Registrado a mano</span>@endif
                                    @endif
                                </td>
                                <td class="px-4 py-3">{{ $ficha->start_date ? \Illuminate\Support\Carbon::parse($ficha->start_date)->format('d/m/Y') : '—' }}</td>
                                <td class="px-4 py-3">{{ $ficha->aprendices }}</td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('talentohumano.fases.fichas.aprendices', [$fase->id, $ficha->id]) }}" class="whitespace-nowrap font-semibold text-[#001A29] hover:underline">
                                        Ver aprendices
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p id="sin-resultados" hidden class="px-6 py-14 text-center text-sm text-slate-500">
                    <i class="fas fa-folder-open mb-2 block text-3xl text-slate-300" aria-hidden="true"></i>
                    No hay fichas que coincidan con la búsqueda.
                </p>
                <nav id="paginacion" hidden aria-label="Paginación" class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-4 py-3 text-sm text-slate-500"></nav>
            </div>

            <p class="mt-3 text-xs text-slate-500">
                El trimestre se calcula con la fecha de inicio de la ficha (tres meses por trimestre). Se cuentan los aprendices en formación, inducción o condicionados.
            </p>

            @unless ($bloqueada || $soloConsulta)
                <div class="mt-6 flex justify-end">
                    <button type="submit" class="inline-flex items-center gap-2 rounded-full bg-[#001A29] px-6 py-2.5 text-sm font-semibold text-white hover:bg-[#00131E]">
                        <i class="fas fa-check" aria-hidden="true"></i> Confirmar selección
                    </button>
                </div>
            @endunless
        </form>

        {{-- Formularios de HU-018 (fuera del formulario de selección, enlazados con el atributo form) --}}
        @foreach ($fichas->filter(fn ($f) => $f->sin_programa || $f->sin_trimestre) as $ficha)
            <form id="datos-ficha-{{ $ficha->id }}" method="POST" action="{{ route('talentohumano.fases.fichas.datos', [$fase->id, $ficha->id]) }}" class="hidden">@csrf</form>
        @endforeach
    @endif

    @push('scripts')
        <script>
            (() => {
                const formulario = document.getElementById('form-fichas');
                if (!formulario) return;

                const casillas = [...formulario.querySelectorAll('input[name="fichas[]"]')];
                const contador = document.getElementById('contador');
                const iniciales = JSON.parse(formulario.dataset.iniciales);

                // Filtrar y paginar solo oculta filas: las casillas siguen en el formulario y las marcadas se envían todas
                const POR_PAGINA = 10;
                const filas = [...formulario.querySelectorAll('[data-fila]')];
                const buscar = document.getElementById('buscar');
                const programa = document.getElementById('filtro-programa');
                const trimestre = document.getElementById('filtro-trimestre');
                const limpiar = document.getElementById('limpiar');
                const pestanas = [...formulario.querySelectorAll('[data-ver]')];
                const paginacion = document.getElementById('paginacion');
                const normalizar = (texto) => texto.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
                const marcada = (fila) => fila.querySelector('input[name="fichas[]"]').checked;

                // El estado vive en la URL: se conserva al guardar un dato de una ficha o al volver de «Ver aprendices»
                const url = new URL(location.href);
                buscar.value = url.searchParams.get('buscar') ?? '';
                programa.value = url.searchParams.get('programa') ?? '';
                trimestre.value = url.searchParams.get('trimestre') ?? '';
                if (programa.selectedIndex < 0) programa.value = '';
                if (trimestre.selectedIndex < 0) trimestre.value = '';
                let ver = pestanas.some((p) => p.dataset.ver === url.searchParams.get('ver')) ? url.searchParams.get('ver') : 'todas';
                let pagina = Math.max(1, parseInt(url.searchParams.get('pagina'), 10) || 1);

                const boton = (contenido, destino, { activa = false, deshabilitado = false, etiqueta = null } = {}) => {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.innerHTML = contenido;
                    b.disabled = deshabilitado;
                    b.className = 'inline-flex h-9 min-w-9 items-center justify-center whitespace-nowrap rounded-xl px-3 text-sm font-semibold transition '
                        + (activa ? 'bg-[#001A29] text-white' : deshabilitado ? 'text-slate-300' : 'text-[#001A29] hover:bg-[#E9F5E1]');
                    if (activa) b.setAttribute('aria-current', 'page');
                    if (etiqueta) b.setAttribute('aria-label', etiqueta);
                    b.addEventListener('click', () => { pagina = destino; mostrar(); });
                    return b;
                };

                const contar = () => {
                    const marcadas = casillas.filter((c) => c.checked).length;
                    const totales = { todas: casillas.length, marcadas, 'sin-marcar': casillas.length - marcadas };
                    contador.textContent = marcadas;
                    pestanas.forEach((p) => { p.querySelector('[data-conteo]').textContent = totales[p.dataset.ver]; });
                };

                // Las fichas del filtro se recalculan al cambiar un filtro, no al marcar: así la fila no desaparece bajo el cursor
                let visibles = filas;
                const mostrar = () => {
                    const paginas = Math.max(1, Math.ceil(visibles.length / POR_PAGINA));
                    pagina = Math.min(pagina, paginas);
                    const desde = (pagina - 1) * POR_PAGINA;
                    const enPagina = new Set(visibles.slice(desde, desde + POR_PAGINA));
                    filas.forEach((fila) => { fila.hidden = !enPagina.has(fila); });
                    document.getElementById('sin-resultados').hidden = visibles.length > 0;
                    limpiar.hidden = !(buscar.value || programa.value || trimestre.value || ver !== 'todas');

                    paginacion.hidden = paginas === 1;
                    paginacion.replaceChildren();
                    if (paginas > 1) {
                        const resumen = document.createElement('p');
                        resumen.textContent = `Mostrando ${desde + 1}–${desde + enPagina.size} de ${visibles.length} fichas`;
                        const botones = document.createElement('div');
                        botones.className = 'flex flex-wrap items-center gap-1';
                        botones.append(boton('<i class="fas fa-chevron-left mr-1" aria-hidden="true"></i>Anterior', pagina - 1, { deshabilitado: pagina === 1 }));
                        for (let n = 1; n <= paginas; n++) {
                            botones.append(boton(String(n), n, { activa: n === pagina, etiqueta: `Ir a la página ${n}` }));
                        }
                        botones.append(boton('Siguiente<i class="fas fa-chevron-right ml-1" aria-hidden="true"></i>', pagina + 1, { deshabilitado: pagina === paginas }));
                        paginacion.append(resumen, botones);
                    }

                    const estado = { buscar: buscar.value, programa: programa.value, trimestre: trimestre.value, ver: ver === 'todas' ? '' : ver, pagina: pagina > 1 ? pagina : '' };
                    Object.entries(estado).forEach(([clave, valor]) => valor ? url.searchParams.set(clave, valor) : url.searchParams.delete(clave));
                    history.replaceState(history.state, '', url);
                };

                const filtrar = () => {
                    const texto = normalizar(buscar.value);
                    visibles = filas.filter((fila) => normalizar(fila.dataset.busqueda).includes(texto)
                        && (!programa.value || fila.dataset.programa === programa.value)
                        && (!trimestre.value || fila.dataset.trimestre === trimestre.value)
                        && (ver === 'todas' || marcada(fila) === (ver === 'marcadas')));
                    pestanas.forEach((p) => p.setAttribute('aria-pressed', String(p.dataset.ver === ver)));
                    mostrar();
                };
                const desdeElInicio = () => { pagina = 1; filtrar(); };

                buscar.addEventListener('input', desdeElInicio);
                // Intro en el buscador no debe confirmar la selección
                buscar.addEventListener('keydown', (evento) => { if (evento.key === 'Enter') evento.preventDefault(); });
                programa.addEventListener('change', desdeElInicio);
                trimestre.addEventListener('change', desdeElInicio);
                pestanas.forEach((p) => p.addEventListener('click', () => { ver = p.dataset.ver; desdeElInicio(); }));
                limpiar.addEventListener('click', () => {
                    buscar.value = programa.value = trimestre.value = '';
                    ver = 'todas';
                    desdeElInicio();
                });

                formulario.addEventListener('change', contar);
                contar();
                filtrar();

                // HU-017 escenario 6: retirar fichas requiere confirmación
                formulario.addEventListener('submit', (evento) => {
                    const retiradas = casillas.filter((c) => !c.checked && iniciales.includes(Number(c.value)));
                    if (retiradas.length && !confirm(`Se retirarán ${retiradas.length} ficha(s) y sus aprendices de la fase. ¿Confirmar el retiro?`)) {
                        evento.preventDefault();
                    }
                });
            })();
        </script>
    @endpush
</x-talentohumano::layouts.master>
