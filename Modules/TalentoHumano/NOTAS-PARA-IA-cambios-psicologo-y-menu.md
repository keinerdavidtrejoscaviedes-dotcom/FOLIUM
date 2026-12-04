# Notas para otras IA: cambios del Psicólogo (nota única, test de personalidad) y del menú lateral

Rama: `talento-humano-menu-lateral` · Fecha: 03/12/2026 · Módulo: `Modules/TalentoHumano`

Este documento explica **qué se cambió, por qué y qué falta por hacer** para que quien continúe el trabajo (persona o IA) no tenga que adivinarlo.

## 1. Qué se cambió

### 1.1 Entrevista: 100 % repartido por igual entre Psicólogo y al menos un instructor técnico

Decisión del cliente (04/12/2026): evalúan el Psicólogo y **al menos un instructor técnico** (4/12/2026: se ajustó de «mínimo dos» a «mínimo uno» para coincidir con HU-027A y RN-015); la nota de entrevista del aprendiz es el 100 % dividido por igual entre las personas evaluadoras (3 evaluadores = 33,3 % cada uno; 4 = 25 %). Esto **reemplaza** la versión anterior de este documento (visto bueno que no sumaba).

- Psicólogo: una sola pregunta automática `Nota de la entrevista psicológica` (escala 0–10) + comentario obligatorio. La entrevista técnica no cambió de formato.
- `Support/PropuestaSeleccion::totales`: promedia todas las calificaciones de entrevista (cada evaluador pesa igual).
- `ProgramacionEntrevistasController::store`: la entrevista técnica exige al menos 2 evaluadores técnicos (el Instructor Líder cuenta).
- `EntrevistaController::calificar` calcula `totalEvaluadores` y `pesoEvaluador` y `calificar.blade.php` muestra «Su calificación vale el X %».
- Pendiente: pruebas automatizadas (ver sección 2) que asumían un solo evaluador técnico o la nota psicológica fuera del promedio; confirmar con el cliente qué hacer si falta un evaluador (hoy el cálculo se bloquea por calificaciones pendientes).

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

1. **Documentación**: SRS (RF-009, RN-016, RN-019: el Psicólogo ya no arma preguntas ni suma al puntaje; RF-007: test de personalidad listo y perfil). Las HU del Drive (carpeta de la v4) ya están en `Historias de Usuario FOLIUM v4.2.xlsx` (HU-027A con 2 técnicos, HU-039A con test listo, HU-039D perfil, HU-040C nota única y comentario, HU-041A con el reparto del 100 %).
2. **Pruebas automatizadas** (`Modules/TalentoHumano/Tests`): no se ejecutaron (no existe la base `testing`). Revisar `test_formatos_de_entrevista_por_evaluador` y pruebas que califiquen la entrevista psicológica con puntaje; agregar pruebas de `formatoNotaUnica`, `asegurarPruebaPersonalidad`, `PerfilPersonalidad::calcular` y del reparto igual entre evaluadores (`PropuestaSeleccion`) y de la exigencia de 2 técnicos.
4. Renombrar la opción del menú «Mi formato de entrevista psicológica» (p. ej. «Mi entrevista psicológica»; `TalentoHumanoController::seccionesDe`).
5. Definir con el cliente: si el test de personalidad suma puntos o es informativo (hoy el validador no admite puntaje 0).

## 3. Cómo verificar

- Psicólogo (`th.psicologo`, cuentas de prueba en `cuentas_prueba_folium.txt` del proyecto formativo): «Mi formato de entrevista psicológica» debe mostrar «Una nota de 0 a 10 y un comentario por aspirante», sin botones de preguntas. Al calificar: nota + comentario y el aviso «Su calificación vale el X %».
- Psicólogo → Pruebas psicotécnicas: aparece «Test de personalidad» vigente (40 preguntas, 10 puntos). Con un postulante que lo presentó, la postulación muestra el «Perfil de personalidad».
- Gestor (`th.gestor`): el menú muestra «Mi trabajo» arriba, la fase como acordeón al final y la barrita de ancho en su borde derecho.

## 4. Qué NO está en este commit

- `package-lock.json` (sin seguimiento, no es de estos cambios).
- Los archivos de pruebas por módulo (plan, casos, UAT e informe) viven en el Drive del proyecto formativo, no en este repositorio.
