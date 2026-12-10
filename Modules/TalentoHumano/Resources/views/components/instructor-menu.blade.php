@php
    // Menú lateral fijo del Instructor (técnico y/o de Talento Humano): mismo estilo del submódulo del Instructor Líder, con las secciones de su rol
    $usuario = auth()->user();
    $grupos = \Modules\TalentoHumano\Support\PanelInstructor::secciones($usuario);
    $etiquetas = \Modules\TalentoHumano\Support\PanelInstructor::etiquetas($usuario);
    $actasPorFirmar = \Modules\TalentoHumano\Support\ActaRecibimiento::sinMiFirma($usuario->person_id)->count();
    $enlace = fn (bool $actual) => $actual
        ? 'bg-[#001A29] text-white shadow-md shadow-[#001A29]/20'
        : 'text-slate-600 hover:bg-[#E9F5E1] hover:text-[#001A29]';
    $enPanel = request()->routeIs('talentohumano.panel');
    // Sección activa: la de dirección más larga que coincide con la página actual (así «Mi formato» no marca también «Mis entrevistas»)
    $urlActiva = $enPanel ? null : collect($grupos)->flatten(1)->pluck('url')
        ->filter(fn ($u) => \Illuminate\Support\Str::startsWith(url()->current(), rtrim(strtok($u, '?'), '/')))
        ->sortByDesc(fn ($u) => strlen($u))->first();
@endphp

<div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:grid lg:grid-cols-[250px_minmax(0,1fr)] lg:gap-8 lg:py-8">
    {{-- Menú del instructor técnico --}}
    <aside class="mb-6 lg:mb-0">
        <div class="lg:sticky lg:top-6">
            <div class="rounded-3xl bg-[#001A29] p-5 text-white">
                <p class="text-xs font-semibold uppercase tracking-[.18em] text-[#62E31D]">Talento Humano</p>
                <p class="mt-1 text-lg font-extrabold leading-tight">{{ \Modules\TalentoHumano\Support\PanelInstructor::titulo($usuario) }}</p>
                <div class="mt-3 flex flex-wrap gap-1.5">
                    @foreach ($etiquetas as $etiqueta)
                        <span class="rounded-full bg-white/10 px-2.5 py-0.5 text-[11px] font-semibold ring-1 ring-white/20">{{ $etiqueta }}</span>
                    @endforeach
                </div>
            </div>

            <nav aria-label="Secciones del instructor" class="-mx-4 mt-3 flex gap-1.5 overflow-x-auto px-4 pb-1 lg:mx-0 lg:mt-4 lg:block lg:space-y-5 lg:overflow-visible lg:px-0">
                <a href="{{ route('talentohumano.panel') }}" @if ($enPanel) aria-current="page" @endif
                   class="flex shrink-0 items-center gap-3 rounded-2xl px-4 py-2.5 text-sm font-semibold transition {{ $enlace($enPanel) }}">
                    <i class="fas fa-gauge-high w-4 text-center" aria-hidden="true"></i> Mi panel
                </a>

                @foreach ($grupos as $grupo => $secciones)
                    <div class="contents lg:block">
                        <p class="hidden px-4 pb-1.5 text-[11px] font-bold uppercase tracking-[.18em] text-slate-400 lg:block">{{ $grupo }}</p>
                        <div class="contents lg:block lg:space-y-1">
                            @foreach ($secciones as $seccion)
                                @php $actual = $urlActiva === $seccion['url']; @endphp
                                <a href="{{ $seccion['url'] }}" @if ($actual) aria-current="page" @endif
                                   class="flex shrink-0 items-center gap-3 rounded-2xl px-4 py-2.5 text-sm font-semibold transition {{ $enlace($actual) }}">
                                    <i class="fas {{ $seccion['icono'] }} w-4 text-center" aria-hidden="true"></i> {{ $seccion['titulo'] }}
                                    @if (($seccion['contador'] ?? null) === 'actas' && $actasPorFirmar)
                                        <span class="ml-auto rounded-full bg-amber-500 px-2 py-0.5 text-[11px] font-bold text-white" aria-label="{{ $actasPorFirmar }} por firmar">{{ $actasPorFirmar }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </nav>
        </div>
    </aside>

    <section class="min-w-0">
        {{ $slot }}
    </section>
</div>
