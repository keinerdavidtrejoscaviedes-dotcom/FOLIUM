@php
    $esAdministrador = \Modules\TalentoHumano\Support\AccesoTH::esAdministrador(auth()->user());
    $colorNivel = ['Gerente' => 'bg-purple-100 text-purple-800', 'Gestor' => 'bg-emerald-100 text-emerald-800', 'Lider' => 'bg-amber-100 text-amber-800', 'Equipo' => 'bg-sky-100 text-sky-800'];
    $pestanas = ['niveles' => ['Niveles jerárquicos', $niveles->count()], 'areas' => ['Áreas funcionales', $areas->count()]];
@endphp

<x-talentohumano::layouts.lider title="Niveles y áreas" activo="parametros">
    <h1 class="text-2xl font-extrabold tracking-tight text-[#001A29] sm:text-3xl">Niveles y áreas</h1>
    <p class="mt-1 text-sm text-slate-600">
        Los niveles jerárquicos y las áreas funcionales que se ofrecen al crear cargos. Al desactivar uno, deja de aparecer en los cargos nuevos,
        pero los cargos que ya lo tienen lo conservan.
        @unless ($esAdministrador) Solo el Administrador puede activar o desactivar. @endunless
    </p>

    <div class="mt-6 flex flex-wrap gap-2" role="tablist" aria-label="Niveles y áreas">
        @foreach ($pestanas as $clave => [$etiqueta, $cantidad])
            <a href="{{ route('talentohumano.lider.parametros.index', ['vista' => $clave]) }}" role="tab" aria-selected="{{ $vista === $clave ? 'true' : 'false' }}"
               class="rounded-full px-4 py-2 text-sm font-semibold transition {{ $vista === $clave ? 'bg-[#001A29] text-white shadow-md shadow-[#001A29]/20' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-[#E9F5E1]' }}">
                {{ $etiqueta }} <span class="ml-1 text-xs opacity-70">{{ $cantidad }}</span>
            </a>
        @endforeach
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
                                                    @if ($n->activo && $n->cargos_activos) data-confirmar="Este nivel tiene {{ $n->cargos_activos }} cargos activos. Seguirán funcionando, pero no podrá elegirse en cargos nuevos. ¿Desactivar «{{ $n->nombre }}»?" @endif>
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
                                                    @if ($a->activa && $a->cargos_activos) data-confirmar="Esta área tiene {{ $a->cargos_activos }} cargos activos. Seguirán funcionando, pero no podrá elegirse en cargos ni plantillas nuevos. ¿Desactivar «{{ $a->nombre }}»?" @endif>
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

    @push('scripts')
        <script>
            // Confirmación antes de desactivar algo que tiene cargos activos
            document.querySelectorAll('button[data-confirmar]').forEach((b) => b.addEventListener('click', (e) => {
                if (!confirm(b.dataset.confirmar)) e.preventDefault();
            }));
        </script>
    @endpush
</x-talentohumano::layouts.lider>
