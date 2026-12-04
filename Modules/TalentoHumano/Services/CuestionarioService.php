<?php

namespace Modules\TalentoHumano\Services;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * Lógica compartida de los cuestionarios (tabla th_cuestionarios):
 * la prueba psicotécnica (HU-039) y el formato de entrevista de cada evaluador (HU-040).
 *
 * Versiones (RN-041 y RN-016):
 * - si no hay cambios, no se guarda nada;
 * - si el cuestionario ya se usó (respuestas o calificaciones), los cambios crean una versión nueva
 *   y la anterior se conserva intacta;
 * - si no se ha usado, se actualiza directamente.
 */
class CuestionarioService
{
    public const TIPOS_PREGUNTA = [
        'seleccion' => 'Selección',
        'escala' => 'Escala',
        'abierta' => 'Respuesta abierta',
    ];

    /** Carpeta del disco privado (storage/app/private, RNF-007) para las imágenes de las preguntas. */
    private const CARPETA_IMAGENES = 'talentohumano/preguntas';

    /**
     * Valida el formulario y devuelve las preguntas normalizadas.
     *
     * @param  string  $modo  'prueba' (selección, escala, abierta e imágenes) o 'formato' (enunciado y puntaje)
     * @return array{titulo: ?string, preguntas: array<int, array>}
     */
    public function validar(Request $request, string $modo): array
    {
        $reglas = [
            'preguntas' => 'required|array|min:1',
            'preguntas.*.enunciado' => 'required|string|max:2000',
        ];

        if ($modo === 'prueba') {
            $reglas += [
                'titulo' => 'required|string|max:255',
                'preguntas.*.tipo' => 'required|in:' . implode(',', array_keys(self::TIPOS_PREGUNTA)),
                'preguntas.*.imagen' => 'nullable|image|max:5120',
            ];
        }

        $mensajes = [
            'titulo.required' => 'Escriba el título de la prueba.',
            'preguntas.required' => 'Agregue al menos una pregunta.',
            'preguntas.*.enunciado.required' => 'Escriba el enunciado de cada pregunta.',
            'preguntas.*.imagen.image' => 'Solo se permiten imágenes de hasta 5 MB.',
            'preguntas.*.imagen.max' => 'Solo se permiten imágenes de hasta 5 MB.',
            'preguntas.*.imagen.uploaded' => 'Solo se permiten imágenes de hasta 5 MB.',
        ];

        $validator = Validator::make($request->all(), $reglas, $mensajes);

        // Reglas que dependen del tipo de pregunta (HU-039 escenario 2 y HU-040 escenario 3)
        // Las claves pueden tener huecos (0, 2, 5...) cuando se eliminan preguntas en el editor
        $validator->after(function ($validator) use ($request, $modo) {
            $numero = 0;
            foreach ((array) $request->input('preguntas', []) as $i => $pregunta) {
                $numero++;

                if ($modo === 'formato') {
                    if (!$this->esPuntaje($pregunta['puntaje_maximo'] ?? null, true)) {
                        // HU-040A esc. 3 y 4: sin puntaje, o con un puntaje que no es un número
                        $mensaje = filled($pregunta['puntaje_maximo'] ?? null) && !is_numeric($pregunta['puntaje_maximo'])
                            ? 'El puntaje debe ser un número'
                            : 'Asigne un puntaje numérico a la pregunta';
                        $validator->errors()->add("preguntas.$i.puntaje_maximo", "Pregunta $numero: $mensaje.");
                    }
                    continue;
                }

                $tipo = $pregunta['tipo'] ?? null;
                $completa = match ($tipo) {
                    'seleccion' => $this->opcionesCompletas($pregunta['opciones'] ?? []),
                    'escala' => $this->escalaCompleta($pregunta),
                    'abierta' => blank($pregunta['puntaje_maximo'] ?? null) || $this->esPuntaje($pregunta['puntaje_maximo'], false),
                    default => true,
                };

                if (!$completa) {
                    $validator->errors()->add("preguntas.$i.opciones", "Pregunta $numero: " . $this->mensajeIncompleta($pregunta, $tipo) . '.');
                }
            }
        });

        $validator->validate();

        $preguntas = [];
        foreach ((array) $request->input('preguntas') as $clave => $pregunta) {
            $orden = count($preguntas) + 1;
            $preguntas[] = $modo === 'formato'
                ? $this->normalizarFormato($pregunta, $orden)
                : $this->normalizarPrueba($pregunta, $orden, $request->file("preguntas.$clave.imagen"));
        }

        return [
            'titulo' => $modo === 'prueba' ? trim($request->input('titulo')) : null,
            'preguntas' => $preguntas,
        ];
    }

    /**
     * Guarda el cuestionario aplicando las reglas de versiones.
     *
     * @return array{accion: string, id: int}  accion: creada | actualizada | nueva_version | sin_cambios
     */
    public function guardar(string $tipo, string $titulo, array $preguntas, ?object $actual, int $personaId): array
    {
        if ($actual && !$this->hayCambios($actual, $titulo, $preguntas)) {
            return ['accion' => 'sin_cambios', 'id' => $actual->id];
        }

        return DB::transaction(function () use ($tipo, $titulo, $preguntas, $actual, $personaId) {
            $preguntas = $this->guardarImagenes($preguntas);

            // Cuestionario nuevo: la prueba empieza en borrador; el formato de entrevista queda vigente de una vez
            if (!$actual) {
                $id = DB::table('th_cuestionarios')->insertGetId([
                    'tipo' => $tipo,
                    'titulo' => $titulo,
                    'autor_id' => $personaId,
                    'version' => 1,
                    'estado' => $tipo === 'prueba_psicotecnica' ? 'borrador' : 'vigente',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->insertarPreguntas($id, $preguntas);

                return ['accion' => 'creada', 'id' => $id];
            }

            // Ya se usó: versión nueva con el mismo estado; la anterior queda inactiva y sin cambios
            if ($this->enUso($actual)) {
                $id = DB::table('th_cuestionarios')->insertGetId([
                    'tipo' => $actual->tipo,
                    'titulo' => $titulo,
                    'autor_id' => $actual->autor_id,
                    'version' => $actual->version + 1,
                    'version_anterior_id' => $actual->id,
                    'estado' => $actual->estado,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->insertarPreguntas($id, $preguntas);

                DB::table('th_cuestionarios')->where('id', $actual->id)
                    ->update(['estado' => 'inactivo', 'updated_at' => now()]);

                return ['accion' => 'nueva_version', 'id' => $id];
            }

            // Sin uso: se actualiza directamente
            $imagenesAnteriores = DB::table('th_cuestionario_preguntas')->where('cuestionario_id', $actual->id)
                ->whereNotNull('imagen')->pluck('imagen')->all();

            DB::table('th_cuestionarios')->where('id', $actual->id)
                ->update(['titulo' => $titulo, 'updated_at' => now()]);
            DB::table('th_cuestionario_preguntas')->where('cuestionario_id', $actual->id)->delete();
            $this->insertarPreguntas($actual->id, $preguntas);

            $this->borrarImagenesHuerfanas(array_diff($imagenesAnteriores, array_column($preguntas, 'imagen')));

            return ['accion' => 'actualizada', 'id' => $actual->id];
        });
    }

    /**
     * Indica si el cuestionario ya se usó: la prueba, con respuestas de aprendices;
     * el formato de entrevista, con calificaciones.
     */
    public function enUso(object $cuestionario): bool
    {
        if ($cuestionario->tipo === 'prueba_psicotecnica') {
            return DB::table('th_respuestas_prueba as r')
                ->join('th_cuestionario_preguntas as p', 'p.id', '=', 'r.pregunta_id')
                ->where('p.cuestionario_id', $cuestionario->id)
                ->exists()
                || DB::table('th_aplicaciones_prueba')
                    ->where('cuestionario_id', $cuestionario->id)
                    ->whereIn('estado', ['en_curso', 'presentada'])
                    ->exists();
        }

        return DB::table('th_calificaciones')->where('cuestionario_id', $cuestionario->id)->exists();
    }

    /**
     * Preguntas guardadas de un cuestionario, con las opciones decodificadas.
     */
    public function preguntas(int $cuestionarioId): array
    {
        return DB::table('th_cuestionario_preguntas')
            ->where('cuestionario_id', $cuestionarioId)
            ->orderBy('orden')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'orden' => $p->orden,
                'enunciado' => $p->enunciado,
                'tipo' => $p->tipo,
                'opciones' => $p->opciones ? json_decode($p->opciones, true) : null,
                'puntaje_maximo' => (float) $p->puntaje_maximo,
                'imagen' => $p->imagen,
            ])
            ->all();
    }

    /**
     * Convierte las preguntas guardadas a la forma que usa el editor (los mismos campos del formulario).
     */
    public function paraEditor(array $preguntas): array
    {
        return array_map(fn ($p) => [
            'enunciado' => $p['enunciado'],
            'tipo' => $p['tipo'],
            'opciones' => $p['tipo'] === 'seleccion' ? $p['opciones'] : [],
            'escala_min' => $p['tipo'] === 'escala' ? ($p['opciones']['min'] ?? 1) : 1,
            'escala_max' => $p['tipo'] === 'escala' ? ($p['opciones']['max'] ?? 5) : 5,
            'puntaje_maximo' => $p['tipo'] === 'seleccion' ? null : $p['puntaje_maximo'],
            'imagen_actual' => $p['imagen'],
            'pregunta_id' => $p['id'],
        ], $preguntas);
    }

    /**
     * Versiones de un cuestionario, de la más reciente a la más antigua.
     */
    public function historial(object $cuestionario): array
    {
        // Primera versión: se recorre hacia atrás por version_anterior_id
        $primera = $cuestionario;
        while ($primera->version_anterior_id) {
            $primera = DB::table('th_cuestionarios')->find($primera->version_anterior_id);
        }

        // Luego hacia adelante, desde la primera
        $versiones = [$primera];
        $actual = $primera;
        while ($siguiente = DB::table('th_cuestionarios')->where('version_anterior_id', $actual->id)->first()) {
            $versiones[] = $siguiente;
            $actual = $siguiente;
        }

        return array_reverse($versiones);
    }

    /** Título sugerido para la plantilla de personalidad. */
    public const TITULO_PERSONALIDAD = 'Test de personalidad';

    /**
     * Plantilla del test de personalidad: 40 afirmaciones propias de SENA Empresa, en cinco dimensiones de 8 afirmaciones cada una
     * (1-8 mente, 9-16 energía, 17-24 naturaleza, 25-32 tácticas, 33-40 identidad). Se responde de 1 («totalmente en desacuerdo»)
     * a 7 («totalmente de acuerdo») y cada afirmación suma hasta {@see PUNTAJE_PERSONALIDAD} puntos (en total, 10).
     * Se carga en el editor sin guardar: la psicóloga la revisa y la ajusta antes de publicarla.
     */
    public const PUNTAJE_PERSONALIDAD = 0.25;

    public function plantillaPersonalidad(): array
    {
        $afirmaciones = [
            // Mente: cómo se relaciona y recupera energía
            'Me siento con energía después de pasar tiempo con mucha gente.',
            'Prefiero trabajar en equipo que hacerlo solo(a).',
            'Me resulta fácil iniciar una conversación con personas que no conozco.',
            'Me gusta participar y opinar cuando hay reuniones o actividades en grupo.',
            'Hago amigos con facilidad en lugares nuevos.',
            'Suelo proponer planes para compartir con otras personas.',
            'Pensar en voz alta con otros me ayuda a aclarar mis ideas.',
            'Prefiero un día lleno de actividades con personas que uno tranquilo y en silencio.',
            // Energía: cómo procesa la información
            'Me concentro más en los hechos concretos que en las posibilidades futuras.',
            'Prefiero instrucciones claras y paso a paso antes de empezar una tarea.',
            'Confío más en lo que ya se ha probado que en lo nuevo.',
            'Presto atención a los detalles de lo que me rodea.',
            'Aprendo mejor con ejemplos reales y prácticos que con teorías.',
            'Prefiero resolver problemas con métodos que ya conozco.',
            'Me incomodan las ideas que no puedo comprobar en la práctica.',
            'Valoro más la experiencia que lo que se imagina o se supone.',
            // Naturaleza: cómo toma decisiones
            'Al decidir, doy más peso a la lógica que a los sentimientos.',
            'Me resulta fácil decir lo que pienso aunque a otros les incomode.',
            'Prefiero que me evalúen por mis resultados antes que por mi trato con los demás.',
            'Ante un conflicto, busco primero cuál es la solución más justa.',
            'Puedo ser firme con una persona cuando lo que hizo estuvo mal.',
            'Analizo ventajas y desventajas antes de dejarme llevar por lo que siento.',
            'Creo que ser objetivo(a) es más importante que ser amable.',
            'Me cuesta más ponerme en el lugar de otros que analizar el problema.',
            // Tácticas: cómo organiza su trabajo
            'Me gusta tener un plan antes de empezar una tarea.',
            'Termino mis tareas con tiempo de sobra antes de la fecha de entrega.',
            'Me incomoda dejar actividades a medias.',
            'Mantengo organizados mis horarios y mis materiales de trabajo.',
            'Prefiero saber qué voy a hacer mañana antes de que llegue.',
            'Hago listas de pendientes y las voy cumpliendo.',
            'Me molesta que cambien los planes a último momento.',
            'Prefiero cerrar una decisión pronto que dejarla abierta.',
            // Identidad: confianza y manejo de la presión
            'Rara vez me preocupa lo que los demás piensen de mí.',
            'Me mantengo tranquilo(a) cuando tengo mucha presión.',
            'Cuando cometo un error, lo tomo con calma y sigo adelante.',
            'Confío en que las cosas me van a salir bien.',
            'Me recupero rápido después de una crítica.',
            'Me siento seguro(a) de mis capacidades al enfrentar algo nuevo.',
            'Casi nunca me estreso por cosas que no puedo controlar.',
            'Me siento satisfecho(a) con lo que he logrado hasta hoy.',
        ];

        return array_map(fn ($texto) => [
            'enunciado' => $texto, 'tipo' => 'escala', 'opciones' => [], 'escala_min' => 1, 'escala_max' => 7,
            'puntaje_maximo' => self::PUNTAJE_PERSONALIDAD, 'imagen_actual' => null, 'pregunta_id' => null,
        ], $afirmaciones);
    }

    /**
     * Deja lista la prueba «Test de personalidad» para el Psicólogo: si todavía no existe ninguna, la crea con las 40 afirmaciones
     * y la publica (vigente) para que pueda habilitarse a los postulantes. Si ya existe (de cualquier autor), no hace nada.
     */
    public function asegurarPruebaPersonalidad(int $personaId): void
    {
        if (DB::table('th_cuestionarios')->where('tipo', 'prueba_psicotecnica')->where('titulo', self::TITULO_PERSONALIDAD)->whereNull('deleted_at')->exists()) {
            return;
        }

        $preguntas = [];
        foreach ($this->plantillaPersonalidad() as $i => $p) {
            $preguntas[] = [
                'orden' => $i + 1, 'enunciado' => $p['enunciado'], 'tipo' => 'escala',
                'opciones' => ['min' => $p['escala_min'], 'max' => $p['escala_max']],
                'puntaje_maximo' => $p['puntaje_maximo'], 'imagen' => null,
            ];
        }
        $resultado = $this->guardar('prueba_psicotecnica', self::TITULO_PERSONALIDAD, $preguntas, null, $personaId);
        DB::table('th_cuestionarios')->where('id', $resultado['id'])->update(['estado' => 'vigente', 'updated_at' => now()]);
    }

    public const NOTA_PSICOLOGICA = 'Nota de la entrevista psicológica';
    public const NOTA_PSICOLOGICA_MAXIMO = 10.0;

    /**
     * En la entrevista psicológica el Psicólogo deja una sola nota de 0 a 10 y un comentario. Su nota vale lo mismo que la de
     * cada instructor técnico (100 % entre los evaluadores). El formato del Psicólogo es siempre esa única pregunta: si no existe
     * se crea, y si tenía otras preguntas o el visto bueno se reemplaza (con versión nueva si ya tenía calificaciones).
     */
    public function formatoNotaUnica(int $personaId, string $nombre): object
    {
        $tipo = 'entrevista_psicologica';
        $actual = DB::table('th_cuestionarios as c')
            ->where('c.tipo', $tipo)->where('c.autor_id', $personaId)->where('c.estado', 'vigente')->whereNull('c.deleted_at')
            ->whereNotExists(fn ($q) => $q->from('th_cuestionarios as s')->whereColumn('s.version_anterior_id', 'c.id'))
            ->orderByDesc('c.version')->select('c.*')->first();

        $esNota = false;
        if ($actual) {
            $preguntas = DB::table('th_cuestionario_preguntas')->where('cuestionario_id', $actual->id)->get();
            $esNota = $preguntas->count() === 1
                && $preguntas->first()->enunciado === self::NOTA_PSICOLOGICA
                && (float) $preguntas->first()->puntaje_maximo === self::NOTA_PSICOLOGICA_MAXIMO;
        }

        if (!$esNota) {
            $resultado = $this->guardar($tipo, 'Entrevista psicológica · ' . $nombre, [[
                'orden' => 1, 'enunciado' => self::NOTA_PSICOLOGICA, 'tipo' => 'escala', 'opciones' => null,
                'puntaje_maximo' => self::NOTA_PSICOLOGICA_MAXIMO, 'imagen' => null,
            ]], $actual, $personaId);
            $actual = DB::table('th_cuestionarios')->find($resultado['id']);
        }

        return $actual;
    }

    /**
     * Ítems base de la entrevista (RF-009), para el botón 'Cargar ítems base' (HU-040 escenario 2).
     */
    public function itemsBase(string $tipo): array
    {
        $items = [
            'Presentación personal',
            'Tipo de comunicación (pasiva, agresiva o asertiva)',
            'Actitud',
            'Proyección personal y laboral',
        ];

        if ($tipo === 'entrevista_tecnica') {
            $items[] = 'Conocimientos técnicos del cargo';
        }

        $puntaje = round(100 / count($items), 2);

        return array_map(fn ($item) => ['enunciado' => $item, 'puntaje_maximo' => $puntaje], $items);
    }

    // ----------------------------------------------------------------------
    // Validación y normalización
    // ----------------------------------------------------------------------

    private function esPuntaje(mixed $valor, bool $mayorQueCero): bool
    {
        if (!is_numeric($valor) || $valor > 999.99) {
            return false;
        }

        return $mayorQueCero ? $valor > 0 : $valor >= 0;
    }

    /** Mensaje de la pregunta de la prueba que no está completa (HU-039A esc. 2 y 3). */
    private function mensajeIncompleta(array $pregunta, string $tipo): string
    {
        if ($tipo === 'seleccion') {
            $conTexto = array_filter($pregunta['opciones'] ?? [], fn ($o) => filled($o['texto'] ?? null));

            return count($conTexto) < 2 ? 'Agregue las opciones de respuesta de la pregunta' : 'Asigne un puntaje a la pregunta';
        }

        if ($tipo === 'escala' && !$this->esPuntaje($pregunta['puntaje_maximo'] ?? null, true)) {
            return 'Asigne un puntaje a la pregunta';
        }

        return $tipo === 'abierta' ? 'El puntaje debe ser un número' : 'Complete la escala de la pregunta (de 0 a 10, con el mínimo menor que el máximo)';
    }

    /** Selección: al menos dos opciones, cada una con texto y puntaje. */
    private function opcionesCompletas(array $opciones): bool
    {
        $opciones = array_filter($opciones, fn ($o) => filled($o['texto'] ?? null) || filled($o['puntaje'] ?? null));

        if (count($opciones) < 2) {
            return false;
        }

        foreach ($opciones as $opcion) {
            if (blank($opcion['texto'] ?? null) || !$this->esPuntaje($opcion['puntaje'] ?? null, false)) {
                return false;
            }
        }

        return max(array_column($opciones, 'puntaje')) > 0;
    }

    /** Escala: valores mínimo y máximo enteros (0 a 10, mínimo menor que máximo) y puntaje mayor que cero. */
    private function escalaCompleta(array $pregunta): bool
    {
        $min = $pregunta['escala_min'] ?? null;
        $max = $pregunta['escala_max'] ?? null;

        return ctype_digit((string) $min) && ctype_digit((string) $max)
            && (int) $min < (int) $max && (int) $max <= 10
            && $this->esPuntaje($pregunta['puntaje_maximo'] ?? null, true);
    }

    private function normalizarPrueba(array $pregunta, int $orden, ?UploadedFile $imagen): array
    {
        $tipo = $pregunta['tipo'];

        $opciones = null;
        $puntaje = 0.0;

        if ($tipo === 'seleccion') {
            $opciones = collect($pregunta['opciones'] ?? [])
                ->filter(fn ($o) => filled($o['texto'] ?? null))
                ->map(fn ($o) => ['texto' => trim($o['texto']), 'puntaje' => round((float) $o['puntaje'], 2)])
                ->values()
                ->all();
            $puntaje = max(array_column($opciones, 'puntaje'));
        } elseif ($tipo === 'escala') {
            $opciones = ['min' => (int) $pregunta['escala_min'], 'max' => (int) $pregunta['escala_max']];
            $puntaje = round((float) $pregunta['puntaje_maximo'], 2);
        } elseif (filled($pregunta['puntaje_maximo'] ?? null)) {
            $puntaje = round((float) $pregunta['puntaje_maximo'], 2);
        }

        // Imagen: la nueva reemplaza a la actual; 'quitar_imagen' la elimina de la pregunta
        $imagenActual = $pregunta['imagen_actual'] ?? null;
        if ($imagenActual && !$this->esRutaDeImagen($imagenActual)) {
            $imagenActual = null;
        }

        return [
            'orden' => $orden,
            'enunciado' => trim($pregunta['enunciado']),
            'tipo' => $tipo,
            'opciones' => $opciones,
            'puntaje_maximo' => $puntaje,
            'imagen' => $imagen ?? (!empty($pregunta['quitar_imagen']) ? null : $imagenActual),
        ];
    }

    private function normalizarFormato(array $pregunta, int $orden): array
    {
        return [
            'orden' => $orden,
            'enunciado' => trim($pregunta['enunciado']),
            'tipo' => 'escala',
            'opciones' => null,
            'puntaje_maximo' => round((float) $pregunta['puntaje_maximo'], 2),
            'imagen' => null,
        ];
    }

    /** Evita que el formulario apunte a archivos fuera de la carpeta de imágenes. */
    private function esRutaDeImagen(string $ruta): bool
    {
        return str_starts_with($ruta, self::CARPETA_IMAGENES . '/') && !str_contains($ruta, '..');
    }

    // ----------------------------------------------------------------------
    // Guardado
    // ----------------------------------------------------------------------

    private function hayCambios(object $actual, string $titulo, array $preguntas): bool
    {
        if ($actual->titulo !== $titulo) {
            return true;
        }

        $comparables = fn (array $lista) => array_map(fn ($p) => [
            $p['enunciado'],
            $p['tipo'],
            $p['opciones'],
            round((float) $p['puntaje_maximo'], 2),
            $p['imagen'] instanceof UploadedFile ? 'nueva' : $p['imagen'],
        ], $lista);

        return $comparables($this->preguntas($actual->id)) != $comparables($preguntas);
    }

    /** Guarda en el disco privado las imágenes nuevas y deja su ruta en la pregunta. */
    private function guardarImagenes(array $preguntas): array
    {
        foreach ($preguntas as &$pregunta) {
            if ($pregunta['imagen'] instanceof UploadedFile) {
                $pregunta['imagen'] = $pregunta['imagen']->store(self::CARPETA_IMAGENES, 'local');
            }
        }

        return $preguntas;
    }

    private function insertarPreguntas(int $cuestionarioId, array $preguntas): void
    {
        DB::table('th_cuestionario_preguntas')->insert(array_map(fn ($p) => [
            'cuestionario_id' => $cuestionarioId,
            'orden' => $p['orden'],
            'enunciado' => $p['enunciado'],
            'tipo' => $p['tipo'],
            'opciones' => $p['opciones'] === null ? null : json_encode($p['opciones'], JSON_UNESCAPED_UNICODE),
            'imagen' => $p['imagen'],
            'puntaje_maximo' => $p['puntaje_maximo'],
            'created_at' => now(),
            'updated_at' => now(),
        ], $preguntas));
    }

    /** Borra las imágenes que ya ninguna pregunta usa (las versiones anteriores conservan las suyas). */
    private function borrarImagenesHuerfanas(array $rutas): void
    {
        foreach (array_filter($rutas) as $ruta) {
            if (!DB::table('th_cuestionario_preguntas')->where('imagen', $ruta)->exists()) {
                Storage::disk('local')->delete($ruta);
            }
        }
    }
}
