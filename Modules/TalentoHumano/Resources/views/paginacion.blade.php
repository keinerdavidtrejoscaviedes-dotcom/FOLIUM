{{-- Paginación en español con el estilo del módulo: «Mostrando 1–10 de 107» y los números de página. --}}
@if ($paginator->hasPages())
    @php
        $base = 'inline-flex h-9 min-w-9 items-center justify-center whitespace-nowrap rounded-xl px-3 text-sm font-semibold transition';
    @endphp
    <nav role="navigation" aria-label="Paginación" class="flex flex-wrap items-center justify-between gap-3 text-sm text-slate-500">
        <p>Mostrando {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} de {{ $paginator->total() }} {{ $etiqueta ?? 'cargos' }}</p>
        <div class="flex flex-wrap items-center gap-1">
            @if ($paginator->onFirstPage())
                <span class="{{ $base }} text-slate-300" aria-disabled="true"><i class="fas fa-chevron-left mr-1" aria-hidden="true"></i>Anterior</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $base }} text-[#001A29] hover:bg-[#E9F5E1]"><i class="fas fa-chevron-left mr-1" aria-hidden="true"></i>Anterior</a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="{{ $base }} text-slate-400">{{ $element }}</span>
                @elseif (is_array($element))
                    @foreach ($element as $pagina => $url)
                        @if ($pagina == $paginator->currentPage())
                            <span aria-current="page" class="{{ $base }} bg-[#001A29] text-white">{{ $pagina }}</span>
                        @else
                            <a href="{{ $url }}" aria-label="Ir a la página {{ $pagina }}" class="{{ $base }} text-[#001A29] hover:bg-[#E9F5E1]">{{ $pagina }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $base }} text-[#001A29] hover:bg-[#E9F5E1]">Siguiente<i class="fas fa-chevron-right ml-1" aria-hidden="true"></i></a>
            @else
                <span class="{{ $base }} text-slate-300" aria-disabled="true">Siguiente<i class="fas fa-chevron-right ml-1" aria-hidden="true"></i></span>
            @endif
        </div>
    </nav>
@endif
