@php
    $campo = 'mt-1 w-full rounded-xl border bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#62E31D]/40';
    $errores = $errors->getBag('unidad');
    $borde = fn (string $c) => $errores->has($c) ? 'border-red-400' : 'border-slate-200';
    $ofrecer = session('ofrecer_activar');
@endphp

<x-talentohumano::layouts.lider title="Unidades productivas" activo="unidades">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-[#001A29] sm:text-3xl">Unidades productivas</h1>
            <p class="mt-1 text-sm text-slate-600">Las unidades que se ofrecen en las asignaciones de cargo y en la carga masiva.</p>
        </div>
        <button type="button" data-abrir="#nueva-unidad" class="rounded-full bg-[#001A29] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#00131E]">
            <i class="fas fa-plus mr-1" aria-hidden="true"></i> Nueva unidad productiva
        </button>
    </div>

    <form method="GET" class="mt-6 flex flex-wrap items-center gap-2">
        <label for="q" class="sr-only">Buscar por nombre</label>
        <input id="q" type="search" name="q" value="{{ $texto }}" placeholder="Buscar por nombre…" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">
        <label for="estado" class="sr-only">Estado</label>
        <select id="estado" name="estado" onchange="this.form.submit()" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">
            @foreach (['todas' => 'Todas', 'activas' => 'Activas', 'inactivas' => 'Inactivas'] as $valor => $etiqueta)
                <option value="{{ $valor }}" @selected($estado === $valor)>{{ $etiqueta }}</option>
            @endforeach
        </select>
        <button type="submit" class="rounded-full bg-[#E9F5E1] px-4 py-2 text-sm font-semibold text-[#001A29]">Buscar</button>
    </form>

    <div class="mt-4 overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-slate-200/70">
        @if ($unidades->isEmpty())
            <p class="px-5 py-10 text-center text-sm text-slate-500">
                No hay resultados.
                <a href="{{ route('talentohumano.lider.unidades.index') }}" class="font-semibold text-[#001A29] underline">Borrar la búsqueda</a>
            </p>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th scope="col" class="px-5 py-3">Unidad</th>
                            <th scope="col" class="px-5 py-3">Área</th>
                            <th scope="col" class="px-5 py-3">Responsable</th>
                            <th scope="col" class="px-5 py-3">Estado</th>
                            <th scope="col" class="px-5 py-3 text-right">Acción</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($unidades as $u)
                            @php $activa = !in_array((int) $u->id, $inactivas, true); @endphp
                            <tr>
                                <td class="px-5 py-3">
                                    <p class="font-semibold text-[#001A29]">{{ $u->name }}</p>
                                    <p class="text-xs text-slate-500">{{ \Illuminate\Support\Str::limit($u->description, 90) }}</p>
                                </td>
                                <td class="px-5 py-3 text-slate-700">{{ $nombresArea[$u->sector_id] ?? '—' }}</td>
                                <td class="px-5 py-3 text-slate-700">{{ $u->responsable ?: '—' }}</td>
                                <td class="px-5 py-3">
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold {{ $activa ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                        <i class="fas {{ $activa ? 'fa-circle-check' : 'fa-circle-pause' }}" aria-hidden="true"></i> {{ $activa ? 'Activa' : 'Inactiva' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-right">
                                    <form method="POST" action="{{ route('talentohumano.lider.unidades.estado', $u->id) }}" class="inline"
                                          data-titulo="{{ $activa ? '¿Desactivar la unidad productiva?' : '¿Activar la unidad productiva?' }}"
                                          data-confirmar="{{ $activa ? "«{$u->name}» dejará de ofrecerse en registros nuevos. Los anteriores la conservan." : "«{$u->name}» volverá a ofrecerse en asignaciones y carga masiva." }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="activa" value="{{ $activa ? 0 : 1 }}">
                                        <button class="rounded-full px-4 py-1.5 text-xs font-semibold ring-1 {{ $activa ? 'text-slate-600 ring-slate-300 hover:bg-slate-50' : 'bg-[#E9F5E1] text-[#001A29] ring-emerald-200 hover:bg-emerald-100' }}">
                                            {{ $activa ? 'Desactivar' : 'Activar' }}
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-100 px-5 py-3">
                <p class="text-xs text-slate-500">Mostrando {{ $unidades->firstItem() }}–{{ $unidades->lastItem() }} de {{ $unidades->total() }}</p>
                {{ $unidades->links('talentohumano::paginacion') }}
            </div>
        @endif
    </div>

    <dialog id="nueva-unidad" aria-labelledby="nueva-unidad-titulo" @if ($errores->any()) data-abrir-al-cargar @endif
            class="m-auto w-[min(92vw,32rem)] rounded-3xl p-0 shadow-2xl backdrop:bg-slate-900/50">
        <div class="p-6">
            <h2 id="nueva-unidad-titulo" class="text-lg font-bold text-slate-900">Nueva unidad productiva</h2>

            @if ($ofrecer)
                <form method="POST" action="{{ route('talentohumano.lider.unidades.estado', $ofrecer['id']) }}" class="mt-3 flex flex-wrap items-center gap-2 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    @csrf @method('PATCH')
                    <input type="hidden" name="activa" value="1">
                    <span class="flex-1">«{{ $ofrecer['nombre'] }}» está inactiva.</span>
                    <button class="rounded-full bg-[#001A29] px-4 py-1.5 text-xs font-semibold text-white">Activarla</button>
                </form>
            @endif

            <form method="POST" action="{{ route('talentohumano.lider.unidades.store') }}" novalidate class="mt-3 space-y-3">
                @csrf
                <label class="block text-sm font-semibold text-slate-700">Nombre <span class="text-red-500">*</span>
                    <input type="text" name="name" maxlength="255" data-validar="libre" value="{{ old('name') }}" class="{{ $campo }} {{ $borde('name') }}">
                    @if ($errores->has('name')) <span class="mt-1 block text-xs font-semibold text-red-600">{{ $errores->first('name') }}</span> @endif
                </label>
                <label class="block text-sm font-semibold text-slate-700">Área <span class="text-red-500">*</span>
                    <select name="sector_id" class="{{ $campo }} {{ $borde('sector_id') }}">
                        <option value="">Selecciona…</option>
                        @foreach ($areas as $id => $nombre)
                            <option value="{{ $id }}" @selected((string) old('sector_id') === (string) $id)>{{ $nombre }}</option>
                        @endforeach
                    </select>
                    @if ($errores->has('sector_id')) <span class="mt-1 block text-xs font-semibold text-red-600">{{ $errores->first('sector_id') }}</span> @endif
                </label>
                <label class="block text-sm font-semibold text-slate-700">Descripción <span class="text-red-500">*</span>
                    <textarea name="description" rows="3" maxlength="2000" class="{{ $campo }} {{ $borde('description') }}">{{ old('description') }}</textarea>
                    @if ($errores->has('description')) <span class="mt-1 block text-xs font-semibold text-red-600">{{ $errores->first('description') }}</span> @endif
                </label>
                <label class="block text-sm font-semibold text-slate-700">Responsable <span class="text-red-500">*</span>
                    <select name="person_id" class="{{ $campo }} {{ $borde('person_id') }}">
                        <option value="">Selecciona…</option>
                        @foreach ($responsables as $id => $nombre)
                            <option value="{{ $id }}" @selected((string) old('person_id') === (string) $id)>{{ $nombre }}</option>
                        @endforeach
                    </select>
                    @if ($errores->has('person_id')) <span class="mt-1 block text-xs font-semibold text-red-600">{{ $errores->first('person_id') }}</span> @endif
                </label>

                @if ($finca)
                    <label class="block text-sm font-semibold text-slate-700">Finca
                        <input type="text" readonly value="{{ implode(' – ', array_filter([$finca->name, $finca->description])) }}"
                               class="mt-1 w-full rounded-xl border border-slate-200 bg-slate-100 px-3 py-2 text-sm text-slate-600">
                    </label>
                @endif

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" data-cerrar class="rounded-full px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100">Cancelar</button>
                    <button type="submit" class="rounded-full bg-[#001A29] px-5 py-2 text-sm font-semibold text-white hover:bg-[#00131E]">Guardar</button>
                </div>
            </form>
        </div>
    </dialog>
</x-talentohumano::layouts.lider>
