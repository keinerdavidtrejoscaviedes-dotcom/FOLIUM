<x-talentohumano::layouts.master title="Mi entrevista psicológica">
    <x-talentohumano::encabezado titulo="Mi entrevista psicológica" :volver="route('talentohumano.panel')" hu="HU-040 · RF-009"
        subtitulo="Usted acompaña la entrevista como mediadora: deja su visto bueno y un comentario. No hay un formato de preguntas que armar." />

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <section class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <p class="text-xs font-semibold uppercase tracking-[.18em] text-[#001A29]">Cómo participa</p>
            <h2 class="mt-1 text-xl font-extrabold text-slate-900">Un visto bueno y un comentario por aspirante</h2>
            <p class="mt-3 text-sm leading-relaxed text-slate-600">
                En la entrevista usted es mediadora: busca que el aprendiz se sienta cómodo y pueda expresarse. Al terminar, deja en el sistema su visto bueno
                (con o sin visto bueno) y un comentario sobre la conversación.
            </p>

            <p class="mt-5 text-sm font-semibold text-slate-700">Para su comentario, la entrevista suele permitir observar:</p>
            <ul class="mt-2 space-y-2 text-sm text-slate-600">
                <li class="flex gap-2"><i class="fas fa-lightbulb mt-0.5 w-4 text-[#001A29]" aria-hidden="true"></i> La idea de mejora o innovación que el aspirante eligió para el cargo.</li>
                <li class="flex gap-2"><i class="fas fa-people-arrows mt-0.5 w-4 text-[#001A29]" aria-hidden="true"></i> Cómo reaccionaría ante diferentes situaciones.</li>
                <li class="flex gap-2"><i class="fas fa-user mt-0.5 w-4 text-[#001A29]" aria-hidden="true"></i> Los aspectos personales que surjan en la conversación.</li>
            </ul>

            <p class="mt-5 rounded-2xl bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-200">
                <i class="fas fa-scale-balanced mr-1" aria-hidden="true"></i>
                Su visto bueno y su comentario <strong>no suman puntos</strong> al puntaje total: el puntaje de entrevista sale de la entrevista técnica. Quien decide la selección los consulta como apoyo.
            </p>

            <p class="mt-5 rounded-2xl bg-[#E9F5E1] p-4 text-sm text-[#001A29]">
                <i class="fas fa-circle-info mr-1" aria-hidden="true"></i>
                La calificación se registra desde <strong>Entrevistas</strong>, en cada aspirante asignado. En las entrevistas grupales se deja un visto bueno y un comentario por cada aprendiz del grupo.
            </p>

            <a href="{{ route('talentohumano.entrevistas.index') }}"
               class="mt-6 inline-flex items-center gap-2 rounded-full bg-[#001A29] px-6 py-2.5 text-sm font-semibold text-white hover:bg-[#00131E]">
                <i class="fas fa-comments" aria-hidden="true"></i> Ir a mis entrevistas
            </a>
        </section>

        <aside class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <p class="text-xs font-semibold uppercase tracking-[.18em] text-slate-400">Mi formato</p>
            <p class="mt-2 text-sm font-bold text-slate-800">{{ \Modules\TalentoHumano\Services\CuestionarioService::NOTA_PSICOLOGICA }}</p>
            <dl class="mt-4 space-y-2 text-sm text-slate-600">
                <div class="flex justify-between gap-3"><dt>Resultado</dt><dd class="font-semibold text-slate-800">Con / sin visto bueno</dd></div>
                <div class="flex justify-between gap-3"><dt>Versión vigente</dt><dd class="font-semibold text-slate-800">v{{ $formato->version }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Calificaciones</dt><dd class="font-semibold text-slate-800">{{ $calificadas }}</dd></div>
            </dl>
        </aside>
    </div>
</x-talentohumano::layouts.master>
