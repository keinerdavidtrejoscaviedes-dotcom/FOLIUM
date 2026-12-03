<?php

namespace Modules\TalentoHumano\Support;

use Modules\TalentoHumano\Http\Controllers\ConvocatoriaController;
use Modules\TalentoHumano\Http\Controllers\CronogramaController;

/**
 * Pasos de la preparación y del proceso de selección de una fase, en el orden obligatorio (RF-002). Cada uno se habilita
 * cuando el anterior está completo. Los comparten la página de la fase y el menú lateral del Gestor de TH.
 */
class PasosFase
{
    /**
     * @param  array  $resumen  avance de la fase (FaseService::resumen)
     * @return array<int, array{titulo: string, icono: string, hu: string, completo: bool, detalle: string, ruta: string, rutas: string, bloqueo: ?string}>
     */
    public static function de(int $faseId, array $resumen): array
    {
        return [
            [
                'titulo' => 'Fichas de la fase',
                'icono' => 'fa-users-rectangle',
                'hu' => 'HU-017',
                'completo' => $resumen['fichas'] > 0,
                'detalle' => $resumen['fichas'] > 0
                    ? "{$resumen['fichas']} fichas · {$resumen['aprendices']} aprendices"
                    : 'Seleccione las fichas tecnólogo presenciales que ingresan a la fase.',
                'ruta' => route('talentohumano.fases.fichas.index', $faseId),
                'rutas' => 'talentohumano.fases.fichas.*',
                'bloqueo' => null,
            ],
            [
                'titulo' => 'Activación de cargos',
                'icono' => 'fa-sitemap',
                'hu' => 'HU-019',
                'completo' => $resumen['cargos'] > 0,
                'detalle' => $resumen['cargos'] > 0
                    ? "{$resumen['cargos']} cargos · {$resumen['cupos']} aprendices requeridos"
                    : 'Active los cargos que operarán en la fase y el número de aprendices de cada uno.',
                'ruta' => route('talentohumano.fases.cargos.edit', $faseId),
                'rutas' => 'talentohumano.fases.cargos.*',
                'bloqueo' => $resumen['fichas'] > 0 ? null : 'Primero debe seleccionar las fichas de la fase.',
            ],
            [
                'titulo' => 'Cronograma del proceso de selección',
                'icono' => 'fa-calendar-days',
                'hu' => 'HU-020',
                'completo' => $resumen['cronograma'] === 'aprobado',
                'detalle' => $resumen['cronograma']
                    ? 'Estado: ' . CronogramaController::ESTADOS[$resumen['cronograma']]
                        . ($resumen['cronograma_modificacion'] ? ' · modificación: ' . mb_strtolower(CronogramaController::ESTADOS[$resumen['cronograma_modificacion']]) : '')
                    : 'Defina las fechas de cada etapa y envíelo a aprobación del Instructor Líder.',
                'ruta' => route('talentohumano.fases.cronograma.edit', $faseId),
                'rutas' => 'talentohumano.fases.cronograma.*',
                'bloqueo' => $resumen['cargos'] > 0 ? null : 'La activación de cargos es prerrequisito del cronograma.',
            ],
            [
                'titulo' => 'Convocatoria',
                'icono' => 'fa-bullhorn',
                'hu' => 'HU-022 · HU-023',
                'completo' => $resumen['convocatoria_publicada'],
                'detalle' => $resumen['convocatoria']
                    ? 'Estado: ' . ConvocatoriaController::ESTADOS[$resumen['convocatoria']]
                        . ($resumen['convocatoria'] === 'borrador' && $resumen['cronograma'] !== 'aprobado' ? ' · se publica cuando el cronograma esté aprobado' : '')
                    : 'Requisitos de cada cargo, umbral mínimo y política de selección.',
                'ruta' => route('talentohumano.fases.convocatoria.edit', $faseId),
                'rutas' => 'talentohumano.fases.convocatoria.*',
                'bloqueo' => in_array($resumen['cronograma'], ['enviado', 'aprobado'])
                    ? null
                    : 'Primero envíe el cronograma a aprobación del Instructor Líder.',
            ],
            // Proceso de selección: se habilita con la convocatoria publicada y cerrada (RN-004)
            [
                'titulo' => 'Prueba psicotécnica',
                'icono' => 'fa-brain',
                'hu' => 'HU-025A · HU-025B',
                'completo' => $resumen['pruebas_habilitadas'] > 0 && $resumen['pruebas_presentadas'] === $resumen['pruebas_habilitadas'],
                'detalle' => $resumen['pruebas_habilitadas'] > 0
                    ? "{$resumen['pruebas_presentadas']} de {$resumen['pruebas_habilitadas']} postulantes la presentaron"
                    : 'Habilite la prueba a los postulantes con análisis de hoja de vida y defina el plazo.',
                'ruta' => route('talentohumano.fases.prueba.index', $faseId),
                'rutas' => 'talentohumano.fases.prueba.*',
                'bloqueo' => match (true) {
                    !$resumen['convocatoria_publicada'] => 'Primero publique la convocatoria.',
                    !$resumen['convocatoria_cerrada'] => 'Se habilita cuando cierre la convocatoria.',
                    default => null,
                },
            ],
            [
                'titulo' => 'Evaluadores de la convocatoria',
                'icono' => 'fa-user-tie',
                'hu' => 'HU-026A',
                'completo' => $resumen['evaluadores'] > 0,
                'detalle' => $resumen['evaluadores'] > 0
                    ? "{$resumen['evaluadores']} evaluadores"
                    : 'Instructores y psicólogos que apoyarán las entrevistas.',
                'ruta' => route('talentohumano.fases.evaluadores.index', $faseId),
                'rutas' => 'talentohumano.fases.evaluadores.*',
                'bloqueo' => $resumen['convocatoria_publicada'] ? null : 'Primero publique la convocatoria.',
            ],
            [
                'titulo' => 'Entrevistas',
                'icono' => 'fa-comments',
                'hu' => 'HU-027A · HU-027B · HU-027C',
                'completo' => false,
                'detalle' => $resumen['entrevistas'] > 0
                    ? "{$resumen['entrevistas']} entrevistas programadas"
                    : 'Programe las entrevistas técnica y psicológica y haga seguimiento a las calificaciones.',
                'ruta' => route('talentohumano.fases.entrevistas.index', $faseId),
                'rutas' => 'talentohumano.fases.entrevistas.*',
                'bloqueo' => $resumen['pruebas_presentadas'] > 0 ? null : 'Primero algún postulante debe presentar la prueba psicotécnica.',
            ],
            [
                'titulo' => 'Propuesta de selección',
                'icono' => 'fa-calculator',
                'hu' => 'HU-034',
                'completo' => $resumen['acta_publicada'],
                'detalle' => 'Calcule la propuesta cuando todas las entrevistas estén calificadas; se envía a validación del Instructor Líder.',
                'ruta' => route('talentohumano.fases.seleccion.show', $faseId),
                'rutas' => 'talentohumano.fases.seleccion.*',
                'bloqueo' => $resumen['entrevistas'] > 0 ? null : 'Primero programe y califique las entrevistas.',
            ],
            [
                'titulo' => 'Acta de seleccionados',
                'icono' => 'fa-file-signature',
                'hu' => 'HU-028A · HU-028B',
                'completo' => $resumen['acta_publicada'],
                'detalle' => $resumen['acta_publicada']
                    ? 'Publicada: las asignaciones de cargo quedaron creadas'
                    : 'Revise el acta generada con las selecciones validadas y publíquela.',
                'ruta' => route('talentohumano.fases.acta.show', $faseId),
                'rutas' => 'talentohumano.fases.acta.*',
                'bloqueo' => $resumen['entrevistas'] > 0 ? null : 'Primero programe y califique las entrevistas.',
            ],
            [
                'titulo' => 'Empalmes y vinculación',
                'icono' => 'fa-people-arrows',
                'hu' => 'HU-029A · HU-029B · HU-031 · HU-033',
                'completo' => $resumen['empalmes'] > 0 && $resumen['empalmes_cerrados'] === $resumen['empalmes'],
                'detalle' => $resumen['empalmes'] > 0
                    ? "{$resumen['empalmes_cerrados']} de {$resumen['empalmes']} empalmes cerrados con visto bueno"
                    : 'Prepare los empalmes: el sistema determina quién entrega y quién recibe cada cargo.',
                'ruta' => route('talentohumano.fases.empalmes.index', $faseId),
                'rutas' => 'talentohumano.fases.empalmes.*',
                'bloqueo' => $resumen['acta_publicada'] ? null : 'Primero publique el acta de seleccionados.',
            ],
        ];
    }
}
