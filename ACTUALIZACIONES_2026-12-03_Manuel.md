# Actualizaciones de Talento Humano: 3 de diciembre de 2026 (rama `talento-humano-menu-lateral`, Manuel)

> **Para el equipo y para su asistente (Claude u otro):** qué se cambió en la parte del Gestor de TH y del Psicólogo, por qué, y qué hay que hacer después del `git pull`. El detalle técnico y lo pendiente está en `Modules/TalentoHumano/NOTAS-PARA-IA-cambios-psicologo-y-menu.md`.

## 1. Resumen rápido

| # | Cambio | Módulo | ¿Toca la base de datos? |
|---|--------|--------|--------------------------|
| A | Entrevista psicológica: el Psicólogo (mediador) deja **visto bueno (con / sin) y un comentario**; **no suma puntos** | Entrevistas / Formatos | No |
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

### A. Entrevista psicológica: visto bueno y comentario
- El formato del Psicólogo es una única opción automática, `Visto bueno de la entrevista psicológica` (1 = con, 0 = sin). Se reemplazan los formatos anteriores; si ya tenían calificaciones se crea la versión siguiente.
- Al calificar una entrevista psicológica (individual o grupal) se muestran «Con visto bueno» y «Sin visto bueno» y un comentario obligatorio; no hay puntaje total.
- **No suma:** `Support/PropuestaSeleccion::totales` promedia solo las entrevistas **técnicas**. Es elegible quien presentó la prueba y tiene al menos una entrevista técnica calificada.
- **Corrección a la nota de Maicol:** la regla de «suma exacta de 100» es del formato **técnico** y no aplica al psicológico, que ya no tiene puntajes ni varias preguntas.
- Archivos: `Services/CuestionarioService.php`, `Http/Controllers/{EntrevistaController,FormatoEntrevistaController,PostulacionController}.php`, `Support/PropuestaSeleccion.php`, `Resources/views/{entrevistas/calificar,formatos/nota,postulaciones/partials/entrevistas}.blade.php`.

### B. Test de personalidad y perfil
- 40 afirmaciones propias (no copiadas de 16personalities), 5 dimensiones de 8, 0,25 puntos cada una (10 en total).
- `Support/PerfilPersonalidad.php` calcula el perfil (código como `ENTJ-A`, porcentaje por dimensión y descripción) y se muestra en `postulaciones/partials/prueba_psicotecnica.blade.php` solo si la prueba se llama `Test de personalidad`, tiene exactamente 40 preguntas de escala y fue presentada. El aprendiz no ve su resultado.

### C. Menú lateral
- `Resources/views/components/menu-lateral.blade.php`. El ancho se guarda en el navegador. Se eliminó `components/instructor-menu.blade.php` (lo reemplaza el menú lateral; no tenía referencias).

### D. Fusión con `Maicol`
- Un conflicto en `TalentoHumanoController::index`: se conservó el bloque de «Cronograma / Convocatoria de la fase» del Instructor de TH de Maicol y el panel con menú lateral de esta rama (`AccesoTH::usaMenuLateral`).
- Con la fusión, `calificar.blade.php` conserva el tope por pregunta de Maicol (técnica) y el visto bueno (psicológica).

### E. Fusión con `main`
- Conflictos en menú lateral, calificar, formato, panel del instructor, designaciones y la lista de entrevistas de la postulación. Se conservó la lógica de cada rama y se aplicó a todo lo nuestro la **paleta nueva de `main`** (`#064C3D`→`#001A29`, `#34D399`→`#62E31D`, `#E8F3EF`→`#E9F5E1`, `#043A2F`→`#00131E`).
- `instructor-menu.blade.php` se **restauró** (lo usa `menu-lateral` para el rol instructor), a diferencia de lo anotado en D.
- Verificado: las vistas compilan y, con las cuentas de prueba, Psicólogo, Gestor, Instructor, Administrador y Líder abren panel, entrevistas y formatos con 200/403 esperados; el visto bueno se guarda y no suma.

## 4. Cómo probar
1. `php artisan migrate`.
2. Psicólogo: «Pruebas psicotécnicas» muestra «Test de personalidad» vigente (40 preguntas, 10 puntos).
3. Psicólogo → Entrevistas → calificar una psicológica: Con/Sin visto bueno + comentario, sin puntaje total; sin marcar o sin comentario no guarda.
4. Postulación de alguien que presentó el test: bloque «Perfil de personalidad».
5. Gestor / Psicólogo: menú con «Mi trabajo» arriba, fase como acordeón y barra de ancho en el borde derecho.

## 5. Pendiente
- Mostrar «visto bueno» (en vez de 100/0) en `SeleccionActasController::evaluacionDe`.
- Pruebas automatizadas de lo nuevo (no se ejecutaron: no existe la base `testing` en este equipo).
- Decidir con el cliente si el test de personalidad suma puntos o es informativo, y cuánto pesa el visto bueno en la selección.

## 6. Archivos
Ver `git show --stat` de los commits `51ee0fc` y `00e9e79` y el de la fusión.
