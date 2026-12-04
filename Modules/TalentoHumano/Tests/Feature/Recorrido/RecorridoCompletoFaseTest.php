<?php

namespace Modules\TalentoHumano\Tests\Feature\Recorrido;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * Recorrido de punta a punta de UNA fase completa con 12 aprendices reales de las fichas 438 (Producción agrícola)
 * y 468 (Producción ganadera), por HTTP y con el reloj movido día a día:
 *
 *   Gestor: fase → fichas → cargos → cronograma → (Líder aprueba) → convocatoria
 *   Aprendices: postulación de 1 a 3 cargos (con casos negativos: perfil incompatible, duplicados, sin documentos…)
 *   Instructor de TH / Gestor: análisis de hojas de vida → prueba psicotécnica → evaluadores → entrevistas
 *   Evaluadores: calificación técnica (individual) y psicológica (grupal) → puntaje total
 *   Gestor / Líder: propuesta de selección, empate, ajuste, vacante → comité de reubicación → acta de seleccionados
 *   Empalmes: saliente ↔ entrante, cargos nuevos, inventario, visita, firmas, satisfacción, visto bueno, cierre de fase.
 *
 * Cada comprobación se registra (no corta el recorrido) y al final se escribe el resultado en
 * storage/logs/recorrido_th_resultados.json para armar el informe.
 */
class RecorridoCompletoFaseTest extends TalentoHumanoTestCase
{
    private const SIN_PERMISO = 'No tiene permisos para realizar esta acción';

    private array $res = [];
    private string $etapa = '';
    private Carbon $t0;
    private object $fase;
    private object $faseSaliente;
    /** @var array<string,int> nombre corto => id del cargo del catálogo */
    private array $cargo = ['GTH' => 3, 'AGR' => 38, 'PEC' => 25, 'GER' => 24, 'HER' => 50];
    /** @var array<string,int> nombre corto => th_cargos_activados.id */
    private array $activado = [];
    /** @var array<int,User> 1..12 => usuario tp.NN */
    private array $ap = [];
    /** @var array<int,int> 1..12 => th_postulaciones.id */
    private array $post = [];
    private array $salientes = [];

    // ------------------------------------------------------------------ utilidades

    private function ok(string $caso, bool $cond, string $detalle = ''): bool
    {
        $this->res[] = ['etapa' => $this->etapa, 'caso' => $caso, 'ok' => $cond, 'detalle' => $cond ? '' : $detalle];

        return $cond;
    }

    private function intentar(string $caso, callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            $this->ok($caso . ' [excepción]', false, get_class($e) . ': ' . mb_substr(strtok($e->getMessage(), "\n"), 0, 500) . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
        }
    }

    private function mensajes(): string
    {
        $errores = session('errors') ? implode(' | ', session('errors')->all()) : '';

        return trim(implode(' | ', array_filter([$errores, (string) session('error'), (string) session('warning'), (string) session('info'), (string) session('success')])));
    }

    private function dia(int $n, int $hora = 9): void
    {
        $this->travelTo($this->t0->copy()->addDays($n)->setTime($hora, 0));
    }

    private function como(User|string $quien): static
    {
        $user = is_string($quien) ? ($quien[0] === '#' ? $this->cuenta(substr($quien, 1)) : $this->actor($quien)) : $quien;

        return $this->actingAs($user);
    }

    private function archivo(string $nombre = 'documento.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($nombre, 100, 'application/pdf');
    }

    private function usuarioDePersona(int $personId): User
    {
        $u = User::where('person_id', $personId)->first()
            ?? User::forceCreate(['nickname' => "qa.rec.{$personId}", 'person_id' => $personId, 'email' => "qa.rec.{$personId}@folium.test", 'password' => bcrypt('x')]);
        $rol = DB::table('roles')->where('slug', 'talentohumano.aprendiz')->value('id');
        if (!DB::table('role_user')->where('user_id', $u->id)->where('role_id', $rol)->exists()) {
            DB::table('role_user')->insert(['role_id' => $rol, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $u->fresh();
    }

    private function salida(): void
    {
        $ruta = storage_path('logs/recorrido_th_resultados.json');
        file_put_contents($ruta, json_encode($this->res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    // ------------------------------------------------------------------ prueba

    public function test_recorrido_completo_de_una_fase_con_12_aprendices(): void
    {
        $this->t0 = today()->setTime(8, 0);
        $this->travelTo($this->t0);

        try {
            $this->etapa0_base();
            $this->etapa1_preparacion_de_la_fase();
            $this->etapa2_postulaciones();
            $this->etapa3_cierre_y_analisis();
            $this->etapa4_prueba_psicotecnica();
            $this->etapa5_evaluadores_y_entrevistas();
            $this->etapa6_calificacion();
            $this->etapa7_seleccion();
            $this->etapa8_reubicacion_y_acta();
            $this->etapa9_empalmes();
            $this->etapa10_administracion_posterior();
            $this->etapa11_barrido_de_pantallas();
        } finally {
            $this->salida();
        }

        $fallas = array_values(array_filter($this->res, fn ($r) => !$r['ok']));
        $this->assertSame([], array_map(fn ($r) => "[{$r['etapa']}] {$r['caso']} → {$r['detalle']}", $fallas), count($fallas) . ' comprobaciones fallaron de ' . count($this->res));
    }

    // ================================================================== 0. base
    private function etapa0_base(): void
    {
        $this->etapa = '0. Preparación del entorno';
        $this->intentar('base', function () {
            foreach (range(1, 12) as $i) {
                $this->ap[$i] = $this->cuenta(sprintf('tp.%02d', $i));
            }
            $this->ok('12 cuentas de aprendices tp.01–tp.12 existen con rol Aprendiz', collect($this->ap)->every(fn ($u) => $u->roles->contains('slug', 'talentohumano.aprendiz')));

            // Fase saliente (en curso, terminó ayer) con 3 aprendices en sus cargos: para el empalme saliente → entrante
            $numero = (int) DB::table('th_fases')->max('numero') + 400;
            $this->faseSaliente = (object) $this->crearFase(['numero' => $numero, 'fecha_inicio' => today()->subDays(200)->toDateString(), 'fecha_fin' => today()->subDay()->toDateString(), 'estado' => 'en_curso'])->getAttributes();
            $personas = DB::table('apprentices')->where('course_id', 438)->where('apprentice_status', 'EN FORMACIÓN')
                ->whereNotIn('person_id', collect($this->ap)->pluck('person_id'))->orderBy('id')->limit(3)->pluck('person_id')->all();
            foreach ([['AGR', $personas[0]], ['PEC', $personas[1]], ['GTH', $personas[2]]] as [$clave, $personId]) {
                $this->usuarioDePersona($personId);
                $id = DB::table('th_asignaciones')->insertGetId([
                    'person_id' => $personId, 'cargo_id' => $this->cargo[$clave], 'fase_id' => $this->faseSaliente->id, 'estado' => 'vigente',
                    'origen' => 'carga_inicial', 'fecha_inicio' => today()->subDays(150)->toDateString(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->salientes[$clave] = ['person_id' => $personId, 'asignacion_id' => $id];
            }
            $this->ok('Fase saliente creada con 3 aprendices en sus cargos (Gestor Agrícola, Gestor Pecuario, Gestor de TH)', count($this->salientes) === 3);
        });
    }

    // ================================================================== 1. preparación
    private function etapa1_preparacion_de_la_fase(): void
    {
        $this->etapa = '1. Preparación de la fase (Gestor, Líder)';
        $this->intentar('preparación', function () {
            $numero = (int) DB::table('th_fases')->max('numero') + 100;

            // Fase: solo Gestor y Administrador; el Instructor de TH y el aprendiz no
            $datos = ['numero' => $numero, 'fecha_inicio' => today()->addDay()->toDateString(), 'fecha_fin' => today()->addDays(200)->toDateString()];
            foreach (['instructorTh', 'aprendiz', 'psicologo'] as $a) {
                $r = $this->como($a)->post('/talento-humano/fases', $datos);
                $this->ok("Fase: {$a} no puede registrarla (403)", $r->status() === 403, 'status ' . $r->status());
            }
            $r = $this->como('gestor')->post('/talento-humano/fases', ['numero' => $numero, 'fecha_inicio' => today()->addDays(10)->toDateString(), 'fecha_fin' => today()->addDays(5)->toDateString()]);
            $this->ok('Fase: fecha de fin anterior al inicio se rechaza', session()->has('errors') && !DB::table('th_fases')->where('numero', $numero)->exists(), $this->mensajes());
            $r = $this->como('gestor')->post('/talento-humano/fases', ['numero' => $numero, 'fecha_inicio' => today()->subDays(30)->toDateString(), 'fecha_fin' => today()->addDays(30)->toDateString()]);
            $this->ok('Fase: no puede cruzarse con la fase anterior (sin cruce de fechas)', !DB::table('th_fases')->where('numero', $numero)->exists(), $this->mensajes());
            $this->como('gestor')->post('/talento-humano/fases', $datos);
            $f = DB::table('th_fases')->where('numero', $numero)->first();
            if (!$this->ok('Gestor registra la fase', (bool) $f, $this->mensajes())) {
                return;
            }
            $this->fase = $f;
            $base = "/talento-humano/fases/{$f->id}";
            $this->ok('Fase registrada en auditoría', DB::table('audits')->where('event', 'fase_registrada')->where('auditable_id', $f->id)->exists());
            $this->ok('Detalle de la fase abre', $this->get($base)->status() === 200);

            // Fichas: solo el Gestor (el Líder y el Instructor de TH no mientras haya Gestor)
            $this->ok('Fichas: lista de fichas disponibles abre', $this->get("{$base}/fichas")->status() === 200);
            foreach (['instructorTh', 'lider'] as $a) {
                $r = $this->como($a)->put("{$base}/fichas", ['fichas' => [438, 468]]);
                $this->ok("Fichas: {$a} no las modifica con Gestor en la fase (403)", $r->status() === 403, 'status ' . $r->status());
            }
            $this->como('gestor')->put("{$base}/fichas", ['fichas' => []]);
            $this->ok('Fichas: guardar sin fichas se rechaza', DB::table('th_fase_fichas')->where('fase_id', $f->id)->count() === 0 && $this->mensajes() !== '', $this->mensajes());
            $this->put("{$base}/fichas", ['fichas' => [438, 468]]);
            $this->ok('Fichas 438 y 468 asociadas a la fase', DB::table('th_fase_fichas')->where('fase_id', $f->id)->whereIn('course_id', [438, 468])->count() === 2, $this->mensajes());
            $this->ok('Fichas: aprendices de cada ficha consultables', $this->get("{$base}/fichas/438/aprendices")->status() === 200);

            // Cargos: propuesta por programas de las fichas
            $r = $this->get("{$base}/cargos");
            $this->ok('Cargos: la propuesta incluye Gestor Agrícola (ficha agrícola) y Gestor Pecuario (ficha ganadera)', $r->status() === 200 && str_contains($r->getContent(), 'Gestor Agrícola') && str_contains($r->getContent(), 'Gestor Pecuario'));
            $this->como('instructorTh')->put("{$base}/cargos", ['cargos' => [3 => ['activo' => 1, 'numero' => 1]]]);
            $this->ok('Cargos: el Instructor de TH no activa cargos (HU-019C descartada)', DB::table('th_cargos_activados')->where('fase_id', $f->id)->count() === 0);
            $this->como('gestor')->put("{$base}/cargos", ['cargos' => [3 => ['activo' => 1, 'numero' => 0]]]);
            $this->ok('Cargos: número de aprendices 0 se rechaza', DB::table('th_cargos_activados')->where('fase_id', $f->id)->count() === 0, $this->mensajes());
            $this->put("{$base}/cargos", ['cargos' => [3 => ['activo' => 1, 'numero' => 2], 38 => ['activo' => 1, 'numero' => 1], 25 => ['activo' => 1, 'numero' => 1], 24 => ['activo' => 1, 'numero' => 1], 50 => ['activo' => 1, 'numero' => 1]]]);
            $this->activado = DB::table('th_cargos_activados')->where('fase_id', $f->id)->pluck('id', 'cargo_id')->mapWithKeys(fn ($id, $cargoId) => [array_search($cargoId, $this->cargo) => $id])->all();
            $this->ok('Cargos: 5 cargos activados con sus cupos (2+1+1+1+1)', count($this->activado) === 5 && (int) DB::table('th_cargos_activados')->where('fase_id', $f->id)->sum('numero_aprendices') === 6, $this->mensajes());

            // Cronograma
            $this->como('gestor');
            $malas = $this->fechasCronograma();
            $malas['entrevistas'] = ['inicio' => today()->addDays(3)->toDateString(), 'fin' => today()->addDays(4)->toDateString()];
            $this->put("{$base}/cronograma", ['etapas' => $malas, 'accion' => 'enviar']);
            $this->ok('Cronograma: entrevistas antes de la prueba (orden incorrecto) se rechaza', DB::table('th_cronogramas')->where('fase_id', $f->id)->where('estado', 'enviado')->count() === 0, $this->mensajes());
            $pasadas = $this->fechasCronograma();
            $pasadas['convocatoria'] = ['inicio' => today()->subDays(3)->toDateString(), 'fin' => today()->addDays(10)->toDateString()];
            $this->put("{$base}/cronograma", ['etapas' => $pasadas, 'accion' => 'enviar']);
            $this->ok('Cronograma: fechas pasadas se rechazan', DB::table('th_cronogramas')->where('fase_id', $f->id)->where('estado', 'enviado')->count() === 0, $this->mensajes());
            $etapas = $this->fechasCronograma();
            $this->put("{$base}/cronograma", ['etapas' => $etapas, 'accion' => 'enviar']);
            $cron = DB::table('th_cronogramas')->where('fase_id', $f->id)->latest('id')->first();
            $this->ok('Cronograma: el Gestor lo envía a aprobación (7 etapas)', $cron && $cron->estado === 'enviado' && DB::table('th_cronograma_etapas')->where('cronograma_id', $cron->id)->count() === 7, $this->mensajes());

            // Convocatoria sin cronograma aprobado
            $payloadConv = ['titulo' => 'Convocatoria E2E', 'umbral' => 60, 'politica_sin_aptos' => 'mayor_puntaje', 'accion' => 'publicar',
                'cargos' => collect($this->activado)->mapWithKeys(fn ($id) => [$id => ['requisitos' => 'Liderazgo y trabajo en equipo', 'documentos' => ['hoja_vida']]])->all()];
            $this->put("{$base}/convocatoria", $payloadConv);
            $this->ok('Convocatoria: no se publica sin cronograma aprobado', !DB::table('th_convocatorias')->where('fase_id', $f->id)->where('estado', 'publicada')->exists(), $this->mensajes());

            // Líder: rechaza, el Gestor corrige, aprueba
            foreach (['gestor', 'instructorTh', 'aprendiz'] as $a) {
                $r = $this->como($a)->patch("/talento-humano/lider/aprobaciones/cronogramas/{$cron->id}/aprobar");
                $this->ok("Cronograma: {$a} no puede aprobarlo", in_array($r->status(), [403, 302]) && DB::table('th_cronogramas')->where('id', $cron->id)->value('estado') === 'enviado', 'status ' . $r->status());
            }
            $this->como('superLider')->patch("/talento-humano/lider/aprobaciones/cronogramas/{$cron->id}/rechazar", ['motivo' => '']);
            $this->ok('Cronograma: rechazar exige el motivo', DB::table('th_cronogramas')->where('id', $cron->id)->value('estado') === 'enviado', $this->mensajes());
            $this->patch("/talento-humano/lider/aprobaciones/cronogramas/{$cron->id}/rechazar", ['motivo' => 'Ajustar fechas de entrevistas']);
            $this->ok('Cronograma: el Líder lo rechaza con motivo', DB::table('th_cronogramas')->where('id', $cron->id)->value('estado') === 'rechazado');
            $this->como('gestor')->put("{$base}/cronograma", ['etapas' => $etapas, 'accion' => 'enviar']);
            $this->como('superLider')->patch("/talento-humano/lider/aprobaciones/cronogramas/{$cron->id}/aprobar");
            $this->ok('Cronograma: el Líder lo aprueba', DB::table('th_cronogramas')->where('id', $cron->id)->value('estado') === 'aprobado', $this->mensajes());
            $r = $this->como('instructorTh')->put("{$base}/cronograma", ['etapas' => $etapas, 'accion' => 'borrador']);
            $this->ok('Cronograma aprobado: solo el Gestor propone su modificación (Instructor de TH 403)', $r->status() === 403, 'status ' . $r->status());

            // Convocatoria
            $this->como('gestor')->put("{$base}/convocatoria", $payloadConv);
            $conv = DB::table('th_convocatorias')->where('fase_id', $f->id)->first();
            $this->ok('Convocatoria publicada con los 5 cargos y fechas del cronograma', $conv && $conv->estado === 'publicada' && DB::table('th_convocatoria_cargos')->where('convocatoria_id', $conv->id)->count() === 5
                && substr($conv->fecha_apertura, 0, 10) === $etapas['convocatoria']['inicio'], $this->mensajes());
            $this->ok('La fase pasa a «selección» al publicar', DB::table('th_fases')->where('id', $f->id)->value('estado') === 'seleccion');
            $this->put("{$base}/fichas", ['fichas' => [438]]);
            $this->ok('Publicada: ya no se cambian fichas', DB::table('th_fase_fichas')->where('fase_id', $f->id)->count() === 2, $this->mensajes());
            $this->put("{$base}/cargos", ['cargos' => [3 => ['activo' => 1, 'numero' => 5]]]);
            $this->ok('Publicada: ya no se cambian cargos', (int) DB::table('th_cargos_activados')->where('fase_id', $f->id)->sum('numero_aprendices') === 6, $this->mensajes());
            $this->delete($base);
            $this->ok('Con datos del proceso la fase no se elimina', DB::table('th_fases')->where('id', $f->id)->exists());
            $this->fase = DB::table('th_fases')->where('id', $f->id)->first();
        });
    }

    // ================================================================== 2. postulaciones
    private function etapa2_postulaciones(): void
    {
        $this->etapa = '2. Postulación de los 12 aprendices';
        $this->intentar('postulaciones', function () {
            if (!isset($this->fase) || !$this->activado) {
                $this->ok('Etapa 1 completa (prerrequisito)', false, 'La preparación de la fase no terminó');

                return;
            }
            $conv = DB::table('th_convocatorias')->where('fase_id', $this->fase->id)->first();

            // Antes de abrir
            $this->dia(0);
            $r = $this->como($this->ap[1])->get('/talento-humano/aprendiz/cronograma');
            $this->ok('Aprendiz ve el cronograma aprobado', $r->status() === 200);
            $r = $this->get('/talento-humano/aprendiz/postularme');
            $this->ok('Aprendiz abre la pantalla de postulación', $r->status() === 200 && !str_contains($r->getContent(), 'Tu ficha no participa'));

            $huila = DB::table('municipalities as m')->join('departments as d', 'd.id', '=', 'm.department_id')->where('d.name', 'Huila')->whereNull('m.deleted_at')->value('m.id');
            $form = fn (array $opciones, array $extra = []) => $extra + [
                'telefono' => '3101234567', 'municipality_id' => $huila, 'vereda_ruta' => 'Vereda La Esperanza',
                'opciones' => $opciones,
                'documentos' => ['hoja_vida' => $this->archivo('hv.pdf')],
                'propuestas' => collect($opciones)->mapWithKeys(fn ($c, $i) => [$i => $this->archivo("propuesta{$i}.pdf")])->all(),
            ];
            $cc = DB::table('th_convocatoria_cargos')->where('convocatoria_id', $conv->id)->pluck('id', 'cargo_activado_id');
            $op = fn (string ...$claves) => collect($claves)->values()->mapWithKeys(fn ($k, $i) => [$i + 1 => $cc[$this->activado[$k]]])->all();

            // Antes de la apertura (día 0; abre el día +2)
            $r = $this->como($this->ap[1])->post('/talento-humano/aprendiz/postulacion', $form($op('AGR')));
            $this->ok('Postulación antes de la apertura se rechaza', DB::table('th_postulaciones')->where('convocatoria_id', $conv->id)->count() === 0, $this->mensajes());

            $this->dia(3);
            // Aprendiz de una ficha no habilitada
            $r = $this->como('aprendiz')->post('/talento-humano/aprendiz/postulacion', $form($op('AGR')));
            $this->ok('Aprendiz de una ficha no habilitada no puede postularse (403)', $r->status() === 403, 'status ' . $r->status());
            $r = $this->get('/talento-humano/aprendiz/convocatoria');
            $this->ok('Aprendiz de ficha no habilitada ve el aviso de que su ficha no participa', str_contains($r->getContent(), 'no participa'));

            // Casos negativos con tp.01 (ficha agrícola)
            $this->como($this->ap[1]);
            $this->post('/talento-humano/aprendiz/postulacion', $form($op('PEC')));
            $this->ok('Perfil incompatible (Gestor Pecuario para un agrícola) se impide con advertencia', DB::table('th_postulaciones')->where('person_id', $this->ap[1]->person_id)->doesntExist() && str_contains($this->mensajes(), 'no es compatible'), $this->mensajes());
            $this->post('/talento-humano/aprendiz/postulacion', $form([1 => $cc[$this->activado['AGR']], 2 => $cc[$this->activado['AGR']]]));
            $this->ok('El mismo cargo en dos opciones se rechaza', DB::table('th_postulaciones')->where('person_id', $this->ap[1]->person_id)->doesntExist() && str_contains($this->mensajes(), 'mismo cargo'), $this->mensajes());
            $this->post('/talento-humano/aprendiz/postulacion', $form([]));
            $this->ok('Sin ningún cargo se rechaza (mínimo 1)', DB::table('th_postulaciones')->where('person_id', $this->ap[1]->person_id)->doesntExist() && str_contains($this->mensajes(), 'al menos 1 cargo'), $this->mensajes());
            $this->post('/talento-humano/aprendiz/postulacion', array_diff_key($form($op('AGR')), ['documentos' => 1]));
            $this->ok('Sin hoja de vida se rechaza', DB::table('th_postulaciones')->where('person_id', $this->ap[1]->person_id)->doesntExist() && str_contains($this->mensajes(), 'documentos'), $this->mensajes());
            $this->post('/talento-humano/aprendiz/postulacion', array_diff_key($form($op('AGR')), ['propuestas' => 1]));
            $this->ok('Sin propuesta de trabajo por cargo se rechaza', DB::table('th_postulaciones')->where('person_id', $this->ap[1]->person_id)->doesntExist() && str_contains($this->mensajes(), 'propuesta'), $this->mensajes());
            $this->post('/talento-humano/aprendiz/postulacion', $form($op('AGR'), ['documentos' => ['hoja_vida' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')]]));
            $this->ok('Archivo que no es PDF/imagen se rechaza', DB::table('th_postulaciones')->where('person_id', $this->ap[1]->person_id)->doesntExist() && str_contains($this->mensajes(), 'PDF'), $this->mensajes());
            $this->post('/talento-humano/aprendiz/postulacion', $form($op('AGR'), ['documentos' => ['hoja_vida' => UploadedFile::fake()->create('grande.pdf', 6000, 'application/pdf')]]));
            $this->ok('Archivo de más de 5 MB se rechaza', DB::table('th_postulaciones')->where('person_id', $this->ap[1]->person_id)->doesntExist(), $this->mensajes());
            $this->post('/talento-humano/aprendiz/postulacion', $form($op('AGR'), ['telefono' => 'abc']));
            $this->ok('Teléfono inválido se rechaza', DB::table('th_postulaciones')->where('person_id', $this->ap[1]->person_id)->doesntExist(), $this->mensajes());

            // Las 12 postulaciones: [1.ª, 2.ª, 3.ª] por aprendiz
            $plan = [
                1 => ['AGR', 'GTH', 'GER'], 2 => ['AGR', 'GER'], 3 => ['GTH', 'AGR'], 4 => ['GTH'], 5 => ['GER', 'GTH', 'AGR'], 6 => ['GTH', 'GER'],
                7 => ['PEC', 'GTH', 'GER'], 8 => ['PEC', 'GTH'], 9 => ['GTH', 'PEC', 'GER'], 10 => ['GER', 'PEC'], 11 => ['GTH'], 12 => ['PEC'],
            ];
            foreach ($plan as $i => $claves) {
                $this->como($this->ap[$i]);
                $this->get('/talento-humano/aprendiz/convocatoria');
                $this->post('/talento-humano/aprendiz/postulacion', $form($op(...$claves)));
                $p = DB::table('th_postulaciones')->where('convocatoria_id', $conv->id)->where('person_id', $this->ap[$i]->person_id)->first();
                $this->ok("tp.{$i}: postulación registrada con " . count($claves) . ' opción(es) en orden', $p && DB::table('th_postulacion_opciones')->where('postulacion_id', $p->id)->count() === count($claves)
                    && DB::table('th_postulacion_documentos')->where('postulacion_id', $p->id)->where('tipo', 'hoja_vida')->exists(), $this->mensajes());
                if ($p) {
                    $this->post[$i] = $p->id;
                    $orden = DB::table('th_postulacion_opciones')->where('postulacion_id', $p->id)->orderBy('preferencia')->pluck('convocatoria_cargo_id')->all();
                    $this->ok("tp.{$i}: las opciones quedan en el orden elegido", $orden === array_values($op(...$claves)));
                    $this->ok("tp.{$i}: «Mi postulación» abre", $this->get('/talento-humano/aprendiz/mi-postulacion')->status() === 200);
                }
            }
            // Segunda postulación
            $this->como($this->ap[1])->post('/talento-humano/aprendiz/postulacion', $form($op('AGR')));
            $this->ok('Una segunda postulación del mismo aprendiz no se crea', DB::table('th_postulaciones')->where('person_id', $this->ap[1]->person_id)->count() === 1, $this->mensajes());
            // Privacidad entre aprendices
            if (isset($this->post[2])) {
                $r = $this->como($this->ap[1])->get("/talento-humano/postulaciones/{$this->post[2]}");
                $this->ok('Un aprendiz no ve la postulación de otro (403)', $r->status() === 403, 'status ' . $r->status());
            }
            $this->ok('Hay 12 postulaciones', DB::table('th_postulaciones')->where('convocatoria_id', $conv->id)->count() === 12);
        });
    }

    // ================================================================== 3. cierre y análisis
    private function etapa3_cierre_y_analisis(): void
    {
        $this->etapa = '3. Cierre de convocatoria y análisis de hojas de vida';
        $this->intentar('cierre', function () {
            if (count($this->post) < 12) {
                $this->ok('Etapa 2 completa (prerrequisito)', false, 'Solo ' . count($this->post) . ' postulaciones');
            }
            $conv = DB::table('th_convocatorias')->where('fase_id', $this->fase->id)->first();

            // Análisis con la convocatoria aún abierta
            $this->dia(5);
            $r = $this->como('instructorTh')->post('/talento-humano/postulaciones/' . ($this->post[1] ?? 0) . '/analisis', ['formacion' => 'Tecnólogo', 'habilidades' => 'Liderazgo']);
            $this->ok('Análisis con la convocatoria abierta se bloquea', DB::table('th_analisis_hv')->count() === 0 && str_contains($this->mensajes(), 'al cerrar la convocatoria'), $this->mensajes());

            // Cierra por fecha (día +13) y un aprendiz que llega tarde
            $this->dia(13);
            $tarde = DB::table('apprentices')->where('course_id', 438)->where('apprentice_status', 'EN FORMACIÓN')
                ->whereNotIn('person_id', collect($this->ap)->pluck('person_id'))->whereNotIn('person_id', array_column($this->salientes, 'person_id'))->value('person_id');
            $uTarde = $this->usuarioDePersona($tarde);
            $r = $this->como($uTarde)->get('/talento-humano/aprendiz/postularme');
            $this->ok('Convocatoria cerrada: un aprendiz tardío no puede postularse', $r->status() === 200 && (str_contains($r->getContent(), 'cerrada') || str_contains($r->getContent(), 'Cerrada')));
            $this->como($this->ap[3])->post('/talento-humano/aprendiz/postulacion', ['telefono' => '3100000000']);
            $this->ok('Convocatoria cerrada: el POST tardío no crea postulación', DB::table('th_postulaciones')->where('person_id', $tarde)->doesntExist());
            $this->como('gestor')->get('/talento-humano/postulaciones');
            $this->ok('La convocatoria quedó «cerrada» al llegar su fecha', DB::table('th_convocatorias')->where('id', $conv->id)->value('estado') === 'cerrada', DB::table('th_convocatorias')->where('id', $conv->id)->value('estado'));

            // Listado y detalle
            $r = $this->get('/talento-humano/postulaciones');
            $this->ok('Gestor ve las 12 postulaciones', $r->status() === 200);
            $this->ok('Gestor abre el detalle de una postulación con sus documentos', isset($this->post[1]) && $this->get("/talento-humano/postulaciones/{$this->post[1]}")->status() === 200);
            foreach (['aprendiz'] as $a) {
                $r = $this->como($a)->get('/talento-humano/postulaciones');
                $this->ok("{$a} no ve el listado de postulaciones (403)", $r->status() === 403, 'status ' . $r->status());
            }

            // Análisis de las 12 hojas de vida (Instructor de TH)
            $this->como('instructorTh');
            $this->post("/talento-humano/postulaciones/{$this->post[1]}/analisis", ['formacion' => '', 'habilidades' => '']);
            $this->ok('Análisis incompleto se rechaza', DB::table('th_analisis_hv')->count() === 0 && $this->mensajes() !== '', $this->mensajes());
            foreach ($this->post as $i => $pid) {
                $this->post("/talento-humano/postulaciones/{$pid}/analisis", ['formacion' => "Tecnólogo en formación (tp.{$i})", 'habilidades' => 'Comunicación, liderazgo y trabajo en equipo', 'observaciones' => 'Cumple el perfil']);
            }
            $this->ok('12 hojas de vida analizadas', DB::table('th_analisis_hv')->whereIn('postulacion_id', $this->post)->count() === 12, DB::table('th_analisis_hv')->count() . ' análisis');
            $this->post("/talento-humano/postulaciones/{$this->post[1]}/analisis", ['formacion' => 'Otro concepto', 'habilidades' => 'Otro concepto distinto']);
            $this->ok('Una hoja de vida ya analizada no se vuelve a analizar', DB::table('th_analisis_hv')->where('postulacion_id', $this->post[1])->count() === 1, $this->mensajes());
            $r = $this->como('aprendiz')->post("/talento-humano/postulaciones/{$this->post[2]}/analisis", ['formacion' => 'xxxxxx', 'habilidades' => 'yyyyyy']);
            $this->ok('El aprendiz no analiza hojas de vida (403)', $r->status() === 403, 'status ' . $r->status());
        });
    }

    // ================================================================== 4. prueba psicotécnica
    private array $k = [1 => 4, 2 => 4, 3 => 3, 4 => 3, 5 => 4, 6 => 3, 7 => 3, 8 => 3, 9 => 2, 10 => 2]; // respuestas de 25 pts (prueba de 100)
    private array $nivel = [1 => .90, 2 => .80, 3 => .80, 4 => .80, 5 => .70, 6 => .80, 7 => .75, 8 => .85, 9 => .50, 10 => .70]; // nivel en entrevistas

    private function etapa4_prueba_psicotecnica(): void
    {
        $this->etapa = '4. Prueba psicotécnica';
        $this->intentar('prueba', function () {
            $this->dia(14);
            $psi = $this->actor('psicologo');
            $pregunta = fn (int $n) => ['tipo' => 'seleccion', 'enunciado' => "Situación {$n}: ¿cómo actúa ante un imprevisto en la unidad productiva?",
                'opciones' => [['texto' => 'Lo analiza y propone una solución', 'puntaje' => 25], ['texto' => 'Pide ayuda', 'puntaje' => 10], ['texto' => 'Lo ignora', 'puntaje' => 0]]];
            $this->como($psi)->post('/talento-humano/pruebas-psicotecnicas', ['titulo' => 'Prueba E2E', 'preguntas' => []]);
            $this->ok('Prueba sin preguntas se rechaza', DB::table('th_cuestionarios')->where('titulo', 'Prueba E2E')->doesntExist(), $this->mensajes());
            $this->post('/talento-humano/pruebas-psicotecnicas', ['titulo' => 'Prueba E2E', 'preguntas' => [$pregunta(1), $pregunta(2), $pregunta(3), $pregunta(4)]]);
            $prueba = DB::table('th_cuestionarios')->where('titulo', 'Prueba E2E')->first();
            if (!$this->ok('El Psicólogo crea la prueba con 4 preguntas', $prueba && DB::table('th_cuestionario_preguntas')->where('cuestionario_id', $prueba->id)->count() === 4, $this->mensajes())) {
                return;
            }
            if ($prueba->estado !== 'vigente') {
                $this->patch("/talento-humano/pruebas-psicotecnicas/{$prueba->id}/estado", ['estado' => 'vigente']);
            }
            $this->ok('La prueba queda vigente', DB::table('th_cuestionarios')->where('id', $prueba->id)->value('estado') === 'vigente');
            foreach (['gestor' => 200, 'aprendiz' => 403, 'instructorTh' => 403] as $a => $esperado) {
                $this->ok("Listado de pruebas: {$a} → {$esperado}", $this->como($a)->get('/talento-humano/pruebas-psicotecnicas')->status() === $esperado);
            }

            // Antes de habilitar, el aprendiz no puede presentarla
            $r = $this->como($this->ap[1])->get('/talento-humano/aprendiz/prueba');
            $this->ok('Antes de habilitarla, el aprendiz ve que no está disponible', $r->status() === 200 && !str_contains($r->getContent(), 'Situación 1'));

            // Habilitar (Gestor)
            $url = "/talento-humano/fases/{$this->fase->id}/prueba";
            $plazo = today()->addDay()->toDateString(); // hasta el día +15, último día de la etapa
            $this->como('gestor')->post($url, ['cuestionario_id' => $prueba->id, 'plazo' => today()->addDays(40)->toDateString()]);
            $this->ok('Plazo fuera del cronograma se rechaza', DB::table('th_aplicaciones_prueba')->count() === 0, $this->mensajes());
            $this->post($url, ['cuestionario_id' => $prueba->id]);
            $this->ok('Sin plazo se rechaza', DB::table('th_aplicaciones_prueba')->count() === 0, $this->mensajes());
            $this->post($url, ['cuestionario_id' => $prueba->id, 'plazo' => $plazo]);
            $this->ok('Gestor habilita la prueba a las 12 hojas de vida analizadas', DB::table('th_aplicaciones_prueba')->whereIn('postulacion_id', $this->post)->where('estado', 'habilitada')->count() === 12, DB::table('th_aplicaciones_prueba')->count() . ' ' . $this->mensajes());
            $this->post($url, ['cuestionario_id' => $prueba->id, 'plazo' => $plazo]);
            $this->ok('Habilitar dos veces no duplica aplicaciones', DB::table('th_aplicaciones_prueba')->whereIn('postulacion_id', $this->post)->count() === 12);

            // Presentan 10 de 12 (tp.11 y tp.12 no la presentan)
            $preguntas = DB::table('th_cuestionario_preguntas')->where('cuestionario_id', $prueba->id)->orderBy('orden')->pluck('id')->all();
            $this->como($this->ap[1])->post('/talento-humano/aprendiz/prueba/enviar', ['respuestas' => [$preguntas[0] => 0]]);
            $this->ok('Enviar la prueba incompleta se rechaza', DB::table('th_aplicaciones_prueba')->where('postulacion_id', $this->post[1])->value('estado') !== 'presentada' && str_contains($this->mensajes(), 'Responda todas'), $this->mensajes());
            foreach ($this->k as $i => $buenas) {
                $this->como($this->ap[$i])->get('/talento-humano/aprendiz/prueba');
                $resp = [];
                foreach ($preguntas as $n => $pid) {
                    $resp[$pid] = $n < $buenas ? 0 : 2;
                }
                $this->post('/talento-humano/aprendiz/prueba/enviar', ['respuestas' => $resp]);
                $ap = DB::table('th_aplicaciones_prueba')->where('postulacion_id', $this->post[$i])->first();
                $this->ok("tp.{$i}: presenta la prueba y obtiene " . ($buenas * 25) . ' puntos', $ap && $ap->estado === 'presentada' && (float) $ap->puntaje === (float) ($buenas * 25), ($ap->estado ?? '?') . ' ' . ($ap->puntaje ?? '?') . ' ' . $this->mensajes());
            }
            $this->como($this->ap[1])->post('/talento-humano/aprendiz/prueba/enviar', ['respuestas' => [$preguntas[0] => 2]]);
            $this->ok('Una prueba ya presentada no se vuelve a presentar (puntaje intacto)', (float) DB::table('th_aplicaciones_prueba')->where('postulacion_id', $this->post[1])->value('puntaje') === 100.0);
            $r = $this->get('/talento-humano/aprendiz/prueba');
            $this->ok('El aprendiz no ve su puntaje al terminar (RN-063)', $r->status() === 200 && !str_contains($r->getContent(), '100 puntos') && !str_contains($r->getContent(), '100,0'));
            $r = $this->como('gestor')->get("/talento-humano/postulaciones/{$this->post[1]}");
            $this->ok('El Gestor no ve el puntaje ni las respuestas de la prueba (RN-063)', $r->status() === 200 && !preg_match('/Puntaje de la prueba|Respuestas de la prueba/i', $r->getContent()));

            // Vence el plazo (día +16): tp.11 y tp.12 quedan «no evaluados» solos
            $this->dia(16, 10);
            $this->como($this->ap[11])->get('/talento-humano/aprendiz/prueba');
            $this->como($this->ap[12])->get('/talento-humano/aprendiz/prueba');
            $this->como('gestor')->get("/talento-humano/fases/{$this->fase->id}/prueba");
            $this->ok('Vencido el plazo, tp.11 y tp.12 quedan «no evaluado» (no presentaron)', DB::table('th_postulaciones')->whereIn('id', [$this->post[11], $this->post[12]])->where('estado', 'no_evaluado')->count() === 2,
                DB::table('th_postulaciones')->whereIn('id', [$this->post[11], $this->post[12]])->pluck('estado')->implode(','));
            $this->ok('Los 10 que presentaron siguen «postulado»', DB::table('th_postulaciones')->whereIn('id', array_slice($this->post, 0, 10))->where('estado', 'postulado')->count() === 10);
        });
    }

    // ================================================================== 5. evaluadores y entrevistas
    private array $entrevista = []; // ['t'][i] y ['p'][g]
    private array $grupos = [[1, 2], [3, 4], [5, 6], [7, 8], [9, 10]];

    private function etapa5_evaluadores_y_entrevistas(): void
    {
        $this->etapa = '5. Evaluadores y programación de entrevistas';
        $this->intentar('entrevistas', function () {
            $f = $this->fase->id;
            $personaTec = $this->cuenta('th.tecnico')->person_id;   // instructor técnico de Producción agrícola
            $personaTec2 = $this->cuenta('th.tecnico2')->person_id; // instructor técnico de Producción ganadera
            $lider = $this->cuenta('yina')->person_id;
            $psico = $this->cuenta('th.psicologo')->person_id;

            // Designaciones de instructores técnicos con sus cargos de la fase (Administrador)
            $this->como('superLider');
            $this->post('/talento-humano/lider/designaciones', ['person_id' => $personaTec, 'tipos' => ['instructor_tecnico'], 'program_id' => 94, 'vigencia' => 'fase', 'cargos' => [$this->activado['AGR'], $this->activado['HER']]]);
            $this->post('/talento-humano/lider/designaciones', ['person_id' => $personaTec2, 'tipos' => ['instructor_tecnico'], 'program_id' => 10, 'vigencia' => 'fase', 'cargos' => [$this->activado['PEC']]]);
            $d1 = DB::table('th_designaciones')->where('person_id', $personaTec)->where('tipo', 'instructor_tecnico')->whereNull('fecha_retiro')->first();
            $this->ok('Administrador designa instructor técnico con sus cargos de la fase', $d1 && DB::table('th_designacion_cargos')->where('designacion_id', $d1->id)->count() === 2, $this->mensajes());
            $this->post('/talento-humano/lider/designaciones', ['person_id' => $personaTec, 'tipos' => ['instructor_tecnico'], 'program_id' => 94, 'vigencia' => 'fase']);
            $this->ok('La misma designación vigente no se repite', DB::table('th_designaciones')->where('person_id', $personaTec)->where('tipo', 'instructor_tecnico')->where('program_id', 94)->whereNull('fecha_retiro')->count() === 1, $this->mensajes());
            $this->post('/talento-humano/lider/designaciones', ['person_id' => $personaTec, 'tipos' => ['instructor_tecnico'], 'program_id' => 10, 'vigencia' => 'fase', 'cargos' => [999999]]);
            $this->ok('Vincular un cargo que no está activado en la fase se rechaza', DB::table('th_designaciones')->where('person_id', $personaTec)->where('program_id', 10)->doesntExist(), $this->mensajes());
            $r = $this->como('gestor')->post('/talento-humano/lider/designaciones', ['person_id' => $personaTec, 'tipos' => ['instructor_tecnico'], 'program_id' => 10, 'vigencia' => 'fase']);
            $this->ok('El Gestor no crea designaciones (403)', $r->status() === 403, 'status ' . $r->status());
            $r = $this->como($this->ap[1])->get('/talento-humano/aprendiz');
            $this->ok('Panel del aprendiz abre', $r->status() === 200, 'status ' . $r->status());
            $r = $this->como('#th.tecnico')->get('/talento-humano/panel');
            $this->ok('Panel del Instructor técnico muestra «Mis cargos» de la fase', $r->status() === 200 && str_contains($r->getContent(), 'Mis cargos') && str_contains($r->getContent(), 'Gestor Agrícola'), 'status ' . $r->status() . ' ' . mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('#<(style|script).*?</>#si', '', $r->getContent())))), 0, 900));

            // Evaluadores (Gestor)
            $this->como('gestor');
            $r = $this->get("/talento-humano/fases/{$f}/evaluadores");
            $conv = DB::table('th_convocatorias')->where('fase_id', $f)->first();
            $this->ok('Evaluadores: se incluyen siempre el Líder y los instructores de las fichas', $r->status() === 200 && DB::table('th_convocatoria_evaluadores')->where('convocatoria_id', $conv->id)->where('person_id', $lider)->exists());
            foreach ([['tecnico', $personaTec], ['tecnico', $personaTec2], ['psicologico', $psico]] as [$tipo, $pid]) {
                $this->post("/talento-humano/fases/{$f}/evaluadores", ['tipo' => $tipo, 'person_id' => $pid]);
            }
            $this->ok('Gestor agrega 2 evaluadores técnicos y 1 psicológico', DB::table('th_convocatoria_evaluadores')->where('convocatoria_id', $conv->id)->whereIn('person_id', [$personaTec, $personaTec2, $psico])->count() === 3, $this->mensajes());
            $this->post("/talento-humano/fases/{$f}/evaluadores", ['tipo' => 'tecnico', 'person_id' => 999999]);
            $this->ok('Un evaluador que no está en la lista se rechaza', DB::table('th_convocatoria_evaluadores')->where('convocatoria_id', $conv->id)->where('person_id', 999999)->doesntExist(), $this->mensajes());
            $ev = DB::table('th_convocatoria_evaluadores')->where('convocatoria_id', $conv->id)->where('person_id', $lider)->first();
            $this->delete("/talento-humano/fases/{$f}/evaluadores/{$ev->id}");
            $this->ok('El Líder (evaluador obligatorio) no se puede quitar', DB::table('th_convocatoria_evaluadores')->where('id', $ev->id)->whereNull('retirado_en')->exists(), $this->mensajes());
            $r = $this->como('instructorTh')->get("/talento-humano/fases/{$f}/evaluadores");
            $this->ok('El Instructor de TH consulta los evaluadores', in_array($r->status(), [200, 403]), 'status ' . $r->status());

            // Programación de entrevistas
            $url = "/talento-humano/fases/{$f}/entrevistas";
            $dia = today()->addDay()->toDateString(); // día +17, dentro del rango +16..+20
            $this->como('gestor')->get("{$url}/programar");
            $evalT = fn (int $i) => [$lider, $i <= 6 ? $personaTec : $personaTec2];
            $this->post($url, ['tipo' => 'tecnica', 'modalidad' => 'individual', 'postulaciones' => [$this->post[11]], 'fecha' => $dia, 'hora' => '08:00', 'lugar' => 'Sala 1', 'evaluadores' => [$lider]]);
            $this->ok('No se cita a quien no presentó la prueba (tp.11)', DB::table('th_entrevistas')->where('convocatoria_id', $conv->id)->count() === 0 && str_contains($this->mensajes(), 'prerrequisito'), $this->mensajes());
            $this->post($url, ['tipo' => 'tecnica', 'modalidad' => 'individual', 'postulaciones' => [$this->post[1]], 'fecha' => $dia, 'hora' => '08:00', 'lugar' => 'Sala 1']);
            $this->ok('Sin evaluador se rechaza', DB::table('th_entrevistas')->where('convocatoria_id', $conv->id)->count() === 0, $this->mensajes());
            $this->post($url, ['tipo' => 'tecnica', 'modalidad' => 'individual', 'postulaciones' => [$this->post[1]], 'fecha' => today()->addDays(30)->toDateString(), 'hora' => '08:00', 'lugar' => 'Sala 1', 'evaluadores' => [$lider]]);
            $this->ok('Fecha fuera del cronograma se rechaza', DB::table('th_entrevistas')->where('convocatoria_id', $conv->id)->count() === 0, $this->mensajes());
            $this->post($url, ['tipo' => 'tecnica', 'modalidad' => 'individual', 'postulaciones' => [$this->post[1]], 'fecha' => $dia, 'hora' => '08:00']);
            $this->ok('Sin lugar se rechaza', DB::table('th_entrevistas')->where('convocatoria_id', $conv->id)->count() === 0, $this->mensajes());
            foreach (range(1, 10) as $i) {
                $this->post($url, ['tipo' => 'tecnica', 'modalidad' => $i === 1 ? 'grupal' : 'individual', 'postulaciones' => [$this->post[$i]], 'fecha' => $dia, 'hora' => sprintf('%02d:00', 7 + $i), 'lugar' => 'Sala técnica', 'evaluadores' => $evalT($i)]);
                $e = DB::table('th_entrevista_aspirantes as ea')->join('th_entrevistas as e', 'e.id', '=', 'ea.entrevista_id')->where('ea.postulacion_id', $this->post[$i])->where('e.tipo', 'tecnica')->value('e.id');
                $this->entrevista['t'][$i] = $e;
                $this->ok("tp.{$i}: entrevista técnica individual programada con 2 evaluadores", $e && DB::table('th_entrevista_evaluadores')->where('entrevista_id', $e)->count() === 2, $this->mensajes());
            }
            $this->ok('La técnica pedida como «grupal» se fuerza a individual (HU-027A esc. 4)', DB::table('th_entrevistas')->where('id', $this->entrevista['t'][1] ?? 0)->value('modalidad') === 'individual');
            $this->post($url, ['tipo' => 'tecnica', 'modalidad' => 'individual', 'postulaciones' => [$this->post[1]], 'fecha' => $dia, 'hora' => '18:00', 'lugar' => 'Sala técnica', 'evaluadores' => [$lider]]);
            $this->ok('Un aspirante no se cita dos veces a la misma entrevista técnica', DB::table('th_entrevista_aspirantes')->where('postulacion_id', $this->post[1])->count() === 1, $this->mensajes());
            $this->post($url, ['tipo' => 'psicologica', 'modalidad' => 'individual', 'postulaciones' => [$this->post[1], $this->post[2]], 'fecha' => $dia, 'hora' => '07:00', 'lugar' => 'Sala psicología', 'evaluadores' => [$psico]]);
            $this->ok('Una entrevista individual no admite varios aspirantes', DB::table('th_entrevistas')->where('tipo', 'psicologica')->count() === 0, $this->mensajes());
            foreach ($this->grupos as $g => [$a, $b]) {
                $this->post($url, ['tipo' => 'psicologica', 'modalidad' => 'grupal', 'postulaciones' => [$this->post[$a], $this->post[$b]], 'fecha' => today()->addDays(2)->toDateString(), 'hora' => sprintf('%02d:00', 8 + $g), 'lugar' => 'Sala psicología', 'evaluadores' => [$psico]]);
                $e = DB::table('th_entrevista_aspirantes as ea')->join('th_entrevistas as e', 'e.id', '=', 'ea.entrevista_id')->where('ea.postulacion_id', $this->post[$a])->where('e.tipo', 'psicologica')->value('e.id');
                $this->entrevista['p'][$g] = $e;
                $this->ok("Entrevista psicológica grupal tp.{$a} + tp.{$b} programada", $e && DB::table('th_entrevista_aspirantes')->where('entrevista_id', $e)->count() === 2, $this->mensajes());
            }
            foreach (['instructorTh' => 403, 'lider' => 403, 'psicologo' => 403, 'aprendiz' => 403] as $a => $cod) {
                $r = $this->como($a)->post($url, ['tipo' => 'tecnica', 'modalidad' => 'individual', 'postulaciones' => [$this->post[1]], 'fecha' => $dia, 'hora' => '19:00', 'lugar' => 'x', 'evaluadores' => [$lider]]);
                $this->ok("Solo el Gestor programa entrevistas ({$a} → 403)", $r->status() === $cod, 'status ' . $r->status());
            }
            $this->como('gestor');
            $this->ok('Lista de entrevistas programadas abre', $this->get($url)->status() === 200);
        });
    }

    // ================================================================== 6. calificación
    private function etapa6_calificacion(): void
    {
        $this->etapa = '6. Calificación de entrevistas';
        $this->intentar('calificación', function () {
            $this->dia(17, 12); // día de las entrevistas
            $lider = $this->cuenta('yina');
            $psico = $this->actor('psicologo');

            $formato = fn (int $personId, string $tipo) => DB::table('th_cuestionarios')->where('autor_id', $personId)->where('tipo', $tipo)->where('estado', 'vigente')->orderByDesc('version')->first();
            $puntajes = fn (object $f, float $nivel) => DB::table('th_cuestionario_preguntas')->where('cuestionario_id', $f->id)->orderBy('orden')->get()
                ->mapWithKeys(fn ($p) => [$p->id => round((float) $p->puntaje_maximo * $nivel, 2)])->all();

            // Cada evaluador técnico arma su formato (se crea con ítems base que suman 100) y lo ajusta (HU-040A/B)
            $this->como($lider)->get('/talento-humano/entrevistas/formato');
            $fl = $formato($lider->person_id, 'entrevista_tecnica');
            $this->ok('El formato técnico se crea con ítems base que suman exactamente 100', $fl && (float) DB::table('th_cuestionario_preguntas')->where('cuestionario_id', $fl->id)->sum('puntaje_maximo') === 100.0);
            $this->post('/talento-humano/entrevistas/formato', ['cuestionario_id' => $fl->id, 'preguntas' => [['enunciado' => 'Presentación', 'puntaje' => 60], ['enunciado' => 'Conocimiento', 'puntaje' => 50]]]);
            $this->ok('Formato que suma 110 se rechaza (debe sumar exactamente 100)', str_contains($this->mensajes(), 'exactamente 100'), $this->mensajes());
            $this->post('/talento-humano/entrevistas/formato', ['cuestionario_id' => $fl->id, 'preguntas' => [['enunciado' => 'Presentación', 'puntaje' => 60], ['enunciado' => 'Conocimiento', 'puntaje' => 40]]]);
            $this->ok('El Líder personaliza su formato (2 preguntas, 100 puntos)', DB::table('th_cuestionario_preguntas')->where('cuestionario_id', $fl->id)->count() === 2 || DB::table('th_cuestionario_preguntas as q')->join('th_cuestionarios as c', 'c.id', '=', 'q.cuestionario_id')->where('c.autor_id', $lider->person_id)->where('c.estado', 'vigente')->count() === 2, $this->mensajes());
            foreach (['#th.tecnico', '#th.tecnico2'] as $quien) {
                $this->como($quien)->get('/talento-humano/entrevistas/formato');
                $ft = $formato($this->cuenta(substr($quien, 1))->person_id, 'entrevista_tecnica');
                $this->ok("{$quien}: su formato técnico queda listo", (bool) $ft);
            }
            $r = $this->como('gestor')->get('/talento-humano/entrevistas/formato');
            $this->ok('El Gestor no tiene formato de entrevista (403)', $r->status() === 403, 'status ' . $r->status());

            // Negativos
            $e1 = $this->entrevista['t'][1] ?? 0;
            $r = $this->como($this->ap[1])->get("/talento-humano/entrevistas/{$e1}/calificar/{$this->post[1]}");
            $this->ok('El aprendiz no califica entrevistas (403)', $r->status() === 403, 'status ' . $r->status());
            $r = $this->como('gestor')->get("/talento-humano/entrevistas/{$e1}/calificar/{$this->post[1]}");
            $this->ok('El Gestor no califica (403)', $r->status() === 403, 'status ' . $r->status());
            $r = $this->como('#th.tecnico2')->get("/talento-humano/entrevistas/{$e1}/calificar/{$this->post[1]}");
            $this->ok('Un instructor que no es evaluador de esa entrevista no puede calificar (403)', $r->status() === 403, 'status ' . $r->status());
            $r = $this->como($psico)->get("/talento-humano/entrevistas/{$e1}/calificar/{$this->post[1]}");
            $this->ok('El Psicólogo no califica la entrevista técnica (403)', $r->status() === 403, 'status ' . $r->status());

            // Técnica individual: Líder + instructor técnico (cada uno con su formato)
            foreach (range(1, 10) as $i) {
                $e = $this->entrevista['t'][$i] ?? null;
                if (!$e) {
                    $this->ok("tp.{$i}: entrevista técnica existe", false, 'no se programó');
                    continue;
                }
                $tecnico = $i <= 6 ? $this->cuenta('th.tecnico') : $this->cuenta('th.tecnico2');
                foreach ([$lider, $tecnico] as $evaluador) {
                    $url = "/talento-humano/entrevistas/{$e}/calificar/{$this->post[$i]}";
                    $this->como($evaluador);
                    $g = $this->get($url);
                    $f = $formato($evaluador->person_id, 'entrevista_tecnica');
                    if (!$this->ok("tp.{$i}: {$evaluador->nickname} abre la calificación y tiene su formato técnico", $g->status() === 200 && $f, 'status ' . $g->status() . ' → ' . $g->headers->get('Location') . ' ' . $this->mensajes())) {
                        continue;
                    }
                    if ($i === 1 && $evaluador->id === $lider->id) {
                        $mal = $puntajes($f, 1.0);
                        $primero = array_key_first($mal);
                        $mal[$primero] = (float) DB::table('th_cuestionario_preguntas')->where('id', $primero)->value('puntaje_maximo') + 5;
                        $this->post($url, ['cuestionario_id' => $f->id, 'puntajes' => $mal, 'observaciones' => 'x']);
                        $this->ok('Puntaje mayor al máximo de la pregunta se rechaza', DB::table('th_calificaciones')->where('postulacion_id', $this->post[1])->count() === 0 && $this->mensajes() !== '', $this->mensajes());
                        $this->post($url, ['cuestionario_id' => $f->id, 'puntajes' => $puntajes($f, 1.0), 'observaciones' => '']);
                        $this->ok('Sin observaciones se rechaza', DB::table('th_calificaciones')->where('postulacion_id', $this->post[1])->count() === 0, $this->mensajes());
                        $this->post($url, ['cuestionario_id' => $f->id, 'puntajes' => array_slice($puntajes($f, 1.0), 0, 1, true), 'observaciones' => 'Parcial']);
                        $this->ok('Dejar preguntas sin calificar se rechaza', DB::table('th_calificaciones')->where('postulacion_id', $this->post[1])->count() === 0, $this->mensajes());
                    }
                    $this->post($url, ['cuestionario_id' => $f->id, 'puntajes' => $puntajes($f, $this->nivel[$i]), 'observaciones' => "Entrevista técnica de tp.{$i}"]);
                    $c = DB::table('th_calificaciones')->where('postulacion_id', $this->post[$i])->where('evaluador_id', $evaluador->person_id)->first();
                    $this->ok("tp.{$i}: {$evaluador->nickname} califica (" . ($this->nivel[$i] * 100) . ' sobre 100)', $c && abs((float) $c->puntaje - $this->nivel[$i] * 100) < 0.05, ($c->puntaje ?? 'sin calificación') . ' ' . $this->mensajes());
                }
            }
            $this->ok('20 calificaciones técnicas guardadas', DB::table('th_calificaciones')->whereIn('postulacion_id', $this->post)->count() === 20, (string) DB::table('th_calificaciones')->count());

            // Reedición
            if (isset($this->entrevista['t'][1])) {
                $f = $formato($lider->person_id, 'entrevista_tecnica');
                $this->como($lider)->post("/talento-humano/entrevistas/{$this->entrevista['t'][1]}/calificar/{$this->post[1]}", ['cuestionario_id' => $f->id, 'puntajes' => $puntajes($f, $this->nivel[1]), 'observaciones' => 'Reedición']);
                $this->ok('Recalificar no duplica la calificación del mismo evaluador', DB::table('th_calificaciones')->where('postulacion_id', $this->post[1])->where('evaluador_id', $lider->person_id)->count() === 1);
            }

            // Psicológica grupal (nota única 0–10 por aprendiz)
            foreach ($this->grupos as $g => [$a, $b]) {
                $e = $this->entrevista['p'][$g] ?? null;
                if (!$e) {
                    $this->ok('Entrevista psicológica del grupo ' . ($g + 1) . ' existe', false, 'no se programó');
                    continue;
                }
                $url = "/talento-humano/entrevistas/{$e}/calificar/{$this->post[$a]}";
                $x = $this->como($psico)->get($url);
                $f = $formato($psico->person_id, 'entrevista_psicologica');
                if (!$this->ok("Psicólogo abre la entrevista grupal tp.{$a}+tp.{$b} con su formato de nota única", $x->status() === 200 && $f, 'status ' . $x->status())) {
                    continue;
                }
                $pregunta = DB::table('th_cuestionario_preguntas')->where('cuestionario_id', $f->id)->first();
                $this->ok('El formato psicológico es una sola pregunta con máximo 10', DB::table('th_cuestionario_preguntas')->where('cuestionario_id', $f->id)->count() === 1 && (float) $pregunta->puntaje_maximo === 10.0);
                $this->post($url, ['cuestionario_id' => $f->id, 'puntajes' => [$this->post[$a] => [$pregunta->id => 11], $this->post[$b] => [$pregunta->id => 5]], 'observaciones' => [$this->post[$a] => 'ok', $this->post[$b] => 'ok']]);
                $this->ok('Nota psicológica mayor a 10 se rechaza (grupo completo o nada)', DB::table('th_calificaciones')->whereIn('postulacion_id', [$this->post[$a], $this->post[$b]])->where('evaluador_id', $psico->person_id)->count() === 0, $this->mensajes());
                $this->post($url, ['cuestionario_id' => $f->id,
                    'puntajes' => [$this->post[$a] => [$pregunta->id => $this->nivel[$a] * 10], $this->post[$b] => [$pregunta->id => $this->nivel[$b] * 10]],
                    'observaciones' => [$this->post[$a] => 'Entrevista psicológica', $this->post[$b] => 'Entrevista psicológica']]);
                $cs = DB::table('th_calificaciones')->whereIn('postulacion_id', [$this->post[$a], $this->post[$b]])->where('evaluador_id', $psico->person_id)->pluck('puntaje', 'postulacion_id');
                $this->ok("Psicólogo califica al grupo tp.{$a}+tp.{$b}", $cs->count() === 2 && abs((float) $cs[$this->post[$a]] - $this->nivel[$a] * 100) < 0.05 && abs((float) $cs[$this->post[$b]] - $this->nivel[$b] * 100) < 0.05, $cs->toJson() . ' ' . $this->mensajes());
            }
            $this->ok('30 calificaciones en total (20 técnicas + 10 psicológicas)', DB::table('th_calificaciones')->whereIn('postulacion_id', $this->post)->count() === 30, (string) DB::table('th_calificaciones')->count());

            // Totales: prueba + promedio de entrevistas
            $mal = [];
            foreach (range(1, 10) as $i) {
                $esperado = $this->k[$i] * 25 + $this->nivel[$i] * 100;
                $real = DB::table('th_postulaciones')->where('id', $this->post[$i])->value('puntaje_total');
                if ($real === null || abs((float) $real - $esperado) > 0.1) {
                    $mal[] = "tp.{$i}: esperado {$esperado}, real " . ($real ?? 'null');
                }
            }
            $this->ok('Puntaje total de cada aprendiz = prueba + promedio de evaluadores', $mal === [], implode('; ', $mal));
            $this->ok('«Mis entrevistas» del Psicólogo abre', $this->como($psico)->get('/talento-humano/entrevistas')->status() === 200);
            $this->ok('«Mis entrevistas» del instructor técnico abre', $this->como('#th.tecnico')->get('/talento-humano/entrevistas')->status() === 200);
        });
    }

    // ================================================================== 7. selección
    /** @var array<string,int> clave de cargo => th_convocatoria_cargos.id */
    private array $cc = [];

    private function validarCargo(string $clave, array $elegidos, string $justificacion = ''): void
    {
        $this->post("/talento-humano/seleccion/validar/{$this->cc[$clave]}", ['candidatos_ids' => $elegidos, 'justificacion' => $justificacion]);
    }

    private function seleccionados(string $clave): array
    {
        return DB::table('th_selecciones')->where('convocatoria_cargo_id', $this->cc[$clave])->whereIn('estado', ['validada', 'ajustada'])->whereNotNull('postulacion_id')->pluck('postulacion_id')->sort()->values()->all();
    }

    private function etapa7_seleccion(): void
    {
        $this->etapa = '7. Propuesta, empate y validación de la selección';
        $this->intentar('selección', function () {
            $this->dia(19);
            $f = $this->fase->id;
            $conv = DB::table('th_convocatorias')->where('fase_id', $f)->first();
            $this->cc = DB::table('th_convocatoria_cargos as c')->where('c.convocatoria_id', $conv->id)->pluck('c.id', 'c.cargo_activado_id')
                ->mapWithKeys(fn ($ccId, $caId) => [array_search($caId, $this->activado) => $ccId])->all();

            $this->como('gestor');
            $this->ok('Gestor abre la propuesta de selección', $this->get("/talento-humano/fases/{$f}/seleccion")->status() === 200);
            $this->post("/talento-humano/fases/{$f}/seleccion/calcular");
            $this->ok('Gestor calcula la selección', !session()->has('errors'), $this->mensajes());
            $prop = fn (string $k) => DB::table('th_selecciones')->where('convocatoria_cargo_id', $this->cc[$k])->where('estado', 'propuesta')->whereNotNull('postulacion_id')->pluck('postulacion_id')->sort()->values()->all();
            $this->ok('Propuesta Gestor Agrícola → tp.01 (190 pts, 1.ª opción, mayor puntaje)', $prop('AGR') === [$this->post[1]], json_encode($prop('AGR')));
            $this->ok('Propuesta Gerente de Producción → tp.05 (170 pts)', $prop('GER') === [$this->post[5]], json_encode($prop('GER')));
            $this->ok('Propuesta Gestor Pecuario → tp.08 (160 pts, supera a tp.07 con 150)', $prop('PEC') === [$this->post[8]], json_encode($prop('PEC')));
            $this->ok('Propuesta Gestor de TH: 2 cupos de entre tp.03, tp.04 y tp.06 (empate a 155)', count($prop('GTH')) === 2 && count(array_diff($prop('GTH'), [$this->post[3], $this->post[4], $this->post[6]])) === 0, json_encode($prop('GTH')));
            $this->ok('Propuesta Líder de herramientas: nadie la eligió → queda vacante', $prop('HER') === []);
            $this->ok('El Gestor propone pero no valida (403 al validar)', $this->post("/talento-humano/seleccion/validar/{$this->cc['AGR']}", ['candidatos_ids' => [$this->post[1]]])->status() === 403);

            foreach (['psicologo', 'aprendiz', 'tecnico'] as $a) {
                $r = $this->como($a)->post("/talento-humano/seleccion/validar/{$this->cc['AGR']}", ['candidatos_ids' => [$this->post[1]]]);
                $this->ok("{$a} no valida la selección (403)", $r->status() === 403, 'status ' . $r->status());
            }

            // Líder valida AGR y PEC; el Instructor de TH valida GER (ambos pueden)
            $this->como('superLider');
            $this->ok('Líder abre la pantalla de validación de un cargo', $this->get("/talento-humano/seleccion/validar/{$this->cc['AGR']}")->status() === 200);
            $this->post("/talento-humano/seleccion/validar/{$this->cc['AGR']}", ['candidatos_ids' => [$this->post[1], $this->post[2]]]);
            $this->ok('Elegir más aspirantes que cupos se rechaza (1 cupo)', $this->seleccionados('AGR') === [] && str_contains($this->mensajes(), 'cupo'), $this->mensajes());
            $this->validarCargo('AGR', [$this->post[1]]);
            $this->ok('Líder valida Gestor Agrícola con la propuesta (sin justificación)', $this->seleccionados('AGR') === [$this->post[1]], $this->mensajes());
            $this->validarCargo('AGR', [$this->post[1]]);
            $this->ok('Un cargo validado no se vuelve a validar', str_contains($this->mensajes(), 'ya fue validado'), $this->mensajes());
            $this->validarCargo('PEC', [$this->post[7]]);
            $this->ok('Cambiar la propuesta (tp.07 en vez de tp.08) exige justificación', $this->seleccionados('PEC') === [] && str_contains($this->mensajes(), 'justificación'), $this->mensajes());
            $this->validarCargo('PEC', [$this->post[8]]);
            $this->ok('Líder valida Gestor Pecuario con tp.08', $this->seleccionados('PEC') === [$this->post[8]], $this->mensajes());
            $this->como('instructorTh');
            $this->validarCargo('GER', [$this->post[5]]);
            $this->ok('El Instructor de TH también valida (Gerente de Producción → tp.05)', $this->seleccionados('GER') === [$this->post[5]], $this->mensajes());

            // Gestor de TH: empate de tres aspirantes por dos cupos
            $this->como('superLider');
            $this->validarCargo('GTH', [$this->post[3], $this->post[4]]);
            $this->ok('Con empate, validar sin justificación se rechaza', $this->seleccionados('GTH') === [] && str_contains($this->mensajes(), 'justificación'), $this->mensajes());
            $this->validarCargo('GTH', [$this->post[3], $this->post[4], $this->post[6]], 'Tres aspirantes');
            $this->ok('Más aspirantes que cupos (3 para 2) se rechaza', $this->seleccionados('GTH') === [], $this->mensajes());
            $this->validarCargo('GTH', [$this->post[1], $this->post[3]], 'Intento con uno ya seleccionado');
            $this->ok('No se puede elegir a quien ya fue seleccionado en otro cargo (tp.01)', $this->seleccionados('GTH') === [] && str_contains($this->mensajes(), 'no estén seleccionados'), $this->mensajes());
            $this->validarCargo('GTH', [$this->post[3], $this->post[11]], 'Intento con un aspirante sin evaluación');
            $this->ok('No se puede elegir a un aspirante no evaluado (tp.11)', $this->seleccionados('GTH') === [], $this->mensajes());
            $this->validarCargo('GTH', [$this->post[3], $this->post[6]], 'Empate a 155 puntos entre tp.03, tp.04 y tp.06: se elige por la entrevista técnica y la actitud');
            $this->ok('Líder resuelve el empate con justificación (tp.03 y tp.06)', $this->seleccionados('GTH') === [$this->post[3], $this->post[6]], $this->mensajes());
            $this->validarCargo('HER', []);
            $this->ok('Líder declara vacante el Líder de herramientas (nadie postuló)', DB::table('th_selecciones')->where('convocatoria_cargo_id', $this->cc['HER'])->whereIn('estado', ['validada', 'ajustada'])->whereNull('postulacion_id')->exists(), $this->mensajes());

            // Estados resultantes
            $estados = DB::table('th_postulaciones')->whereIn('id', $this->post)->pluck('estado', 'id');
            $mal = [];
            foreach ([1 => 'seleccionado', 3 => 'seleccionado', 5 => 'seleccionado', 6 => 'seleccionado', 8 => 'seleccionado', 2 => 'no_seleccionado', 4 => 'no_seleccionado', 7 => 'no_seleccionado', 9 => 'no_seleccionado', 10 => 'no_seleccionado', 11 => 'no_evaluado', 12 => 'no_evaluado'] as $i => $esperado) {
                if (($estados[$this->post[$i]] ?? null) !== $esperado) {
                    $mal[] = "tp.{$i}: esperado {$esperado}, real " . ($estados[$this->post[$i]] ?? '?');
                }
            }
            $this->ok('Estados: 5 seleccionados, 5 no seleccionados (al comité) y 2 no evaluados', $mal === [], implode('; ', $mal));
            $this->ok('Todo quedó en auditoría con la designación de quien validó', DB::table('audits')->whereIn('event', ['seleccion_validada', 'seleccion_ajustada'])->count() >= 5);
        });
    }

    // ================================================================== 8. reubicación y acta
    private function etapa8_reubicacion_y_acta(): void
    {
        $this->etapa = '8. Comité de reubicación y acta de seleccionados';
        $this->intentar('acta', function () {
            $f = $this->fase->id;
            $conv = DB::table('th_convocatorias')->where('fase_id', $f)->first();
            $convM = \Modules\TalentoHumano\Entities\Convocatoria::find($conv->id);
            $this->dia(20);

            // El acta no se publica con casos del comité pendientes
            $this->como('gestor')->post("/talento-humano/fases/{$f}/acta/publicar");
            $this->ok('El acta no se publica con decisiones del comité pendientes', DB::table('th_actas')->where('tipo', 'seleccionados')->where('fase_id', $f)->doesntExist(), $this->mensajes());

            $this->como('#th.tecnico');
            $this->ok('El instructor técnico solo consulta el comité de reubicación (200)', $this->get('/talento-humano/seleccion/reubicaciones')->status() === 200);
            $integrantes = \Modules\TalentoHumano\Support\ComiteReubicacion::integrantes($convM)->pluck('id')->map(fn ($v) => (int) $v)->all();
            $this->ok('El comité tiene integrantes (Líder, instructores y psicólogo evaluadores)', count($integrantes) >= 3, (string) count($integrantes));
            $pendientes = \Modules\TalentoHumano\Support\ComiteReubicacion::pendientes($convM)->pluck('id')->sort()->values()->all();
            $this->ok('Pasan al comité exactamente los 5 no seleccionados (tp.02, 04, 07, 09, 10)', $pendientes === collect([2, 4, 7, 9, 10])->map(fn ($i) => $this->post[$i])->sort()->values()->all(), json_encode($pendientes));
            foreach (['gestor', 'instructorTh', 'aprendiz', 'tecnico'] as $a) {
                $r = $this->como($a)->post('/talento-humano/seleccion/reubicaciones', ['postulacion_id' => $this->post[2], 'cargo_activado_id' => 'sin_cargo', 'participantes' => $integrantes, 'fecha_reunion' => today()->toDateString(), 'justificacion' => 'x']);
                $this->ok("{$a} no registra decisiones del comité (403)", $r->status() === 403, 'status ' . $r->status());
            }

            $reub = fn (int $i, string|int $cargo, array $extra = []) => $this->post('/talento-humano/seleccion/reubicaciones', $extra + [
                'postulacion_id' => $this->post[$i], 'cargo_activado_id' => (string) $cargo, 'participantes' => $integrantes, 'fecha_reunion' => today()->toDateString(), 'justificacion' => '']);
            $this->como('superLider');
            $reub(2, $this->activado['HER'], ['fecha_reunion' => today()->subDay()->toDateString()]);
            $this->ok('La reunión del comité solo se registra con la fecha de hoy', DB::table('th_reubicaciones')->count() === 0 && $this->mensajes() !== '', $this->mensajes());
            $reub(2, $this->activado['HER'], ['participantes' => []]);
            $this->ok('Sin participantes de la reunión se rechaza', DB::table('th_reubicaciones')->count() === 0, $this->mensajes());
            $reub(7, $this->activado['HER']);
            $this->ok('Reubicar a un aprendiz ganadero en un cargo no compatible exige justificación', DB::table('th_reubicaciones')->count() === 0 && str_contains($this->mensajes(), 'justificación'), $this->mensajes());
            $reub(2, $this->activado['HER']);
            $this->ok('tp.02 (agrícola) se reubica en Líder de herramientas, cargo compatible', DB::table('th_reubicaciones')->where('postulacion_id', $this->post[2])->where('cargo_activado_id', $this->activado['HER'])->exists() && DB::table('th_postulaciones')->where('id', $this->post[2])->value('estado') === 'reubicado', $this->mensajes());
            $reub(9, $this->activado['HER'], ['justificacion' => 'Compatible por experiencia']);
            $this->ok('Un cargo sin cupos vacantes no recibe más reubicados', DB::table('th_reubicaciones')->where('postulacion_id', $this->post[9])->doesntExist() && str_contains($this->mensajes(), 'cupos'), $this->mensajes());
            $reub(4, 'sin_cargo');
            $this->ok('«Sin cargo asignado» exige justificación', DB::table('th_reubicaciones')->where('postulacion_id', $this->post[4])->doesntExist(), $this->mensajes());
            foreach ([4, 7, 9, 10] as $i) {
                $reub($i, 'sin_cargo', ['justificacion' => "Sin vacantes compatibles para tp.{$i} en esta fase"]);
            }
            $this->ok('Los otros 4 quedan «sin cargo asignado» con justificación', DB::table('th_reubicaciones')->whereNull('cargo_activado_id')->count() === 4, (string) DB::table('th_reubicaciones')->count());
            $this->ok('Las 5 decisiones quedaron en auditoría', DB::table('audits')->where('event', 'reubicacion_registrada')->count() === 5);
            $reub(2, 'sin_cargo', ['justificacion' => 'otra']);
            $this->ok('Un aprendiz ya decidido no se vuelve a reubicar', DB::table('th_reubicaciones')->where('postulacion_id', $this->post[2])->count() === 1, $this->mensajes());

            // Acta de seleccionados
            $this->dia(22);
            $this->como('gestor');
            $this->ok('Gestor abre el acta de seleccionados', $this->get("/talento-humano/fases/{$f}/acta")->status() === 200);
            foreach (['instructorTh', 'aprendiz', 'psicologo'] as $a) {
                $r = $this->como($a)->post("/talento-humano/fases/{$f}/acta/publicar");
                $this->ok("{$a} no publica el acta (403)", $r->status() === 403, 'status ' . $r->status());
            }
            $this->como('gestor')->post("/talento-humano/fases/{$f}/acta/publicar");
            $acta = DB::table('th_actas')->where('tipo', 'seleccionados')->where('fase_id', $f)->first();
            $this->ok('Gestor publica el acta de seleccionados', $acta && $acta->estado === 'publicada', $this->mensajes());
            $asig = DB::table('th_asignaciones')->where('fase_id', $f)->get();
            $esperadas = collect([1 => 'AGR', 3 => 'GTH', 5 => 'GER', 6 => 'GTH', 8 => 'PEC', 2 => 'HER']);
            $mal = [];
            foreach ($esperadas as $i => $clave) {
                $a = $asig->firstWhere('person_id', $this->ap[$i]->person_id);
                if (!$a || (int) $a->cargo_id !== $this->cargo[$clave] || $a->estado !== 'asignada') {
                    $mal[] = "tp.{$i} → {$clave}: " . ($a ? "cargo {$a->cargo_id} {$a->estado}" : 'sin asignación');
                }
            }
            $this->ok('Se crean 6 asignaciones «asignada» (5 del acta + 1 reubicación) con el cargo correcto', $asig->count() === 6 && $mal === [], implode('; ', $mal) . ' total=' . $asig->count());
            $this->ok('Origen: 5 por acta y 1 por reubicación', $asig->where('origen', 'acta')->count() === 5 && $asig->where('origen', 'reubicacion')->count() === 1);
            $this->ok('Convocatoria finalizada y fase en «empalme»', DB::table('th_convocatorias')->where('id', $conv->id)->value('estado') === 'finalizada' && DB::table('th_fases')->where('id', $f)->value('estado') === 'empalme');
            $this->ok('Los 12 quedan con su resultado final (ninguno sigue «postulado»)', DB::table('th_postulaciones')->whereIn('id', $this->post)->where('estado', 'postulado')->count() === 0);
            $this->como('gestor')->post("/talento-humano/fases/{$f}/acta/publicar");
            $this->ok('El acta no se publica dos veces', DB::table('th_actas')->where('tipo', 'seleccionados')->where('fase_id', $f)->count() === 1 && DB::table('th_asignaciones')->where('fase_id', $f)->count() === 6, $this->mensajes());

            // Cada aprendiz ve su resultado y el acta; quien no postuló no la ve
            foreach ([1 => 'Gestor Agrícola', 4 => null] as $i => $cargo) {
                $r = $this->como($this->ap[$i])->get('/talento-humano/aprendiz/mi-postulacion');
                $this->ok("tp.{$i}: «Mi postulación» muestra su resultado" . ($cargo ? " ({$cargo})" : ' (sin cargo)'), $r->status() === 200 && (!$cargo || str_contains($r->getContent(), $cargo)));
            }
            $this->ok('Un postulante abre el acta de seleccionados', $this->como($this->ap[11])->get('/talento-humano/aprendiz/acta')->status() === 200);
            $r = $this->como('aprendiz')->get('/talento-humano/aprendiz/acta');
            $this->ok('Quien no postuló no ve el acta de seleccionados', $r->status() !== 200 || !str_contains($r->getContent(), 'Gestor Agrícola'), 'status ' . $r->status());
            $this->como('superLider')->post("/talento-humano/entrevistas/{$this->entrevista['t'][1]}/calificar/{$this->post[1]}", ['cuestionario_id' => 1, 'puntajes' => [], 'observaciones' => 'tarde']);
            $this->ok('Finalizado el proceso ya no se registran calificaciones', DB::table('th_calificaciones')->count() === 30, $this->mensajes());
        });
    }
    // ================================================================== 9. empalmes y cierre de la fase
    private function empalmeDe(string $clave): ?object
    {
        return DB::table('th_empalmes')->where('fase_id', $this->fase->id)->where('cargo_id', $this->cargo[$clave])->first();
    }

    /**
     * Un empalme completo: inventario → verificación o validación → visita → firmas de aprendices e instructores → satisfacción → visto bueno.
     *
     * @param  User|null  $saliente  null si el cargo no tiene aprendiz saliente (inventario inicial que valida el Gestor)
     * @param  User[]  $receptores
     */
    private function flujoEmpalme(string $clave, ?User $saliente, array $receptores, ?User $jefe, bool $conNovedad = false): void
    {
        $e = $this->empalmeDe($clave);
        if (!$this->ok("{$clave}: el empalme existe" . ($saliente ? ' (saliente → entrante)' : ' (cargo nuevo, inventario inicial)'), (bool) $e)) {
            return;
        }
        $f = $this->fase->id;
        $quienRegistra = $saliente ?? $receptores[0];
        $participantes = array_values(array_filter([$saliente, ...$receptores]));

        $r = $this->como($quienRegistra)->get('/talento-humano/aprendiz/empalme');
        $this->ok("{$clave}: {$quienRegistra->nickname} abre su empalme", $r->status() === 200 && !str_contains($r->getContent(), 'No tiene un empalme'));

        // Prerrequisitos: sin inventario no hay visita ni firma
        $this->post('/talento-humano/aprendiz/empalme/firmar');
        $this->ok("{$clave}: firmar sin inventario se bloquea", str_contains($this->mensajes(), 'prerrequisito') || str_contains($this->mensajes(), 'No se puede firmar'), $this->mensajes());
        $this->post('/talento-humano/aprendiz/empalme/visita', ['fecha_visita' => today()->toDateString(), 'participantes' => ['Gestor']]);
        $this->ok("{$clave}: confirmar la visita antes de verificar el inventario se bloquea", !DB::table('th_empalmes')->where('id', $e->id)->value('visita_confirmada'), $this->mensajes());

        // Inventario
        $this->post('/talento-humano/aprendiz/empalme/inventario', ['items' => [['item' => 'Sin cantidad', 'cantidad' => '', 'estado' => 'Bueno']]]);
        $this->ok("{$clave}: un ítem sin cantidad no se guarda", DB::table('th_inventario_empalme')->where('empalme_id', $e->id)->where('item', 'Sin cantidad')->doesntExist(), $this->mensajes());
        $this->post('/talento-humano/aprendiz/empalme/inventario', ['items' => [
            ['item' => 'Machete', 'cantidad' => 4, 'estado' => 'Bueno', 'observacion' => ''],
            ['item' => 'Bomba de espalda', 'cantidad' => 2, 'estado' => 'Regular', 'observacion' => 'Una pierde presión'],
        ]]);
        $this->ok("{$clave}: registra el inventario (2 ítems)", DB::table('th_inventario_empalme')->where('empalme_id', $e->id)->count() === 2, $this->mensajes());

        if ($saliente) {
            // Verifica quien recibe; una diferencia genera novedad y alerta al Gestor
            $items = DB::table('th_inventario_empalme')->where('empalme_id', $e->id)->pluck('id')->all();
            $this->como($receptores[0])->post('/talento-humano/aprendiz/empalme/verificacion', ['verificacion' => [$items[0] => ['coincide' => 1]]]);
            $this->ok("{$clave}: verificar dejando un ítem sin revisar se rechaza", DB::table('th_empalmes')->where('id', $e->id)->value('visita_confirmada') == 0 && str_contains($this->mensajes(), 'Marque cada ítem'), $this->mensajes());
            $marcas = [$items[0] => ['coincide' => 1], $items[1] => $conNovedad ? ['novedad' => 'Solo se recibieron 1 de 2'] : ['coincide' => 1]];
            $this->post('/talento-humano/aprendiz/empalme/verificacion', ['verificacion' => $marcas]);
            $this->ok("{$clave}: el entrante verifica el inventario" . ($conNovedad ? ' (con una novedad)' : ''), DB::table('th_inventario_empalme')->where('empalme_id', $e->id)->where('verificado', 1)->count() === 2, $this->mensajes());
            if ($conNovedad) {
                $this->ok("{$clave}: la novedad queda documentada y se alerta al Gestor", DB::table('th_inventario_empalme')->where('empalme_id', $e->id)->whereNotNull('novedad')->exists() && DB::table('th_alertas')->where('tipo', 'novedad_inventario')->exists());
            }
        } else {
            $this->como('gestor')->post("/talento-humano/fases/{$f}/empalmes/{$e->id}/inventario/devolver", ['observaciones' => '']);
            $this->ok("{$clave}: devolver el inventario inicial exige observaciones", empty(json_decode(DB::table('th_actas')->where('empalme_id', $e->id)->value('contenido') ?? '{}', true)['inventario_devuelto'] ?? null), $this->mensajes());
            $r = $this->como('instructorTh')->post("/talento-humano/fases/{$f}/empalmes/{$e->id}/inventario/validar");
            $this->ok("{$clave}: el Instructor de TH no valida el inventario inicial (403)", $r->status() === 403, 'status ' . $r->status());
            $this->como('gestor')->post("/talento-humano/fases/{$f}/empalmes/{$e->id}/inventario/validar");
            $this->ok("{$clave}: el Gestor valida el inventario inicial del cargo", !empty(json_decode(DB::table('th_actas')->where('empalme_id', $e->id)->value('contenido'), true)['inventario_validado'] ?? null), $this->mensajes());
        }

        // Visita
        $this->como($participantes[0] === $quienRegistra ? $quienRegistra : $participantes[0]);
        if (!$saliente) {
            // el inventario inicial no tiene verificación del entrante: la visita se habilita al validar el Gestor
        }
        $this->post('/talento-humano/aprendiz/empalme/visita', ['fecha_visita' => today()->subDay()->toDateString(), 'participantes' => ['Gestor']]);
        $this->ok("{$clave}: la visita solo se confirma con la fecha de hoy", !DB::table('th_empalmes')->where('id', $e->id)->value('visita_confirmada'), $this->mensajes());
        $this->post('/talento-humano/aprendiz/empalme/visita', ['fecha_visita' => today()->toDateString()]);
        $this->ok("{$clave}: la visita exige registrar participantes", !DB::table('th_empalmes')->where('id', $e->id)->value('visita_confirmada'), $this->mensajes());
        $this->post('/talento-humano/aprendiz/empalme/visita', ['fecha_visita' => today()->toDateString(), 'participantes' => ['Gestor de TH', 'Instructor del área'], 'otros' => 'Líder de la unidad']);
        $this->ok("{$clave}: confirma la visita a la unidad productiva", (bool) DB::table('th_empalmes')->where('id', $e->id)->value('visita_confirmada'), $this->mensajes());

        // Firmas de los aprendices
        foreach ($participantes as $u) {
            $this->como($u)->post('/talento-humano/aprendiz/empalme/firmar');
        }
        $this->ok("{$clave}: firman todos los aprendices del empalme (" . count($participantes) . ')', DB::table('th_firmas')->where('acta_id', DB::table('th_actas')->where('empalme_id', $e->id)->value('id'))->whereIn('person_id', collect($participantes)->pluck('person_id'))->count() === count($participantes), $this->mensajes());
        $this->post('/talento-humano/aprendiz/empalme/firmar');
        $this->ok("{$clave}: firmar dos veces no duplica la firma", DB::table('th_firmas')->where('acta_id', DB::table('th_actas')->where('empalme_id', $e->id)->value('id'))->where('person_id', end($participantes)->person_id)->count() === 1);

        // Instructor del área y jefe inmediato desde su propia cuenta
        $inst = $this->cuenta('th.tecnico');
        $r = $this->como($this->ap[9])->post("/talento-humano/actas-por-firmar/{$e->id}/firmar");
        $this->ok("{$clave}: quien no es firmante designado no firma el acta (403)", $r->status() === 403, 'status ' . $r->status());
        $this->como('gestor')->post("/talento-humano/fases/{$f}/empalmes/{$e->id}/firmantes", ['instructor_area_id' => $inst->person_id, 'jefe_inmediato_id' => $jefe?->person_id]);
        $this->ok("{$clave}: el Gestor designa instructor del área y jefe inmediato", (int) DB::table('th_empalmes')->where('id', $e->id)->value('instructor_area_id') === (int) $inst->person_id, $this->mensajes());
        $this->como($inst)->post("/talento-humano/actas-por-firmar/{$e->id}/firmar");
        if ($jefe) {
            $this->como($jefe)->post("/talento-humano/actas-por-firmar/{$e->id}/firmar");
        }
        $this->ok("{$clave}: el acta de recibimiento queda «firmada» por todas las partes", DB::table('th_actas')->where('empalme_id', $e->id)->value('estado') === 'firmada', (string) DB::table('th_actas')->where('empalme_id', $e->id)->value('estado'));

        // Visto bueno antes de la satisfacción
        $this->como('gestor')->post("/talento-humano/empalmes/{$e->id}/visto-bueno");
        $this->ok("{$clave}: el visto bueno sin el formulario de satisfacción se bloquea", DB::table('th_empalmes')->where('id', $e->id)->value('estado') !== 'cerrado' && str_contains($this->mensajes(), 'Satisfacción'), $this->mensajes());

        // Satisfacción de cada aprendiz
        $this->como($participantes[0])->post('/talento-humano/aprendiz/satisfaccion/enviar', ['respuestas' => [0 => 4], 'comentario' => 'incompleto']);
        $this->ok("{$clave}: el formulario de satisfacción incompleto se rechaza", DB::table('th_satisfaccion_empalme')->where('empalme_id', $e->id)->count() === 0, $this->mensajes());
        foreach ($participantes as $u) {
            $this->como($u)->post('/talento-humano/aprendiz/satisfaccion/enviar', ['respuestas' => [0 => 5, 1 => 4, 2 => 4, 3 => 3, 4 => 5], 'comentario' => 'Buen empalme']);
        }
        $this->ok("{$clave}: todos diligencian el formulario de satisfacción", DB::table('th_satisfaccion_empalme')->where('empalme_id', $e->id)->count() === count($participantes), $this->mensajes());

        // Visto bueno: solo el Gestor
        foreach (['instructorTh', 'admin', 'superLider', 'aprendiz'] as $a) {
            $r = $this->como($a)->post("/talento-humano/empalmes/{$e->id}/visto-bueno");
            $this->ok("{$clave}: {$a} no da el visto bueno (403)", $r->status() === 403 && DB::table('th_empalmes')->where('id', $e->id)->value('estado') !== 'cerrado', 'status ' . $r->status());
        }
        $this->como('gestor')->post("/talento-humano/empalmes/{$e->id}/visto-bueno");
        $this->ok("{$clave}: el Gestor da el visto bueno y el empalme se cierra", DB::table('th_empalmes')->where('id', $e->id)->value('estado') === 'cerrado', $this->mensajes());
        $vigentes = DB::table('th_asignaciones')->where('fase_id', $this->fase->id)->where('cargo_id', $this->cargo[$clave])->whereIn('person_id', collect($receptores)->pluck('person_id'))->where('estado', 'vigente')->count();
        $this->ok("{$clave}: la asignación de quien recibe pasa a «vigente»", $vigentes === count($receptores), "vigentes={$vigentes}");
    }

    private function etapa9_empalmes(): void
    {
        $this->etapa = '9. Empalmes, vinculación y cierre de la fase';
        $this->intentar('empalmes', function () {
            $f = $this->fase->id;
            $this->dia(24);

            // Antes del acta no hay empalmes; con ella el Gestor los prepara
            $this->como('gestor');
            $this->ok('Gestor abre la lista de empalmes de la fase', $this->get("/talento-humano/fases/{$f}/empalmes")->status() === 200);
            $r = $this->como('aprendiz')->post("/talento-humano/fases/{$f}/empalmes/preparar");
            $this->ok('El aprendiz no prepara empalmes (403)', $r->status() === 403, 'status ' . $r->status());
            $this->como('gestor')->post("/talento-humano/fases/{$f}/empalmes/preparar");
            $this->ok('Gestor prepara los 5 empalmes (3 con saliente y 2 de cargo nuevo)', DB::table('th_empalmes')->where('fase_id', $f)->count() === 5, DB::table('th_empalmes')->where('fase_id', $f)->count() . ' ' . $this->mensajes());
            $this->post("/talento-humano/fases/{$f}/empalmes/preparar");
            $this->ok('Preparar de nuevo no duplica empalmes', DB::table('th_empalmes')->where('fase_id', $f)->count() === 5, $this->mensajes());
            $g = $this->empalmeDe('GTH');
            $this->ok('Gestor de TH: un saliente y dos entrantes forman un empalme grupal', $g && $g->tipo === 'grupal' && DB::table('th_empalme_participantes')->where('empalme_id', $g->id)->count() === 3, json_encode($g));
            $this->post("/talento-humano/fases/{$f}/empalmes/citar");
            $this->ok('Gestor envía las citaciones por correo', str_contains($this->mensajes(), 'citaciones'), $this->mensajes());

            // Un aprendiz sin cargo no tiene empalme
            $r = $this->como($this->ap[9])->get('/talento-humano/aprendiz/empalme');
            $this->ok('Un aprendiz sin cargo asignado no ve ningún empalme', $r->status() === 200 && !str_contains($r->getContent(), 'Registrar inventario'));

            $s = fn (string $k) => $this->usuarioDePersona($this->salientes[$k]['person_id']);
            // 1. Empalme individual con saliente (con una novedad en el inventario)
            $this->flujoEmpalme('AGR', $s('AGR'), [$this->ap[1]], $this->ap[5], true);
            // 2. Otro individual
            $this->flujoEmpalme('PEC', $s('PEC'), [$this->ap[8]], $this->ap[5]);

            // Cierre de la fase saliente con salientes pendientes → bloqueado
            $this->como('gestor')->post("/talento-humano/fases/{$f}/empalmes/cerrar-fase-saliente");
            $this->ok('La fase saliente no se cierra mientras falten empalmes de salida (Gestor de TH)', DB::table('th_fases')->where('id', $this->faseSaliente->id)->value('estado') === 'en_curso' && str_contains($this->mensajes(), 'faltan'), $this->mensajes());

            // 3. Grupal (saliente + 2 entrantes)
            $this->flujoEmpalme('GTH', $s('GTH'), [$this->ap[3], $this->ap[6]], $this->ap[5]);
            $this->ok('Los dos Gestores de TH entrantes reciben el rol «Gestor de TH» al quedar vigentes (RN-067)', DB::table('role_user as ru')->join('roles as r', 'r.id', '=', 'ru.role_id')->where('r.slug', 'talentohumano.gestor')->whereIn('ru.user_id', [$this->ap[3]->id, $this->ap[6]->id])->count() === 2);

            // 4 y 5. Cargos nuevos: sin saliente
            $this->flujoEmpalme('GER', null, [$this->ap[5]], $this->ap[1]);
            $this->flujoEmpalme('HER', null, [$this->ap[2]], $this->ap[5]);

            // Cierre de la fase saliente
            $this->como('gestor')->post("/talento-humano/fases/{$f}/empalmes/cerrar-fase-saliente");
            $this->ok('Con todos los empalmes de salida cerrados, la fase saliente se cierra', DB::table('th_fases')->where('id', $this->faseSaliente->id)->value('estado') === 'cerrada', $this->mensajes());
            $this->ok('La fase nueva queda «en curso»', DB::table('th_fases')->where('id', $f)->value('estado') === 'en_curso');
            $this->ok('Las 3 asignaciones salientes quedan «finalizada»', DB::table('th_asignaciones')->where('fase_id', $this->faseSaliente->id)->where('estado', 'finalizada')->count() === 3);
            $this->ok('Las 6 asignaciones nuevas están «vigente»', DB::table('th_asignaciones')->where('fase_id', $f)->where('estado', 'vigente')->count() === 6, (string) DB::table('th_asignaciones')->where('fase_id', $f)->pluck('estado')->implode(','));
            $r = $this->como($this->ap[1])->get('/talento-humano/aprendiz/cargo');
            $this->ok('«Mi cargo»: tp.01 ve su cargo vigente (Gestor Agrícola)', $r->status() === 200 && str_contains($r->getContent(), 'Gestor Agrícola'));
            $this->ok('Supervisión de empalmes y actas abre para la Administradora', $this->como('superLider')->get('/talento-humano/lider/supervision/empalmes')->status() === 200 && $this->get('/talento-humano/lider/supervision/actas')->status() === 200);
            $this->ok('Todo el ciclo quedó en la auditoría', DB::table('audits')->count() > 100, (string) DB::table('audits')->count());
        });
    }

    // ================================================================== 10. administración con la fase en curso
    private function etapa10_administracion_posterior(): void
    {
        $this->etapa = '10. Administración con la fase en curso';
        $this->intentar('administración', function () {
            $this->como('superLider');
            $tec = $this->cuenta('th.tecnico');
            $tec2 = $this->cuenta('th.tecnico2');
            $d1 = DB::table('th_designaciones')->where('person_id', $tec->person_id)->where('tipo', 'instructor_tecnico')->whereNull('fecha_retiro')->first();
            $d2 = DB::table('th_designaciones')->where('person_id', $tec2->person_id)->where('tipo', 'instructor_tecnico')->whereNull('fecha_retiro')->first();
            $this->ok('Designaciones: la lista abre con los cargos de cada instructor técnico', $this->get('/talento-humano/lider/designaciones')->status() === 200 && str_contains($this->get('/talento-humano/lider/designaciones')->getContent(), 'Gestor Agrícola'));

            $this->patch("/talento-humano/lider/designaciones/{$d1->id}", ['vigencia' => 'fase', 'program_id' => 94, 'cargos' => [$this->activado['AGR'], $this->activado['HER']]]);
            $this->ok('Modificar sin cambios: avisa «No se detectaron cambios»', str_contains($this->mensajes(), 'No se detectaron cambios'), $this->mensajes());
            $this->patch("/talento-humano/lider/designaciones/{$d1->id}", ['vigencia' => 'fase', 'program_id' => 94, 'cargos' => [$this->activado['AGR'], $this->activado['HER'], $this->activado['GER']]]);
            $this->ok('Modificar la designación agrega un cargo de la fase (3 cargos)', DB::table('th_designacion_cargos')->where('designacion_id', $d1->id)->count() === 3, $this->mensajes());
            $this->patch("/talento-humano/lider/designaciones/{$d1->id}", ['vigencia' => 'fase', 'program_id' => 94, 'cargos' => [$this->activado['AGR']]]);
            $this->ok('Modificar la designación quita cargos (queda 1)', DB::table('th_designacion_cargos')->where('designacion_id', $d1->id)->count() === 1, $this->mensajes());
            $r = $this->como('instructorTh')->patch("/talento-humano/lider/designaciones/{$d1->id}", ['vigencia' => 'fase', 'program_id' => 94, 'cargos' => []]);
            $this->ok('El Instructor de TH no modifica designaciones (403)', $r->status() === 403, 'status ' . $r->status());

            $this->como('superLider')->patch("/talento-humano/lider/designaciones/{$d2->id}/retirar", ['motivo' => '']);
            $this->ok('Retirar una designación exige el motivo', DB::table('th_designaciones')->where('id', $d2->id)->whereNull('fecha_retiro')->exists(), $this->mensajes());
            $this->post("/talento-humano/lider/designaciones/{$d2->id}/reasignar", ['person_id' => $this->cuenta('th.instructor')->person_id, 'tipo' => 'instructor_tecnico', 'program_id' => 10, 'motivo' => 'Cambio de instructor']);
            $nueva = DB::table('th_designaciones')->where('person_id', $this->cuenta('th.instructor')->person_id)->where('tipo', 'instructor_tecnico')->whereNull('fecha_retiro')->first();
            $this->ok('Reasignar pasa la designación a otro instructor y conserva sus cargos de la fase', $nueva && DB::table('th_designaciones')->where('id', $d2->id)->whereNotNull('fecha_retiro')->exists() && DB::table('th_designacion_cargos')->where('designacion_id', $nueva->id)->count() === 1, $this->mensajes());
            $r = $this->post("/talento-humano/lider/designaciones/{$d2->id}/reasignar", ['tipo' => 'instructor_tecnico', 'program_id' => 10, 'motivo' => 'x']);
            $this->ok('Reasignar una designación ya retirada no se permite (404)', $r->status() === 404, 'status ' . $r->status());

            // Asignaciones: suspender y reactivar (Administrador)
            $a = DB::table('th_asignaciones')->where('fase_id', $this->fase->id)->where('person_id', $this->ap[1]->person_id)->first();
            $this->patch("/talento-humano/lider/asignaciones/{$a->id}/suspender", []);
            $this->ok('Suspender una asignación exige justificación', DB::table('th_asignaciones')->where('id', $a->id)->value('estado') === 'vigente', $this->mensajes());
            $this->patch("/talento-humano/lider/asignaciones/{$a->id}/suspender", ['justificacion' => 'Licencia por calamidad']);
            $this->ok('Administrador suspende la asignación de tp.01', DB::table('th_asignaciones')->where('id', $a->id)->value('estado') === 'suspendida', $this->mensajes());
            $this->patch("/talento-humano/lider/asignaciones/{$a->id}/reactivar", ['justificacion' => 'Regresó']);
            $this->ok('Administrador la reactiva', DB::table('th_asignaciones')->where('id', $a->id)->value('estado') === 'vigente', $this->mensajes());
            $r = $this->como('gestor')->patch("/talento-humano/lider/asignaciones/{$a->id}/suspender", ['justificacion' => 'x']);
            $this->ok('El Gestor no suspende asignaciones (403)', $r->status() === 403, 'status ' . $r->status());
            $this->como('superLider');
            $this->ok('Asignaciones: la lista y el detalle abren', $this->get('/talento-humano/lider/asignaciones')->status() === 200 && $this->get("/talento-humano/lider/asignaciones/{$a->id}")->status() === 200);
            $this->ok('Auditoría abre y se exporta', $this->get('/talento-humano/lider/auditoria')->status() === 200 && $this->get('/talento-humano/lider/auditoria/exportar')->status() === 200);
            $r = $this->patch('/talento-humano/lider/auditoria/1');
            $this->ok('La auditoría no se modifica ni se borra (solo lectura)', in_array($r->status(), [403, 404, 405]), 'status ' . $r->status());
            $this->ok('Alertas y supervisión abren', $this->get('/talento-humano/lider/alertas')->status() === 200 && $this->get('/talento-humano/lider/supervision')->status() === 200);
            $this->ok('Catálogo y plantillas de acta abren', $this->get('/talento-humano/lider/catalogo')->status() === 200 && $this->get('/talento-humano/lider/plantillas')->status() === 200);
        });
    }

    // ================================================================== 11. barrido de pantallas
    private function etapa11_barrido_de_pantallas(): void
    {
        $this->etapa = '11. Barrido de todas las pantallas con cada rol';
        $this->intentar('barrido', function () {
            $f = $this->fase->id;
            $ids = [
                'fase' => $f, 'ficha' => 438, 'postulacion' => $this->post[1], 'entrevista' => $this->entrevista['t'][1] ?? 0, 'empalme' => $this->empalmeDe('AGR')->id,
                'cronograma' => (int) DB::table('th_cronogramas')->where('fase_id', $f)->value('id'), 'cargo' => $this->cargo['GTH'], 'plantilla' => (int) DB::table('th_plantillas_acta')->value('id'),
                'prueba' => (int) DB::table('th_cuestionarios')->where('tipo', 'prueba_psicotecnica')->value('id'), 'asignacion' => (int) DB::table('th_asignaciones')->where('fase_id', $f)->value('id'),
                'evaluador' => (int) DB::table('th_convocatoria_evaluadores')->value('id'), 'designacion' => (int) DB::table('th_designaciones')->value('id'),
            ];
            $rutas = [];
            foreach (app('router')->getRoutes() as $ruta) {
                if (!in_array('GET', $ruta->methods()) || !str_starts_with($ruta->uri(), 'talento-humano')) {
                    continue;
                }
                $uri = $ruta->uri();
                if (preg_match('/\{(documento|pregunta|carga|notificacion|registro|alerta)\??\}/', $uri) || str_contains($uri, 'exportar') || str_contains($uri, 'plantilla') && str_contains($uri, 'carga-masiva')) {
                    continue;
                }
                $uri = preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $ids[$m[1]] ?? ($m[1] === 'id' ? $this->idPorRuta($uri, $ids) : 1), $uri);
                $rutas[] = '/' . $uri;
            }
            $rutas = array_values(array_unique($rutas));
            $this->ok('Se encontraron las pantallas GET del módulo para barrer', count($rutas) >= 60, count($rutas) . ' rutas');

            $roles = ['superLider', 'admin', 'lider', 'instructorTh', 'tecnico', 'instructor', 'psicologo', 'gestor', 'aprendiz', 'sinRol', $this->ap[1], $this->ap[4], $this->ap[8], $this->usuarioDePersona($this->salientes['GTH']['person_id'])];
            $total = 0;
            foreach ($roles as $rol) {
                $usuario = $rol instanceof User ? $rol : $this->actor($rol);
                $malas = [];
                foreach ($rutas as $url) {
                    $total++;
                    try {
                        $status = $this->actingAs($usuario)->get($url)->status();
                    } catch (\Throwable $e) {
                        $status = 500;
                    }
                    if ($status >= 500) {
                        $malas[] = "{$url} → {$status}";
                    }
                }
                $this->ok('Barrido con ' . ($rol instanceof User ? $rol->nickname : $rol) . ': ' . count($rutas) . ' pantallas sin ningún error 500', $malas === [], implode(' | ', array_slice($malas, 0, 8)));
            }
            $this->ok("Barrido total: {$total} peticiones con 14 usuarios", $total > 700, (string) $total);
        });
    }

    private function idPorRuta(string $uri, array $ids): int
    {
        return match (true) {
            str_contains($uri, 'postulaciones') => $ids['postulacion'],
            str_contains($uri, 'empalmes') => $ids['empalme'],
            str_contains($uri, 'catalogo') => $ids['cargo'],
            str_contains($uri, 'seleccion/validar') => (int) $this->cc['AGR'],
            default => 1,
        };
    }
}
