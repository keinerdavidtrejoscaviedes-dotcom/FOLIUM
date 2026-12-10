<?php

namespace Modules\TalentoHumano\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\TalentoHumano\Entities\Area;
use Modules\TalentoHumano\Entities\PlantillaActa;

/**
 * Datos de una plantilla de acta de recibimiento del cargo (HU-007, HU-008).
 * El editor envía secciones, columnas, lista base y firmantes como JSON.
 */
class PlantillaActaRequest extends FormRequest
{
    private const ESTRUCTURA = ['secciones', 'columnas_inventario', 'items_base', 'firmantes'];

    public const MENSAJE_SIN_COLUMNAS = 'Debe definir al menos una columna de inventario';
    public const MENSAJE_SIN_FIRMANTES = 'Debe indicar los firmantes requeridos';
    public const MENSAJE_SIN_ESTADO_ACTIVO = 'La lista de estados necesita al menos un estado activo';

    public function authorize(): bool
    {
        return true; // El permiso lo controla el middleware AdministradorTH
    }

    protected function prepareForValidation(): void
    {
        $datos = ['nombre' => trim((string) $this->input('nombre'))];
        foreach (self::ESTRUCTURA as $campo) {
            $valor = $this->input($campo);
            $datos[$campo] = is_string($valor) ? (json_decode($valor, true) ?? []) : (array) $valor;
        }
        $this->merge($datos);
    }

    public function rules(): array
    {
        return [
            'area_id' => ['required', 'string', function ($campo, $valor, $falla) {
                if ($valor !== 'general' && !Area::whereKey($valor)->exists()) {
                    $falla('Seleccione un área de la lista');
                }
            }],
            'nombre' => ['required', 'string', 'max:150', 'not_regex:/\d/', 'regex:/\pL/u'],
            'indicaciones' => ['nullable', 'string', 'max:2000'],
            'secciones' => ['required', 'array', 'min:1'],
            'secciones.*.titulo' => ['required', 'string', 'max:120', 'not_regex:/\d/', 'regex:/\pL/u'],
            'secciones.*.fija' => ['boolean'],
            'secciones.*.campos' => ['array'],
            'secciones.*.campos.*.etiqueta' => ['required', 'string', 'max:120', 'not_regex:/\d/', 'regex:/\pL/u'],
            'secciones.*.campos.*.tipo' => ['required', Rule::in(array_keys(PlantillaActa::TIPOS_CAMPO))],
            'columnas_inventario' => ['required', 'array', 'min:1'],
            'columnas_inventario.*.nombre' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'columnas_inventario.*.tipo' => ['required', Rule::in(array_keys(PlantillaActa::TIPOS_COLUMNA))],
            // HU-061A, esc. 4: la lista de una columna no repite estados (sin importar mayúsculas ni espacios)
            'columnas_inventario.*.opciones' => ['array', 'required_if:columnas_inventario.*.tipo,lista', function ($campo, $valor, $falla) {
                $opciones = collect((array) $valor)->map(fn ($o) => trim((string) $o))->filter();
                $repetidas = $opciones->map(fn ($o) => mb_strtolower($o))->duplicates();
                if ($repetidas->isNotEmpty()) {
                    $falla("El estado «{$opciones[$repetidas->keys()->first()]}» ya existe en la lista");
                }
            }],
            'columnas_inventario.*.opciones.*' => ['string', 'max:60'],
            // HU-061B y HU-061C: estados desactivados de la lista; debe quedar al menos uno activo
            'columnas_inventario.*.inactivas' => ['array', function ($campo, $valor, $falla) {
                $columna = $this->input(str_replace('.inactivas', '', $campo));
                if (($columna['tipo'] ?? null) !== 'lista') {
                    return;
                }
                $opciones = collect((array) ($columna['opciones'] ?? []))->map(fn ($o) => trim((string) $o))->filter();
                $inactivas = collect((array) $valor)->map(fn ($o) => trim((string) $o))->filter();
                if ($opciones->isNotEmpty() && $opciones->diff($inactivas)->isEmpty()) {
                    $falla(self::MENSAJE_SIN_ESTADO_ACTIVO);
                }
            }],
            'columnas_inventario.*.inactivas.*' => ['string', 'max:60'],
            'items_base' => ['array'],
            'items_base.*.item' => ['required', 'string', 'max:255'],
            'items_base.*.cantidad' => ['required', 'integer', 'min:1', 'max:100000'],
            'items_base.*.unidad' => ['nullable', 'string', 'max:30'],
            'firmantes' => ['required', 'array', 'min:1'],
            'firmantes.*' => [Rule::in(array_keys(PlantillaActa::FIRMANTES))],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'Este campo es obligatorio',
            'nombre.not_regex' => 'El nombre de la plantilla no puede contener números',
            'nombre.regex' => 'El nombre de la plantilla debe contener letras',
            'columnas_inventario.required' => self::MENSAJE_SIN_COLUMNAS,
            'columnas_inventario.min' => self::MENSAJE_SIN_COLUMNAS,
            'firmantes.required' => self::MENSAJE_SIN_FIRMANTES,
            'firmantes.min' => self::MENSAJE_SIN_FIRMANTES,
            'secciones.required' => 'El acta debe tener al menos una sección',
            'secciones.*.titulo.required' => 'Todas las secciones necesitan un título',
            'secciones.*.titulo.not_regex' => 'El título de la sección no puede contener números',
            'secciones.*.titulo.regex' => 'El título de la sección debe contener letras',
            'secciones.*.campos.*.etiqueta.required' => 'Todos los campos necesitan un nombre',
            'secciones.*.campos.*.etiqueta.not_regex' => 'El nombre del campo no puede contener números',
            'secciones.*.campos.*.etiqueta.regex' => 'El nombre del campo debe contener letras',
            'columnas_inventario.*.nombre.required' => 'Todas las columnas necesitan un nombre',
            'columnas_inventario.*.nombre.distinct' => 'Hay columnas del inventario con el mismo nombre',
            'columnas_inventario.*.opciones.required_if' => 'Las columnas de lista necesitan sus opciones',
            'items_base.*.item.required' => 'Todos los implementos necesitan un nombre',
            'items_base.*.cantidad.*' => 'La cantidad de cada implemento debe ser un número mayor que cero',
        ];
    }

    public function areaId(): ?int
    {
        return $this->input('area_id') === 'general' ? null : (int) $this->input('area_id');
    }

    /**
     * Datos normalizados de la plantilla, en el formato en que se guardan.
     */
    public function datos(): array
    {
        $v = $this->validated();

        return [
            'area_id' => $this->areaId(),
            'nombre' => $v['nombre'],
            'indicaciones' => trim((string) ($v['indicaciones'] ?? '')) ?: null,
            'secciones' => collect($v['secciones'])->map(fn ($s) => [
                'titulo' => trim($s['titulo']),
                'fija' => (bool) ($s['fija'] ?? false),
                'campos' => collect($s['campos'] ?? [])->map(fn ($c) => ['etiqueta' => trim($c['etiqueta']), 'tipo' => $c['tipo']])->values()->all(),
            ])->values()->all(),
            'columnas_inventario' => collect($v['columnas_inventario'])->map(function ($c) {
                $opciones = $c['tipo'] === 'lista' ? collect($c['opciones'] ?? [])->map(fn ($o) => trim($o))->filter()->values()->all() : [];
                $columna = ['nombre' => trim($c['nombre']), 'tipo' => $c['tipo'], 'opciones' => $opciones];
                // Solo se guardan los desactivados que siguen en la lista; sin ninguno no se agrega la clave (plantillas anteriores)
                $inactivas = array_values(array_intersect($opciones, collect($c['inactivas'] ?? [])->map(fn ($o) => trim((string) $o))->all()));

                return $inactivas ? $columna + ['inactivas' => $inactivas] : $columna;
            })->values()->all(),
            'items_base' => collect($v['items_base'] ?? [])->map(fn ($i) => [
                'item' => trim($i['item']), 'cantidad' => (int) $i['cantidad'], 'unidad' => trim((string) ($i['unidad'] ?? '')) ?: null,
            ])->values()->all(),
            'firmantes' => array_values(array_intersect(array_keys(PlantillaActa::FIRMANTES), $v['firmantes'])),
        ];
    }
}
