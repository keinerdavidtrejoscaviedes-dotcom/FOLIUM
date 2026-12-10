@php
    $campo = 'mt-1 w-full rounded-xl border bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#62E31D]/40';
    $errores = $errors->getBag('programa');
    $borde = fn (string $c) => $errores->has($c) ? 'border-red-400' : 'border-slate-200';
    $ofrecer = session('ofrecer_activar');
@endphp

<x-talentohumano::layouts.lider title="Programas de formación" activo="programas">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-[#001A29] sm:text-3xl">Programas de formación</h1>
            <p class="mt-1 text-sm text-slate-600">Los programas tecnólogos que se ofrecen, por ejemplo al indicar qué programas pueden ocupar un cargo. Uno inactivo no se ofrece en registros nuevos, pero los cargos, fichas y postulaciones que ya lo tienen lo conservan.</p>
        </div>
        <button type="button" data-abrir="#nuevo-programa" class="rounded-full bg-[#001A29] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#00131E]">
            <i class="fas fa-plus mr-1" aria-hidden="true"></i> Agregar
        </button>
    </div>

    <form method="GET" class="mt-6 flex flex-wrap items-center gap-2">
        <label for="q" class="sr-only">Buscar por nombre</label>
        <input id="q" type="search" name="q" value="{{ $texto }}" placeholder="Buscar por nombre o código…" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">
        <label for="estado" class="sr-only">Estado</label>
        <select id="estado" name="estado" onchange="this.form.submit()" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">
            @foreach (['todos' => 'Todos', 'activos' => 'Activos', 'inactivos' => 'Inactivos'] as $valor => $etiqueta)
                <option value="{{ $valor }}" @selected($estado === $valor)>{{ $etiqueta }}</option>
            @endforeach
        </select>
        <button type="submit" class="rounded-full bg-[#E9F5E1] px-4 py-2 text-sm font-semibold text-[#001A29]">Buscar</button>
    </form>

    <div class="mt-4 overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-slate-200/70">
        @if ($programas->isEmpty())
            <p class="px-5 py-10 text-center text-sm text-slate-500">
                No hay resultados.
                <a href="{{ route('talentohumano.lider.programas.index') }}" class="font-semibold text-[#001A29] underline">Borrar la búsqueda</a>
            </p>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th scope="col" class="px-5 py-3">Programa</th>
                            <th scope="col" class="px-5 py-3">Código SOFIA</th>
                            <th scope="col" class="px-5 py-3">Estado</th>
                            <th scope="col" class="px-5 py-3 text-right">Acción</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($programas as $p)
                            @php $activo = !in_array((int) $p->id, $inactivos, true); @endphp
                            <tr>
                                <td class="px-5 py-3">
                                    <p class="font-semibold text-[#001A29]">{{ $p->name }}</p>
                                    <p class="text-xs text-slate-500">{{ collect([$p->modality !== 'Sin especificar' ? $p->modality : null, $p->red && $p->red !== 'No Registra' ? $p->red : null])->filter()->implode(' · ') }}</p>
                                </td>
                                <td class="px-5 py-3 text-slate-700">{{ $p->sofia_code }}</td>
                                <td class="px-5 py-3">
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold {{ $activo ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                        <i class="fas {{ $activo ? 'fa-circle-check' : 'fa-circle-pause' }}" aria-hidden="true"></i> {{ $activo ? 'Activo' : 'Inactivo' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-right">
                                    <form method="POST" action="{{ route('talentohumano.lider.programas.estado', $p->id) }}" class="inline"
                                          data-titulo="{{ $activo ? '¿Desactivar el programa de formación?' : '¿Activar el programa de formación?' }}"
                                          data-confirmar="{{ $activo ? "«{$p->name}» dejará de ofrecerse en registros nuevos. Los cargos, fichas y postulaciones que ya lo tienen lo conservan." : "«{$p->name}» volverá a ofrecerse, por ejemplo al indicar qué programas pueden ocupar un cargo." }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="activo" value="{{ $activo ? 0 : 1 }}">
                                        <button class="rounded-full px-4 py-1.5 text-xs font-semibold ring-1 {{ $activo ? 'text-slate-600 ring-slate-300 hover:bg-slate-50' : 'bg-[#E9F5E1] text-[#001A29] ring-emerald-200 hover:bg-emerald-100' }}">
                                            {{ $activo ? 'Desactivar' : 'Activar' }}
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-100 px-5 py-3">
                <p class="text-xs text-slate-500">Mostrando {{ $programas->firstItem() }}–{{ $programas->lastItem() }} de {{ $programas->total() }}</p>
                {{ $programas->links('talentohumano::paginacion') }}
            </div>
        @endif
    </div>

    <dialog id="nuevo-programa" aria-labelledby="nuevo-programa-titulo" @if ($errores->any()) data-abrir-al-cargar @endif
            class="m-auto w-[min(92vw,32rem)] rounded-3xl p-0 shadow-2xl backdrop:bg-slate-900/50">
        <div class="p-6">
            <h2 id="nuevo-programa-titulo" class="text-lg font-bold text-slate-900">Agregar programa de formación</h2>

            @if ($ofrecer)
                <form method="POST" action="{{ route('talentohumano.lider.programas.estado', $ofrecer['id']) }}" class="mt-3 flex flex-wrap items-center gap-2 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    @csrf @method('PATCH')
                    <input type="hidden" name="activo" value="1">
                    <span class="flex-1">«{{ $ofrecer['nombre'] }}» está inactivo.</span>
                    <button class="rounded-full bg-[#001A29] px-4 py-1.5 text-xs font-semibold text-white">Activarlo</button>
                </form>
            @endif

            <form method="POST" action="{{ route('talentohumano.lider.programas.store') }}" novalidate class="mt-3 space-y-3">
                @csrf
                <label class="block text-sm font-semibold text-slate-700">Nombre <span class="text-red-500">*</span>
                    <input type="text" name="name" maxlength="255" value="{{ old('name') }}" class="{{ $campo }} {{ $borde('name') }}">
                    @if ($errores->has('name')) <span class="mt-1 block text-xs font-semibold text-red-600">{{ $errores->first('name') }}</span> @endif
                </label>
                <label class="block text-sm font-semibold text-slate-700">Código SOFIA <span class="text-red-500">*</span>
                    <input type="text" name="sofia_code" inputmode="numeric" maxlength="10" value="{{ old('sofia_code') }}" class="{{ $campo }} {{ $borde('sofia_code') }}">
                    @if ($errores->has('sofia_code')) <span class="mt-1 block text-xs font-semibold text-red-600">{{ $errores->first('sofia_code') }}</span>
                    @else <span class="mt-1 block text-xs font-normal text-slate-500">El código con el que SOFIA Plus identifica el programa; lo usan las fichas.</span> @endif
                </label>
                <p class="text-xs text-slate-500">Se registra como programa tecnólogo presencial.</p>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" data-cerrar class="rounded-full px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100">Cancelar</button>
                    <button type="submit" class="rounded-full bg-[#001A29] px-5 py-2 text-sm font-semibold text-white hover:bg-[#00131E]">Guardar</button>
                </div>
            </form>
        </div>
    </dialog>
</x-talentohumano::layouts.lider>
