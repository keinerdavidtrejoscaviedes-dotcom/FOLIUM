@props(['activo' => 'tablero'])
{{-- Menú lateral del submódulo Instructor Líder de TH: lo usan sus pantallas y las del proceso que el Líder ejerce (hojas de vida, entrevistas, fichas y cargos de la fase). --}}
@php
    $secciones = \Modules\TalentoHumano\Http\Controllers\InstructorLiderController::SECCIONES;
    $grupos = [
        'Proceso' => ['aprobaciones', 'supervision'],
        'Gestión' => ['fases', 'asignaciones', 'catalogo', 'parametros', 'unidades', 'programas', 'designaciones', 'plantillas'],
        'Sistema' => ['alertas', 'auditoria'],
    ];
    $esAdministrador = \Modules\TalentoHumano\Support\AccesoTH::esAdministrador(auth()->user());
    $sinLeer = $esAdministrador ? \Modules\TalentoHumano\Entities\Alerta::sinLeer()->count() : 0;
    $designaciones = \Modules\TalentoHumano\Support\AccesoTH::designaciones(auth()->user());
    $funciones = array_keys(array_filter([
        'Administrador' => $esAdministrador,
        'Líder de la estrategia' => in_array('lider_estrategia', $designaciones),
        'Instructor de TH' => in_array('instructor_th', $designaciones),
    ]));
    // Funciones del proceso que la Líder ejerce fuera del submódulo (HU-024B, HU-040 a HU-042, HU-017C, HU-019D)
    $usuario = auth()->user();
    $faseActual = \Modules\TalentoHumano\Entities\Fase::actual();
    $suple = $faseActual && \Modules\TalentoHumano\Support\AccesoTH::supleAlGestor($usuario);
    $trabajo = array_filter([
        \Modules\TalentoHumano\Support\AccesoTH::puede($usuario, 'postulaciones') ? ['Hojas de vida', 'fa-file-lines', route('talentohumano.postulaciones.index'), 'talentohumano.postulaciones.*'] : null,
        \Modules\TalentoHumano\Support\AccesoTH::puede($usuario, 'formato_tecnico') ? ['Mis entrevistas', 'fa-comments', route('talentohumano.entrevistas.index'), 'talentohumano.entrevistas.*'] : null,
        $suple ? ['Fichas de la fase', 'fa-users-rectangle', route('talentohumano.fases.fichas.index', $faseActual->id), 'talentohumano.fases.fichas.*'] : null,
        $suple ? ['Cargos de la fase', 'fa-briefcase', route('talentohumano.fases.cargos.edit', $faseActual->id), 'talentohumano.fases.cargos.*'] : null,
    ]);
    $enlace = fn (bool $actual) => $actual
        ? 'bg-[#001A29] text-white shadow-md shadow-[#001A29]/20'
        : 'text-slate-600 hover:bg-[#E9F5E1] hover:text-[#001A29]';
@endphp

        <aside class="mb-6 lg:mb-0">
            <div class="lg:sticky lg:top-6">
                <div class="rounded-3xl bg-[#001A29] p-5 text-white">
                    <p class="text-xs font-semibold uppercase tracking-[.18em] text-[#62E31D]">Submódulo</p>
                    <p class="mt-1 text-lg font-extrabold leading-tight">Instructor Líder de TH</p>
                    <div class="mt-3 flex flex-wrap gap-1.5">
                        @foreach ($funciones as $funcion)
                            <span class="rounded-full bg-white/10 px-2.5 py-0.5 text-[11px] font-semibold ring-1 ring-white/20">{{ $funcion }}</span>
                        @endforeach
                    </div>
                </div>

                <nav aria-label="Secciones del submódulo" class="-mx-4 mt-3 flex gap-1.5 overflow-x-auto px-4 pb-1 lg:mx-0 lg:mt-4 lg:block lg:space-y-5 lg:overflow-visible lg:px-0">
                    <a href="{{ route('talentohumano.lider.tablero') }}" @if ($activo === 'tablero') aria-current="page" @endif
                       class="flex shrink-0 items-center gap-3 rounded-2xl px-4 py-2.5 text-sm font-semibold transition {{ $enlace($activo === 'tablero') }}">
                        <i class="fas fa-gauge-high w-4 text-center" aria-hidden="true"></i> Tablero de la fase
                    </a>

                    @foreach ($grupos as $grupo => $claves)
                        <div class="contents lg:block">
                            <p class="hidden px-4 pb-1.5 text-[11px] font-bold uppercase tracking-[.18em] text-slate-400 lg:block">{{ $grupo }}</p>
                            <div class="contents lg:block lg:space-y-1">
                                @foreach ($claves as $clave)
                                    @continue(!empty($secciones[$clave]['solo_admin']) && !$esAdministrador)
                                    <a href="{{ \Modules\TalentoHumano\Http\Controllers\InstructorLiderController::url($clave) }}" @if ($activo === $clave) aria-current="page" @endif
                                       class="flex shrink-0 items-center gap-3 rounded-2xl px-4 py-2.5 text-sm font-semibold transition {{ $enlace($activo === $clave) }}">
                                        <i class="fas {{ $secciones[$clave]['icono'] }} w-4 text-center" aria-hidden="true"></i> {{ $secciones[$clave]['titulo'] }}
                                        @if ($clave === 'alertas' && $sinLeer)
                                            <span class="ml-auto rounded-full bg-red-500 px-2 py-0.5 text-[11px] font-bold text-white" aria-label="{{ $sinLeer }} sin leer">{{ $sinLeer }}</span>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endforeach

                    @if ($trabajo)
                        <div class="contents lg:block">
                            <p class="hidden px-4 pb-1.5 text-[11px] font-bold uppercase tracking-[.18em] text-slate-400 lg:block">Mi trabajo</p>
                            <div class="contents lg:block lg:space-y-1">
                                @foreach ($trabajo as [$texto, $icono, $url, $patron])
                                    <a href="{{ $url }}" @if (request()->routeIs($patron)) aria-current="page" @endif class="flex shrink-0 items-center gap-3 rounded-2xl px-4 py-2.5 text-sm font-semibold transition {{ $enlace(request()->routeIs($patron)) }}">
                                        <i class="fas {{ $icono }} w-4 text-center" aria-hidden="true"></i> {{ $texto }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </nav>
            </div>
        </aside>
