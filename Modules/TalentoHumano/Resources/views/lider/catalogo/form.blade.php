@use('Modules\TalentoHumano\Entities\Cargo')
@php
    $editando = $cargo->exists;
    $campo = 'w-full rounded-xl border bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#62E31D]/40';
    $borde = fn (string $nombre) => $errors->has($nombre) ? 'border-red-400 focus:border-red-500' : 'border-slate-200 focus:border-[#001A29]';
    $etiqueta = 'mb-1 block text-sm font-semibold text-slate-700';
    $tarjeta = 'rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200/70';
    $obligatorio = '<span class="text-red-500" aria-hidden="true">*</span>';

    $jefeTipo = old('jefe_tipo', $cargo->jefe_inmediato_texto && !$cargo->cargo_superior_id ? 'alta_direccion' : 'cargo');
    $programasForm = old('programas', $cargo->exists
        ? $cargo->programas->map(fn ($p) => ['program_id' => $p->id, 'tipo' => $p->pivot->tipo])->all()
        : []);
    $requisitosForm = old('requisitos_adicionales', $cargo->exists
        ? $cargo->requisitosAdicionales->map(fn ($r) => ['descripcion' => $r->descripcion, 'exige_soporte' => $r->exige_soporte])->all()
        : []);
    $filtrosProgramas = $programas->mapWithKeys(fn ($p) => [$p->id => ['red' => $p->knowledge_network?->name, 'modalidad' => $p->modality]]);
    $nombresProgramas = $programas->mapWithKeys(fn ($p) => [$p->id => $p->name . ' · SOFIA ' . $p->sofia_code]);
    $conError = fn (array $patrones) => collect($errors->keys())->contains(fn ($k) => \Illuminate\Support\Str::is($patrones, $k));
    $faltanObligatorios = collect($errors->getMessages())->flatten()->contains('Este campo es obligatorio');
@endphp

<x-talentohumano::layouts.lider :title="$editando ? 'Editar cargo' : 'Nuevo cargo'" activo="catalogo">
    <a href="{{ $editando ? route('talentohumano.lider.catalogo.show', $cargo) : route('talentohumano.lider.catalogo.index') }}" data-confirmar-salida="#form-cargo"
       class="text-sm font-semibold text-emerald-700 hover:underline">
        <i class="fas fa-arrow-left mr-1" aria-hidden="true"></i> {{ $editando ? $cargo->nombre : 'Catálogo de cargos' }}
    </a>
    <h1 class="mt-3 text-2xl font-extrabold tracking-tight text-[#001A29] sm:text-3xl">{{ $editando ? 'Editar cargo' : 'Nuevo cargo' }}</h1>
    <p class="mt-1 text-sm text-slate-600">Los campos marcados con <span class="text-red-500">*</span> son obligatorios.</p>

    <div id="aviso-obligatorios" role="alert" @class(['mt-4 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-700', 'hidden' => !$faltanObligatorios])>
        <i class="fas fa-circle-exclamation mr-1" aria-hidden="true"></i> Debe completar los campos obligatorios
    </div>

    <div class="mt-4 flex justify-end gap-3 text-sm font-semibold text-emerald-700">
        <button type="button" id="expandir-secciones" class="hover:underline"><i class="fas fa-angles-down mr-1" aria-hidden="true"></i> Expandir todo</button>
        <button type="button" id="contraer-secciones" class="hover:underline"><i class="fas fa-angles-up mr-1" aria-hidden="true"></i> Contraer todo</button>
    </div>

    <form id="form-cargo" method="POST" novalidate
          action="{{ $editando ? route('talentohumano.lider.catalogo.update', $cargo) : route('talentohumano.lider.catalogo.store') }}"
          class="mt-3 space-y-3">
        @csrf
        @if ($editando) @method('PUT') @endif

        {{-- Datos básicos --}}
        <details class="group {{ $tarjeta }} !p-0" data-seccion @if ($conError(['nombre','nivel','area_id','numero_aprendices'])) open @endif>
            <summary class="flex cursor-pointer list-none items-center gap-3 px-6 py-4 [&::-webkit-details-marker]:hidden">
                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-[#E9F5E1] text-xs font-bold text-[#001A29]">1</span>
                <span class="flex-1"><h2 class="font-bold text-[#001A29]">Datos del cargo</h2><span class="block text-xs font-normal text-slate-500">Nombre, nivel, área y número de aprendices</span></span>
                <span class="{{ $conError(['nombre','nivel','area_id','numero_aprendices']) ? '' : 'hidden' }}" data-aviso-seccion><i class="fas fa-circle-exclamation text-red-500" role="img" aria-label="Tiene campos por corregir"></i></span>
                <svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform group-open:rotate-180" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 8l5 5 5-5"/></svg>
            </summary>
            <div class="px-6 pb-6">
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label for="nombre" class="{{ $etiqueta }}">Nombre del cargo {!! $obligatorio !!}</label>
                    <input id="nombre" name="nombre" data-validar="sin_numeros" value="{{ old('nombre', $cargo->nombre) }}" maxlength="150" data-obligatorio class="{{ $campo }} {{ $borde('nombre') }}">
                    @error('nombre') <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="nivel" class="{{ $etiqueta }}">Nivel jerárquico {!! $obligatorio !!}</label>
                    <select id="nivel" name="nivel" data-obligatorio class="{{ $campo }} {{ $borde('nivel') }}">
                        <option value="">Selecciona…</option>
                        @foreach ($niveles as $valor => $texto)
                            <option value="{{ $valor }}" @selected(old('nivel', $cargo->nivel) === $valor)>{{ $texto }}</option>
                        @endforeach
                    </select>
                    @error('nivel') <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="area_id" class="{{ $etiqueta }}">Área funcional {!! $obligatorio !!}</label>
                    <select id="area_id" name="area_id" data-obligatorio class="{{ $campo }} {{ $borde('area_id') }}">
                        <option value="">Selecciona…</option>
                        @foreach ($areas as $id => $nombre)
                            <option value="{{ $id }}" @selected((string) old('area_id', $cargo->area_id) === (string) $id)>{{ $nombre }}</option>
                        @endforeach
                    </select>
                    @error('area_id') <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="numero_aprendices" class="{{ $etiqueta }}">Número de aprendices {!! $obligatorio !!}</label>
                    <input id="numero_aprendices" name="numero_aprendices" type="number" min="1" max="50" value="{{ old('numero_aprendices', $cargo->numero_aprendices) }}"
                           data-obligatorio class="{{ $campo }} {{ $borde('numero_aprendices') }}">
                    @error('numero_aprendices') <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>
        </details>

        {{-- Jefe inmediato --}}
        <details class="group {{ $tarjeta }} !p-0" data-seccion @if ($conError(['jefe_tipo','cargo_superior_id','jefe_inmediato_texto'])) open @endif>
            <summary class="flex cursor-pointer list-none items-center gap-3 px-6 py-4 [&::-webkit-details-marker]:hidden">
                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-[#E9F5E1] text-xs font-bold text-[#001A29]">2</span>
                <span class="flex-1"><h2 class="font-bold text-[#001A29]">Jefe inmediato {!! $obligatorio !!}</h2><span class="block text-xs font-normal text-slate-500">A quién reporta este cargo</span></span>
                <span class="{{ $conError(['jefe_tipo','cargo_superior_id','jefe_inmediato_texto']) ? '' : 'hidden' }}" data-aviso-seccion><i class="fas fa-circle-exclamation text-red-500" role="img" aria-label="Tiene campos por corregir"></i></span>
                <svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform group-open:rotate-180" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 8l5 5 5-5"/></svg>
            </summary>
            <div class="px-6 pb-6">
            <p id="jefe-gerente" class="mt-3 hidden rounded-2xl bg-[#E9F5E1] px-4 py-3 text-sm text-[#001A29]">
                <i class="fas fa-circle-info mr-1" aria-hidden="true"></i>
                Todo Gerente queda bajo el <strong>{{ Cargo::JEFE_GERENTE }}</strong>; el sistema lo registra automáticamente.
            </p>
            <div id="jefe-opciones" class="mt-3 space-y-3">
                <label class="flex items-start gap-3 rounded-2xl p-3 ring-1 ring-slate-200 has-[:checked]:bg-[#E9F5E1]/50 has-[:checked]:ring-[#001A29]">
                    <input type="radio" name="jefe_tipo" value="cargo" @checked($jefeTipo === 'cargo') class="mt-1 accent-[#001A29]">
                    <span class="flex-1">
                        <span class="text-sm font-semibold text-slate-700">Un cargo del catálogo</span>
                        <span class="mt-2 grid gap-2 sm:grid-cols-2" id="filtros-jefe">
                            <span>
                                <span class="mb-1 block text-xs font-semibold text-slate-500">Filtrar por área</span>
                                <select id="filtro-jefe-area" aria-label="Filtrar jefe inmediato por área" class="{{ $campo }} border-slate-200 focus:border-[#001A29]">
                                    <option value="">Todas las áreas</option>
                                    @foreach ($areas as $id => $nombre)
                                        @if ($jefes->contains('area_id', $id))
                                            <option value="{{ $id }}">{{ $nombre }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </span>
                            <span>
                                <span class="mb-1 block text-xs font-semibold text-slate-500">Filtrar por nivel</span>
                                <select id="filtro-jefe-nivel" aria-label="Filtrar jefe inmediato por nivel" class="{{ $campo }} border-slate-200 focus:border-[#001A29]">
                                    <option value="">Todos los niveles</option>
                                    @foreach ($jefes->pluck('nivel')->unique() as $n)
                                        <option value="{{ $n }}">{{ Cargo::NIVELES[$n] }}</option>
                                    @endforeach
                                </select>
                            </span>
                        </span>
                        <select name="cargo_superior_id" id="cargo_superior_id" aria-label="Cargo jefe inmediato" data-obligatorio
                                class="mt-2 {{ $campo }} {{ $borde('cargo_superior_id') }}">
                            <option value="">Selecciona el jefe inmediato…</option>
                            @foreach ($jefes->groupBy('nivel') as $nivel => $grupo)
                                <optgroup label="{{ Cargo::NIVELES[$nivel] }}">
                                    @foreach ($grupo as $jefe)
                                        <option value="{{ $jefe->id }}" data-rango="{{ Cargo::rango($jefe->nivel) }}" data-area="{{ $jefe->area_id }}" data-nivel="{{ $jefe->nivel }}" @selected((string) old('cargo_superior_id', $cargo->cargo_superior_id) === (string) $jefe->id)>{{ $jefe->nombre }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <span class="mt-1 block text-xs text-slate-500">Solo se muestran los cargos de nivel superior al elegido. <span id="jefe-conteo" aria-live="polite"></span></span>
                        @error('cargo_superior_id') <span class="mt-1 block text-xs font-semibold text-red-600">{{ $message }}</span> @enderror
                    </span>
                </label>
                <label class="flex items-start gap-3 rounded-2xl p-3 ring-1 ring-slate-200 has-[:checked]:bg-[#E9F5E1]/50 has-[:checked]:ring-[#001A29]">
                    <input type="radio" name="jefe_tipo" value="alta_direccion" @checked($jefeTipo === 'alta_direccion') class="mt-1 accent-[#001A29]">
                    <span class="flex-1">
                        <span class="text-sm font-semibold text-slate-700">Jefe de la alta dirección</span>
                        <input name="jefe_inmediato_texto" id="jefe_inmediato_texto" data-validar="letras" aria-label="Rol de la alta dirección" maxlength="150" data-obligatorio
                               value="{{ old('jefe_inmediato_texto', $cargo->cargo_superior_id ? '' : $cargo->jefe_inmediato_texto) }}" placeholder="Por ejemplo: Instructor Líder"
                               class="mt-2 {{ $campo }} {{ $borde('jefe_inmediato_texto') }}">
                        @error('jefe_inmediato_texto') <span class="mt-1 block text-xs font-semibold text-red-600">{{ $message }}</span> @enderror
                    </span>
                </label>
                @error('jefe_tipo') <p class="text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>
        </details>

        {{-- Tecnólogos compatibles --}}
        <details class="group {{ $tarjeta }} !p-0" data-seccion @if ($conError(['programas','programas.*'])) open @endif>
            <summary class="flex cursor-pointer list-none items-center gap-3 px-6 py-4 [&::-webkit-details-marker]:hidden">
                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-[#E9F5E1] text-xs font-bold text-[#001A29]">3</span>
                <span class="flex-1"><h2 class="font-bold text-[#001A29]">Tecnólogos compatibles</h2><span class="block text-xs font-normal text-slate-500">Programas que pueden postularse</span></span>
                <span class="{{ $conError(['programas','programas.*']) ? '' : 'hidden' }}" data-aviso-seccion><i class="fas fa-circle-exclamation text-red-500" role="img" aria-label="Tiene campos por corregir"></i></span>
                <svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform group-open:rotate-180" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 8l5 5 5-5"/></svg>
            </summary>
            <div class="px-6 pb-6">
            <p class="mt-1 text-sm text-slate-600">
                <strong>Principal</strong> y <strong>alterno</strong> pueden postularse. <strong>Exclusivo si hay ficha en la fase</strong>:
                si en la fase hay una ficha de ese tecnólogo, solo sus aprendices pueden postularse (por ejemplo, Gestión Documental con SIG).
            </p>
            <div class="mt-4 grid gap-2 sm:grid-cols-2" id="filtros-programa">
                <div>
                    <label for="filtro-programa-red" class="mb-1 block text-xs font-semibold text-slate-500">Filtrar por red de conocimiento</label>
                    <select id="filtro-programa-red" class="{{ $campo }} border-slate-200 focus:border-[#001A29]">
                        <option value="">Todas las redes</option>
                        @foreach ($filtrosProgramas->pluck('red')->filter()->unique()->sort()->values() as $red)
                            <option value="{{ $red }}">{{ $red }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="filtro-programa-modalidad" class="mb-1 block text-xs font-semibold text-slate-500">Filtrar por modalidad</label>
                    <select id="filtro-programa-modalidad" class="{{ $campo }} border-slate-200 focus:border-[#001A29]">
                        <option value="">Todas las modalidades</option>
                        @foreach ($filtrosProgramas->pluck('modalidad')->filter()->unique()->sort()->values() as $modalidad)
                            <option value="{{ $modalidad }}">{{ $modalidad }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="mt-2 flex flex-col gap-2 sm:flex-row">
                <label for="agregar-programa" class="sr-only">Tecnólogo a agregar</label>
                <select id="agregar-programa" class="{{ $campo }} border-slate-200 focus:border-[#001A29]">
                    <option value="">Selecciona un tecnólogo para agregar…</option>
                    @foreach ($nombresProgramas as $id => $nombre)
                        <option value="{{ $id }}" data-f-red="{{ $filtrosProgramas[$id]['red'] ?? '' }}" data-f-modalidad="{{ $filtrosProgramas[$id]['modalidad'] ?? '' }}">{{ $nombre }}</option>
                    @endforeach
                </select>
                <button type="button" id="boton-agregar-programa" class="shrink-0 rounded-xl bg-[#E9F5E1] px-4 py-2 text-sm font-semibold text-[#001A29] hover:bg-emerald-100">
                    <i class="fas fa-plus mr-1" aria-hidden="true"></i> Agregar
                </button>
            </div>
            <p id="programa-conteo" class="mt-1 text-xs text-slate-500" aria-live="polite"></p>
            <p id="programa-repetido" class="mt-2 hidden text-xs font-semibold text-red-600" role="alert">Este tecnólogo ya está en la lista</p>
            <ul id="lista-programas" class="mt-3 space-y-2">
                @foreach ($programasForm as $i => $programa)
                    <li class="flex flex-col gap-2 rounded-2xl bg-[#E9F5E1]/60 p-3 sm:flex-row sm:items-center" data-programa="{{ $programa['program_id'] }}">
                        <input type="hidden" name="programas[{{ $i }}][program_id]" value="{{ $programa['program_id'] }}">
                        <span class="flex-1 text-sm font-semibold text-slate-700">{{ $nombresProgramas[$programa['program_id']] ?? 'Programa ' . $programa['program_id'] }}</span>
                        <select name="programas[{{ $i }}][tipo]" aria-label="Tipo de compatibilidad" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-sm">
                            @foreach (Cargo::TIPOS_PROGRAMA as $valor => $texto)
                                <option value="{{ $valor }}" @selected(($programa['tipo'] ?? 'principal') === $valor)>{{ $texto }}</option>
                            @endforeach
                        </select>
                        <button type="button" data-quitar class="self-end rounded-lg px-2 py-1 text-sm text-slate-400 hover:bg-white hover:text-red-600 sm:self-auto" aria-label="Quitar tecnólogo"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </li>
                @endforeach
            </ul>
            <p id="sin-programas" @class(['mt-3 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-800', 'hidden' => $programasForm])>
                <i class="fas fa-triangle-exclamation mr-1" aria-hidden="true"></i>
                Sin tecnólogos compatibles, el cargo no se propondrá automáticamente en la activación y solo podrá agregarse de forma manual.
            </p>
            @error('programas.*') <p class="mt-2 text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
        </div>
        </details>

        {{-- Requisitos --}}
        <details class="group {{ $tarjeta }} !p-0" data-seccion @if ($conError(['requisitos','requisitos_adicionales','requisitos_adicionales.*'])) open @endif>
            <summary class="flex cursor-pointer list-none items-center gap-3 px-6 py-4 [&::-webkit-details-marker]:hidden">
                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-[#E9F5E1] text-xs font-bold text-[#001A29]">4</span>
                <span class="flex-1"><h2 class="font-bold text-[#001A29]">Requisitos</h2><span class="block text-xs font-normal text-slate-500">Requisitos del manual y soportes</span></span>
                <span class="{{ $conError(['requisitos','requisitos_adicionales','requisitos_adicionales.*']) ? '' : 'hidden' }}" data-aviso-seccion><i class="fas fa-circle-exclamation text-red-500" role="img" aria-label="Tiene campos por corregir"></i></span>
                <svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform group-open:rotate-180" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 8l5 5 5-5"/></svg>
            </summary>
            <div class="px-6 pb-6">
            <label for="requisitos" class="{{ $etiqueta }} mt-4">Requisitos del manual</label>
            <textarea id="requisitos" name="requisitos" rows="3" class="{{ $campo }} {{ $borde('requisitos') }}">{{ old('requisitos', $cargo->requisitos) }}</textarea>

            <h3 class="mt-5 text-sm font-semibold text-slate-700">Requisitos que el sistema no puede verificar</h3>
            <p class="text-xs text-slate-500">Por ejemplo, «haber aprobado un curso virtual». Si marcas «Exigir soporte», el documento será obligatorio en la postulación a este cargo.</p>
            <ul id="lista-requisitos" class="mt-3 space-y-2">
                @foreach ($requisitosForm as $i => $requisito)
                    <li class="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <input name="requisitos_adicionales[{{ $i }}][descripcion]" value="{{ $requisito['descripcion'] }}" maxlength="255" aria-label="Requisito" class="{{ $campo }} border-slate-200 focus:border-[#001A29]">
                        <label class="flex shrink-0 items-center gap-2 text-sm text-slate-600">
                            <input type="checkbox" name="requisitos_adicionales[{{ $i }}][exige_soporte]" value="1" @checked(!empty($requisito['exige_soporte'])) class="accent-[#001A29]"> Exigir soporte
                        </label>
                        <button type="button" data-quitar class="self-end rounded-lg px-2 py-1 text-sm text-slate-400 hover:bg-slate-100 hover:text-red-600 sm:self-auto" aria-label="Quitar requisito"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </li>
                @endforeach
            </ul>
            <button type="button" id="boton-agregar-requisito" class="mt-3 rounded-xl bg-[#E9F5E1] px-4 py-2 text-sm font-semibold text-[#001A29] hover:bg-emerald-100">
                <i class="fas fa-plus mr-1" aria-hidden="true"></i> Agregar requisito
            </button>
        </div>
        </details>

        {{-- Descripción del manual --}}
        <details class="group {{ $tarjeta }} !p-0" data-seccion @if ($conError(['macroproceso','proceso','subproceso','rol_principal','actividades','responsabilidades_sig','documentacion'])) open @endif>
            <summary class="flex cursor-pointer list-none items-center gap-3 px-6 py-4 [&::-webkit-details-marker]:hidden">
                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-[#E9F5E1] text-xs font-bold text-[#001A29]">5</span>
                <span class="flex-1"><h2 class="font-bold text-[#001A29]">Descripción del cargo</h2><span class="block text-xs font-normal text-slate-500">Macroproceso, rol, actividades y documentación</span></span>
                <span class="{{ $conError(['macroproceso','proceso','subproceso','rol_principal','actividades','responsabilidades_sig','documentacion']) ? '' : 'hidden' }}" data-aviso-seccion><i class="fas fa-circle-exclamation text-red-500" role="img" aria-label="Tiene campos por corregir"></i></span>
                <svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform group-open:rotate-180" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 8l5 5 5-5"/></svg>
            </summary>
            <div class="px-6 pb-6">
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                @foreach (['macroproceso' => 'Macroproceso', 'proceso' => 'Proceso', 'subproceso' => 'Subproceso'] as $nombre => $texto)
                    <div>
                        <label for="{{ $nombre }}" class="{{ $etiqueta }}">{{ $texto }}</label>
                        <input id="{{ $nombre }}" name="{{ $nombre }}" value="{{ old($nombre, $cargo->$nombre) }}" class="{{ $campo }} {{ $borde($nombre) }}">
                    </div>
                @endforeach
            </div>
            @foreach (['rol_principal' => 'Rol principal', 'actividades' => 'Actividades', 'responsabilidades_sig' => 'Responsabilidades en el Sistema Integrado de Gestión', 'documentacion' => 'Documentación'] as $nombre => $texto)
                <label for="{{ $nombre }}" class="{{ $etiqueta }} mt-4">{{ $texto }}</label>
                <textarea id="{{ $nombre }}" name="{{ $nombre }}" rows="{{ $nombre === 'rol_principal' ? 3 : 5 }}" class="{{ $campo }} {{ $borde($nombre) }}">{{ old($nombre, $cargo->$nombre) }}</textarea>
            @endforeach
        </div>
        </details>

        <div class="flex flex-wrap justify-end gap-2 pb-4">
            <a href="{{ $editando ? route('talentohumano.lider.catalogo.show', $cargo) : route('talentohumano.lider.catalogo.index') }}" data-confirmar-salida="#form-cargo"
               class="rounded-full px-5 py-2.5 text-sm font-semibold text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50">Cancelar</a>
            <button class="rounded-full bg-[#001A29] px-6 py-2.5 text-sm font-semibold text-white shadow-lg shadow-[#001A29]/20 hover:bg-[#00131E]">
                <i class="fas fa-floppy-disk mr-1" aria-hidden="true"></i> {{ $editando ? 'Actualizar' : 'Guardar' }}
            </button>
        </div>
    </form>

    {{-- Plantillas para las filas que se agregan con JavaScript --}}
    <template id="plantilla-programa">
        <li class="flex flex-col gap-2 rounded-2xl bg-[#E9F5E1]/60 p-3 sm:flex-row sm:items-center">
            <input type="hidden" data-campo="program_id">
            <span class="flex-1 text-sm font-semibold text-slate-700" data-nombre></span>
            <select data-campo="tipo" aria-label="Tipo de compatibilidad" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-sm">
                @foreach (Cargo::TIPOS_PROGRAMA as $valor => $texto)
                    <option value="{{ $valor }}">{{ $texto }}</option>
                @endforeach
            </select>
            <button type="button" data-quitar class="self-end rounded-lg px-2 py-1 text-sm text-slate-400 hover:bg-white hover:text-red-600 sm:self-auto" aria-label="Quitar tecnólogo"><i class="fas fa-xmark" aria-hidden="true"></i></button>
        </li>
    </template>
    <template id="plantilla-requisito">
        <li class="flex flex-col gap-2 sm:flex-row sm:items-center">
            <input data-campo="descripcion" maxlength="255" aria-label="Requisito" class="{{ $campo }} border-slate-200 focus:border-[#001A29]">
            <label class="flex shrink-0 items-center gap-2 text-sm text-slate-600">
                <input type="checkbox" data-campo="exige_soporte" value="1" class="accent-[#001A29]"> Exigir soporte
            </label>
            <button type="button" data-quitar class="self-end rounded-lg px-2 py-1 text-sm text-slate-400 hover:bg-slate-100 hover:text-red-600 sm:self-auto" aria-label="Quitar requisito"><i class="fas fa-xmark" aria-hidden="true"></i></button>
        </li>
    </template>

    @push('scripts')
        <script>
            (() => {
                const form = document.getElementById('form-cargo');
                const nivel = document.getElementById('nivel');
                const jefe = document.getElementById('cargo_superior_id');
                const rangos = { Gerente: 0, Gestor: 1, Lider: 2, Equipo: 3 };
                let contador = Date.now();

                form.addEventListener('input', () => { form.dataset.modificado = '1'; });

                // Jefe inmediato según el nivel: Gerente automático; los demás solo ven cargos de nivel superior
                const actualizarJefe = () => {
                    const esGerente = nivel.value === 'Gerente';
                    document.getElementById('jefe-gerente').classList.toggle('hidden', !esGerente);
                    document.getElementById('jefe-opciones').classList.toggle('hidden', esGerente);
                    const rango = rangos[nivel.value];
                    jefe.querySelectorAll('option[data-rango]').forEach((opcion) => {
                        opcion.disabled = rango !== undefined && Number(opcion.dataset.rango) >= rango;
                    });
                    if (jefe.selectedOptions[0]?.disabled) jefe.value = '';
                    filtrarJefes();
                };
                // Filtros del desplegable de jefe inmediato (área y nivel); no se envían con el formulario
                const filtroArea = document.getElementById('filtro-jefe-area');
                const filtroNivel = document.getElementById('filtro-jefe-nivel');
                function filtrarJefes() {
                    let visibles = 0, total = 0;
                    jefe.querySelectorAll('option[data-rango]').forEach((opcion) => {
                        if (opcion.disabled) { opcion.hidden = true; return; }
                        total++;
                        opcion.hidden = (filtroArea.value !== '' && opcion.dataset.area !== filtroArea.value)
                            || (filtroNivel.value !== '' && opcion.dataset.nivel !== filtroNivel.value);
                        if (!opcion.hidden) visibles++;
                    });
                    document.getElementById('jefe-conteo').textContent = visibles < total ? `Mostrando ${visibles} de ${total} cargos.` : '';
                }
                document.getElementById('filtros-jefe').addEventListener('input', (e) => e.stopPropagation());
                filtroArea.addEventListener('change', filtrarJefes);
                filtroNivel.addEventListener('change', filtrarJefes);
                const actualizarTipoJefe = () => {
                    const tipo = form.querySelector('input[name="jefe_tipo"]:checked')?.value;
                    jefe.disabled = tipo !== 'cargo';
                    filtroArea.disabled = filtroNivel.disabled = tipo !== 'cargo';
                    document.getElementById('jefe_inmediato_texto').disabled = tipo !== 'alta_direccion';
                };
                nivel.addEventListener('change', actualizarJefe);
                form.querySelectorAll('input[name="jefe_tipo"]').forEach((r) => r.addEventListener('change', actualizarTipoJefe));
                actualizarJefe();
                actualizarTipoJefe();

                // Tecnólogos compatibles
                const listaProgramas = document.getElementById('lista-programas');
                const selectorPrograma = document.getElementById('agregar-programa');
                // Filtros del desplegable de tecnólogos (red de conocimiento y modalidad); no se envían con el formulario
                const filtroRed = document.getElementById('filtro-programa-red');
                const filtroModalidad = document.getElementById('filtro-programa-modalidad');
                const filtrarProgramas = () => {
                    let visibles = 0, total = 0;
                    selectorPrograma.querySelectorAll('option[data-f-red]').forEach((o) => {
                        total++;
                        o.hidden = (filtroRed.value !== '' && o.dataset.fRed !== filtroRed.value)
                            || (filtroModalidad.value !== '' && o.dataset.fModalidad !== filtroModalidad.value);
                        if (!o.hidden) visibles++;
                    });
                    document.getElementById('programa-conteo').textContent = visibles < total ? `Mostrando ${visibles} de ${total} tecnólogos.` : '';
                };
                document.getElementById('filtros-programa').addEventListener('input', (e) => e.stopPropagation());
                filtroRed.addEventListener('change', filtrarProgramas);
                filtroModalidad.addEventListener('change', filtrarProgramas);
                const avisoSinProgramas = () => document.getElementById('sin-programas').classList.toggle('hidden', listaProgramas.children.length > 0);
                // HU-004A, esc. 2: un tecnólogo ya agregado no se repite y se avisa al escogerlo
                const avisarRepetido = () => {
                    const repetido = selectorPrograma.value !== '' && !!listaProgramas.querySelector(`[data-programa="${selectorPrograma.value}"]`);
                    document.getElementById('programa-repetido').classList.toggle('hidden', !repetido);
                    return repetido;
                };
                selectorPrograma.addEventListener('change', avisarRepetido);
                document.getElementById('boton-agregar-programa').addEventListener('click', () => {
                    const id = selectorPrograma.value;
                    if (!id || avisarRepetido()) return;
                    const fila = document.getElementById('plantilla-programa').content.firstElementChild.cloneNode(true);
                    const n = contador++;
                    fila.dataset.programa = id;
                    fila.querySelector('[data-nombre]').textContent = selectorPrograma.selectedOptions[0].textContent;
                    fila.querySelector('[data-campo="program_id"]').name = `programas[${n}][program_id]`;
                    fila.querySelector('[data-campo="program_id"]').value = id;
                    fila.querySelector('[data-campo="tipo"]').name = `programas[${n}][tipo]`;
                    listaProgramas.appendChild(fila);
                    selectorPrograma.value = '';
                    form.dataset.modificado = '1';
                    avisoSinProgramas();
                });

                // Requisitos no verificables
                document.getElementById('boton-agregar-requisito').addEventListener('click', () => {
                    const fila = document.getElementById('plantilla-requisito').content.firstElementChild.cloneNode(true);
                    const n = contador++;
                    fila.querySelector('[data-campo="descripcion"]').name = `requisitos_adicionales[${n}][descripcion]`;
                    fila.querySelector('[data-campo="exige_soporte"]').name = `requisitos_adicionales[${n}][exige_soporte]`;
                    document.getElementById('lista-requisitos').appendChild(fila);
                    fila.querySelector('input').focus();
                });

                form.addEventListener('click', (e) => {
                    const quitar = e.target.closest('[data-quitar]');
                    if (!quitar) return;
                    quitar.closest('li').remove();
                    form.dataset.modificado = '1';
                    avisoSinProgramas();
                });

                // Expandir / contraer todas las secciones
                const secciones = [...form.querySelectorAll('[data-seccion]')];
                document.getElementById('expandir-secciones').addEventListener('click', () => secciones.forEach((d) => { d.open = true; }));
                document.getElementById('contraer-secciones').addEventListener('click', () => secciones.forEach((d) => { d.open = false; }));

                // Verificación de campos obligatorios antes de enviar (HU-003, esc. 2)
                form.addEventListener('submit', (e) => {
                    // Un campo dentro de una sección contraída cuenta como visible (se despliega al marcarlo)
                    const visible = (c) => c.offsetParent !== null || (c.closest('details:not([open])') && !c.closest('.hidden'));
                    const faltantes = [...form.querySelectorAll('[data-obligatorio]')]
                        .filter((c) => !c.disabled && visible(c) && !c.value.trim());
                    form.querySelectorAll('[data-seccion]').forEach((d) => {
                        const falta = faltantes.some((c) => d.contains(c));
                        if (falta) d.open = true;
                        d.querySelector('[data-aviso-seccion]').classList.toggle('hidden', !falta);
                    });
                    form.querySelectorAll('[data-obligatorio]').forEach((c) => c.classList.toggle('border-red-400', faltantes.includes(c)));
                    document.getElementById('aviso-obligatorios').classList.toggle('hidden', faltantes.length === 0);
                    if (faltantes.length) {
                        e.preventDefault();
                        faltantes[0].focus();
                        document.getElementById('aviso-obligatorios').scrollIntoView({ block: 'center' });
                    } else {
                        delete form.dataset.modificado;
                    }
                });
            })();
        </script>
    @endpush
</x-talentohumano::layouts.lider>
