{{-- Bloque: Participantes del Empalme (Saliente, Receptor y Acompañamiento de Instructor) --}}
<section class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200/70">
    <h2 class="font-bold text-[#001A29] text-base mb-4 flex items-center justify-between">
        <span class="flex items-center gap-2">
            <i class="fas fa-users text-emerald-600"></i>
            <span>Participantes del proceso</span>
        </span>
        @if ($empalme->visto_bueno_por)
            <span class="text-xs font-semibold text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-full border border-emerald-200 flex items-center gap-1">
                <i class="fas fa-check-circle"></i> Visto bueno del Gestor de TH otorgado
            </span>
        @endif
    </h2>

    {{-- Un empalme grupal tiene varios aprendices por lado: se muestran todos, cada uno con su firma --}}
    <div class="grid gap-4 sm:grid-cols-2">
        @foreach (['saliente' => 'Saliente', 'receptor' => 'Receptor'] as $papel => $etiqueta)
            @php $delPapel = $empalme->participantes->where('papel', $papel); @endphp
            <div class="rounded-2xl border p-4 {{ $papel === 'saliente' ? 'border-slate-100 bg-slate-50/70' : 'border-emerald-100 bg-emerald-50/40' }}">
                @forelse ($delPapel as $participante)
                    @php $firma = $firmas->firstWhere('person_id', $participante->asignacion?->person_id); @endphp
                    <div class="{{ $loop->first ? '' : 'mt-3 border-t border-slate-200/70 pt-3' }}">
                        <div class="flex items-center justify-between gap-2 mb-2">
                            <span class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider {{ $papel === 'saliente' ? 'bg-slate-200/80 text-slate-700' : 'bg-[#001A29] text-white' }}">
                                {{ $etiqueta }} (Fase {{ $participante->asignacion?->fase?->numero ?? '—' }})
                            </span>
                            @if ($firma)
                                <span class="text-[11px] font-bold text-emerald-700 flex items-center gap-1">
                                    <i class="fas fa-signature" aria-hidden="true"></i> Firmó digitalmente
                                </span>
                            @else
                                <span class="text-[11px] text-amber-600 font-medium">Pendiente de firma</span>
                            @endif
                        </div>
                        <p class="font-bold text-slate-800 text-sm">
                            {{ $participante->asignacion?->person?->full_name ?? 'Pendiente de registrar' }}
                        </p>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Doc: {{ $participante->asignacion?->person?->document_number ?? '---' }}
                        </p>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">{{ $papel === 'saliente' ? 'Sin aprendiz saliente (cargo nuevo)' : 'Receptor por asignar' }}</p>
                @endforelse
            </div>
        @endforeach
    </div>

    {{-- Acciones de Acompañamiento del Instructor --}}
    <div class="mt-4 pt-4 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
        <div class="text-xs text-slate-500">
            <i class="fas fa-location-dot text-slate-400 mr-1"></i>
            Visita al puesto de trabajo:
            <strong>{{ $empalme->visita_confirmada ? 'Realizada y confirmada' : 'Pendiente de visita de campo' }}</strong>
        </div>

        {{-- HU-030: el visto bueno es solo del Gestor de Talento Humano --}}
        @if (!$empalme->visto_bueno_por && in_array('gestor', \Modules\TalentoHumano\Support\AccesoTH::funciones(auth()->user())))
            <form action="{{ route('talentohumano.empalmes.visto-bueno', $empalme->id) }}" method="POST">
                @csrf
                <button type="submit"
                        class="rounded-full bg-emerald-100 hover:bg-emerald-200 text-emerald-800 px-4 py-1.5 text-xs font-bold transition flex items-center gap-1.5 shadow-xs">
                    <i class="fas fa-check"></i> Dar visto bueno
                </button>
            </form>
        @endif
    </div>
</section>
