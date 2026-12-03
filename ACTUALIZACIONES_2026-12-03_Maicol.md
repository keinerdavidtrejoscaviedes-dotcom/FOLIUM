# Actualizaciones de Talento Humano — 3 de diciembre de 2026 (rama `Maicol`)

> **Para el equipo y para su asistente (Claude u otro):** este documento explica **qué se cambió, por qué, y qué hay que hacer en cada equipo** para que el sistema funcione completo después de hacer `git pull`.
> El paso obligatorio está en la sección **2. Qué debe hacer cada uno después del pull**.

---

## 1. Resumen rápido

| # | Cambio | Módulo / dueño | ¿Toca la base de datos? |
|---|--------|----------------|--------------------------|
| A | El formato de entrevista técnica debe sumar **exactamente 100 puntos** | Entrevistas (Maicol) | No |
| B | Al calificar, ninguna pregunta acepta más puntaje que su **máximo** | Entrevistas (Maicol) | No |
| C | Botón «Volver» de Reubicaciones con el texto correcto según permisos | Selección y actas (Manuel) | No |
| D | **Vínculo instructor técnico ↔ cargos activados de la fase** | Designaciones (Keiner) + Panel del instructor (Maicol) | **Sí: tabla nueva `th_designacion_cargos`** |

---

## 2. Qué debe hacer cada uno después del pull (OBLIGATORIO)

Hay **una migración nueva**. Sin ella, la página de **Designaciones** y el **panel del instructor técnico** fallan con un error SQL del tipo `Table 'th_designacion_cargos' doesn't exist`.

```bash
git pull origin Maicol        # o el merge que corresponda en su rama
php artisan migrate
```

La migración es:

```
Modules/TalentoHumano/Database/Migrations/2026_12_03_000001_create_th_designacion_cargos_table.php
```

- Solo **crea** una tabla nueva: no modifica ni borra tablas o datos existentes.
- Es reversible con `php artisan migrate:rollback --step=1`, que solo elimina esa tabla.
- No hace falta correr seeders.

> **Nota para el asistente que lea esto:** en el equipo de Maicol la tabla se creó a mano desde HeidiSQL y se registró en la tabla `migrations`, porque desde la sesión no se podía ejecutar `php artisan`. Por eso allá `migrate` no hace nada. **En cualquier otro equipo hay que ejecutar `php artisan migrate`.** No crees la tabla a mano si `migrate` funciona.

Verificación rápida (SQL):

```sql
SHOW TABLES LIKE 'th_designacion_cargos';
SELECT migration, batch FROM migrations WHERE migration LIKE '%designacion_cargos%';
```

---

## 3. Detalle de cada cambio

### A. Formato de entrevista técnica: suma exacta de 100 puntos

**Problema:** en «Mi formato de entrevista» se podían poner puntajes que sumaban más de 100 (por ejemplo 110) y el formato se guardaba igual, aunque la escala es de 0 a 100.

**Solución:**
- `Resources/views/entrevistas/formato.blade.php`
  - Barra de progreso y mensaje en vivo: verde = suma 100, amarillo = faltan puntos, rojo = se pasó.
  - Si al escribir un puntaje la suma pasaría de 100, el campo se recorta al máximo posible y muestra un aviso. Si el formato ya venía pasado de 100, deja **bajar** puntajes pero no subirlos.
  - Se quitó el máximo de 50 por pregunta: el límite real ahora es lo que falta para llegar a 100.
  - «Agregar nueva pregunta» le asigna a la nueva pregunta los puntos que sobran. Si ya están los 100, no agrega y explica por qué.
  - «Guardar formato» queda deshabilitado mientras la suma no sea exactamente 100.
- `Http/Controllers/EntrevistaController.php` → `guardarFormato()`
  - Validación en el servidor: si la suma no es 100, rechaza el guardado con el mensaje *«La suma de los puntajes debe ser exactamente 100 (actualmente suma X)»*. Así no se puede saltar la regla desactivando el JavaScript.

El formato **psicológico** (módulo de Manuel) **no** se tocó. Si se quiere la misma regla allá, se aplica igual.

### B. Calificar entrevista: tope por pregunta

**Problema:** en «Calificar» se podía escribir un puntaje mayor al máximo de la pregunta (por ejemplo 15 en una que vale 10). El servidor ya lo rechazaba, pero el usuario no lo notaba hasta guardar.

**Solución:** en `Resources/views/entrevistas/calificar.blade.php`, la función `limitarNota()` recorta el valor al máximo de la pregunta (y a 0 si es negativo) y muestra durante unos segundos el aviso *«Esta pregunta vale máximo X pts»*. También funciona en las entrevistas grupales. La validación del servidor que ya existía no cambió.

### C. Reubicaciones: texto del botón «Volver»

En `Resources/views/seleccion/reubicaciones.blade.php`, el botón llevaba al Panel a quien no tiene permiso de `seleccion` (instructor técnico, psicólogo), pero seguía diciendo «Volver a propuestas». Ahora dice **«Volver al panel»** en ese caso. La miga de pan ya estaba bien protegida y no se cambió.

### D. Vínculo instructor técnico ↔ cargos activados de la fase (cambio principal)

#### Por qué

En SENA Empresa **no todos los cargos están activos en todas las fases**: en cada fase se activa un conjunto distinto de cargos (`th_cargos_activados`). Hasta ahora el instructor técnico solo se designaba ligado a un **programa de formación** (`th_designaciones.program_id`), y no había forma de decir *«en esta fase, el instructor técnico de ganadería acompaña el cargo Gestor Pecuario»*.

Se necesitaba un vínculo que **cambie con la fase**. Por eso **no** se vincula con el cargo del catálogo (`th_cargos`), que es fijo, sino con el **cargo activado** (`th_cargos_activados`, que ya es fase + cargo). En la fase siguiente se activan otros cargos y se vinculan otra vez; los vínculos de fases anteriores se conservan como historial.

#### Base de datos: tabla nueva `th_designacion_cargos`

| Columna | Tipo | Notas |
|---|---|---|
| `id` | bigint PK | |
| `designacion_id` | FK → `th_designaciones.id` | `ON DELETE CASCADE` |
| `cargo_activado_id` | FK → `th_cargos_activados.id` | `ON DELETE CASCADE` |
| `created_at`, `updated_at` | timestamps | |

- Índice único `th_desig_cargo_unique (designacion_id, cargo_activado_id)`: el mismo cargo no se vincula dos veces a la misma designación.
- Es una relación **muchos a muchos**: un cargo puede tener **uno o varios** instructores técnicos, porque no hay un número definido, y un instructor puede acompañar **varios** cargos.
- Solo se usa con designaciones de tipo `instructor_tecnico`.

#### Código

- `Entities/Designacion.php`
  - `cargosActivados()`: relación `belongsToMany` con `CargoActivado` a través de `th_designacion_cargos`.
  - `cargosDeFase(?Fase $fase = null)`: cargos vinculados en una fase (por defecto, `Fase::actual()`).
- `Http/Controllers/DesignacionesController.php`
  - `index()` envía `cargosFase` (cargos activados de la fase actual) y carga `cargosActivados.cargo`.
  - `store()` guarda los cargos marcados (`cargos[]`) al crear un instructor técnico.
  - `actualizar()` permite marcar o desmarcar cargos. **Solo cambia los de la fase actual** y conserva los de fases anteriores.
  - `reasignar()`: si la designación sigue siendo de instructor técnico, sus cargos pasan a la nueva designación.
  - La validación solo acepta ids de cargos activados en la fase actual.
  - La auditoría (`instantanea()`) incluye los cargos.
- `Resources/views/lider/designaciones/index.blade.php` + **nuevo** `partials/cargos-fase.blade.php`
  - En «Nueva designación» y en «Modificar», bajo el programa: casillas **«Cargos que acompaña en la Fase N»**.
  - En la tabla de vigentes, cada instructor técnico muestra sus cargos de la fase como etiquetas.
- `Support/PanelInstructor.php` + `Resources/views/panel-instructor.blade.php`
  - El panel del instructor técnico muestra la tarjeta **«Mis cargos en la Fase N»** con cada cargo, su área y sus cupos.

#### Permisos

Las rutas de Designaciones no cambiaron: crear y modificar sigue siendo solo del **Administrador** (`AdministradorTH`), y el Líder de la estrategia consulta. Si el equipo decide que el **Instructor de TH** debe hacer esta vinculación, hay que ajustar ese permiso. Queda pendiente de decidir.

---

## 4. Datos de prueba que cambié SOLO en mi base local

Esto **no** viaja con el commit y **no** hay que replicarlo. Lo dejo escrito para que nadie se confunda:

- El usuario de prueba `th.instructor@folium.test` («PRUEBA INSTRUCTOR») tenía la designación **`instructor_th`**. Por eso podía entrar a «Selección y actas» aunque se probaba como instructor técnico. En mi base:
  - Retiré esa designación (id 4): `fecha_retiro` = hoy, con motivo. No se borró.
  - Le creé una designación `instructor_tecnico` (id 5) con el programa *Gestión de la Producción Agrícola* (id 94).
  - Le vinculé el cargo activado *Gestor Pecuario* de la fase 4.
- Si en su equipo ese usuario sigue con `instructor_th`, **es normal que entre a Selección y actas**. El código está bien: `AccesoTH::PERMISOS['seleccion']` solo admite `instructor_th` y `lider_estrategia`. Para probar como instructor técnico puro, ese usuario debe tener solo la designación `instructor_tecnico`.

---

## 5. Cómo probar

1. `php artisan migrate`
2. Con un **Administrador**: Designaciones → «Nueva designación» o «Modificar» en un instructor técnico → marcar uno o varios cargos de la fase → guardar. Deben verse como etiquetas en la tabla.
3. Con ese **instructor técnico**: Mi panel → tarjeta «Mis cargos en la Fase N».
4. «Mi formato de entrevista»: con una suma distinta de 100, el botón Guardar queda bloqueado y el mensaje sale en amarillo o rojo.
5. «Calificar»: escribir más del máximo en una pregunta → el valor se recorta y sale el aviso.

## 6. Archivos del commit

```
Modules/TalentoHumano/Database/Migrations/2026_12_03_000001_create_th_designacion_cargos_table.php   (nuevo)
Modules/TalentoHumano/Resources/views/lider/designaciones/partials/cargos-fase.blade.php            (nuevo)
Modules/TalentoHumano/Entities/Designacion.php
Modules/TalentoHumano/Http/Controllers/DesignacionesController.php
Modules/TalentoHumano/Http/Controllers/EntrevistaController.php
Modules/TalentoHumano/Resources/views/entrevistas/calificar.blade.php
Modules/TalentoHumano/Resources/views/entrevistas/formato.blade.php
Modules/TalentoHumano/Resources/views/lider/designaciones/index.blade.php
Modules/TalentoHumano/Resources/views/panel-instructor.blade.php
Modules/TalentoHumano/Resources/views/seleccion/reubicaciones.blade.php
Modules/TalentoHumano/Support/PanelInstructor.php
ACTUALIZACIONES_2026-12-03_Maicol.md
```
