<?php

namespace Modules\TalentoHumano\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reglas de acceso de FOLIUM que dependen del rol o de las designaciones del usuario.
 */
class AccesoTH
{
    /**
     * Matriz de permisos por sección del proceso (SRS 2.5, HU-002 esc. 4): roles talentohumano.* (sin el prefijo)
     * y designaciones vigentes que pueden entrar. El Administrador entra a todas, salvo las indicadas abajo.
     */
    public const PERMISOS = [
        // Registrar, modificar y eliminar fases: el Gestor y el Administrador, que entra a todas (HU-011)
        'fases' => ['gestor'],
        'activacion' => ['gestor'],
        // Consultar el cronograma y la convocatoria de la fase: el Gestor los elabora; el Instructor de TH los acompaña (SRS 2.5)
        // y el instructor técnico los consulta, sin modificarlos
        'acompanamiento' => ['gestor', 'instructor_th', 'instructor', 'instructor_tecnico'],
        // Fichas y cargos de la fase: el Gestor, o el Líder de la estrategia cuando no hay Gestor (HU-017C, HU-019D)
        'fichas_cargos' => ['gestor'],
        // Habilitar la prueba, programar entrevistas y publicar el acta de seleccionados (HU-025, HU-027, HU-028)
        'programacion' => ['gestor'],
        // Evaluadores de la convocatoria: el Gestor con el Instructor de Talento Humano (HU-026A, HU-026B)
        'evaluadores' => ['gestor', 'instructor_th'],
        'postulaciones' => ['gestor', 'instructor_th', 'lider_estrategia'],
        // Ficha, hoja de vida y propuestas de un aspirante, solo lectura: además de los de arriba, los evaluadores, pero únicamente
        // de los aspirantes que tienen asignados en una entrevista (HU-042B esc. 1); el controlador verifica la asignación
        'ficha_aspirante' => ['gestor', 'instructor_th', 'lider_estrategia', 'psicologo', 'instructor', 'instructor_tecnico'],
        'pruebas' => ['psicologo', 'gestor'],
        'formato' => ['psicologo'],
        'formato_tecnico' => ['instructor', 'instructor_th', 'instructor_tecnico', 'lider_estrategia'],
        // El rol Instructor entra porque los instructores de las fichas de la fase son evaluadores siempre (HU-026A) y sin esto
        // no podían abrir «Mis entrevistas» ni calificar (HU-042B). El listado y la calificación solo muestran sus propias entrevistas
        'entrevistas' => ['gestor', 'psicologo', 'instructor', 'instructor_th', 'instructor_tecnico', 'lider_estrategia'],
        'seleccion' => ['instructor_th', 'lider_estrategia'],
        // Comité de reubicación: el Líder registra la decisión; el Instructor de TH, el técnico y el psicólogo consultan el caso (HU-037C)
        'reubicaciones' => ['lider_estrategia', 'instructor_th', 'psicologo', 'instructor_tecnico'],
        'empalmes' => ['gestor', 'instructor_th'],
        'aprendiz' => ['aprendiz'],
        'catalogo' => ['gestor', 'instructor', 'psicologo', 'aprendiz', 'instructor_th', 'instructor_tecnico', 'lider_estrategia'],
    ];

    /** Secciones que el Administrador solo supervisa: puede consultarlas, pero no registrar ni cambiar nada. */
    public const SOLO_SUPERVISION = ['activacion', 'fichas_cargos', 'programacion', 'evaluadores'];

    /** Funciones que en la sección solo consultan: entran, pero no registran ni cambian nada. */
    public const SOLO_CONSULTA_PARA = [
        'acompanamiento' => ['instructor_th', 'instructor', 'instructor_tecnico'],
        'reubicaciones' => ['instructor_th', 'psicologo', 'instructor_tecnico'],
    ];

    /** Formatos de entrevista propios de cada evaluador (psicólogo e instructores): el Administrador no tiene uno. */
    public const PROPIAS_DEL_EVALUADOR = ['formato', 'formato_tecnico'];

    /** Portal con la postulación, la prueba y el empalme del propio Aprendiz (RN-066): el Administrador no tiene uno. */
    public const PROPIAS_DEL_APRENDIZ = ['aprendiz'];

    /**
     * Administrador de FOLIUM: superadmin del ERP o rol talentohumano.admin.
     */
    public static function esAdministrador(User $user): bool
    {
        return $user->hasSuperAdmin() || $user->roles->contains('slug', 'talentohumano.admin');
    }

    /**
     * Instructor con la designación vigente de Líder de la estrategia.
     */
    public static function esLiderEstrategia(User $user): bool
    {
        return in_array('lider_estrategia', self::designaciones($user));
    }

    /**
     * Tipos de designación vigentes del usuario (lider_estrategia, instructor_th, instructor_tecnico).
     */
    public static function designaciones(User $user): array
    {
        return DB::table('th_designaciones')
            ->where('person_id', $user->person_id)
            ->whereNull('fecha_retiro')
            ->whereNull('deleted_at')
            ->distinct()
            ->pluck('tipo')
            ->all();
    }

    /**
     * ¿Hay un Gestor de Talento Humano que pueda hacer su trabajo? (usuario activo con el rol)
     */
    public static function hayGestorDisponible(): bool
    {
        return User::whereHas('roles', fn ($q) => $q->where('slug', 'talentohumano.gestor'))->exists();
    }

    /**
     * El Líder de la estrategia elige las fichas y activa los cargos solo si no hay un Gestor disponible (HU-017C, HU-019D).
     */
    public static function supleAlGestor(User $user): bool
    {
        return self::esLiderEstrategia($user) && !self::hayGestorDisponible();
    }

    /**
     * Submódulo "Instructor Líder de TH" (HU-037): lo ven el Administrador y el Líder de la estrategia.
     */
    public static function veSubmoduloLider(User $user): bool
    {
        return self::esAdministrador($user) || self::esLiderEstrategia($user);
    }

    /** Roles que trabajan con el menú lateral, en el orden en que dan nombre al menú cuando el usuario tiene varios. */
    public const ROLES_MENU_LATERAL = [
        'gestor' => 'Gestor de TH',
        'psicologo' => 'Psicólogo',
        'instructor' => 'Instructor de TH',
    ];

    /**
     * Rol que da nombre al menú lateral del usuario (Gestor de TH, Psicólogo o Instructor), o null si no lo usa. No lo usa
     * quien entra por el submódulo del Instructor Líder, que ya tiene su propio menú.
     */
    public static function rolMenuLateral(User $user): ?string
    {
        if (self::veSubmoduloLider($user)) {
            return null;
        }

        foreach (array_keys(self::ROLES_MENU_LATERAL) as $rol) {
            if ($user->roles->contains('slug', "talentohumano.{$rol}")) {
                return $rol;
            }
        }

        return null;
    }

    /**
     * ¿Se muestra el menú lateral en las páginas del módulo? Lo usan el Gestor de TH, el Psicólogo y el Instructor.
     */
    public static function usaMenuLateral(User $user): bool
    {
        return self::rolMenuLateral($user) !== null;
    }

    /**
     * Correos de los administradores de FOLIUM (rol talentohumano.admin), para los avisos de HU-015 y RN-031.
     */
    public static function correosAdministradores(): Collection
    {
        return User::whereHas('roles', fn ($q) => $q->where('slug', 'talentohumano.admin'))->pluck('email')->filter()->unique()->values();
    }

    /**
     * Roles de Talento Humano (sin el prefijo talentohumano.) y designaciones vigentes del usuario.
     */
    public static function funciones(User $user): array
    {
        $roles = $user->roles->pluck('slug')
            ->filter(fn ($slug) => str_starts_with($slug, 'talentohumano.'))
            ->map(fn ($slug) => substr($slug, strlen('talentohumano.')));

        return $roles->merge(self::designaciones($user))->unique()->values()->all();
    }

    /**
     * ¿El usuario puede entrar a esta sección del proceso? Negar por defecto: sin persona asociada, nadie más que el Administrador.
     */
    public static function puede(User $user, string $seccion): bool
    {
        if ($seccion === 'fichas_cargos' && self::supleAlGestor($user)) {
            return true;
        }

        // Las secciones propias de un evaluador o del aprendiz no se abren por ser Administrador, pero sí por el rol o la
        // designación que las habilita (la Administradora que también es Líder califica entrevistas técnicas, RN-018)
        if (self::esAdministrador($user) && !in_array($seccion, [...self::PROPIAS_DEL_EVALUADOR, ...self::PROPIAS_DEL_APRENDIZ])) {
            return true;
        }

        return $user->person_id && array_intersect(self::funciones($user), self::PERMISOS[$seccion] ?? []);
    }

    /**
     * ¿Puede registrar o cambiar datos en la sección? El Administrador solo consulta las secciones de SOLO_SUPERVISION.
     */
    public static function puedeModificar(User $user, string $seccion): bool
    {
        if ($seccion === 'fichas_cargos' && self::supleAlGestor($user)) {
            return true;
        }

        if (self::esAdministrador($user) && in_array($seccion, self::SOLO_SUPERVISION)) {
            return false;
        }

        if (isset(self::SOLO_CONSULTA_PARA[$seccion]) && !self::esAdministrador($user)) {
            $modifican = array_diff(self::PERMISOS[$seccion], self::SOLO_CONSULTA_PARA[$seccion]);

            return $user->person_id && array_intersect(self::funciones($user), $modifican);
        }

        return self::puede($user, $seccion);
    }

    /**
     * Designación con la que el usuario valida una selección (th_selecciones.validada_con; RN-021, RN-036).
     */
    public static function designacionValidadora(User $user): string
    {
        return in_array('instructor_th', self::designaciones($user)) ? 'instructor_th' : 'lider_estrategia';
    }
}
