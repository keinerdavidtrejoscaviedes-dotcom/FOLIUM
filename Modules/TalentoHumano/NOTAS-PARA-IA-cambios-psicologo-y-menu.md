# Notas para otras IA: cambios del Psicólogo (nota única, test de personalidad) y del menú lateral

Rama: `talento-humano-menu-lateral` · Fecha: 03/12/2026 · Módulo: `Modules/TalentoHumano`

Este documento explica **qué se cambió, por qué y qué falta por hacer** para que quien continúe el trabajo (persona o IA) no tenga que adivinarlo.

## 1. Qué se cambió

### 1.1 La entrevista psicológica se califica con una sola nota (0 a 10)

Contexto: la psicóloga del centro evalúa la entrevista en conjunto (la idea de mejora o innovación que eligió el aprendiz, cómo reaccionaría ante situaciones y los aspectos personales), así que no necesita un formato de varias preguntas.

- El formato de entrevista **del Psicólogo** es ahora siempre una sola pregunta: `Nota de la entrevista psicológica`, tipo `escala`, `puntaje_maximo = 10`.
- No se arma ni se edita: se crea solo (`CuestionarioService::formatoNotaUnica`). Si el Psicólogo tenía un formato con otras preguntas, se reemplaza; si ya tenía calificaciones, se crea una **versión nueva** y se conservan las anteriores (regla de versiones existente).
- La calificación sigue el flujo de siempre: el sistema lleva la nota a 0–100 y la promedia con los demás evaluadores (RN-019). En la entrevista grupal se pone una nota por aprendiz.
- `GET /talento-humano/formato-entrevista` (Psicólogo) muestra la pantalla informativa `formatos/nota.blade.php`; `PUT` redirige con un aviso (no hay nada que modificar).
- El formato de la **entrevista técnica** (instructores) **no cambió**.

Archivos: `Services/CuestionarioService.php` (`formatoNotaUnica`, constantes `NOTA_PSICOLOGICA*`), `Http/Controllers/FormatoEntrevistaController.php`, `Http/Controllers/EntrevistaController.php` (`resolverCuestionarioVigente` prepara el formato del Psicólogo), `Resources/views/formatos/nota.blade.php` (nuevo).

### 1.2 Plantilla del test de personalidad (prueba psicotécnica)

- En «Nueva prueba» aparece el botón **Usar plantilla de personalidad** (`?plantilla=personalidad`). Carga en el editor, **sin guardar**, 40 afirmaciones propias (no copiadas de 16personalities) en 5 dimensiones de 8: 1–8 mente, 9–16 energía, 17–24 naturaleza, 25–32 tácticas, 33–40 identidad.
- Cada afirmación es de tipo `escala` de 1 a 7 y vale hasta 0,25 puntos (10 en total). **Decisión del usuario: suma puntaje** a la prueba (RN-019). Ojo: en un test de personalidad no hay respuestas correctas, así que marcar 7 en todo da más puntos; si se quiere neutralidad, habría que permitir puntaje 0 (informativo), que hoy el validador no permite (`esPuntaje(..., true)` exige > 0 en `escala`).
- La psicóloga puede editar, quitar o agregar afirmaciones antes de guardar y publicar.

Archivos: `Services/CuestionarioService.php` (`plantillaPersonalidad`, `TITULO_PERSONALIDAD`, `PUNTAJE_PERSONALIDAD`), `Http/Controllers/PruebaPsicotecnicaController.php` (`create`), `Resources/views/pruebas/form.blade.php`.

### 1.3 Menú lateral y diseño (`Resources/views/components/menu-lateral.blade.php`)

- «Mi panel» y «Mi trabajo» van arriba; la información de la fase en uso va **abajo como acordeón** (`<details>`): abierto cuando se está dentro de una página de la fase, plegado en el resto (el navegador recuerda la elección).
- El ancho del menú es **ajustable** (200–420 px) arrastrando su borde; doble clic lo restablece a 250 px; con las flechas del teclado también. **No se oculta.** Se guarda en `localStorage` (`th-menu-ancho`).
- Solo en escritorio (≥ 1024 px): el contenedor ocupa todo el ancho de la pantalla (antes `max-w-7xl` centrado dejaba un margen vacío a la izquierda).

## 2. Lo que otras IA deben hacer (pendiente)

1. **Actualizar la documentación a la nueva regla de la entrevista psicológica**: SRS (RF-009 y RN-016 dicen que cada evaluador arma sus preguntas y que no hay preguntas fijas; para el Psicólogo ya no aplica), y las historias de usuario HU-040A y HU-040B (formato propio y edición del formato) y los criterios de HU-041A (calificación con una sola nota). Las HU del Drive «DOCUMENTACIÓN FOLIUM» ya fueron actualizadas en este sentido (ver `Historias de Usuario FOLIUM v3.1.xlsx`: HU-039A con la plantilla, HU-040A/B solo del evaluador técnico y HU-040C nueva).
2. **Pruebas automatizadas** (`Modules/TalentoHumano/Tests`): no se ejecutaron (la base `testing` no existe en este equipo). Revisar `test_formatos_de_entrevista_por_evaluador` y cualquier prueba que arme el formato del Psicólogo con varias preguntas; agregar pruebas para `formatoNotaUnica` (crear, no duplicar, reemplazar, versión nueva con calificaciones) y para la plantilla de personalidad (40 preguntas, 10 puntos).
3. **Texto del menú**: la opción del Psicólogo se sigue llamando «Mi formato de entrevista psicológica»; podría renombrarse a «Mi entrevista psicológica» (ruta `talentohumano.formato.edit`, ver `TalentoHumanoController::seccionesDe`).
4. **Decidir el puntaje del test de personalidad** (suma o informativo, ver 1.2) y, si el aprendiz debe ver o no su resultado.

## 3. Cómo verificar

- Psicólogo (`th.psicologo`, cuentas de prueba en `cuentas_prueba_folium.txt` del proyecto formativo): «Mi formato de entrevista psicológica» debe mostrar «Una nota de 0 a 10 por aspirante» y no tener botones de preguntas.
- Psicólogo → Prueba psicotécnica → Nueva prueba → «Usar plantilla de personalidad»: 40 preguntas de escala 1–7; al guardar, 40 preguntas y 10 puntos.
- Gestor (`th.gestor`): el menú muestra «Mi trabajo» arriba, la fase como acordeón al final y la barrita de ancho en su borde derecho.

## 4. Qué NO está en este commit

- `package-lock.json` (sin seguimiento, no es de estos cambios).
- Los archivos de pruebas por módulo (plan, casos, UAT e informe) viven en el Drive del proyecto formativo, no en este repositorio.
