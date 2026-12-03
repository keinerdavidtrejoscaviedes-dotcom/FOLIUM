@php [$apertura, $cierre] = $fechas; @endphp

<x-talentohumano::layouts.aprendiz title="Convocatoria" activo="convocatoria" :p="$p">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-[#001A29] sm:text-3xl">Convocatoria y cargos disponibles</h1>
            <p class="mt-1 text-sm text-slate-600">Los cargos compatibles con tu programa.</p>
        </div>
        @if ($p->fichaHabilitada && $p->convocatoria && $estadoPostulacion === 'abierta' && !$p->postulacion)
            <a href="{{ route('talentohumano.aprendiz.postularme') }}" class="inline-flex items-center gap-2 rounded-full bg-[#001A29] px-5 py-2.5 text-sm font-bold text-white shadow-md hover:bg-[#00131E]"><i class="fas fa-file-signature" aria-hidden="true"></i> Postularme</a>
        @endif
    </div>

    @if (!$p->fichaHabilitada)
        @include('talentohumano::aprendiz._aviso', ['titulo' => 'Tu ficha no participa en la convocatoria actual', 'texto' => 'La convocatoria y sus cargos solo están disponibles para los aprendices de las fichas habilitadas.'])
    @elseif (!$p->convocatoria)
        @include('talentohumano::aprendiz._aviso', ['icono' => 'fa-bullhorn', 'titulo' => 'La convocatoria aún no ha sido publicada', 'texto' => 'Cuando el Gestor de Talento Humano la publique, verás aquí los cargos a los que puedes postularte.'])
    @else
        <div class="mb-5 flex flex-wrap items-center gap-3 rounded-2xl px-4 py-3 text-sm {{ $estadoPostulacion === 'abierta' ? 'bg-emerald-50 text-emerald-900' : 'bg-amber-50 text-amber-900' }}" role="status">
            <i class="fas {{ $estadoPostulacion === 'abierta' ? 'fa-door-open' : 'fa-lock' }}" aria-hidden="true"></i>
            <span>
                @if ($p->postulacion)
                    Ya estás postulado en esta convocatoria. <a href="{{ route('talentohumano.aprendiz.postulacion') }}" class="font-semibold underline">Ver mi postulación</a>
                @elseif ($estadoPostulacion === 'por_abrir')
                    <strong>La postulación abre el {{ $apertura?->format('d/m/Y') }}.</strong> Mientras tanto, revisa los cargos.
                @elseif ($estadoPostulacion === 'abierta')
                    <strong>Postulación abierta</strong>{{ $cierre ? ' hasta el ' . $cierre->format('d/m/Y') : '' }}. Elige de 1 a 3 cargos.
                @else
                    <strong>La convocatoria está cerrada.</strong>
                @endif
            </span>
        </div>

        @if ($cargos->isEmpty())
            @include('talentohumano::aprendiz._aviso', ['icono' => 'fa-briefcase', 'titulo' => 'No hay cargos compatibles con tu programa', 'texto' => 'Ningún cargo de esta convocatoria admite tu programa de formación.'])
        @else
            <p class="mb-4 text-sm text-slate-500">{{ $cargos->total() }} {{ $cargos->total() == 1 ? 'cargo disponible' : 'cargos disponibles' }} para tu programa</p>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($cargos as $cargo)
                    <button type="button" data-abrir="#cargo-{{ $cargo->id }}" class="group flex items-center gap-4 rounded-2xl bg-white p-4 text-left ring-1 ring-slate-200/70 transition hover:ring-[#001A29]/40 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-[#001A29]">
                        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-[#E9F5E1] text-[#001A29]"><i class="fas fa-briefcase" aria-hidden="true"></i></span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-bold text-slate-900">{{ $cargo->nombre }}</span>
                            <span class="mt-0.5 block text-xs text-slate-500">{{ $cargo->area ?? 'Sin área' }} · {{ \Modules\TalentoHumano\Entities\Cargo::NIVELES[$cargo->nivel] ?? $cargo->nivel }} · {{ $cargo->cupos }} {{ $cargo->cupos == 1 ? 'cupo' : 'cupos' }}</span>
                        </span>
                        <i class="fas fa-chevron-right text-xs text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-[#001A29]" aria-hidden="true"></i>
                    </button>
                @endforeach
            </div>

            @if ($cargos->hasPages())
                <nav class="mt-6 flex flex-wrap items-center justify-center gap-2 text-sm" aria-label="Paginación de cargos">
                    @if ($cargos->onFirstPage())
                        <span class="rounded-full px-4 py-2 text-slate-400">Anterior</span>
                    @else
                        <a href="{{ $cargos->previousPageUrl() }}" class="rounded-full px-4 py-2 font-semibold text-[#001A29] hover:bg-[#E9F5E1]">Anterior</a>
                    @endif
                    @foreach (range(1, $cargos->lastPage()) as $pagina)
                        @if ($pagina == $cargos->currentPage())
                            <span class="grid h-9 w-9 place-items-center rounded-full bg-[#001A29] font-bold text-white" aria-current="page">{{ $pagina }}</span>
                        @else
                            <a href="{{ $cargos->url($pagina) }}" class="grid h-9 w-9 place-items-center rounded-full font-semibold text-slate-600 hover:bg-slate-100" aria-label="Página {{ $pagina }}">{{ $pagina }}</a>
                        @endif
                    @endforeach
                    @if ($cargos->hasMorePages())
                        <a href="{{ $cargos->nextPageUrl() }}" class="rounded-full px-4 py-2 font-semibold text-[#001A29] hover:bg-[#E9F5E1]">Siguiente</a>
                    @else
                        <span class="rounded-full px-4 py-2 text-slate-400">Siguiente</span>
                    @endif
                </nav>
            @endif

            @foreach ($cargos as $cargo)
                @php
                    // Resumen: el propósito del cargo (sin la lista larga de actividades) y hasta 3 actividades clave
                    [$proposito, $listado] = array_pad(preg_split('/DESCRIPCI[ÓO]N DE ACTIVIDADES:?/iu', (string) $cargo->rol_principal, 2), 2, '');
                    $proposito = \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', $proposito)), 220);
                    $actividades = collect(preg_split('/\r?\n\s*-\s*/', "\n" . $listado))->map(fn ($t) => trim(preg_replace('/\s+/', ' ', $t)))->filter()->take(3)->map(fn ($t) => \Illuminate\Support\Str::limit($t, 110));
                    $requisitos = collect(preg_split('/[\r\n]+/', (string) $cargo->requisitos))->map(fn ($t) => trim($t, " \t-•"))->filter();
                    $etiquetasDoc = ['hoja_vida' => 'Hoja de vida', 'certificado' => 'Certificados', 'soporte' => 'Soportes', 'otro' => 'Otro documento'];
                    $docs = collect($cargo->documentos)->map(fn ($d) => $etiquetasDoc[$d['tipo'] ?? ''] ?? null)->filter()->push('Propuesta de trabajo')
                        ->merge($cargo->requisitos_adicionales->where('exige_soporte', 1)->map(fn ($r) => 'Soporte: ' . \Illuminate\Support\Str::limit($r->descripcion, 40)))->unique()->values();
                @endphp
                <dialog id="cargo-{{ $cargo->id }}" class="m-auto w-[min(34rem,calc(100%-2rem))] rounded-3xl p-0 shadow-2xl backdrop:bg-slate-900/50" aria-labelledby="titulo-cargo-{{ $cargo->id }}">
                    <div class="max-h-[85vh] overflow-y-auto">
                        <div class="flex items-start justify-between gap-3 bg-[#001A29] px-6 py-5 text-white">
                            <div class="min-w-0">
                                <p class="text-xs font-semibold uppercase tracking-wider text-emerald-200">{{ $cargo->area ?? 'Sin área' }} · {{ \Modules\TalentoHumano\Entities\Cargo::NIVELES[$cargo->nivel] ?? $cargo->nivel }}</p>
                                <h2 id="titulo-cargo-{{ $cargo->id }}" class="mt-1 text-xl font-bold leading-snug">{{ $cargo->nombre }}</h2>
                                <p class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-0.5 text-xs font-semibold"><i class="fas fa-user-group" aria-hidden="true"></i>{{ $cargo->cupos }} {{ $cargo->cupos == 1 ? 'cupo' : 'cupos' }}</p>
                            </div>
                            <button type="button" data-cerrar class="grid h-8 w-8 shrink-0 place-items-center rounded-lg text-white/70 hover:bg-white/10" aria-label="Cerrar"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                        </div>

                        <div class="space-y-5 px-6 py-5 text-sm text-slate-700">
                            @if ($proposito)
                                <section>
                                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">De qué trata</h3>
                                    <p class="mt-1 leading-relaxed">{{ $proposito }}</p>
                                    @if ($actividades->isNotEmpty())
                                        <ul class="mt-2 space-y-1">
                                            @foreach ($actividades as $actividad)
                                                <li class="flex gap-2"><i class="fas fa-circle mt-1.5 text-[6px] text-emerald-600" aria-hidden="true"></i><span>{{ $actividad }}</span></li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </section>
                            @endif

                            @if ($requisitos->isNotEmpty() || $cargo->requisitos_adicionales->isNotEmpty())
                                <section>
                                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">Requisitos</h3>
                                    <ul class="mt-1 space-y-1">
                                        @foreach ($requisitos->take(4) as $requisito)
                                            <li class="flex gap-2"><i class="fas fa-check mt-1 text-xs text-emerald-600" aria-hidden="true"></i><span>{{ \Illuminate\Support\Str::limit($requisito, 120) }}</span></li>
                                        @endforeach
                                        @foreach ($cargo->requisitos_adicionales as $requisito)
                                            <li class="flex gap-2"><i class="fas fa-check mt-1 text-xs text-emerald-600" aria-hidden="true"></i><span>{{ $requisito->descripcion }}</span></li>
                                        @endforeach
                                    </ul>
                                </section>
                            @endif

                            <section>
                                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">Documentos que debes adjuntar</h3>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    @foreach ($docs as $doc)
                                        <span class="rounded-full bg-[#E9F5E1] px-3 py-1 text-xs font-semibold text-[#001A29]">{{ $doc }}</span>
                                    @endforeach
                                </div>
                            </section>
                        </div>
                        <div class="border-t border-slate-100 px-6 py-3 text-right"><button type="button" data-cerrar class="rounded-full px-5 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100">Cerrar</button></div>
                    </div>
                </dialog>
            @endforeach

            @push('scripts')
                <script>
                    document.querySelectorAll('[data-abrir]').forEach((b) => b.addEventListener('click', () => document.querySelector(b.dataset.abrir).showModal()));
                    document.querySelectorAll('dialog [data-cerrar]').forEach((b) => b.addEventListener('click', () => b.closest('dialog').close()));
                    document.querySelectorAll('dialog').forEach((d) => d.addEventListener('click', (e) => { if (e.target === d) d.close(); }));
                </script>
            @endpush
        @endif
        {{-- HU-044 esc. 6: los cargos incompatibles no se listan; solo se advierte que no puede postularse a ellos --}}
        @if ($incompatibles->isNotEmpty())
            <p class="mt-5 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
                <i class="fas fa-triangle-exclamation mr-1" aria-hidden="true"></i>
                Tu perfil de formación no es compatible con {{ $incompatibles->count() }} {{ $incompatibles->count() === 1 ? 'otro cargo' : 'otros cargos' }} de la convocatoria; no se muestran y no puedes postularte a ellos.
            </p>
        @endif
    @endif
</x-talentohumano::layouts.aprendiz>
