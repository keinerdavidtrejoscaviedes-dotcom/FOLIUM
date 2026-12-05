{{-- Calificación ya registrada por este evaluador: solo lectura. Sin data-bloque para que el script no recalcule el total --}}
<section class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200/70">
    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
        <div>
            <h2 class="font-bold text-base text-[#001A29]">
                @if ($esGrupal) {{ $aspirante->nombre_completo }} · @endif
                Calificación registrada
            </h2>
            <p class="text-xs text-slate-500">Solo consulta: ya no se puede modificar.</p>
        </div>
        <div class="text-right">
            <p class="text-xs font-semibold text-slate-400">Puntaje total:</p>
            <p class="text-2xl font-extrabold text-[#001A29]">{{ (float) $previa->puntaje }} <span class="text-xs text-slate-400">/ 100</span></p>
        </div>
    </div>

    @if (empty($previa->detalle) || !$formato)
        <p class="mt-4 rounded-2xl bg-amber-50 p-4 text-sm text-amber-800 ring-1 ring-amber-200">No hay detalle por pregunta para esta calificación.</p>
    @else
        <ul class="mt-4 space-y-4">
            @foreach ($formato->preguntas as $idx => $preg)
                <li class="rounded-2xl bg-slate-50/40 p-4 ring-1 ring-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <span class="text-[10px] font-bold uppercase text-slate-400">Pregunta {{ $idx + 1 }} · Máx: {{ (float) $preg->puntaje_maximo }} pts</span>
                        <p class="text-sm font-semibold text-slate-800 mt-0.5">{{ $preg->enunciado }}</p>
                    </div>
                    <p class="shrink-0 text-sm font-extrabold text-[#001A29]">{{ isset($previa->detalle[$preg->id]) ? (float) $previa->detalle[$preg->id] : '—' }} <span class="text-xs text-slate-400">/ {{ (float) $preg->puntaje_maximo }}</span></p>
                </li>
            @endforeach
        </ul>
    @endif

    <div class="mt-4">
        <p class="text-xs font-semibold text-slate-700 mb-1">{{ $esPsico ? 'Comentario de la entrevista' : 'Observaciones / Justificación de la evaluación' }}:</p>
        <p class="whitespace-pre-line rounded-xl bg-slate-50 p-3 text-xs text-slate-800 ring-1 ring-slate-200">{{ $previa->observaciones }}</p>
    </div>
</section>
