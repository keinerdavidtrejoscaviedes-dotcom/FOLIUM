<?php

use Illuminate\Support\Facades\Route;
use Modules\TalentoHumano\Http\Controllers\ActaSeleccionadosController;
use Modules\TalentoHumano\Http\Controllers\ActivacionCargoController;
use Modules\TalentoHumano\Http\Controllers\AlertasController;
use Modules\TalentoHumano\Http\Controllers\AprendizController;
use Modules\TalentoHumano\Http\Controllers\AprobacionesController;
use Modules\TalentoHumano\Http\Controllers\AsignacionesController;
use Modules\TalentoHumano\Http\Controllers\AuditoriaController;
use Modules\TalentoHumano\Http\Controllers\ParametrosCatalogoController;
use Modules\TalentoHumano\Http\Controllers\CalculoSeleccionController;
use Modules\TalentoHumano\Http\Controllers\CatalogoCargoController;
use Modules\TalentoHumano\Http\Controllers\CatalogoCargosController;
use Modules\TalentoHumano\Http\Controllers\ConvocatoriaController;
use Modules\TalentoHumano\Http\Controllers\CronogramaController;
use Modules\TalentoHumano\Http\Controllers\DesignacionesController;
use Modules\TalentoHumano\Http\Controllers\EmpalmeController;
use Modules\TalentoHumano\Http\Controllers\EmpalmesFaseController;
use Modules\TalentoHumano\Http\Controllers\EntrevistaController;
use Modules\TalentoHumano\Http\Controllers\EvaluadoresController;
use Modules\TalentoHumano\Http\Controllers\FaseController;
use Modules\TalentoHumano\Http\Controllers\FichaFaseController;
use Modules\TalentoHumano\Http\Controllers\FirmasActaController;
use Modules\TalentoHumano\Http\Controllers\FormatoEntrevistaController;
use Modules\TalentoHumano\Http\Controllers\HabilitacionPruebaController;
use Modules\TalentoHumano\Http\Controllers\InstructorLiderController;
use Modules\TalentoHumano\Http\Controllers\PlantillasActaController;
use Modules\TalentoHumano\Http\Controllers\PostulacionController;
use Modules\TalentoHumano\Http\Controllers\ProgramacionEntrevistasController;
use Modules\TalentoHumano\Http\Controllers\PruebaPsicotecnicaController;
use Modules\TalentoHumano\Http\Controllers\SeleccionActasController;
use Modules\TalentoHumano\Http\Controllers\SupervisionController;
use Modules\TalentoHumano\Http\Controllers\TalentoHumanoController;
use Modules\TalentoHumano\Http\Controllers\ProgramasFormacionController;
use Modules\TalentoHumano\Http\Controllers\UnidadesProductivasController;
use Modules\TalentoHumano\Http\Middleware\AdministradorTH;
use Modules\TalentoHumano\Http\Middleware\FaseDelGestor;
use Modules\TalentoHumano\Http\Middleware\HoraColombia;
use Modules\TalentoHumano\Http\Middleware\PermisoTH;
use Modules\TalentoHumano\Http\Middleware\SinCache;
use Modules\TalentoHumano\Http\Middleware\SubmoduloLider;

/*
|--------------------------------------------------------------------------
| Rutas web del módulo Talento Humano (FOLIUM)
|--------------------------------------------------------------------------
| El prefijo /talento-humano coincide con la URL registrada para la app
| "Talento Humano" (id 28) en la tabla apps del ERP (BloqueAppSeeder).
*/

// Soporte para URL con mayúscula, como en otros módulos del ERP
Route::get('Talento-Humano', fn () => redirect()->route('talentohumano.index'));

Route::prefix('talento-humano')
    ->name('talentohumano.')
    ->middleware(HoraColombia::class)
    ->group(function () {
        // Página de presentación de FOLIUM (pública)
        Route::get('/', [TalentoHumanoController::class, 'index'])->name('index');

        // Desde aquí empieza el módulo: requiere iniciar sesión
        // SinCache: tras cerrar sesión, «Atrás» no vuelve a mostrar las pantallas internas (HU-001B esc. 1)
        Route::middleware(['auth', SinCache::class])->group(function () {
            Route::get('panel', [TalentoHumanoController::class, 'panel'])->name('panel');

            // Niveles y áreas en solo consulta para el Instructor de TH (HU-058D, HU-062C)
            Route::get('niveles-areas', [ParametrosCatalogoController::class, 'index'])
                ->middleware(PermisoTH::class . ':parametros')->name('parametros.consulta');

            // Submódulo "Instructor Líder de TH": Administrador y Líder de la estrategia (HU-037)
            Route::prefix('lider')->name('lider.')->middleware(SubmoduloLider::class)->group(function () {
                Route::get('/', [InstructorLiderController::class, 'tablero'])->name('tablero');

                // Catálogo de cargos: lo consultan ambos; solo el Administrador lo modifica (HU-003 a HU-006, HU-037 esc. 8)
                Route::prefix('catalogo')->name('catalogo.')->controller(CatalogoCargosController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::middleware(AdministradorTH::class)->group(function () {
                        Route::get('nuevo', 'create')->name('create');
                        Route::post('/', 'store')->name('store');
                        Route::get('{cargo}/editar', 'edit')->whereNumber('cargo')->name('edit');
                        Route::put('{cargo}', 'update')->whereNumber('cargo')->name('update');
                        Route::patch('{cargo}/inactivar', 'inactivar')->whereNumber('cargo')->name('inactivar');
                        Route::patch('{cargo}/reactivar', 'reactivar')->whereNumber('cargo')->name('reactivar');
                        Route::delete('{cargo}', 'destroy')->whereNumber('cargo')->name('destroy');
                        Route::put('{cargo}/inventario', 'guardarInventario')->whereNumber('cargo')->name('inventario');
                    });
                    Route::get('{cargo}', 'show')->whereNumber('cargo')->name('show');
                });

                // Niveles y áreas del catálogo de cargos: lo consultan ambos; solo el Administrador los activa o desactiva
                Route::prefix('parametros')->name('parametros.')->controller(ParametrosCatalogoController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::middleware(AdministradorTH::class)->group(function () {
                        Route::patch('niveles/{clave}', 'nivel')->name('nivel');
                        Route::post('areas', 'storeArea')->name('areas.store');
                        Route::patch('areas/{area}', 'area')->whereNumber('area')->name('area');
                    });
                });

                // Unidades productivas: solo el Administrador (HU-060A a HU-060D)
                Route::prefix('unidades')->name('unidades.')->controller(UnidadesProductivasController::class)->middleware(AdministradorTH::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('/', 'store')->name('store');
                    Route::patch('{unidad}/estado', 'estado')->whereNumber('unidad')->name('estado');
                });

                // Programas de formación: solo el Administrador (HU-059A a HU-059D)
                Route::prefix('programas')->name('programas.')->controller(ProgramasFormacionController::class)->middleware(AdministradorTH::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('/', 'store')->name('store');
                    Route::patch('{programa}/estado', 'estado')->whereNumber('programa')->name('estado');
                });

                // Designaciones de instructores: solo el Administrador las modifica (HU-009, HU-010)
                Route::prefix('designaciones')->name('designaciones.')->controller(DesignacionesController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::middleware(AdministradorTH::class)->group(function () {
                        Route::post('/', 'store')->name('store');
                        Route::post('{designacion}/reasignar', 'reasignar')->whereNumber('designacion')->name('reasignar');
                        Route::patch('{designacion}/retirar', 'retirar')->whereNumber('designacion')->name('retirar');
                        Route::patch('{designacion}', 'actualizar')->whereNumber('designacion')->name('actualizar');
                    });
                });

                // Plantillas del acta de recibimiento del cargo: solo el Administrador las modifica (HU-007, HU-008)
                Route::prefix('plantillas')->name('plantillas.')->controller(PlantillasActaController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::middleware(AdministradorTH::class)->group(function () {
                        Route::get('nueva', 'create')->name('create');
                        Route::post('/', 'store')->name('store');
                        Route::get('{plantilla}/editar', 'edit')->whereNumber('plantilla')->name('edit');
                        Route::put('{plantilla}', 'update')->whereNumber('plantilla')->name('update');
                        Route::patch('{plantilla}/activar', 'activar')->whereNumber('plantilla')->name('activar');
                    });
                    Route::get('{plantilla}', 'show')->whereNumber('plantilla')->name('show');
                });

                // Asignaciones de cargo: consulta, suspensión y reactivación para ambos; carga inicial solo el Administrador (HU-012, HU-013, HU-016)
                Route::prefix('asignaciones')->name('asignaciones.')->controller(AsignacionesController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::patch('{asignacion}/suspender', 'suspender')->whereNumber('asignacion')->name('suspender');
                    Route::patch('{asignacion}/reactivar', 'reactivar')->whereNumber('asignacion')->name('reactivar');
                    Route::middleware(AdministradorTH::class)->group(function () {
                        Route::post('fase', 'registrarFase')->name('fase');
                        Route::get('inicial', 'create')->name('create');
                        Route::post('inicial', 'store')->name('store');
                        Route::get('carga-masiva', 'cargaMasiva')->name('carga-masiva');
                        Route::get('carga-masiva/plantilla', 'plantilla')->name('plantilla');
                        Route::post('carga-masiva/validar', 'validarCarga')->name('validar');
                        Route::post('carga-masiva/confirmar', 'confirmarCarga')->name('confirmar');
                        Route::post('carga-masiva/cancelar', 'cancelarCarga')->name('cancelar');
                        Route::get('carga-masiva/{carga}/rechazadas', 'rechazadas')->whereNumber('carga')->name('rechazadas');
                    });
                    Route::get('{asignacion}', 'show')->whereNumber('asignacion')->name('show');
                });

                // Alertas y servicios externos: solo el Administrador (HU-011, HU-015)
                Route::prefix('alertas')->name('alertas.')->controller(AlertasController::class)->middleware(AdministradorTH::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::patch('leidas', 'leerTodas')->name('leer-todas');
                    Route::patch('{alerta}/leida', 'leer')->whereNumber('alerta')->name('leer');
                    Route::post('sicefa/probar', 'probarSicefa')->name('probar-sicefa');
                    Route::post('correos/{notificacion}/reintentar', 'reintentar')->whereNumber('notificacion')->name('reintentar');
                });

                // Aprobaciones pendientes del Instructor Líder: cronograma del proceso (HU-034)
                Route::prefix('aprobaciones')->name('aprobaciones.')->controller(AprobacionesController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('cronogramas/{cronograma}', 'show')->whereNumber('cronograma')->name('cronograma');
                    Route::patch('cronogramas/{cronograma}/aprobar', 'aprobar')->whereNumber('cronograma')->name('aprobar');
                    Route::patch('cronogramas/{cronograma}/rechazar', 'rechazar')->whereNumber('cronograma')->name('rechazar');
                });

                // Supervisión del proceso, solo lectura (HU-014)
                Route::prefix('supervision')->name('supervision.')->controller(SupervisionController::class)->group(function () {
                    Route::get('/', 'seleccion')->name('index');
                    Route::get('empalmes', 'empalmes')->name('empalmes');
                    Route::get('actas', 'actas')->name('actas');
                });

                // Auditoría: solo consulta; cualquier intento de modificarla se rechaza y se registra (HU-002)
                Route::prefix('auditoria')->name('auditoria.')->controller(AuditoriaController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('exportar', 'exportar')->name('exportar');
                    Route::match(['post', 'put', 'patch', 'delete'], '{registro?}', 'rechazarCambio')->name('rechazar');
                });
            });

            // Proceso de Talento Humano (rama Maicol). Cada sección valida su permiso con la matriz AccesoTH::PERMISOS (HU-002, esc. 4)

            // Postulaciones y análisis de hojas de vida (HU-024 · Mockup INS-05)
            Route::prefix('postulaciones')->name('postulaciones.')->controller(PostulacionController::class)
                ->group(function () {
                    Route::middleware(PermisoTH::class . ':postulaciones')->group(function () {
                        Route::get('/', 'index')->name('index');
                        Route::post('/{id}/analisis', 'guardarAnalisis')->name('analisis');
                    });
                    // Ficha y documentos de un aspirante, solo lectura: también el evaluador asignado a ese aspirante (HU-042B)
                    Route::middleware(PermisoTH::class . ':ficha_aspirante')->group(function () {
                        Route::get('/{id}', 'show')->name('show');
                        Route::get('/{id}/documentos/{documento}', 'documento')->whereNumber('documento')->name('documento');
                    });
                });

            // Entrevistas, formato y calificaciones (HU-040 a HU-043 · Mockups INS-07, INS-08)
            Route::prefix('entrevistas')->name('entrevistas.')->controller(EntrevistaController::class)
                ->middleware(PermisoTH::class . ':entrevistas')->group(function () {
                    Route::get('/', 'index')->name('index');
                    // Formato de la entrevista técnica: lo arma cada instructor evaluador
                    Route::middleware(PermisoTH::class . ':formato_tecnico')->group(function () {
                        Route::get('/formato', 'formato')->name('formato');
                        Route::post('/formato', 'guardarFormato')->name('formato.guardar');
                    });
                    Route::get('/{entrevista}/calificar/{postulacion}', 'calificar')->name('calificar');
                    Route::post('/{entrevista}/calificar/{postulacion}', 'guardarCalificacion')->name('calificar.guardar');
                });

            // Selección y actas (HU-035, HU-036, HU-038 · Mockups INS-01, INS-03, INS-04)
            Route::prefix('seleccion')->name('seleccion.')->controller(SeleccionActasController::class)->group(function () {
                Route::middleware(PermisoTH::class . ':seleccion')->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('/validar/{id}', 'validarCargo')->name('validar');
                    Route::post('/validar/{id}', 'guardarValidacion')->name('validar.guardar');
                });
                Route::middleware(PermisoTH::class . ':reubicaciones')->group(function () {
                    Route::get('/reubicaciones', 'reubicaciones')->name('reubicaciones');
                    Route::post('/reubicaciones', 'guardarReubicacion')->name('reubicaciones.guardar');
                });
            });

            // Empalmes: acta de recibimiento, inventario y firmas (RF-013)
            Route::prefix('empalmes')->name('empalmes.')->controller(EmpalmeController::class)
                ->middleware(PermisoTH::class . ':empalmes')->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('/{id}', 'show')->name('show');
                    Route::post('/{id}/item/{itemId}/toggle', 'toggleItem')->name('items.toggle');
                    Route::post('/{id}/items', 'agregarItem')->name('items.agregar');
                    Route::post('/{id}/firmar', 'firmarActa')->name('firmar');
                    Route::post('/{id}/visto-bueno', 'vistoBueno')->name('visto-bueno');
                });

            // Catálogo de cargos, consulta (RF-019)
            Route::prefix('catalogo')->name('catalogo.')->controller(CatalogoCargoController::class)
                ->middleware(PermisoTH::class . ':catalogo')->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('/{id}', 'show')->name('show');
                });

            // Proceso de Talento Humano (rama talento-humano-gestor-psicologo)

            // Psicólogo: pruebas psicotécnicas (HU-039)
            Route::prefix('pruebas-psicotecnicas')->name('pruebas.')->controller(PruebaPsicotecnicaController::class)
                ->middleware(PermisoTH::class . ':pruebas')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('crear', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('preguntas/{pregunta}/imagen', 'imagen')->whereNumber('pregunta')->name('imagen');
                Route::get('{prueba}', 'show')->whereNumber('prueba')->name('show');
                Route::get('{prueba}/editar', 'edit')->whereNumber('prueba')->name('edit');
                Route::put('{prueba}', 'update')->whereNumber('prueba')->name('update');
                Route::patch('{prueba}/estado', 'estado')->whereNumber('prueba')->name('estado');
            });

            // Psicólogo: formato de la entrevista psicológica (HU-040). El de la técnica está en Entrevistas
            Route::middleware(PermisoTH::class . ':formato')->group(function () {
                Route::get('formato-entrevista', [FormatoEntrevistaController::class, 'edit'])->name('formato.edit');
                Route::put('formato-entrevista', [FormatoEntrevistaController::class, 'update'])->name('formato.update');
            });

            // Gestor de TH: preparación de la fase (HU-017, HU-019, HU-020)
            // Registro, modificación y eliminación de fases: el Gestor de TH y el Administrador (HU-011)
            Route::prefix('fases')->name('fases.')->middleware(PermisoTH::class . ':fases')->group(function () {
                Route::post('/', [FaseController::class, 'store'])->name('store');
                Route::put('{fase}', [FaseController::class, 'update'])->whereNumber('fase')->name('update');
                Route::delete('{fase}', [FaseController::class, 'destroy'])->whereNumber('fase')->name('destroy');
            });

            Route::prefix('fases')->name('fases.')->middleware(PermisoTH::class . ':activacion')->group(function () {
                Route::get('/', [FaseController::class, 'index'])->name('index');

                Route::prefix('{fase}')->whereNumber('fase')->middleware(FaseDelGestor::class)->group(function () {
                    Route::get('/', [FaseController::class, 'show'])->name('show');

                    Route::put('cronograma', [CronogramaController::class, 'update'])->name('cronograma.update');

                    Route::put('convocatoria', [ConvocatoriaController::class, 'update'])->name('convocatoria.update');
                });
            });

            // Cronograma y convocatoria: el Gestor los elabora; el Instructor de TH los acompaña en consulta (SRS 2.5)
            Route::prefix('fases/{fase}')->whereNumber('fase')->name('fases.')->middleware([PermisoTH::class . ':acompanamiento', FaseDelGestor::class])->group(function () {
                Route::get('cronograma', [CronogramaController::class, 'edit'])->name('cronograma.edit');
                Route::get('convocatoria', [ConvocatoriaController::class, 'edit'])->name('convocatoria.edit');
            });

            // Fichas y cargos de la fase: el Gestor, o el Instructor Líder si no hay Gestor disponible (HU-017, HU-019)
            Route::prefix('fases/{fase}')->whereNumber('fase')->name('fases.')->middleware([PermisoTH::class . ':fichas_cargos', FaseDelGestor::class])->group(function () {
                Route::get('fichas', [FichaFaseController::class, 'index'])->name('fichas.index');
                Route::put('fichas', [FichaFaseController::class, 'update'])->name('fichas.update');
                Route::get('fichas/{ficha}/aprendices', [FichaFaseController::class, 'aprendices'])->whereNumber('ficha')->name('fichas.aprendices');
                // HU-018: trimestre o programa de una ficha que llegó sin ese dato
                Route::post('fichas/{ficha}/datos', [FichaFaseController::class, 'registrarDatos'])->whereNumber('ficha')->name('fichas.datos');

                Route::get('cargos', [ActivacionCargoController::class, 'edit'])->name('cargos.edit');
                Route::put('cargos', [ActivacionCargoController::class, 'update'])->name('cargos.update');
            });

            // Gestor de TH: proceso de selección después de publicar la convocatoria (HU-025, HU-027, HU-028)
            Route::prefix('fases/{fase}')->whereNumber('fase')->name('fases.')->middleware([PermisoTH::class . ':programacion', FaseDelGestor::class])->group(function () {
                Route::get('prueba', [HabilitacionPruebaController::class, 'index'])->name('prueba.index');
                Route::post('prueba', [HabilitacionPruebaController::class, 'habilitar'])->name('prueba.habilitar');

                Route::get('entrevistas', [ProgramacionEntrevistasController::class, 'index'])->name('entrevistas.index');
                Route::get('entrevistas/programar', [ProgramacionEntrevistasController::class, 'create'])->name('entrevistas.create');
                Route::post('entrevistas', [ProgramacionEntrevistasController::class, 'store'])->name('entrevistas.store');
                Route::delete('entrevistas/{entrevista}', [ProgramacionEntrevistasController::class, 'destroy'])->whereNumber('entrevista')->name('entrevistas.destroy');

                Route::get('seleccion', [CalculoSeleccionController::class, 'show'])->name('seleccion.show');
                Route::post('seleccion/calcular', [CalculoSeleccionController::class, 'calcular'])->name('seleccion.calcular');

                Route::get('acta', [ActaSeleccionadosController::class, 'show'])->name('acta.show');
                Route::post('acta/publicar', [ActaSeleccionadosController::class, 'publicar'])->name('acta.publicar');

                // Empalmes de la fase: preparar, citar, inventario inicial, vinculación y cierre (HU-029A, HU-029B, HU-031, HU-033)
                Route::prefix('empalmes')->name('empalmes.')->controller(EmpalmesFaseController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('preparar', 'preparar')->name('preparar');
                    Route::post('citar', 'citar')->name('citar');
                    Route::post('{empalme}/inventario/validar', 'validarInventario')->whereNumber('empalme')->name('inventario.validar');
                    Route::post('{empalme}/inventario/devolver', 'devolverInventario')->whereNumber('empalme')->name('inventario.devolver');
                    Route::post('{empalme}/firmantes', 'firmantes')->whereNumber('empalme')->name('firmantes');
                    Route::post('cerrar-fase-saliente', 'cerrarFaseSaliente')->name('cerrar-saliente');
                });
            });

            // Evaluadores de la convocatoria: el Gestor con el Instructor de TH (HU-026A, HU-026B)
            Route::middleware(PermisoTH::class . ':evaluadores')->group(function () {
                Route::get('evaluadores', [EvaluadoresController::class, 'actual'])->name('evaluadores.actual');
                Route::prefix('fases/{fase}/evaluadores')->whereNumber('fase')->middleware(FaseDelGestor::class)->name('fases.evaluadores.')->controller(EvaluadoresController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('/', 'store')->name('store');
                    Route::delete('{evaluador}', 'destroy')->whereNumber('evaluador')->name('destroy');
                    Route::patch('{evaluador}/restaurar', 'restaurar')->whereNumber('evaluador')->name('restaurar');
                });
            });

            // Actas de recibimiento por firmar como instructor del área o jefe inmediato (HU-057C). Cada uno firma desde su
            // cuenta; el controlador verifica que la persona sea el firmante designado del empalme
            Route::prefix('actas-por-firmar')->name('actas-firma.')->controller(FirmasActaController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('{empalme}/firmar', 'firmar')->whereNumber('empalme')->name('firmar');
            });

            // Portal del Aprendiz: cronograma, convocatoria, postulación, prueba, acta, empalme y cargo (HU-043 a HU-057)
            Route::prefix('aprendiz')->name('aprendiz.')->controller(AprendizController::class)
                ->middleware(PermisoTH::class . ':aprendiz')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('cronograma', 'cronograma')->name('cronograma');
                Route::get('convocatoria', 'convocatoria')->name('convocatoria');
                Route::get('postularme', 'postularme')->name('postularme');
                Route::post('postulacion', 'guardarPostulacion')->name('postulacion.guardar');
                Route::get('mi-postulacion', 'miPostulacion')->name('postulacion');
                Route::get('documentos/{documento}', 'documento')->whereNumber('documento')->name('documento');
                Route::post('documentos/{documento}/reemplazar', 'reemplazarDocumento')->whereNumber('documento')->name('documento.reemplazar');
                Route::get('prueba', 'prueba')->name('prueba');
                Route::get('prueba/preguntas/{pregunta}/imagen', 'imagenPregunta')->whereNumber('pregunta')->name('prueba.imagen');
                Route::post('prueba/progreso', 'guardarProgresoPrueba')->name('prueba.progreso');
                Route::post('prueba/enviar', 'enviarPrueba')->name('prueba.enviar');
                Route::get('acta', 'acta')->name('acta');
                Route::get('empalme', 'empalme')->name('empalme');
                Route::post('empalme/inventario', 'guardarInventarioEmpalme')->name('empalme.inventario');
                Route::post('empalme/verificacion', 'verificarInventarioEmpalme')->name('empalme.verificacion');
                Route::post('empalme/visita', 'confirmarVisitaEmpalme')->name('empalme.visita');
                Route::post('empalme/firmar', 'firmarActaEmpalme')->name('empalme.firmar');
                Route::get('satisfaccion', 'satisfaccion')->name('satisfaccion');
                Route::post('satisfaccion/enviar', 'enviarSatisfaccion')->name('satisfaccion.enviar');
                Route::get('cargo', 'miCargo')->name('cargo');
            });
        });
    });

