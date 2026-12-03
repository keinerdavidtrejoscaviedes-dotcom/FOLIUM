@php
    // Menú lateral fijo del Gestor de TH, el Psicólogo y el Instructor: el mismo diseño del submódulo del Instructor Líder,
    // con las secciones de su rol. Se mantiene en todas las páginas de sus secciones (ver layouts.master).
    $usuario = auth()->user();
    $rol = \Modules\TalentoHumano\Support\AccesoTH::rolMenuLateral($usuario);
    $nombreMenu = \Modules\TalentoHumano\Support\AccesoTH::ROLES_MENU_LATERAL[$rol] ?? 'Talento Humano';
    $etiquetas = \Modules\TalentoHumano\Http\Controllers\TalentoHumanoController::etiquetasDe($usuario);
    $enlace = fn (bool $actual) => $actual
        ? 'bg-[#001A29] text-white shadow-md shadow-[#001A29]/20'
        : 'text-slate-600 hover:bg-[#E9F5E1] hover:text-[#001A29]';
    $enPanel = request()->routeIs('talentohumano.panel');

    // Gestor de TH: pasos de la fase que está consultando o, fuera de una fase, de la fase actual (RF-002)
    $fase = null;
    $pasos = [];
    if (\Modules\TalentoHumano\Support\AccesoTH::puede($usuario, 'activacion')) {
        $parametro = request()->route('fase');
        $faseId = is_object($parametro) ? $parametro->id : (is_numeric($parametro) ? (int) $parametro : \Modules\TalentoHumano\Entities\Fase::actual()?->id);
        $fase = $faseId ? \Illuminate\Support\Facades\DB::table('th_fases')->whereNull('deleted_at')->find($faseId) : null;
        if ($fase) {
            $pasos = \Modules\TalentoHumano\Support\PasosFase::de($fase->id, app(\Modules\TalentoHumano\Services\FaseService::class)->resumen($fase->id));
        }
    }
    $enResumenFase = $fase && request()->routeIs('talentohumano.fases.show');
    $pasoActivo = collect($pasos)->search(fn ($paso) => request()->routeIs($paso['rutas']));

    // Secciones del rol (las mismas tarjetas del panel), sin repetir destinos: «Fases» y «Convocatoria y cronograma» van
    // a la misma página. Una sección está activa en su página principal y en sus páginas internas (mismo prefijo de ruta),
    // salvo cuando la página es un paso de la fase, que se marca en su grupo.
    $secciones = \Modules\TalentoHumano\Http\Controllers\TalentoHumanoController::seccionesDe($usuario)->unique('ruta');
    $activa = fn (array $seccion) => isset($seccion['ruta']) && $pasoActivo === false && !$enResumenFase
        && request()->routeIs(\Illuminate\Support\Str::beforeLast($seccion['ruta'], '.') . '.*');
@endphp

{{-- El instructor técnico tiene su propio menú, con las secciones de su rol (ver instructor-menu) --}}
@if ($rol === 'instructor')
    <x-talentohumano::instructor-menu>
        {{ $slot }}
    </x-talentohumano::instructor-menu>
@else
<div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:grid lg:grid-cols-[250px_minmax(0,1fr)] lg:gap-8 lg:py-8">
    {{-- Menú del rol --}}
    <aside class="mb-6 lg:mb-0">
        <div class="lg:sticky lg:top-6">
            <div class="rounded-3xl bg-[#001A29] p-5 text-white">
                <p class="text-xs font-semibold uppercase tracking-[.18em] text-[#62E31D]">Mi espacio</p>
                <p class="mt-1 text-lg font-extrabold leading-tight">{{ $nombreMenu }}</p>
                <div class="mt-3 flex flex-wrap gap-1.5">
                    @foreach ($etiquetas as $etiqueta)
                        <span class="rounded-full bg-white/10 px-2.5 py-0.5 text-[11px] font-semibold ring-1 ring-white/20">{{ $etiqueta }}</span>
                    @endforeach
                </div>
            </div>

            <nav aria-label="Secciones de Talento Humano" class="-mx-4 mt-3 flex gap-1.5 overflow-x-auto px-4 pb-1 lg:mx-0 lg:mt-4 lg:block lg:space-y-5 lg:overflow-visible lg:px-0">
                <a href="{{ route('talentohumano.panel') }}" @if ($enPanel) aria-current="page" @endif
                   class="flex shrink-0 items-center gap-3 rounded-2xl px-4 py-2.5 text-sm font-semibold transition {{ $enlace($enPanel) }}">
                    <i class="fas fa-gauge-high w-4 text-center" aria-hidden="true"></i> Mi panel
                </a>

                @if ($fase)
                    <div class="contents lg:block">
                        <p class="hidden px-4 pb-1.5 text-[11px] font-bold uppercase tracking-[.18em] text-slate-400 lg:block">Fase {{ $fase->numero }}</p>
                        <div class="contents lg:block lg:space-y-1">
                            <a href="{{ route('talentohumano.fases.show', $fase->id) }}" @if ($enResumenFase) aria-current="page" @endif
                               class="flex shrink-0 items-center gap-3 rounded-2xl px-4 py-2.5 text-sm font-semibold transition {{ $enlace($enResumenFase) }}">
                                <i class="fas fa-list-ol w-4 text-center" aria-hidden="true"></i> Resumen de la fase
                            </a>
                            @foreach ($pasos as $i => $paso)
                                @if ($paso['bloqueo'])
                                    <span title="{{ $paso['bloqueo'] }}"
                                          class="flex shrink-0 cursor-not-allowed items-center gap-3 rounded-2xl px-4 py-2 text-sm font-semibold text-slate-400">
                                        <i class="fas {{ $paso['icono'] }} w-4 text-center" aria-hidden="true"></i>
                                        <span class="min-w-0 flex-1 truncate lg:whitespace-normal">{{ $paso['titulo'] }}</span>
                                        <i class="fas fa-lock text-[11px]" aria-hidden="true"></i>
                                        <span class="sr-only">(bloqueado: {{ $paso['bloqueo'] }})</span>
                                    </span>
                                @else
                                    <a href="{{ $paso['ruta'] }}" @if ($pasoActivo === $i) aria-current="page" @endif
                                       class="flex shrink-0 items-center gap-3 rounded-2xl px-4 py-2 text-sm font-semibold transition {{ $enlace($pasoActivo === $i) }}">
                                        <i class="fas {{ $paso['icono'] }} w-4 text-center" aria-hidden="true"></i>
                                        <span class="min-w-0 flex-1 lg:whitespace-normal">{{ $paso['titulo'] }}</span>
                                        @if ($paso['completo'])
                                            <i @class(['fas fa-circle-check text-[13px]', 'text-[#62E31D]' => $pasoActivo === $i, 'text-emerald-500' => $pasoActivo !== $i]) aria-hidden="true"></i>
                                            <span class="sr-only">(completo)</span>
                                        @endif
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($secciones->isNotEmpty())
                    <div class="contents lg:block">
                        <p class="hidden px-4 pb-1.5 text-[11px] font-bold uppercase tracking-[.18em] text-slate-400 lg:block">Mi trabajo</p>
                        <div class="contents lg:block lg:space-y-1">
                            @foreach ($secciones as $seccion)
                                @if (isset($seccion['ruta']) && Route::has($seccion['ruta']))
                                    <a href="{{ route($seccion['ruta']) }}" @if ($activa($seccion)) aria-current="page" @endif
                                       class="flex shrink-0 items-center gap-3 rounded-2xl px-4 py-2.5 text-sm font-semibold transition {{ $enlace($activa($seccion)) }}">
                                        <i class="fas {{ $seccion['icono'] }} w-4 text-center" aria-hidden="true"></i> {{ $seccion['titulo'] }}
                                    </a>
                                @else
                                    <span class="flex shrink-0 cursor-default items-center gap-3 rounded-2xl px-4 py-2.5 text-sm font-semibold text-slate-400">
                                        <i class="fas {{ $seccion['icono'] }} w-4 text-center" aria-hidden="true"></i> {{ $seccion['titulo'] }}
                                        <span class="ml-auto rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-500">Pronto</span>
                                    </span>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endif
            </nav>
        </div>
    </aside>

    <section class="min-w-0">
        {{ $slot }}
    </section>
</div>
@endif
