@php
    $esAdministrador = \Modules\TalentoHumano\Support\AccesoTH::esAdministrador(auth()->user());
    $colorNivel = ['Gerente' => 'bg-purple-100 text-purple-800', 'Gestor' => 'bg-emerald-100 text-emerald-800', 'Lider' => 'bg-amber-100 text-amber-800', 'Equipo' => 'bg-sky-100 text-sky-800'];
    $pestanas = ['niveles' => ['Niveles jerárquicos', $niveles->count()], 'areas' => ['Áreas funcionales', $areas->count()]];
    $campo = 'mt-1 w-full rounded-xl border bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#62E31D]/40';
    $errores = $errors->getBag('area');
    $ofrecer = session('ofrecer_activar');
    // El Instructor de TH entra por su propio menú (HU-058D, HU-062C); el Administrador y el Líder, por el submódulo
    $enSubmodulo = request()->routeIs('talentohumano.lider.*');
    $rutaPestanas = $enSubmodulo ? 'talentohumano.lider.parametros.index' : 'talentohumano.parametros.consulta';
    $esAdministrador = $esAdministrador && $enSubmodulo;
@endphp

<x-dynamic-component :component="$enSubmodulo ? 'talentohumano::layouts.lider' : 'talentohumano::layouts.master'" title="Niveles y áreas" activo="parametros">
    <h1 class="text-2xl font-extrabold tracking-tight text-[#001A29] sm:text-3xl">Niveles y áreas</h1>
    <p class="mt-1 text-sm text-slate-600">
        Los niveles jerárquicos y las áreas funcionales que se ofrecen al crear cargos. Al desactivar uno, deja de aparecer en los cargos nuevos
        y se inactivan todos los cargos que lo tienen.
        @unless ($esAdministrador) Solo el Administrador puede activar o desactivar. @endunless
    </p>

    <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2" role="tablist" aria-label="Niveles y áreas">
            @foreach ($pestanas as $clave => [$etiqueta, $cantidad])
                <a href="{{ route($rutaPestanas, ['vista' => $clave]) }}" role="tab" aria-selected="{{ $vista === $clave ? 'true' : 'false' }}"
                   class="rounded-full px-4 py-2 text-sm font-semibold transition {{ $vista === $clave ? 'bg-[#001A29] text-white shadow-md shadow-[#001A29]/20' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-[#E9F5E1]' }}">
                    {{ $etiqueta }} <span class="ml-1 text-xs opacity-70">{{ $cantidad }}</span>
                </a>
            @endforeach
        </div>
        @if ($esAdministrador && $vista === 'areas')
            <button type="button" data-abrir="#nueva-area" class="rounded-full bg-[#001A29] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#00131E]">
                <i class="fas fa-plus mr-1" aria-hidden="true"></i> Agregar área
            </button>
        @endif
    </div>

    <div class="mt-4 overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-slate-200/70">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th scope="col" class="px-5 py-3">{{ $vista === 'niveles' ? 'Nivel' : 'Área' }}</th>
                        <th scope="col" class="px-5 py-3">Cargos activos</th>
                        @if ($vista === 'areas') <th scope="col" class="px-5 py-3">Plantillas vigentes</th> @endif
                        <th scope="col" class="px-5 py-3">Estado</th>
                        @if ($esAdministrador) <th scope="col" class="px-5 py-3 text-right">Acción</th> @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @if ($vista === 'niveles')
                        @foreach ($niveles as $n)
                            <tr>
                                <td class="px-5 py-3"><span class="rounded-full px-3 py-1 text-xs font-bold {{ $colorNivel[$n->clave] ?? 'bg-slate-100 text-slate-700' }}">{{ $n->nombre }}</span></td>
                                <td class="px-5 py-3 text-slate-700">{{ $n->cargos_activos }} <span class="text-xs text-slate-400">de {{ $n->cargos }}</span></td>
                                <td class="px-5 py-3">
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold {{ $n->activo ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                        <i class="fas {{ $n->activo ? 'fa-circle-check' : 'fa-circle-pause' }}" aria-hidden="true"></i> {{ $n->activo ? 'Activo' : 'Desactivado' }}
                                    </span>
                                </td>
                                @if ($esAdministrador)
                                    <td class="px-5 py-3 text-right">
                                        <form method="POST" action="{{ route('talentohumano.lider.parametros.nivel', $n->clave) }}" class="inline">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="activo" value="{{ $n->activo ? 0 : 1 }}">
                                            <button class="rounded-full px-4 py-1.5 text-xs font-semibold ring-1 {{ $n->activo ? 'text-slate-600 ring-slate-300 hover:bg-slate-50' : 'bg-[#E9F5E1] text-[#001A29] ring-emerald-200 hover:bg-emerald-100' }}"
                                                    @if ($n->activo && $n->cargos_activos) data-confirmar="Este nivel tiene {{ $n->cargos_activos }} cargos activos. Se inactivarán todos y no podrá elegirse en cargos nuevos. ¿Desactivar «{{ $n->nombre }}»?" @endif>
                                                {{ $n->activo ? 'Desactivar' : 'Activar' }}
                                            </button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    @else
                        @foreach ($areas as $a)
                            <tr>
                                <td class="px-5 py-3">
                                    <p class="font-semibold text-[#001A29]">{{ $a->nombre }}</p>
                                    @if ($a->descripcion) <p class="text-xs text-slate-500">{{ $a->descripcion }}</p> @endif
                                </td>
                                <td class="px-5 py-3 text-slate-700">{{ $a->cargos_activos }} <span class="text-xs text-slate-400">de {{ $a->cargos }}</span></td>
                                <td class="px-5 py-3 text-slate-700">{{ $a->plantillas }}</td>
                                <td class="px-5 py-3">
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold {{ $a->activa ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                        <i class="fas {{ $a->activa ? 'fa-circle-check' : 'fa-circle-pause' }}" aria-hidden="true"></i> {{ $a->activa ? 'Activa' : 'Desactivada' }}
                                    </span>
                                </td>
                                @if ($esAdministrador)
                                    <td class="px-5 py-3 text-right">
                                        <form method="POST" action="{{ route('talentohumano.lider.parametros.area', $a->id) }}" class="inline">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="activa" value="{{ $a->activa ? 0 : 1 }}">
                                            <button class="rounded-full px-4 py-1.5 text-xs font-semibold ring-1 {{ $a->activa ? 'text-slate-600 ring-slate-300 hover:bg-slate-50' : 'bg-[#E9F5E1] text-[#001A29] ring-emerald-200 hover:bg-emerald-100' }}"
                                                    @if ($a->activa && $a->cargos_activos) data-confirmar="Esta área tiene {{ $a->cargos_activos }} cargos activos. Se inactivarán todos y no podrá elegirse en cargos ni plantillas nuevos. ¿Desactivar «{{ $a->nombre }}»?" @endif>
                                                {{ $a->activa ? 'Desactivar' : 'Activar' }}
                                            </button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    @endif
                </tbody>
            </table>
        </div>
    </div>

    @if ($esAdministrador && $vista === 'areas')
        {{-- HU-058A: agregar un área funcional --}}
        <dialog id="nueva-area" aria-labelledby="nueva-area-titulo" @if ($errores->any() || $ofrecer) data-abrir-al-cargar @endif
                class="m-auto w-[min(92vw,32rem)] rounded-3xl p-0 shadow-2xl backdrop:bg-slate-900/50">
            <div class="p-6">
                <h2 id="nueva-area-titulo" class="text-lg font-bold text-slate-900">Agregar área funcional</h2>

                @if ($ofrecer)
                    <form method="POST" action="{{ route('talentohumano.lider.parametros.area', $ofrecer['id']) }}" class="mt-3 flex flex-wrap items-center gap-2 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-800">
                        @csrf @method('PATCH')
                        <input type="hidden" name="activa" value="1">
                        <span class="flex-1">«{{ $ofrecer['nombre'] }}» está desactivada.</span>
                        <button class="rounded-full bg-[#001A29] px-4 py-1.5 text-xs font-semibold text-white">Activarla</button>
                    </form>
                @endif

                <form method="POST" action="{{ route('talentohumano.lider.parametros.areas.store') }}" novalidate class="mt-3 space-y-3">
                    @csrf
                    <label class="block text-sm font-semibold text-slate-700">Nombre <span class="text-red-500">*</span>
                        <input type="text" name="nombre" maxlength="150" value="{{ old('nombre') }}" class="{{ $campo }} {{ $errores->has('nombre') ? 'border-red-400' : 'border-slate-200' }}">
                        @if ($errores->has('nombre')) <span class="mt-1 block text-xs font-semibold text-red-600">{{ $errores->first('nombre') }}</span> @endif
                    </label>
                    <label class="block text-sm font-semibold text-slate-700">Descripción
                        <textarea name="descripcion" rows="3" maxlength="1000" class="{{ $campo }} {{ $errores->has('descripcion') ? 'border-red-400' : 'border-slate-200' }}">{{ old('descripcion') }}</textarea>
                        @if ($errores->has('descripcion')) <span class="mt-1 block text-xs font-semibold text-red-600">{{ $errores->first('descripcion') }}</span> @endif
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" data-cerrar class="rounded-full px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100">Cancelar</button>
                        <button type="submit" class="rounded-full bg-[#001A29] px-5 py-2 text-sm font-semibold text-white hover:bg-[#00131E]">Guardar</button>
                    </div>
                </form>
            </div>
        </dialog>
    @endif

    @push('scripts')
        <script>
            // Confirmación antes de desactivar algo que tiene cargos activos
            document.querySelectorAll('button[data-confirmar]').forEach((b) => b.addEventListener('click', (e) => {
                if (!confirm(b.dataset.confirmar)) e.preventDefault();
            }));
        </script>
    @endpush
</x-dynamic-component>
