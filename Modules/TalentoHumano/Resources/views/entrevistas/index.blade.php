<x-talentohumano::layouts.master title="Mis entrevistas">
    {{-- Breadcrumbs y Cabecera (Mockup INS-07) --}}
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <nav class="flex items-center gap-2 text-xs font-semibold text-slate-500 mb-1">
                <a href="{{ route('talentohumano.panel') }}" class="hover:text-[#001A29] hover:underline flex items-center gap-1">
                    <i class="fas fa-home"></i> Panel
                </a>
                <i class="fas fa-chevron-right text-[10px] text-slate-400"></i>
                <span class="text-[#001A29]">Mis entrevistas</span>
            </nav>
            <p class="text-sm font-semibold text-emerald-700">Hola, {{ $user->person->first_name ?? $user->name }}</p>
            <h1 class="mt-0.5 text-2xl font-extrabold tracking-tight text-[#001A29] sm:text-3xl">
                Mis entrevistas
            </h1>
            <p class="mt-1 text-xs text-slate-500 sm:text-sm">
                Solo ves las entrevistas y los aspirantes que tienes asignados {{ $fase ? 'en la convocatoria de la ' . $fase->nombre() : 'en las convocatorias en curso' }} (HU-042).
            </p>
        </div>

        {{-- Acceso a Mi formato de entrevista (HU-040): el Psicólogo tiene su propio formato (psicológica), distinto al de los instructores --}}
        {{-- Quien no califica (el Gestor consulta la lista) no tiene formato: no se le muestra el botón --}}
        @php
            $formatoPropio = match (true) {
                \Modules\TalentoHumano\Support\AccesoTH::puede(auth()->user(), 'formato_tecnico') => route('talentohumano.entrevistas.formato'),
                \Modules\TalentoHumano\Support\AccesoTH::puede(auth()->user(), 'formato') => route('talentohumano.formato.edit'),
                default => null,
            };
        @endphp
        @if ($formatoPropio)
            <a href="{{ $formatoPropio }}"
               class="rounded-full bg-[#E9F5E1] px-5 py-2.5 text-xs font-bold text-[#001A29] ring-1 ring-[#62E31D]/40 hover:bg-emerald-100 flex items-center gap-2 transition shadow-sm">
                <i class="fas fa-list-check text-emerald-600"></i>
                <span>Mi formato de entrevista</span>
            </a>
        @endif
    </div>

    {{-- Métricas de entrevistas asignadas (Mockup INS-07) --}}
    <div class="folium-kpi-grid" style="grid-template-columns: repeat(3, minmax(0, 1fr))">
        <div class="folium-kpi-card">
            <div class="folium-kpi-top">
                <span class="folium-kpi-label">Asignadas</span>
                <span class="folium-kpi-icon"><i class="fas fa-calendar-check"></i></span>
            </div>
            <p class="folium-kpi-value">{{ $totalAsignadas }}</p>
            <p class="folium-kpi-meta">Citas programadas</p>
        </div>
        <div class="folium-kpi-card">
            <div class="folium-kpi-top">
                <span class="folium-kpi-label" style="color: var(--color-success-text)">Calificadas</span>
                <span class="folium-kpi-icon" style="background-color: var(--color-success-bg); color: var(--color-success-text)"><i class="fas fa-check"></i></span>
            </div>
            <p class="folium-kpi-value" style="color: var(--color-success-text)">{{ $totalCalificadas }}</p>
            <p class="folium-kpi-meta">Evaluación completada</p>
        </div>
        <div class="folium-kpi-card">
            <div class="folium-kpi-top">
                <span class="folium-kpi-label" style="color: var(--color-warning-text)">Por calificar</span>
                <span class="folium-kpi-icon" style="background-color: var(--color-warning-bg); color: var(--color-warning-text)"><i class="fas fa-hourglass-half"></i></span>
            </div>
            <p class="folium-kpi-value" style="color: var(--color-warning-text)">{{ $totalPorCalificar }}</p>
            <p class="folium-kpi-meta">Pendientes de calificar</p>
        </div>
    </div>

    {{-- Lista de Entrevistas Asignadas (Mockup INS-07) --}}
    <div class="space-y-4">
        @forelse ($entrevistas as $entr)
            {{-- Una tarjeta por aspirante: en la entrevista grupal cada uno se califica por separado (HU-041A esc. 7) --}}
            @foreach ($entr->postulaciones as $aspirante)
            @php
                $persona = $aspirante->person;
                $calificacion = $entr->calificaciones->firstWhere('postulacion_id', $aspirante->id);
                $esCalificada = (bool)$calificacion;

                // Otros evaluadores presentes en la misma entrevista
                $otrosEvaluadores = $entr->evaluadores
                    ->filter(fn ($ev) => $ev->person_id != (auth()->user()->person_id ?? 1))
                    ->map(fn ($ev) => $ev->person->first_name ?? 'Evaluador')
                    ->join(', ');
            @endphp
            <article class="rounded-3xl bg-white p-5 shadow-sm ring-1 {{ $esCalificada ? 'ring-slate-200/70' : 'ring-amber-200 border-l-4 border-l-amber-400' }} hover:shadow-md transition">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-bold uppercase tracking-wider text-slate-400 flex items-center gap-1.5">
                            <i class="fas fa-screwdriver-wrench text-[#001A29]"></i>
                            <span>{{ $entr->tipo === 'psicologica' ? 'Psicológica' : 'Técnica' }} · {{ ucfirst($entr->modalidad) }} · {{ $entr->fecha_hora ? $entr->fecha_hora->locale('es')->isoFormat('ddd D MMM · h:mm a') : 'Fecha por programar' }}</span>
                        </p>
                        <h2 class="mt-1 text-lg font-bold text-slate-900">
                            {{ $aspirante ? $aspirante->nombre_completo : 'Aspirante por definir' }}
                            <span class="text-sm font-normal text-slate-500">· ficha {{ $aspirante->course->code ?? 'N/A' }}</span>
                        </h2>

                        {{-- Cargos a los que aspira --}}
                        <div class="mt-1 flex flex-wrap gap-1.5 text-xs text-slate-600">
                            @if ($aspirante)
                                @foreach ($aspirante->opciones as $op)
                                    <span class="rounded-md bg-slate-50 px-2 py-0.5 text-slate-600 ring-1 ring-slate-200">
                                        {{ $op->cargo_nombre }}
                                    </span>
                                @endforeach
                            @endif
                        </div>

                        {{-- Lugar y otros evaluadores --}}
                        <p class="mt-2 text-xs text-slate-500 flex flex-wrap items-center gap-3">
                            <span><i class="fas fa-location-dot mr-1 text-red-500"></i>{{ $entr->lugar }}</span>
                            @if ($otrosEvaluadores)
                                <span><i class="fas fa-user-group mr-1 text-[#62E31D]"></i>con {{ $otrosEvaluadores }}</span>
                            @endif
                        </p>
                    </div>

                    {{-- Chip de Estado --}}
                    <div>
                        @if ($esCalificada)
                            <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-800 flex items-center gap-1">
                                <i class="fas fa-check-circle"></i> Calificada · {{ (int)$calificacion->puntaje }} pts
                            </span>
                        @else
                            <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800 flex items-center gap-1">
                                <i class="fas fa-clock"></i> Por calificar
                            </span>
                        @endif
                    </div>
                </div>

                {{-- Acciones (Mockup INS-07) --}}
                <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3">
                    @if ($aspirante)
                        <a href="{{ route('talentohumano.postulaciones.show', $aspirante->id) }}"
                           class="rounded-full px-3 py-1.5 text-xs font-semibold text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50 flex items-center gap-1.5 transition">
                            <i class="fas fa-file-pdf text-red-500"></i>
                            <span>Hoja de vida y propuestas</span>
                        </a>

                        <a href="{{ route('talentohumano.entrevistas.calificar', ['entrevista' => $entr->id, 'postulacion' => $aspirante->id]) }}"
                           class="rounded-full {{ $esCalificada ? 'text-[#001A29] ring-1 ring-[#001A29]/30 hover:bg-[#E9F5E1]' : 'bg-[#001A29] text-white hover:bg-[#00131E]' }} px-4 py-1.5 text-xs font-semibold flex items-center gap-1.5 shadow-sm transition">
                            <i class="fas {{ $esCalificada ? 'fa-eye' : 'fa-pen-to-square' }}"></i>
                            <span>{{ $esCalificada ? 'Ver mi calificación' : 'Calificar' }}</span>
                        </a>
                    @endif
                </div>
            </article>
            @endforeach
        @empty
            <div class="rounded-3xl bg-white px-6 py-14 text-center shadow-sm ring-1 ring-slate-200/70">
                <i class="fas fa-calendar-xmark mb-2 block text-3xl text-slate-300"></i>
                <p class="font-semibold text-slate-700">No tiene entrevistas asignadas</p>
                <p class="mt-1 text-xs text-slate-500">
                    Cuando el Gestor de Talento Humano te cite, tus entrevistas aparecerán listadas aquí con su cronograma.
                </p>
            </div>
        @endforelse
    </div>

    {{-- HU-042B esc. 4: procesos terminados, solo mis calificaciones y sin datos de los aspirantes --}}
    @if (($terminadas ?? collect())->isNotEmpty())
        <section class="mt-8 rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200/70">
            <h2 class="font-bold text-base text-[#001A29]">Mis calificaciones de procesos terminados</h2>
            <ul class="mt-3 divide-y divide-slate-100 text-sm">
                @foreach ($terminadas as $calificacion)
                    <li class="flex flex-wrap justify-between gap-2 py-2">
                        <span>Entrevista {{ $calificacion->entrevista?->tipo === 'psicologica' ? 'psicológica' : 'técnica' }} del {{ $calificacion->entrevista?->fecha_hora?->format('d/m/Y') }}</span>
                        <span class="font-semibold text-[#001A29]">{{ (float) $calificacion->puntaje }} / 100</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-talentohumano::layouts.master>
