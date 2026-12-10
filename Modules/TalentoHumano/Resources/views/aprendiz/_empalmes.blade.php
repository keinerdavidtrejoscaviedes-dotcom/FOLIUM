{{-- Selector de empalme para quien participa en más de uno --}}
@if ($p->empalmes->count() > 1)
    <nav class="mb-5 flex flex-wrap items-center gap-2 text-sm" aria-label="Mis empalmes">
        <span class="text-slate-500">Tienes {{ $p->empalmes->count() }} empalmes:</span>
        @foreach ($p->empalmes as $otro)
            <a href="{{ route($ruta, ['empalme' => $otro->id]) }}" @if ($otro->id === $empalme?->id) aria-current="page" @endif
               class="rounded-full px-3 py-1.5 text-xs font-bold {{ $otro->id === $empalme?->id ? 'bg-[#001A29] text-white' : 'bg-white text-[#001A29] ring-1 ring-slate-300' }}">
                {{ $otro->cargo?->nombre }}{{ $otro->estado === 'cerrado' ? ' · cerrado' : '' }}
            </a>
        @endforeach
    </nav>
@endif
