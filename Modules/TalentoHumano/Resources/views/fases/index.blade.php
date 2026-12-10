@use('Modules\TalentoHumano\Http\Controllers\FaseController')
@php
    $claseCampo = 'mt-1 w-full rounded-xl border-0 px-3 py-2 text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-[#001A29]';
@endphp
@php
    // El Administrador ve esta pantalla dentro de su submódulo (con su menú); el Gestor, en su panel
    $esAdministrador = \Modules\TalentoHumano\Support\AccesoTH::esAdministrador(auth()->user());
    $diseno = $esAdministrador ? 'talentohumano::layouts.lider' : 'talentohumano::layouts.master';
@endphp
<x-dynamic-component :component="$diseno" title="Fases" activo="fases">
    <x-talentohumano::encabezado titulo="Fases de SENA Empresa" :volver="$esAdministrador ? null : route('talentohumano.panel')" hu="RF-018 · RF-001 · RF-003"
        subtitulo="Prepare la siguiente fase: seleccione las fichas que ingresan, active los cargos y elabore el cronograma del proceso de selección." />

    {{-- Errores del registro; los de cada fase se muestran en su formulario de edición --}}
    @if ($errors->registrar->any())
        <div class="mb-6 rounded-2xl bg-red-50 p-4 text-sm text-red-800 ring-1 ring-red-200" role="alert">
            {{-- HU-011A, esc. 2: con datos vacíos se muestra el aviso general y se señala lo que falta --}}
            @php $faltanDatos = in_array('Este campo es obligatorio', $errors->registrar->all(), true); @endphp
            <p class="font-semibold"><i class="fas fa-circle-exclamation mr-1" aria-hidden="true"></i> {{ $faltanDatos ? 'Debe completar los campos obligatorios' : 'No se registró la fase:' }}</p>
            <ul class="mt-2 list-disc space-y-0.5 pl-5">
                @foreach (['numero' => 'Número de la fase', 'fecha_inicio' => 'Fecha de inicio', 'fecha_fin' => 'Fecha de fin'] as $campo => $etiqueta)
                    @foreach ($errors->registrar->get($campo) as $error)
                        <li>{{ $faltanDatos ? "{$etiqueta}: {$error}" : $error }}</li>
                    @endforeach
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Registrar fase: franja horizontal encima del listado, para que la tabla use todo el ancho junto al menú lateral --}}
    @if ($puedeGestionar)
        <form method="POST" action="{{ route('talentohumano.fases.store') }}" novalidate class="mb-6 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            @csrf
            <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <h2 class="font-bold text-[#001A29]">Registrar fase</h2>
                <p class="text-xs text-slate-500">Las fases se identifican por su número (por ejemplo, la fase 49). Sus fechas no pueden cruzarse con las de otra fase.</p>
            </div>
            <div class="mt-4 grid gap-3 sm:grid-cols-[9rem_1fr_1fr] lg:grid-cols-[9rem_1fr_1fr_auto] lg:items-end">
                <label class="block">
                    <span class="text-sm font-semibold text-slate-700">Número de la fase</span>
                    <input type="number" name="numero" value="{{ old('numero', $siguienteNumero) }}" min="1" required class="{{ $claseCampo }} {{ $errors->registrar->has('numero') ? 'ring-red-400' : '' }}">
                </label>
                <label class="block">
                    <span class="text-sm font-semibold text-slate-700">Fecha de inicio</span>
                    <input type="date" name="fecha_inicio" value="{{ old('fecha_inicio') }}" min="{{ today()->format('Y-m-d') }}" required class="{{ $claseCampo }} {{ $errors->registrar->has('fecha_inicio') ? 'ring-red-400' : '' }}">
                </label>
                <label class="block">
                    <span class="text-sm font-semibold text-slate-700">Fecha de fin</span>
                    <input type="date" name="fecha_fin" value="{{ old('fecha_fin') }}" min="{{ today()->format('Y-m-d') }}" required class="{{ $claseCampo }} {{ $errors->registrar->has('fecha_fin') ? 'ring-red-400' : '' }}">
                </label>
                <button type="submit" class="inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-full bg-[#001A29] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#00131E] sm:col-span-3 lg:col-span-1">
                    <i class="fas fa-plus" aria-hidden="true"></i> Registrar fase
                </button>
            </div>
        </form>
    @endif

    <div>
        <div class="overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Fase</th>
                        <th class="px-4 py-3">Inicio</th>
                        <th class="px-4 py-3">Fin</th>
                        <th class="px-4 py-3">Estado</th>
                        <th class="hidden px-4 py-3 xl:table-cell">Fichas</th>
                        <th class="hidden px-4 py-3 xl:table-cell">Cargos</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($fases as $fase)
                        <tr class="hover:bg-slate-50/60">
                            <td class="whitespace-nowrap px-4 py-3 font-bold text-slate-900">
                                Fase {{ $fase->numero }}
                                {{-- En pantallas medianas las fichas y los cargos van aquí, para que la tabla no se desplace --}}
                                <span class="block text-xs font-medium text-slate-500 xl:hidden">{{ $fase->fichas }} fichas · {{ $fase->cargos }} cargos</span>
                            </td>
                            <td class="px-4 py-3">{{ \Illuminate\Support\Carbon::parse($fase->fecha_inicio)->format('d/m/Y') }}</td>
                            <td class="px-4 py-3">{{ $fase->fecha_fin ? \Illuminate\Support\Carbon::parse($fase->fecha_fin)->format('d/m/Y') : '—' }}</td>
                            <td class="whitespace-nowrap px-4 py-3"><x-talentohumano::estado :valor="$fase->estado" :etiqueta="FaseController::ESTADOS[$fase->estado] ?? null" /></td>
                            <td class="hidden px-4 py-3 xl:table-cell">{{ $fase->fichas }}</td>
                            <td class="hidden px-4 py-3 xl:table-cell">{{ $fase->cargos }}</td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('talentohumano.fases.show', $fase->id) }}" class="whitespace-nowrap rounded-full px-3 py-1.5 font-semibold text-[#001A29] hover:bg-[#E9F5E1]">
                                        Abrir <i class="fas fa-arrow-right" aria-hidden="true"></i>
                                    </a>
                                    @if ($puedeGestionar)
                                        <button type="button" onclick="document.getElementById('editar-fase-{{ $fase->id }}').toggleAttribute('hidden')"
                                                class="grid h-8 w-8 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-[#001A29]" title="Editar" aria-label="Editar la Fase {{ $fase->numero }}">
                                            <i class="fas fa-pen" aria-hidden="true"></i>
                                        </button>
                                        @if (empty($bloqueos[$fase->id]))
                                            <form method="POST" action="{{ route('talentohumano.fases.destroy', $fase->id) }}"
                                                  onsubmit="return confirm('¿Eliminar la Fase {{ $fase->numero }}? Esta acción no se puede deshacer.')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="grid h-8 w-8 place-items-center rounded-lg text-slate-500 hover:bg-red-50 hover:text-red-600" title="Eliminar" aria-label="Eliminar la Fase {{ $fase->numero }}">
                                                    <i class="fas fa-trash" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                        @else
                                            {{-- HU-011D, esc. 2: al presionar «Eliminar» se informa por qué no se puede (el servidor responde con el motivo) --}}
                                            <form method="POST" action="{{ route('talentohumano.fases.destroy', $fase->id) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 hover:bg-red-50 hover:text-red-600"
                                                        title="Eliminar" aria-label="Eliminar la Fase {{ $fase->numero }}">
                                                    <i class="fas fa-trash" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                        @endif
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @if ($puedeGestionar)
                            @php $bolsa = $errors->getBag('editar_' . $fase->id); @endphp
                            <tr id="editar-fase-{{ $fase->id }}" class="bg-slate-50/70" @if ($bolsa->isEmpty()) hidden @endif>
                                <td colspan="7" class="px-4 py-4">
                                    <form method="POST" action="{{ route('talentohumano.fases.update', $fase->id) }}" class="grid gap-3 sm:grid-cols-[8rem_1fr_1fr_auto] sm:items-end">
                                        @csrf
                                        @method('PUT')
                                        <label class="block">
                                            <span class="text-xs font-semibold text-slate-700">Número</span>
                                            <input type="number" name="numero" min="1" required value="{{ $bolsa->any() ? old('numero') : $fase->numero }}" class="{{ $claseCampo }} {{ $bolsa->has('numero') ? 'ring-red-400' : '' }}">
                                        </label>
                                        <label class="block">
                                            <span class="text-xs font-semibold text-slate-700">Fecha de inicio</span>
                                            <input type="date" name="fecha_inicio" required value="{{ $bolsa->any() ? old('fecha_inicio') : $fase->fecha_inicio }}" min="{{ min(today(), \Illuminate\Support\Carbon::parse($fase->fecha_inicio)->startOfDay())->format('Y-m-d') }}" class="{{ $claseCampo }} {{ $bolsa->has('fecha_inicio') ? 'ring-red-400' : '' }}">
                                        </label>
                                        <label class="block">
                                            <span class="text-xs font-semibold text-slate-700">Fecha de fin</span>
                                            <input type="date" name="fecha_fin" required value="{{ $bolsa->any() ? old('fecha_fin') : $fase->fecha_fin }}" min="{{ ($fase->fecha_fin ? min(today(), \Illuminate\Support\Carbon::parse($fase->fecha_fin)->startOfDay()) : today())->format('Y-m-d') }}" class="{{ $claseCampo }} {{ $bolsa->has('fecha_fin') ? 'ring-red-400' : '' }}">
                                        </label>
                                        <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-full bg-[#001A29] px-4 py-2 text-sm font-semibold text-white hover:bg-[#00131E]">
                                            <i class="fas fa-floppy-disk" aria-hidden="true"></i> Guardar cambios
                                        </button>
                                    </form>
                                    @if ($bolsa->any())
                                        <ul class="mt-2 list-disc pl-5 text-xs font-semibold text-red-600" role="alert">
                                            @foreach (array_unique($bolsa->all()) as $error)
                                                <li>{{ $error }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-slate-500">Aún no hay fases registradas. Registre la siguiente fase para empezar.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-dynamic-component>
