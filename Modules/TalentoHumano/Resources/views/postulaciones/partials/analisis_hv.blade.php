{{-- Bloque: Análisis de hoja de vida --}}
<section class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200/70">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-bold text-[#001A29] flex items-center gap-2">
            <i class="fas fa-file-signature text-emerald-600"></i>
            <span>Análisis de la hoja de vida</span>
        </h2>

        @if ($postulacion->analisisHv)
            <span class="rounded-full bg-emerald-100 px-3 py-0.5 text-xs font-semibold text-emerald-800">
                Registrado por {{ $postulacion->analisisHv->evaluador->first_name ?? 'Instructor' }} · {{ $postulacion->analisisHv->created_at->format('d/m/Y') }}
            </span>
        @else
            <span class="rounded-full bg-amber-100 px-3 py-0.5 text-xs font-semibold text-amber-800">
                Pendiente por registrar
            </span>
        @endif
    </div>

    {{-- Si ya tiene análisis registrado, mostrar los datos (con opción de editar) --}}
    @if ($postulacion->analisisHv)
        <dl class="mt-4 space-y-3 text-sm border-b border-slate-100 pb-4">
            <div>
                <dt class="text-xs font-semibold text-slate-400 uppercase">Formación</dt>
                <dd class="text-slate-800 font-medium mt-0.5">{{ $postulacion->analisisHv->formacion }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold text-slate-400 uppercase">Habilidades</dt>
                <dd class="text-slate-800 font-medium mt-0.5">{{ $postulacion->analisisHv->habilidades }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold text-slate-400 uppercase">Afinidad con los cargos postulados</dt>
                <dd class="flex flex-wrap gap-1.5 mt-1.5">
                    @if ($postulacion->analisisHv->afinidad)
                        @foreach (explode('|', $postulacion->analisisHv->afinidad) as $item)
                            <span class="rounded-full bg-[#E9F5E1] px-3 py-1 text-xs font-semibold text-[#001A29]">
                                {{ trim($item) }}
                            </span>
                        @endforeach
                    @else
                        <span class="text-xs text-slate-400">Sin afinidad registrada</span>
                    @endif
                </dd>
            </div>
            @if ($postulacion->analisisHv->observaciones)
                <div>
                    <dt class="text-xs font-semibold text-slate-400 uppercase">Observaciones</dt>
                    <dd class="text-slate-600 text-xs mt-0.5">{{ $postulacion->analisisHv->observaciones }}</dd>
                </div>
            @endif
        </dl>
    @endif

    {{-- Formulario para registrar o actualizar el concepto de hoja de vida (HU-024). Solo con la convocatoria cerrada (esc. 2) --}}
    @if ($soloConsulta ?? false)
        {{-- El evaluador consulta la ficha de su aspirante, pero no registra el concepto de la hoja de vida --}}
    @elseif (!($analisisHabilitado ?? true))
        <p class="mt-4 rounded-xl bg-amber-50 p-3 text-xs text-amber-900">
            <i class="fas fa-lock mr-1" aria-hidden="true"></i> El análisis de hojas de vida se habilita al cerrar la convocatoria.
        </p>
    @elseif ($postulacion->convocatoria?->estado === 'finalizada')
        <p class="mt-4 rounded-2xl bg-slate-50 p-3 text-xs text-slate-600">
            <i class="fas fa-lock mr-1" aria-hidden="true"></i> El proceso de selección terminó: el concepto de la hoja de vida no se puede modificar.
        </p>
    @elseif ($postulacion->analisisHv && (int) $postulacion->analisisHv->evaluador_id !== (int) auth()->user()->person_id)
        <p class="mt-4 rounded-xl bg-sky-50 p-3 text-xs text-sky-900">
            <i class="fas fa-circle-info mr-1" aria-hidden="true"></i> Esta hoja de vida ya fue analizada por {{ trim(($postulacion->analisisHv->evaluador->first_name ?? '') . ' ' . ($postulacion->analisisHv->evaluador->first_last_name ?? '')) ?: 'otro analista' }}; solo quien la analizó puede modificar el concepto.
        </p>
    @else
    <form method="POST" action="{{ route('talentohumano.postulaciones.analisis', $postulacion->id) }}" class="mt-4 space-y-4">
        @csrf
        <div>
            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                {{ $postulacion->analisisHv ? 'Actualizar concepto' : 'Registrar concepto de hoja de vida' }}
            </h3>
            <p class="text-xs text-slate-500">
                Identifica la formación y habilidades del aspirante frente a los cargos que eligió.
            </p>
        </div>

        <div>
            <label for="formacion" class="mb-1 block text-xs font-semibold text-slate-700">
                Formación académica y técnica <span class="text-red-500">*</span>
            </label>
            <textarea id="formacion" name="formacion" rows="2" required placeholder="Ej: Tecnóloga en Gestión Agroempresarial, diplomados, cursos complementarios..."
                      class="w-full rounded-xl border {{ $errors->has('formacion') ? 'border-red-400 ring-1 ring-red-200' : 'border-slate-200' }} bg-white px-3 py-2 text-xs focus:border-[#001A29] focus:outline-none focus:ring-2 focus:ring-[#62E31D]/40">{{ old('formacion', $postulacion->analisisHv->formacion ?? '') }}</textarea>
            @error('formacion') <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="habilidades" class="mb-1 block text-xs font-semibold text-slate-700">
                Habilidades y competencias clave <span class="text-red-500">*</span>
            </label>
            <textarea id="habilidades" name="habilidades" rows="2" required placeholder="Ej: Liderazgo, manejo de Excel, trabajo en equipo, registros..."
                      class="w-full rounded-xl border {{ $errors->has('habilidades') ? 'border-red-400 ring-1 ring-red-200' : 'border-slate-200' }} bg-white px-3 py-2 text-xs focus:border-[#001A29] focus:outline-none focus:ring-2 focus:ring-[#62E31D]/40">{{ old('habilidades', $postulacion->analisisHv->habilidades ?? '') }}</textarea>
            @error('habilidades') <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
        </div>

        {{-- Nivel de afinidad por cada una de sus 3 opciones --}}
        <div>
            <label class="mb-1 block text-xs font-semibold text-slate-700">
                Afinidad frente a los cargos elegidos:
            </label>
            <div class="grid gap-2 sm:grid-cols-3">
                @foreach ($postulacion->opciones as $op)
                    <div class="rounded-xl bg-slate-50 p-2.5 ring-1 ring-slate-200">
                        <p class="text-[11px] font-bold text-slate-700 truncate" title="{{ $op->cargo_nombre }}">
                            {{ $op->preferencia }}. {{ $op->cargo_nombre }}
                        </p>
                        <select name="afinidades[{{ $op->id }}]"
                                class="mt-1.5 w-full rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs text-slate-800 focus:border-[#001A29] focus:ring-1 focus:ring-[#62E31D]">
                            <option value="Alta">Alta afinidad</option>
                            <option value="Media" selected>Media afinidad</option>
                            <option value="Baja">Baja afinidad</option>
                        </select>
                    </div>
                @endforeach
            </div>
        </div>

        <div>
            <label for="observaciones" class="mb-1 block text-xs font-semibold text-slate-700">
                Observaciones adicionales (opcional):
            </label>
            <textarea id="observaciones" name="observaciones" rows="1" placeholder="Comentarios generales sobre la postulación..."
                      class="w-full rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs focus:border-[#001A29] focus:ring-2 focus:ring-[#62E31D]/40">{{ old('observaciones', $postulacion->analisisHv->observaciones ?? '') }}</textarea>
        </div>

        <div class="flex justify-end pt-1">
            <button type="submit"
                    class="rounded-full bg-[#001A29] px-6 py-2.5 text-xs font-bold text-white shadow-md shadow-[#001A29]/20 hover:bg-[#00131E] flex items-center gap-1.5 transition">
                <i class="fas fa-floppy-disk text-[#62E31D]"></i>
                <span>Guardar concepto</span>
            </button>
        </div>
    </form>
    @endif
</section>
