@props(['title' => null])

{{-- Dashboard del Gestor, el Psicólogo y el Instructor: el menú lateral es el mismo que se mantiene en las demás páginas del rol (ver layouts.master) --}}
<x-talentohumano::layouts.master :title="$title" :full-width="true">
    <x-talentohumano::menu-lateral>
        {{ $slot }}
    </x-talentohumano::menu-lateral>
</x-talentohumano::layouts.master>
