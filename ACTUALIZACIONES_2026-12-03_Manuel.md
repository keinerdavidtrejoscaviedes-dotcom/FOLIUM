# Actualizaciones de Talento Humano: 3 de diciembre de 2026 (rama `talento-humano-menu-lateral`, Manuel)

> **Para el equipo y para su asistente (Claude u otro):** qué se cambió en la parte del Gestor de TH y del Psicólogo, por qué, y qué hay que hacer después del `git pull`. El detalle técnico y lo pendiente está en `Modules/TalentoHumano/NOTAS-PARA-IA-cambios-psicologo-y-menu.md`.

## 1. Resumen rápido

| # | Cambio | Módulo | ¿Toca la base de datos? |
|---|--------|--------|--------------------------|
| A | Entrevista: 100 % repartido por igual entre Psicólogo + mínimo 2 técnicos; el Psicólogo deja **una nota 0–10 y un comentario**; técnica exige ≥ 2 evaluadores | Entrevistas / Formatos | No |
| B | Test de personalidad **ya hecho** (40 afirmaciones, escala 1 a 7) y **perfil** de personalidad en la postulación | Pruebas psicotécnicas | No |
| C | Menú lateral: «Mi trabajo» arriba, fase como acordeón abajo, **ancho ajustable** (200 a 420 px) y contenido a todo el ancho | Menú | No |
| E | Fusión con `main` (paleta SIGE `#001A29`/`#62E31D`, mensajes según HU v4, postulación de 1 a 3 cargos) | Varios | No |
| D | Fusión con la rama `Maicol` (vínculo instructor técnico ↔ cargos, suma de 100 en el formato técnico) | Varios | Sí, solo la de Maicol |

## 2. Qué hacer después del pull

- **Nuestra parte no trae migraciones ni seeders.**
- La rama ya incluye la migración de Maicol (`th_designacion_cargos`): ejecutar `php artisan migrate` (ver `ACTUALIZACIONES_2026-12-03_Maicol.md`).
- El «Test de personalidad» se crea solo la primera vez que el Psicólogo abre «Pruebas psicotécnicas» (si no hay ninguno con ese título). No hay que crearlo a mano.
- El formato de la entrevista psicológica también se crea solo al abrir «Mi formato de entrevista psicológica» o al calificar.

## 3. Detalle

### A. Entrevista: el 100 % se reparte por igual entre los evaluadores (Psicólogo + mínimo 2 técnicos)
- **Regla (instrucción del cliente, 04/12/2026, reemplaza el «visto bueno» que no sumaba):** siempre evalúan el **Psicólogo y mínimo dos instructores técnicos**, y el 100 % de la entrevista se divide por igual entre todos: con 3 evaluadores, 33,3 % cada uno; con 4, 25 %. El puntaje de entrevista es el promedio de sus notas (cada una llevada a 0 a 100), así que cada evaluador pesa igual.
- **Psicólogo:** deja **una sola nota de 0 a 10** y un comentario (formato automático `Nota de la entrevista psicológica`, `CuestionarioService::formatoNotaUnica`; formatos anteriores se reemplazan y, si tenían calificaciones, se crea la versión siguiente).
- **Programar entrevista técnica** (`ProgramacionEntrevistasController::store`): exige **al menos 2 evaluadores técnicos** (el Instructor Líder cuenta como técnico); mensaje «Asigne al menos dos instructores técnicos (el Instructor Líder cuenta como técnico)». La psicológica sigue exigiendo un Psicólogo.
- **Calificar** (`entrevistas/calificar.blade.php`, `EntrevistaController::calificar`): un aviso muestra «Su calificación vale el X % de la entrevista de este aspirante» según los evaluadores distintos asignados a sus entrevistas.
- `Support/PropuestaSeleccion::totales` promedia todas las calificaciones de entrevista (técnica y psicológica). La postulación muestra el mismo texto del reparto.
- **Corrección a la nota de Maicol:** la regla de «suma exacta de 100» del formato es del formato **técnico**; el formato psicológico es una sola nota de 0 a 10.
- Pendiente: si un aspirante tiene menos de 3 evaluadores asignados por citaciones antiguas, el aviso lo muestra tal cual (no se bloquea).

### B. Test de personalidad y perfil
- 40 afirmaciones propias (no copiadas de 16personalities), 5 dimensiones de 8, 0,25 puntos cada una (10 en total).
- `Support/PerfilPersonalidad.php` calcula el perfil (código como `ENTJ-A`, porcentaje por dimensión y descripción) y se muestra en `postulaciones/partials/prueba_psicotecnica.blade.php` solo si la prueba se llama `Test de personalidad`, tiene exactamente 40 preguntas de escala y fue presentada. El aprendiz no ve su resultado.

### B2. Prueba psicotécnica del aprendiz en páginas de 10
- `Resources/views/aprendiz/prueba.blade.php`: las preguntas se muestran de 10 en 10, con «‹ Anterior · 1 2 3 4 · Siguiente ›» como la paginación de Google y el texto «Preguntas 11 a 20 de 40». «Enviar prueba» solo aparece en la última página; si faltan preguntas, el aviso lleva a la página de la primera pendiente. El guardado automático y la barra de progreso no cambian.

### B3. Panel y menú del Gestor sin «Postulaciones» ni «Prueba psicotécnica»
- `TalentoHumanoController::SECCIONES` marca esas dos tarjetas con `oculta_al_gestor`; `seccionesDe` las oculta cuando el usuario llega a ellas solo por ser Gestor (el instructor, el Líder y el psicólogo las siguen viendo). **Los permisos no cambiaron** (`AccesoTH::PERMISOS` conserva `gestor` en `postulaciones` y `pruebas`, por HU-024A, HU-032 y HU-039C): el Gestor ya no las ve, pero podría abrirlas por URL. El paso «Prueba psicotécnica» dentro de la fase (habilitar la prueba, HU-025A) no cambió.

### C. Menú lateral
- `Resources/views/components/menu-lateral.blade.php`. El ancho se guarda en el navegador. Se eliminó `components/instructor-menu.blade.php` (lo reemplaza el menú lateral; no tenía referencias).

### D. Fusión con `Maicol`
- Un conflicto en `TalentoHumanoController::index`: se conservó el bloque de «Cronograma / Convocatoria de la fase» del Instructor de TH de Maicol y el panel con menú lateral de esta rama (`AccesoTH::usaMenuLateral`).
- Con la fusión, `calificar.blade.php` conserva el tope por pregunta de Maicol (técnica) y la nota única (psicológica).

### E. Fusión con `main`
- Conflictos en menú lateral, calificar, formato, panel del instructor, designaciones y la lista de entrevistas de la postulación. Se conservó la lógica de cada rama y se aplicó a todo lo nuestro la **paleta nueva de `main`** (`#064C3D`→`#001A29`, `#34D399`→`#62E31D`, `#E8F3EF`→`#E9F5E1`, `#043A2F`→`#00131E`).
- `instructor-menu.blade.php` se **restauró** (lo usa `menu-lateral` para el rol instructor), a diferencia de lo anotado en D.
- Verificado: las vistas compilan y, con las cuentas de prueba, Psicólogo, Gestor, Instructor, Administrador y Líder abren panel, entrevistas y formatos con 200/403 esperados; la nota psicológica se guarda y cuenta en el promedio.

## 4. Cómo probar
1. `php artisan migrate`.
2. Psicólogo: «Pruebas psicotécnicas» muestra «Test de personalidad» vigente (40 preguntas, 10 puntos).
3. Psicólogo → Entrevistas → calificar una psicológica: nota 0 a 10 + comentario; el aviso indica el % que vale su calificación. Programar una técnica con un solo evaluador debe rechazarse.
4. Postulación de alguien que presentó el test: bloque «Perfil de personalidad».
5. Gestor / Psicólogo: menú con «Mi trabajo» arriba, fase como acordeón y barra de ancho en el borde derecho.

## 5. Pendiente
- Pruebas automatizadas de lo nuevo (no se ejecutaron: no existe la base `testing` en este equipo).
- Decidir con el cliente si el test de personalidad suma puntos o es informativo, 

## 6. Archivos
Ver `git show --stat` de los commits `51ee0fc` y `00e9e79` y el de la fusión.
