# Notas para otras IA: cambios del Psicólogo (nota única, test de personalidad) y del menú lateral

Rama: `talento-humano-menu-lateral` · Fecha: 03/12/2026 · Módulo: `Modules/TalentoHumano`

Este documento explica **qué se cambió, por qué y qué falta por hacer** para que quien continúe el trabajo (persona o IA) no tenga que adivinarlo.

## 1. Qué se cambió

### 1.1 Entrevista psicológica: el Psicólogo es mediador y deja visto bueno + comentario (reemplaza la «nota de 0 a 10»)

Contexto (decisión del usuario, 03/12/2026): en la entrevista la psicóloga es mediadora, para que el aprendiz se sienta bien. Lo único que hace en el sistema es dejar un **visto bueno** (con / sin) y un **comentario**. **No suma puntos** al puntaje total. Cuánto pesa en la decisión final queda por definir con el cliente: hoy es solo apoyo para quien valida la selección.

- El formato del Psicólogo es una sola pregunta automática: `Visto bueno de la entrevista psicológica` (`escala`, `puntaje_maximo = 1`; 1 = con visto bueno, 0 = sin). Se crea sola (`CuestionarioService::formatoNotaUnica`, el nombre se conservó); formatos anteriores (varias preguntas o la «nota 0–10») se reemplazan, con versión nueva si ya tenían calificaciones.
- Calificar (`entrevistas/calificar.blade.php`): para `tipo = psicologica` se muestran dos opciones (Con / Sin visto bueno) y el comentario obligatorio; no hay puntaje total. En la grupal, uno por aprendiz. Se guarda como siempre en `th_calificaciones` (`puntaje` 100 o 0, `concepto` apto/no_apto, `observaciones` = comentario) para no cambiar el esquema.
- **No suma**: `Support/PropuestaSeleccion::totales` promedia solo las calificaciones de entrevistas `tecnica`. Es elegible quien presentó la prueba y tiene al menos una entrevista técnica calificada. Las pantallas de postulación (`PostulacionController::prepararEvaluacionesEntrevista`, `postulaciones/partials/entrevistas`) muestran «Con/Sin visto bueno» en vez de puntaje para la psicológica.
- Pendiente: `SeleccionActasController::evaluacionDe` y `seleccion/reubicaciones.blade.php` todavía muestran el puntaje (100/0) de la entrevista psicológica; mostrar «visto bueno» como en la postulación.
- La pantalla `formatos/nota.blade.php` explica el rol de mediadora. La entrevista técnica no cambió.

### 1.2 Test de personalidad ya hecho, con análisis de perfil

- **Ya viene hecho**: la primera vez que el Psicólogo abre «Pruebas psicotécnicas» se crea y publica (vigente) `Test de personalidad` si no existe ninguno (`CuestionarioService::asegurarPruebaPersonalidad`): 40 afirmaciones propias (no copiadas de 16personalities) en 5 dimensiones de 8 (1–8 mente, 9–16 energía, 17–24 naturaleza, 25–32 tácticas, 33–40 identidad), escala 1–7, 0,25 puntos cada una (10 en total; **decisión del usuario: suma puntaje**, aunque en un test de personalidad no hay respuestas correctas). El botón «Usar plantilla de personalidad» sigue en «Nueva prueba».
- **Análisis**: `Support/PerfilPersonalidad::calcular` calcula, por dimensión, la suma de las 8 respuestas; ≥ 32 va al primer polo (Extrovertido, Observador, Pensador, Planificador, Seguro) y menos al segundo (Introvertido, Intuitivo, Sentimental, Flexible, Sensible). Da un código como `ENTJ-A`, el porcentaje hacia el polo que predomina y un texto por dimensión. Los textos son propios. Ojo: todas las afirmaciones apuntan al mismo polo (no hay ítems invertidos); si se quiere más rigor, agregar ítems invertidos.
- Se muestra en la postulación (`postulaciones/partials/prueba_psicotecnica.blade.php`, bloque «Perfil de personalidad») solo si la prueba se llama `Test de personalidad`, tiene exactamente 40 preguntas de escala y está presentada. **El aprendiz no ve su resultado** (regla existente de la prueba).
- Las pruebas son individuales (una por postulante); si cambia, se corrige después.

### 1.3 Menú lateral y diseño (`Resources/views/components/menu-lateral.blade.php`)

- «Mi panel» y «Mi trabajo» van arriba; la información de la fase en uso va **abajo como acordeón** (`<details>`): abierto cuando se está dentro de una página de la fase, plegado en el resto (el navegador recuerda la elección).
- El ancho del menú es **ajustable** (200–420 px) arrastrando su borde; doble clic lo restablece a 250 px; con las flechas del teclado también. **No se oculta.** Se guarda en `localStorage` (`th-menu-ancho`).
- Solo en escritorio (≥ 1024 px): el contenedor ocupa todo el ancho de la pantalla (antes `max-w-7xl` centrado dejaba un margen vacío a la izquierda).

## 2. Lo que otras IA deben hacer (pendiente)

1. **Documentación**: SRS (RF-009, RN-016, RN-019: el Psicólogo ya no arma preguntas ni suma al puntaje; RF-007: test de personalidad listo y perfil). Las HU del Drive ya están en `Historias de Usuario FOLIUM v3.2.xlsx` (HU-039A con test listo, HU-039D nueva con el perfil, HU-040C visto bueno y comentario, HU-041A y HU-034 ajustadas).
2. **Pruebas automatizadas** (`Modules/TalentoHumano/Tests`): no se ejecutaron (no existe la base `testing`). Revisar `test_formatos_de_entrevista_por_evaluador` y pruebas que califiquen la entrevista psicológica con puntaje; agregar pruebas de `formatoNotaUnica`, `asegurarPruebaPersonalidad`, `PerfilPersonalidad::calcular` y de que el visto bueno no suma (`PropuestaSeleccion`).
3. Mostrar «visto bueno» en `SeleccionActasController::evaluacionDe` y `seleccion/reubicaciones.blade.php` (ver 1.1).
4. Renombrar la opción del menú «Mi formato de entrevista psicológica» (p. ej. «Mi entrevista psicológica»; `TalentoHumanoController::seccionesDe`).
5. Definir con el cliente: si el test de personalidad suma puntos o es informativo (hoy el validador no admite puntaje 0), y cuánto pesa el visto bueno en la selección.

## 3. Cómo verificar

- Psicólogo (`th.psicologo`, cuentas de prueba en `cuentas_prueba_folium.txt` del proyecto formativo): «Mi formato de entrevista psicológica» debe mostrar «Un visto bueno y un comentario por aspirante», sin botones de preguntas. Al calificar una entrevista psicológica: Con/Sin visto bueno + comentario y sin puntaje total.
- Psicólogo → Pruebas psicotécnicas: aparece «Test de personalidad» vigente (40 preguntas, 10 puntos). Con un postulante que lo presentó, la postulación muestra el «Perfil de personalidad».
- Gestor (`th.gestor`): el menú muestra «Mi trabajo» arriba, la fase como acordeón al final y la barrita de ancho en su borde derecho.

## 4. Qué NO está en este commit

- `package-lock.json` (sin seguimiento, no es de estos cambios).
- Los archivos de pruebas por módulo (plan, casos, UAT e informe) viven en el Drive del proyecto formativo, no en este repositorio.
