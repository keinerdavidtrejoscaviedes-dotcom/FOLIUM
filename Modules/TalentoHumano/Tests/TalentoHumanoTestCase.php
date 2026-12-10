<?php

namespace Modules\TalentoHumano\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\TalentoHumano\Entities\Fase;
use Modules\TalentoHumano\Http\Middleware\HoraColombia;
use RuntimeException;
use Tests\TestCase;

/**
 * Base de la suite del módulo Talento Humano.
 *
 * - Trabaja sobre la base aislada `folium_th_test` (dump de folium_talento_humano.sql). Si la conexión no apunta a una
 *   base terminada en "_test", la prueba se aborta antes de tocar datos.
 * - Cada prueba se envuelve en una transacción que se revierte (DatabaseTransactions): no hay migraciones ni seeds.
 * - Correos, archivos y HTTP externo (SICEFA) quedan simulados.
 *
 * Actores (cuentas del dump y usuarios creados dentro de la transacción):
 *   admin        rol talentohumano.admin, sin designaciones (Administrador puro)
 *   superLider   "yina": superadmin + admin + designación Líder de la estrategia
 *   lider        rol instructor + designación lider_estrategia (no administrador)
 *   instructorTh "th.instructor": rol instructor + designación instructor_th
 *   tecnico      rol instructor + designación instructor_tecnico
 *   instructor   "th.tecnico": rol instructor sin designación
 *   psicologo    "th.psicologo"
 *   gestor       "th.gestor"
 *   aprendiz     "th.aprendiz"
 *   sinRol       usuario del ERP sin ningún rol de Talento Humano
 */
abstract class TalentoHumanoTestCase extends TestCase
{
    use DatabaseTransactions;

    public const ACTORES = ['admin', 'superLider', 'lider', 'instructorTh', 'tecnico', 'instructor', 'psicologo', 'gestor', 'aprendiz', 'sinRol'];

    /** @var array<string, User> */
    private array $actores = [];

    public function createApplication()
    {
        $app = parent::createApplication();

        $conexion = $app['config']->get('database.default');
        $base = (string) $app['config']->get("database.connections.{$conexion}.database");

        if ($conexion !== 'mysql' || !Str::endsWith($base, '_test')) {
            throw new RuntimeException("Protección de datos: las pruebas de Talento Humano solo corren sobre una base MySQL terminada en _test (actual: {$conexion}/{$base}). Use -c Modules/TalentoHumano/phpunit.xml");
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Igual que las peticiones del módulo: today() y now() de las pruebas en hora de Colombia
        date_default_timezone_set(HoraColombia::ZONA);

        $this->withoutVite();
        Mail::fake();
        Storage::fake('local');
        Storage::fake('public');
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['ok' => true], 200)]);
    }

    // ------------------------------------------------------------------ actores

    protected function actor(string $nombre): User
    {
        return $this->actores[$nombre] ??= match ($nombre) {
            'superLider' => $this->cuenta('yina'),
            'instructorTh' => $this->cuenta('th.instructor'),
            'instructor' => $this->cuenta('th.tecnico'),
            'psicologo' => $this->cuenta('th.psicologo'),
            'gestor' => $this->cuenta('th.gestor'),
            'aprendiz' => $this->cuenta('th.aprendiz'),
            'admin' => $this->crearUsuario(['talentohumano.admin']),
            'lider' => $this->crearUsuario(['talentohumano.instructor'], ['lider_estrategia']),
            'tecnico' => $this->crearUsuario(['talentohumano.instructor'], ['instructor_tecnico']),
            'sinRol' => $this->crearUsuario([]),
            default => throw new RuntimeException("Actor desconocido: {$nombre}"),
        };
    }

    protected function comoActor(string $nombre): static
    {
        return $this->actingAs($this->actor($nombre));
    }

    protected function cuenta(string $nickname): User
    {
        return User::where('nickname', $nickname)->firstOrFail();
    }

    /**
     * Crea persona + usuario con los roles (slugs) y designaciones vigentes indicadas.
     */
    protected function crearUsuario(array $roles, array $designaciones = []): User
    {
        $base = DB::table('people')->orderBy('id')->first();
        $documento = random_int(9_000_000_000, 9_999_999_999);

        $personId = DB::table('people')->insertGetId([
            'document_type' => $base->document_type,
            'document_number' => $documento,
            'first_name' => 'Prueba',
            'first_last_name' => 'Automatizada ' . Str::random(5),
            'eps_id' => $base->eps_id,
            'population_group_id' => $base->population_group_id,
            'pension_entity_id' => $base->pension_entity_id,
            'misena_email' => "qa{$documento}@folium.test",
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::forceCreate([
            'nickname' => 'qa.' . $documento,
            'person_id' => $personId,
            'email' => "qa{$documento}@folium.test",
            'password' => bcrypt('secret'),
        ]);

        foreach ($roles as $slug) {
            $roleId = DB::table('roles')->where('slug', $slug)->value('id');
            DB::table('role_user')->insert(['role_id' => $roleId, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        foreach ($designaciones as $tipo) {
            DB::table('th_designaciones')->insert([
                'person_id' => $personId,
                'tipo' => $tipo,
                'program_id' => $tipo === 'instructor_tecnico' ? DB::table('programs')->whereNull('deleted_at')->value('id') : null,
                'asignada_por' => $personId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $user->fresh();
    }

    /**
     * Retira las designaciones de Líder del dump, para que el actor "lider" sea el único vigente.
     */
    protected function soloLiderDePrueba(): void
    {
        DB::table('th_designaciones')->where('tipo', 'lider_estrategia')->update(['fecha_retiro' => now(), 'updated_at' => now()]);
        $this->actores = array_diff_key($this->actores, ['lider' => true]);
        $this->actor('lider');
    }

    // ------------------------------------------------------------------ datos

    protected function crearFase(array $datos = []): Fase
    {
        $numero = $datos['numero'] ?? (int) DB::table('th_fases')->max('numero') + 900;

        return Fase::create($datos + [
            'numero' => $numero,
            'fecha_inicio' => today()->addDays(1)->toDateString(),
            'fecha_fin' => today()->addDays(180)->toDateString(),
            'estado' => 'planeacion',
        ]);
    }

    /**
     * Fechas válidas del cronograma (HU-020, esc. 4): todas futuras y en el orden del proceso.
     */
    protected function fechasCronograma(int $desde = 2): array
    {
        $d = fn (int $n) => today()->addDays($desde + $n)->toDateString();

        return [
            'convocatoria' => ['inicio' => $d(0), 'fin' => $d(10)],
            'hojas_vida' => ['inicio' => $d(0), 'fin' => $d(10)],
            'propuestas' => ['inicio' => $d(1), 'fin' => $d(10)],
            'prueba_psicotecnica' => ['inicio' => $d(12), 'fin' => $d(13)],
            'entrevistas' => ['inicio' => $d(14), 'fin' => $d(18)],
            'acta_seleccionados' => ['inicio' => $d(20)],
            'empalme' => ['inicio' => $d(21), 'fin' => $d(30)],
        ];
    }

    protected function crearCronograma(Fase $fase, string $estado = 'enviado', ?int $enviadoPor = null): int
    {
        $id = DB::table('th_cronogramas')->insertGetId([
            'fase_id' => $fase->id,
            'estado' => $estado,
            'enviado_por' => $enviadoPor ?? $this->actor('gestor')->person_id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($this->fechasCronograma() as $etapa => $f) {
            DB::table('th_cronograma_etapas')->insert([
                'cronograma_id' => $id, 'etapa' => $etapa, 'fecha_inicio' => $f['inicio'], 'fecha_fin' => $f['fin'] ?? null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $id;
    }

    protected function crearConvocatoria(Fase $fase, string $estado = 'publicada'): int
    {
        return DB::table('th_convocatorias')->insertGetId([
            'fase_id' => $fase->id, 'cronograma_id' => $this->crearCronograma($fase, 'aprobado'), 'titulo' => 'Convocatoria QA',
            'fecha_apertura' => today()->subDays(5), 'fecha_cierre' => $estado === 'cerrada' ? today()->subDay() : today()->addDays(5),
            'umbral' => 60, 'politica_sin_aptos' => 'mayor_puntaje', 'estado' => $estado, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function crearPostulacion(int $convocatoriaId, int $personId, array $datos = []): int
    {
        $curso = DB::table('apprentices')->where('person_id', $personId)->value('course_id') ?? DB::table('courses')->value('id');

        return DB::table('th_postulaciones')->insertGetId($datos + [
            'convocatoria_id' => $convocatoriaId, 'person_id' => $personId, 'course_id' => $curso,
            'municipality_id' => DB::table('municipalities')->value('id'),
            'estado' => 'postulado', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function cargoActivo(): object
    {
        return DB::table('th_cargos')->whereNull('deleted_at')->where('estado', 'activo')->whereNotNull('area_id')->orderBy('id')->first();
    }

    protected function plantillaId(): ?int
    {
        return DB::table('th_plantillas_acta')->whereNull('deleted_at')->value('id');
    }

    protected function auditoriaDenegadaPara(User $user): int
    {
        return DB::table('audits')->where('user_id', $user->id)->where('event', 'acceso_denegado')->count();
    }
}
