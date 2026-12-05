@php
    $marcadas = array_map('intval', old('fichas', $seleccionadas));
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

            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <label class="relative block w-full sm:w-80">
                    <span class="sr-only">Buscar ficha</span>
                    <i class="fas fa-magnifying-glass pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" aria-hidden="true"></i>
                    <input type="search" id="buscar" placeholder="Buscar por número de ficha o programa"
                           class="w-full rounded-full border-0 py-2 pl-9 pr-4 text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-[#001A29]">
                </label>
                <p class="text-sm text-slate-600"><strong id="contador">{{ count($marcadas) }}</strong> fichas marcadas</p>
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
                            <tr class="hover:bg-slate-50/60" data-fila data-busqueda="{{ mb_strtolower($ficha->code . ' ' . $ficha->programa) }}">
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

                // La búsqueda solo oculta filas: las fichas marcadas se siguen enviando
                document.getElementById('buscar').addEventListener('input', (evento) => {
                    const texto = evento.target.value.trim().toLowerCase();
                    formulario.querySelectorAll('[data-fila]').forEach((fila) => {
                        fila.hidden = texto !== '' && !fila.dataset.busqueda.includes(texto);
                    });
                });

                formulario.addEventListener('change', () => {
                    contador.textContent = casillas.filter((c) => c.checked).length;
                });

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
