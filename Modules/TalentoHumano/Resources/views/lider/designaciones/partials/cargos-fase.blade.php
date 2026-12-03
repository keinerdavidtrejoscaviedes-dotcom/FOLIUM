{{-- Cargos activados de la fase actual que acompaña el instructor técnico (uno o varios; cambian en cada fase) --}}
<div class="mt-3">
    <p class="mb-1 text-sm font-semibold text-slate-700">
        Cargos que acompaña @if ($fase) <span class="font-normal text-slate-500">en la {{ $fase->nombre() }}</span> @endif
    </p>
    @if (!$fase)
        <p class="text-xs text-slate-500">No hay una fase en curso: los cargos se vinculan cuando se activen en una fase.</p>
    @elseif ($cargosFase->isEmpty())
        <p class="text-xs text-slate-500">Aún no hay cargos activados en esta fase.</p>
    @else
        <div class="grid max-h-44 gap-1 overflow-y-auto rounded-xl p-2 ring-1 ring-slate-200 sm:grid-cols-2">
            @foreach ($cargosFase as $cargoActivado)
                <label class="flex items-center gap-2 rounded-lg px-2 py-1 text-xs text-slate-700 hover:bg-slate-50">
                    <input type="checkbox" name="cargos[]" value="{{ $cargoActivado->id }}" @checked(in_array((string) $cargoActivado->id, array_map('strval', $marcados), true)) class="accent-[#064C3D]">
                    <span>{{ $cargoActivado->cargo?->nombre }}</span>
                </label>
            @endforeach
        </div>
        <p class="mt-1 text-[11px] text-slate-500">Opcional. Un cargo puede tener uno o varios instructores técnicos.</p>
    @endif
    @if ($e = $errors->getBag($bolsa)->first('cargos.*') ?: $errors->getBag($bolsa)->first('cargos'))
        <p class="mt-1 text-xs font-semibold text-red-600">{{ $e }}</p>
    @endif
</div>
