<x-talentohumano::layouts.instructor title="Panel">
    {{-- Encabezado --}}
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm font-semibold text-emerald-700">Hola, {{ $user->person->first_name ?? $user->full_name }}</p>
            <h1 class="mt-1 text-2xl font-extrabold tracking-tight text-[#001A29] sm:text-3xl">Mi panel</h1>
            <p class="mt-1 text-sm text-slate-600">Este es tu espacio en FOLIUM. Aquí encontrarás las secciones del proceso de Talento Humano que corresponden a tu rol.</p>
        </div>
    </div>

    {{-- Avisos --}}
    @foreach ($avisos ?? [] as [$titulo, $texto, $enlace])
        <a href="{{ $enlace }}" class="mt-6 flex items-start gap-3 rounded-2xl bg-amber-50 p-4 text-sm text-amber-900 shadow-sm ring-1 ring-amber-200 hover:bg-amber-100" role="alert">
            <i class="fas fa-bell mt-0.5" aria-hidden="true"></i>
            <span><strong>{{ $titulo }}</strong><span class="block">{{ $texto }}</span></span>
        </a>
    @endforeach

    @if ($secciones->isEmpty())
        <div class="relative isolate mt-6 overflow-hidden rounded-3xl bg-[#001A29] p-8 text-white sm:p-10">
            <div class="absolute inset-0 -z-10" style="background-image: radial-gradient(rgba(255,255,255,.08) 1px, transparent 1px); background-size: 22px 22px" aria-hidden="true"></div>
            <i class="fas fa-seedling absolute -bottom-6 -right-2 -z-10 text-[9rem] text-white/5" aria-hidden="true"></i>
            <span class="grid h-14 w-14 place-items-center rounded-2xl bg-white/10 text-2xl text-[#62E31D] ring-1 ring-white/20">
                <i class="fas fa-user-lock" aria-hidden="true"></i>
            </span>
            <h2 class="mt-5 text-xl font-extrabold sm:text-2xl">Aún no tienes un rol en Talento Humano</h2>
            <p class="mt-2 max-w-xl text-emerald-50/85">
                Para usar FOLIUM, solicita al instructor líder de SENA Empresa que te asigne un rol en la aplicación Talento Humano.
            </p>
            <a href="{{ route('talentohumano.index') }}" class="mt-6 inline-flex items-center gap-2 rounded-full bg-[#62E31D] px-4 py-2 text-sm font-semibold text-[#00131E] hover:bg-emerald-300">
                <i class="fas fa-arrow-left" aria-hidden="true"></i> Volver a la presentación
            </a>
        </div>
    @else
        {{-- Actas por firmar (HU-057C) --}}
        @if ($actasPorFirmar)
            <a href="{{ route('talentohumano.actas-firma.index') }}" class="mt-6 flex items-start gap-3 rounded-2xl bg-amber-50 p-4 text-sm text-amber-900 shadow-sm ring-1 ring-amber-200 hover:bg-amber-100" role="alert">
                <i class="fas fa-file-signature mt-0.5" aria-hidden="true"></i>
                <span><strong>Actas de recibimiento por firmar ({{ $actasPorFirmar }})</strong><span class="block">Firma como instructor del área del cargo.</span></span>
            </a>
        @endif

        {{-- Cargos de la fase que acompaña como instructor técnico --}}
        <section class="mt-6 rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200/70" aria-labelledby="titulo-mis-cargos">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="titulo-mis-cargos" class="font-bold text-[#001A29]">
                    <i class="fas fa-briefcase mr-2 text-emerald-600" aria-hidden="true"></i>Mis cargos @if ($fase) en la Fase {{ $fase->numero }} @endif
                </h2>
                <span class="rounded-full bg-[#E9F5E1] px-2.5 py-0.5 text-xs font-semibold text-[#001A29]">{{ ($misCargos ?? collect())->count() }}</span>
            </div>
            @if (($misCargos ?? collect())->isEmpty())
                <p class="mt-3 text-sm text-slate-500">
                    Aún no tienes cargos vinculados en esta fase. El Administrador los vincula en Designaciones según los cargos que se activen.
                </p>
            @else
                <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($misCargos as $cargoActivado)
                        <div class="flex items-start gap-3 rounded-2xl p-3 ring-1 ring-slate-200">
                            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-[#E9F5E1] text-[#001A29]"><i class="fas fa-user-gear" aria-hidden="true"></i></span>
                            <div class="min-w-0">
                                <p class="font-semibold text-slate-800">{{ $cargoActivado->cargo?->nombre }}</p>
                                <p class="text-xs text-slate-500">
                                    {{ $cargoActivado->cargo?->area?->nombre ?? $cargoActivado->cargo?->nivel }}
                                    · {{ $cargoActivado->numero_aprendices }} {{ $cargoActivado->numero_aprendices === 1 ? 'cupo' : 'cupos' }}
                                </p>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Indicadores de mis entrevistas --}}
        <dl class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([
                ['Aspirantes asignados', $asignados, 'fa-users', 'en tus entrevistas', 'bg-[#001A29] text-[#62E31D]'],
                ['Por calificar', $porCalificar, 'fa-hourglass-half', $porCalificar ? 'esperan tu calificación' : 'estás al día', $porCalificar ? 'bg-amber-50 text-amber-600' : 'bg-slate-100 text-slate-400'],
                ['Calificados', $calificados, 'fa-circle-check', $avance . ' % de avance', 'bg-emerald-50 text-emerald-600'],
                ['Mi formato', $formatoPreguntas . ' preguntas', 'fa-list-check', $formatoPuntaje . ' puntos en total', 'bg-[#E9F5E1] text-[#001A29]'],
            ] as [$titulo, $valor, $icono, $detalle, $colorIcono])
                <div class="flex items-center gap-4 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70">
                    <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl {{ $colorIcono }}">
                        <i class="fas {{ $icono }}" aria-hidden="true"></i>
                    </span>
                    <div class="min-w-0">
                        <dt class="truncate text-xs font-semibold text-slate-500">{{ $titulo }}</dt>
                        <dd class="text-lg font-extrabold text-[#001A29]">{{ $valor }}</dd>
                        <p class="truncate text-xs text-slate-500">{{ $detalle }}</p>
                    </div>
                </div>
            @endforeach
        </dl>

        <div class="mt-6 grid gap-4 xl:grid-cols-3">
            {{-- Mis entrevistas (HU-041A, HU-042B) --}}
            <div class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200/70 xl:col-span-2">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-bold text-[#001A29]"><i class="fas fa-comments mr-2 text-emerald-600" aria-hidden="true"></i>Mis entrevistas</h2>
                    <a href="{{ route('talentohumano.entrevistas.index') }}" class="text-xs font-semibold text-emerald-700 hover:underline">Ver todas</a>
                </div>

                @if ($asignados)
                    <div class="mt-3 flex h-2 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-valuenow="{{ $avance }}" aria-valuemin="0" aria-valuemax="100" aria-label="Avance de calificación">
                        <span class="h-full bg-[#62E31D]" style="width: {{ $avance }}%"></span>
                    </div>
                    <p class="mt-1.5 text-xs text-slate-500">Has calificado {{ $calificados }} de {{ $asignados }} aspirantes.</p>
                @endif

                <ul class="mt-4 space-y-2">
                    @forelse ($proximas as $item)
                        @php $e = $item['entrevista']; @endphp
                        <li>
                            <a href="{{ $item['url'] }}" class="flex flex-wrap items-center gap-4 rounded-2xl bg-[#E9F5E1]/50 px-4 py-3 text-sm transition hover:bg-[#E9F5E1]">
                                <span class="grid w-14 shrink-0 place-items-center rounded-xl bg-white py-1.5 text-center ring-1 ring-slate-200">
                                    <span class="text-[10px] font-bold uppercase text-emerald-700">{{ $e->fecha_hora?->translatedFormat('M') ?? '—' }}</span>
                                    <span class="text-lg font-extrabold leading-none text-[#001A29]">{{ $e->fecha_hora?->format('d') ?? '' }}</span>
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold text-slate-800">
                                        Entrevista {{ $e->tipo === 'psicologica' ? 'psicológica' : 'técnica' }}
                                        <span class="font-normal text-slate-500">· {{ $item['aspirantes'] }} {{ $item['aspirantes'] === 1 ? 'aspirante' : 'aspirantes' }}</span>
                                    </span>
                                    <span class="block truncate text-xs text-slate-500">
                                        <i class="far fa-clock mr-1" aria-hidden="true"></i>{{ $e->fecha_hora?->format('h:i a') ?? 'Sin hora' }}
                                        @if ($e->modalidad) · {{ ucfirst($e->modalidad) }} @endif
                                        @if ($e->lugar) · {{ $e->lugar }} @endif
                                    </span>
                                </span>
                                <span class="text-xs font-semibold text-slate-500">{{ $item['calificados'] }}/{{ $item['aspirantes'] }} calificados</span>
                                @if ($item['pendiente'])
                                    <span class="rounded-full bg-[#001A29] px-3 py-1 text-xs font-semibold text-white">Calificar</span>
                                @else
                                    <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-800">Calificada</span>
                                @endif
                            </a>
                        </li>
                    @empty
                        <li class="flex items-center gap-3 rounded-2xl border border-dashed border-slate-200 px-4 py-5 text-sm text-slate-500">
                            <i class="fas fa-calendar-xmark text-slate-400" aria-hidden="true"></i> No tiene entrevistas asignadas.
                        </li>
                    @endforelse
                </ul>
            </div>

            <div class="space-y-4">
                {{-- Mi formato de entrevista técnica (HU-040A, HU-040B) --}}
                @if (Route::has('talentohumano.entrevistas.formato') && \Modules\TalentoHumano\Support\AccesoTH::puede($user, 'formato_tecnico'))
                    <div class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="font-bold text-[#001A29]"><i class="fas fa-list-check mr-2 text-emerald-600" aria-hidden="true"></i>Mi formato de entrevista</h2>
                        @if ($formato && $formatoPreguntas)
                            <p class="mt-3 text-sm text-slate-600">Versión {{ $formato->version }} · {{ $formatoPreguntas }} preguntas · {{ $formatoPuntaje }} puntos.</p>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ $formatoUsado ? 'Ya tiene calificaciones: si lo editas se crea una nueva versión.' : 'Aún no lo has usado en ninguna calificación.' }}
                            </p>
                        @else
                            <p class="mt-3 text-sm text-slate-600">Aún no has armado tus preguntas. Puedes empezar con los ítems base de la entrevista técnica.</p>
                        @endif
                        <a href="{{ route('talentohumano.entrevistas.formato') }}" class="mt-4 inline-flex items-center gap-2 rounded-full bg-[#001A29] px-4 py-2 text-xs font-semibold text-white hover:bg-[#00131E]">
                            <i class="fas fa-pen" aria-hidden="true"></i> {{ $formato && $formatoPreguntas ? 'Revisar mi formato' : 'Armar mi formato' }}
                        </a>
                    </div>
                @endif

                {{-- Comité de reubicación (HU-037C): solo consulta --}}
                @if (!is_null($comite))
                    <a href="{{ route('talentohumano.seleccion.reubicaciones') }}" class="block rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200/70 transition hover:ring-[#62E31D]">
                        <div class="flex items-baseline justify-between gap-3">
                            <h2 class="font-bold text-[#001A29]"><i class="fas fa-arrows-rotate mr-2 text-emerald-600" aria-hidden="true"></i>Comité de reubicación</h2>
                            <span class="text-2xl font-extrabold text-[#001A29]">{{ $comite }}</span>
                        </div>
                        <p class="mt-2 text-sm text-slate-600">
                            {{ $comite ? 'Casos de aprendices sin cargo en sus 3 opciones para revisar en el comité.' : 'No hay aprendices pendientes de reubicación.' }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500">Consultas el caso; la decisión la registra el Instructor Líder.</p>
                    </a>
                @endif
            </div>
        </div>

        {{-- Consultas del proceso (solo lectura) --}}
        @if ($consultas->isNotEmpty())
            <h2 class="mt-8 text-[11px] font-bold uppercase tracking-[.18em] text-slate-400">Consulta</h2>
            <ul class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($consultas as $seccion)
                    <li>
                        <a href="{{ $seccion['url'] }}" class="group flex h-full items-center gap-4 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70 transition hover:ring-[#62E31D]">
                            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-[#001A29] text-[#62E31D]">
                                <i class="fas {{ $seccion['icono'] }}" aria-hidden="true"></i>
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-sm font-bold text-slate-800 group-hover:text-[#001A29]">{{ $seccion['titulo'] }}</p>
                                    <span class="shrink-0 rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">Entrar</span>
                                </div>
                                <p class="mt-0.5 text-xs text-slate-500">{{ $seccion['texto'] }}</p>
                            </div>
                        </a>
                    @else
                        <div class="flex h-full items-center gap-4 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70">
                            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-400">
                                <i class="fas {{ $seccion['icono'] }}" aria-hidden="true"></i>
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-sm font-bold text-slate-800">{{ $seccion['titulo'] }}</p>
                                    <span class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-500">Próximamente</span>
                                </div>
                                <p class="mt-0.5 text-xs text-slate-500">{{ $seccion['texto'] }}</p>
                            </div>
                        </div>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif

    <p class="mt-10 text-center text-sm text-slate-500">
        <a href="{{ route('talentohumano.index') }}" class="font-semibold text-[#001A29] hover:underline">
            <i class="fas fa-seedling mr-1" aria-hidden="true"></i> Ver la presentación de FOLIUM
        </a>
    </p>
</x-talentohumano::layouts.instructor>
