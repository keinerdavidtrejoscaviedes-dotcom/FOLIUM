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
<style>
    /* Menú lateral ajustable (solo escritorio): se estira o se encoge arrastrando su borde, sin llegar a ocultarse. */
    .th-asa { display: none; }
    @media (min-width: 1024px) {
        /* Ocupa todo el ancho de la pantalla: el menú queda pegado a la izquierda y el contenido aprovecha el resto. */
        #th-shell { grid-template-columns: var(--th-ancho, 250px) minmax(0, 1fr) !important; max-width: none !important; margin-left: 0 !important; margin-right: 0 !important; padding-left: 1.5rem; padding-right: 2rem; }
        #th-shell > aside { position: relative; }
        .th-asa { display: block; position: absolute; top: 0; bottom: 0; right: -20px; width: 14px; cursor: col-resize; z-index: 5; touch-action: none; }
        .th-asa::after { content: ''; position: absolute; top: 160px; left: 5px; width: 4px; height: 56px; border-radius: 4px; background: #CBD5E1; transition: background .15s, height .15s; }
        .th-asa:hover::after, .th-asa:focus-visible::after, .th-arrastrando .th-asa::after { background: #001A29; height: 80px; }
        .th-arrastrando, .th-arrastrando * { cursor: col-resize !important; user-select: none !important; }
    }
</style>

<div id="th-shell" class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:grid lg:grid-cols-[250px_minmax(0,1fr)] lg:gap-8 lg:py-8">
    {{-- Menú del rol --}}
    <aside class="mb-6 lg:mb-0">
        <div class="th-asa" id="th-asa" role="separator" aria-orientation="vertical" tabindex="0"
             aria-label="Cambiar el ancho del menú lateral (flechas izquierda y derecha; doble clic para restablecer)"></div>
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

                {{-- Información de la fase en uso: acordeón al final del menú. Abierto cuando se está dentro de la fase; si no, plegado
                     (o como lo dejó la persona, guardado en el navegador). --}}
                @if ($fase)
                    @php $faseAbierta = $enResumenFase || $pasoActivo !== false; @endphp
                    <details id="menu-fase-{{ $fase->id }}" data-menu-fase @if ($faseAbierta) open data-en-fase @endif
                             class="group shrink-0 rounded-2xl lg:border-t lg:border-slate-200 lg:pt-4">
                        <summary class="flex cursor-pointer list-none items-center gap-3 rounded-2xl px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-[#E9F5E1] hover:text-[#001A29] [&::-webkit-details-marker]:hidden">
                            <i class="fas fa-layer-group w-4 text-center text-[#001A29]" aria-hidden="true"></i>
                            <span class="flex-1 whitespace-nowrap lg:whitespace-normal">Fase {{ $fase->numero }}</span>
                            <i class="fas fa-chevron-down text-[11px] text-slate-400 transition-transform group-open:rotate-180" aria-hidden="true"></i>
                        </summary>
                        <div class="mt-1 flex gap-1.5 lg:mt-1 lg:block lg:space-y-1 lg:border-l lg:border-slate-200 lg:pl-2">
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
                    </details>
                @endif
            </nav>
        </div>
    </aside>

    <section class="min-w-0">
        {{ $slot }}
    </section>
</div>

<script>
    // Menú lateral: ancho ajustable entre 200 y 420 px (se guarda en el navegador) y acordeón de la fase.
    (function () {
        function leer(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
        function guardar(k, v) { try { localStorage.setItem(k, v); } catch (e) { } }

        var shell = document.getElementById('th-shell'), asa = document.getElementById('th-asa');
        if (shell && asa) {
            var MIN = 200, MAX = 420, BASE = 250, ancho = BASE;
            var aplicar = function (px) { ancho = Math.max(MIN, Math.min(MAX, Math.round(px))); shell.style.setProperty('--th-ancho', ancho + 'px'); };
            aplicar(parseInt(leer('th-menu-ancho'), 10) || BASE);
            var x0 = 0, w0 = 0, activo = false;
            asa.addEventListener('pointerdown', function (e) { activo = true; x0 = e.clientX; w0 = ancho; asa.setPointerCapture(e.pointerId); document.body.classList.add('th-arrastrando'); e.preventDefault(); });
            asa.addEventListener('pointermove', function (e) { if (activo) aplicar(w0 + (e.clientX - x0)); });
            var soltar = function () { if (!activo) return; activo = false; document.body.classList.remove('th-arrastrando'); guardar('th-menu-ancho', ancho); };
            asa.addEventListener('pointerup', soltar);
            asa.addEventListener('pointercancel', soltar);
            asa.addEventListener('dblclick', function () { aplicar(BASE); guardar('th-menu-ancho', ancho); });
            asa.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowLeft') aplicar(ancho - 16); else if (e.key === 'ArrowRight') aplicar(ancho + 16); else if (e.key === 'Home') aplicar(BASE); else return;
                guardar('th-menu-ancho', ancho); e.preventDefault();
            });
        }

        var menu = document.querySelector('[data-menu-fase]');
        if (menu) {
            if (!menu.hasAttribute('data-en-fase') && leer('th-menu-fase-abierto') === '1') menu.open = true;
            menu.addEventListener('toggle', function () { if (!menu.hasAttribute('data-en-fase')) guardar('th-menu-fase-abierto', menu.open ? '1' : '0'); });
        }
    })();
</script>
@endif
