<x-talentohumano::layouts.master title="Mi entrevista psicológica">
    <x-talentohumano::encabezado titulo="Mi entrevista psicológica" :volver="route('talentohumano.panel')" hu="HU-040 · RF-009"
        subtitulo="La entrevista psicológica se califica con una sola nota. No hay un formato de preguntas que armar." />

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <section class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <p class="text-xs font-semibold uppercase tracking-[.18em] text-[#064C3D]">Cómo se califica</p>
            <h2 class="mt-1 text-xl font-extrabold text-slate-900">Una nota de 0 a {{ rtrim(rtrim(number_format($maximo, 2, '.', ''), '0'), '.') }} por aspirante</h2>
            <p class="mt-3 text-sm leading-relaxed text-slate-600">
                Al terminar la conversación, usted registra una sola nota para cada aspirante y, si lo desea, sus observaciones.
                El sistema lleva esa nota a una escala de 0 a 100 y la promedia con las notas de los demás evaluadores para el puntaje de entrevista.
            </p>

            <p class="mt-5 text-sm font-semibold text-slate-700">Para su nota, la entrevista suele valorar en conjunto:</p>
            <ul class="mt-2 space-y-2 text-sm text-slate-600">
                <li class="flex gap-2"><i class="fas fa-lightbulb mt-0.5 w-4 text-[#064C3D]" aria-hidden="true"></i> La idea de mejora o innovación que el aspirante eligió para el cargo.</li>
                <li class="flex gap-2"><i class="fas fa-people-arrows mt-0.5 w-4 text-[#064C3D]" aria-hidden="true"></i> Cómo reaccionaría ante diferentes situaciones.</li>
                <li class="flex gap-2"><i class="fas fa-user mt-0.5 w-4 text-[#064C3D]" aria-hidden="true"></i> Los aspectos personales que surjan en la conversación.</li>
            </ul>

            <p class="mt-5 rounded-2xl bg-[#E8F3EF] p-4 text-sm text-[#064C3D]">
                <i class="fas fa-circle-info mr-1" aria-hidden="true"></i>
                La calificación se registra desde <strong>Entrevistas</strong>, en cada aspirante asignado. En las entrevistas grupales se pone una nota a cada aprendiz del grupo.
            </p>

            <a href="{{ route('talentohumano.entrevistas.index') }}"
               class="mt-6 inline-flex items-center gap-2 rounded-full bg-[#064C3D] px-6 py-2.5 text-sm font-semibold text-white hover:bg-[#043A2F]">
                <i class="fas fa-comments" aria-hidden="true"></i> Ir a mis entrevistas
            </a>
        </section>

        <aside class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <p class="text-xs font-semibold uppercase tracking-[.18em] text-slate-400">Mi formato</p>
            <p class="mt-2 text-sm font-bold text-slate-800">{{ \Modules\TalentoHumano\Services\CuestionarioService::NOTA_PSICOLOGICA }}</p>
            <dl class="mt-4 space-y-2 text-sm text-slate-600">
                <div class="flex justify-between gap-3"><dt>Nota máxima</dt><dd class="font-semibold text-slate-800">{{ rtrim(rtrim(number_format($maximo, 2, '.', ''), '0'), '.') }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Versión vigente</dt><dd class="font-semibold text-slate-800">v{{ $formato->version }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Calificaciones</dt><dd class="font-semibold text-slate-800">{{ $calificadas }}</dd></div>
            </dl>
        </aside>
    </div>
</x-talentohumano::layouts.master>
