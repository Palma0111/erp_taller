# ERP Taller Mecánico

ERP modular de código abierto para la gestión integral de talleres mecánicos. Su objetivo es reunir en un solo sistema el trabajo diario del taller:
- la recepción del vehículo;
- las órdenes de trabajo;
- el control del inventario de repuestos;
- los tiempos de los mecánicos;
- la facturación.

El taller atiende solo a la flota de la empresa: no tiene clientes externos. El eje de los datos es **Flota → Orden de Trabajo**: los vehículos y sus conductores vienen de la API de la flota, cada orden se abre desde la ficha del vehículo y guarda al conductor que lo dejó ese día.

La arquitectura es web y desacoplada:

| Carpeta     | Contenido                                          |
|-------------|----------------------------------------------------|
| `backend/`  | API REST con Laravel 13 y Sanctum, sobre MySQL     |
| `frontend/` | Aplicación Vue 3 + Vite + TypeScript con Bootstrap |

## Estado del proyecto

El sistema se construye por módulos, en sprints:

- **Sprint 1:** la base, con clientes, vehículos y la interfaz que los gestiona.
- **Sprint 2:** inicio de sesión, búsqueda de clientes, pruebas automáticas del frontend y órdenes de trabajo completas, de la apertura a la entrega.
- **Sprint 3:** inventario de repuestos, con entradas, ajustes e historial, conectado a las órdenes: el repuesto se descuenta al agregarlo y vuelve si se quita la línea o se cancela la orden.
- **Sprint 4:** cuatro roles con sus permisos en la API y en la interfaz, Configuración (datos del taller y usuarios), «Mi cuenta» y la primera versión del Panel como página de inicio.
- **Sprint 6:** combustible para la flota de la empresa: tanques propios, flota y conductores sincronizados desde un proveedor (simulado por ahora), despachos, reportes, un rol de despachador y sus tarjetas en el Panel. Se adelantó al Sprint 5.
- **Flota en lugar de clientes:** el taller es solo para la flota interna, así que Clientes y Vehículos se quitaron. La flota de la API es su propio módulo, para todos los roles, y las órdenes se abren desde ella con el conductor del vehículo.

Falta decidir qué queda de Facturación ahora que no hay clientes externos; el orden completo está en la [hoja de ruta](#hoja-de-ruta).

| Módulo                  | Estado         | Qué cubre                                                       |
|-------------------------|----------------|-----------------------------------------------------------------|
| Flota                   | ✅ Disponible  | Vehículos y conductores de la API (solo lectura), sincronización, ficha del vehículo con su historial de órdenes y búsqueda por placa |
| Órdenes de trabajo      | ✅ Disponible  | Apertura desde la ficha del vehículo, con su conductor; listado, detalle, cambios de estado y líneas con su total |
| Inventario              | ✅ Disponible  | Catálogo de repuestos, existencias y su historial; las órdenes descuentan y devuelven piezas |
| Tiempos de mecánicos    | 🔜 Próximamente | Horas dedicadas a cada orden                                  |
| Facturación             | ❔ Por decidir  | Cobro de las órdenes; sin clientes externos, quizá solo el costo interno |
| Combustible             | ✅ Disponible  | Despacho de combustible del tanque propio a la flota: tanques con entradas y ajustes, despachos con su anulación y reportes con su CSV |
| Configuración           | ✅ Disponible  | Datos del taller, y usuarios con su rol                          |
| Panel                   | ✅ Disponible  | Página de inicio: órdenes por estado, atrasadas, entregadas en el mes, repuestos bajo el mínimo y combustible |

### Qué se puede hacer hoy

- **Iniciar sesión** (`/login`):
  - sin sesión no se ve ninguna vista del ERP; al entrar se vuelve a la página pedida o, si no había ninguna, al Panel;
  - si la sesión vence a mitad del uso, se vuelve al login con un aviso;
  - el nombre, el rol, «Mi cuenta» y «Cerrar sesión» están al pie de la barra lateral.
- **Cada rol ve solo lo que usa** (ver [Roles y permisos](#roles-y-permisos)):
  - el menú, el Panel y el buscador por placa muestran solo los módulos de su rol; un enlace a un módulo que no ve sale como texto;
  - los botones de acciones que su rol no permite no aparecen;
  - el mecánico edita el diagnóstico y las notas de una orden; la falla y la fecha prometida se ven en solo lectura;
  - si la API niega una acción (por ejemplo, porque el administrador cambió el rol a mitad del uso), se muestra su mensaje y los botones se actualizan con los permisos nuevos;
  - una página que el rol no puede abrir muestra «Sin acceso» (`/sin-acceso`) en lugar de un error;
  - una dirección que no existe muestra «Esta página no existe», con el enlace al inicio.
- **Panel** (`/`), la página de inicio, para todos los roles, cada uno con las tarjetas de sus módulos, y el botón «Despachar» para quien tiene `fuel.dispatch`:
  - tarjetas con las órdenes recibidas, en proceso, terminadas por entregar y atrasadas; cada una lleva a su lista filtrada;
  - las entregadas en el mes en curso y su total (el total, solo para quien entrega órdenes);
  - los repuestos bajo el mínimo, que llevan al inventario filtrado;
  - el combustible: los galones despachados hoy (y cuántos registraste tú, si despachas) y en el mes, los despachos del mes con lecturas para revisar y los vehículos con rendimiento fuera de rango; cada tarjeta lleva a su pantalla filtrada;
  - el nivel de cada tanque activo, con su barra y la marca del mínimo, y cuántos están bajo el mínimo;
  - los últimos 5 despachos, con los anulados y los que hay que revisar marcados;
  - las atrasadas, los repuestos y tanques bajo el mínimo, las lecturas para revisar y los vehículos fuera de rango se resaltan cuando hay alguno;
  - un aviso si la última sincronización de la flota falló, si tiene más de 3 horas o si nunca se ha hecho.
- **Mi cuenta** (`/mi-cuenta`): ver tu nombre, correo y rol, y cambiar tu contraseña. Al cambiarla se cierran tus sesiones en otros equipos.
- **Flota** (`/flota`), para todos los roles (`fleet.view`), en tres pestañas. Los vehículos y conductores no se capturan en el ERP: vienen de la API de la flota y se ven en solo lectura.
  - la barra de sincronización dice hace cuánto fue la última sincronización y cómo terminó; con `fuel.manage`, «Sincronizar ahora» la corre en el momento y muestra lo creado, actualizado, reactivado, desactivado y omitido de vehículos y conductores, y las pestañas se recargan;
  - **Vehículos** (`/flota`): placa, vehículo, combustible, conductor y capacidad del tanque; buscar por placa, marca, modelo o nombre del conductor (el asignado hoy, si sigue activo), filtrar por combustible e incluir los inactivos (todo queda en la URL: `/flota?combustible=diesel&inactivos=1`);
  - **Conductores** (`/flota/conductores`): nombre, licencia e identificador del proveedor; buscar por nombre o licencia e incluir los inactivos;
  - **Sincronizaciones** (`/flota/sincronizaciones`): la bitácora, con el origen (automática o manual y quién), el resultado, los conteos y por qué se omitió cada registro;
  - los vehículos y conductores inactivos se ven atenuados, con la etiqueta «Inactivo» y una nota: no reciben despachos ni órdenes hasta que el proveedor los vuelva a enviar activos.
- **Ficha del vehículo** (`/flota/:id`):
  - los datos del proveedor (marca, modelo, año, combustible, kilometraje, capacidad y conductor actual) son de solo lectura; el conductor cambia cuando lo cambian en la API;
  - con `work_orders.manage`, «Abrir orden»: kilometraje de entrada (empieza con el último conocido, el del odómetro de la API o el de su última orden, y no puede ser menor), falla reportada y fecha prometida opcional. Si ya tiene una orden abierta, en su lugar enlaza a ella; si está inactivo, no se ofrece;
  - con `work_orders.view`, su historial de órdenes, de la más reciente a la más antigua, con estado, kilometraje y total;
  - con `fuel.view`, los datos del ERP (con `fuel.manage` se editan la capacidad propia del tanque y el rendimiento esperado; dice qué capacidad se usa en los despachos y de dónde sale) y sus últimos 5 despachos, con los anulados tachados.
- **Órdenes de trabajo** (`/ordenes`):
  - ver todas las órdenes con folio, placa, conductor, estado, fecha de apertura y total;
  - filtrar por estado y ver solo las atrasadas; los filtros y la página quedan en la URL (`/ordenes?estado=en_proceso&atrasadas=1&pagina=2`);
  - el folio lleva al detalle de la orden y la placa a la ficha del vehículo.
- **Detalle de la orden** (`/ordenes/:id`):
  - ver la falla, el diagnóstico, las notas, el vehículo, el conductor que lo dejó, quién la abrió y las fechas de cada paso;
  - editar falla, diagnóstico, notas y fecha prometida hasta que se entregue o se cancele;
  - cambiar el estado con «Iniciar», «Terminar» y «Entregar»; «Cancelar orden» pide confirmación;
  - agregar, editar y quitar líneas de repuestos, con cantidad y precio de hasta 2 decimales; el total se actualiza solo;
  - un repuesto puede salir del inventario: se busca por código o nombre, se llenan su descripción y su precio (que se pueden cambiar) y se descuenta su existencia. Si no alcanza, el error dice cuántas hay. Quitar la línea o cancelar la orden devuelve las piezas;
  - una línea del inventario muestra el código del producto, con enlace a su detalle, y no cambia de producto ni de tipo;
  - al terminar la orden las líneas quedan en solo lectura; entregada o cancelada, ya no se cambia nada.
- **Inventario** (`/inventario`):
  - ver el catálogo con código, nombre, existencia, mínimo y precio, y buscar por código o nombre;
  - filtrar «Solo bajo mínimo» o «Incluir desactivados»; la búsqueda, los filtros y la página quedan en la URL (`/inventario?bajo_minimo=1`);
  - los productos en su mínimo o por debajo llevan la etiqueta «Bajo mínimo», y los desactivados se ven atenuados;
  - registrar un producto nuevo, que se abre en su detalle para registrar su primera entrada.
- **Detalle del producto** (`/inventario/:id`):
  - ver la existencia, el mínimo, el precio de venta y el costo de la última entrada;
  - «Registrar entrada» con cantidad, costo unitario y una nota (proveedor, factura);
  - «Ajustar por conteo» con lo contado y el motivo; antes de guardar dice la diferencia que se va a registrar;
  - editar sus datos, y desactivarlo (pide confirmación) o reactivarlo;
  - ver el historial de existencias: fecha, movimiento, cantidad con signo, lo que quedó, la nota o la orden, y quién lo registró.
- **Configuración** (`/configuracion`), solo el administrador, en dos pestañas:
  - **Datos del taller** (`/configuracion/taller`): ver y editar el nombre comercial, la razón social, el NIT, el NRC, el giro, la dirección, el teléfono y el correo. El NIT y el NRC se muestran con guiones (`0614-123456-102-3`, `123456-7`). Mientras no tenga nombre comercial, invita a llenarlos. Al pie dice quién los cambió por última vez;
  - **Usuarios** (`/configuracion/usuarios`): listado con nombre, correo, rol y estado; buscar por nombre o correo e incluir los desactivados (la búsqueda y el filtro quedan en la URL);
  - crear un usuario con su rol (cada rol explica qué hace) y su contraseña inicial; editar su nombre, correo y rol;
  - asignarle una contraseña nueva, o desactivarlo (pide confirmación) y reactivarlo; las dos primeras cierran sus sesiones abiertas;
  - en tu propia fila no se puede cambiar el rol ni desactivarte, y la contraseña se cambia en «Mi cuenta». Si el cambio dejaría al taller sin administradores activos, lo dice.
- **Combustible** (`/combustible`), para quien tiene `fuel.view`, en tres pestañas, con el botón «Despachar» para quien tiene `fuel.dispatch`. Los galones se ven siempre con 3 decimales y el dinero con 4; en el resto del ERP, el dinero sigue con 2. El dinero del combustible (costo por galón, totales y valor de la existencia) solo lo ve quien tiene `fuel.costs`; el despachador no, aunque escribe el costo al registrar una entrada:
  - **Tanques** (`/combustible/tanques`): una tarjeta por tanque con existencia, barra de llenado, capacidad, mínimo y costo promedio; los que están en su mínimo o por debajo se resaltan, salvo que su mínimo sea 0. Filtrar por combustible, «Solo bajo mínimo» e incluir los desactivados (queda en la URL: `/combustible/tanques?bajo_minimo=1`). Con `fuel.manage`, «Nuevo tanque» lo registra vacío y abre su detalle;
  - **Despachos** (`/combustible/despachos`): fecha, vehículo, conductor, tanque, galones, total y rendimiento, con los anulados tachados. Filtrar por fechas, vehículo, conductor, tanque, anulados y lecturas para revisar (todo queda en la URL: `/combustible/despachos?desde=2026-12-01&vehiculo=3&anulados=0&revisar=1`). Un despacho vigente se marca «Revisar» si el medidor de la bomba no da los galones o no sigue al despacho anterior del tanque (más de 0.100 gal, `FUEL_METER_TOLERANCE`), o si el vehículo recorrió más de 1,500 km desde su carga anterior o, en la primera, desde el kilometraje que daba el proveedor (`FUEL_MAX_DISTANCE`); se corrige anulándolo;
  - **Reportes** (`/combustible/reportes`): consumo por vehículo o por conductor, rendimiento frente al esperado y conciliación de los tanques, en el período elegido (por defecto, el mes en curso). El reporte y las fechas quedan en la URL: `/combustible/reportes?reporte=rendimiento&desde=2026-12-01&hasta=2026-12-15`. En el de rendimiento, «Solo fuera de rango» deja los vehículos por revisar (`&fuera_de_rango=1`). «Exportar CSV» lo descarga para Excel, y cada vehículo o conductor del consumo lleva a sus despachos;
- **Despachar** (`/combustible/despachar`), con `fuel.dispatch`, pensado para el teléfono junto a la bomba:
  - en orden: placa, conductor, tanque, galones y kilometraje. La placa y el conductor se buscan al escribir y se eligen con el dedo o con el teclado; si hay un solo resultado, se elige al pasar al campo siguiente;
  - al elegir el vehículo propone su conductor asignado y un tanque activo de su combustible, y solo ofrece tanques de ese combustible;
  - con un tanque elegido muestra su último movimiento: tipo, fecha, galones, cuánto quedó y quién lo registró;
  - muestra el costo estimado antes de guardar, solo a quien tiene `fuel.costs`; el definitivo lo calcula la API con el costo promedio del momento;
  - si el kilometraje sube demasiado desde el último, pide revisarlo y, si es correcto, confirmarlo con una casilla;
  - cada error aparece junto a su campo. Al guardar muestra el despacho y el aviso de rendimiento, si lo hay, y queda vacío para el siguiente.
- **Detalle del despacho** (`/combustible/despachos/:id`): todos sus datos. Con `fuel.manage`, «Anular despacho» pide confirmación y un motivo, y solo aparece el mismo día; los galones vuelven al tanque.
- **Detalle del tanque** (`/combustible/tanques/:id`):
  - ver la existencia con su barra de llenado y la marca del mínimo, lo que le cabe, el costo promedio y lo que vale lo que hay;
  - con `fuel.stock`, «Registrar entrada» con galones, costo por galón, proveedor y factura, y «Ajustar por medición» con lo medido y el motivo; antes de guardar dice la diferencia que se va a registrar;
  - con `fuel.manage`, editar sus datos, desactivarlo o reactivarlo; el combustible no se cambia si ya tiene movimientos. Desactivado no recibe entradas, ajustes ni despachos, y sus botones no aparecen;
  - ver el historial paginado de movimientos y filtrarlo por tipo: entrada, ajuste, despacho o anulación.
- **Búsqueda rápida por placa o conductor:** está siempre visible, sugiere vehículos mientras se escribe, como al despachar, y elegir uno (con clic o Enter) lleva a su ficha. Incluye los inactivos. Acepta minúsculas, espacios y guiones (`p 123-456` encuentra `P123456`).

Las reglas que aplica el sistema:
- La placa se guarda en mayúsculas, sin espacios ni guiones.
- Todos los mensajes, incluidos los errores, están en español.
- Un vehículo solo puede tener una orden abierta (recibida o en proceso). Si ya tiene una, el sistema lo dice con su folio.
- A un vehículo inactivo no se le abren órdenes.

## Hoja de ruta

Orden acordado para los módulos que faltan. Cada uno se apoya en los anteriores:

| Orden | Módulo | Qué entrega | Por qué va ahí |
|-------|--------|-------------|----------------|
| 1 · Sprint 3 ✅ | Inventario | Catálogo de repuestos, entradas, ajustes por conteo físico e historial de movimientos. La orden descuenta el repuesto al agregarlo y lo devuelve si se quita la línea o se cancela la orden | No depende de otros módulos, y cuando llegue el cobro los repuestos ya salen del catálogo |
| 2 · Sprint 4 ✅ | Configuración y usuarios, y Panel | Datos del taller, usuarios desde la interfaz y cuatro roles (administrador, recepción, mecánico y encargado de inventario). Primera versión del panel: órdenes por estado, atrasadas, entregadas en el mes y repuestos bajo el mínimo | La factura necesita los datos del taller, y el cobro, los ajustes de inventario y los tiempos necesitan roles |
| 3 · Sprint 6 ✅ | Combustible | Tanques propios con entradas y ajustes por medición, flota y conductores sincronizados desde una API (simulada por ahora), despachos con su costo promedio, rendimiento por vehículo, reportes y tarjetas en el Panel | Se adelantó por decisión del taller; no depende del cobro, porque el combustible es consumo interno y no se factura |
| 4 · Sprint 5, por decidir | Facturación: cobro | Se pensó con IVA, datos fiscales del cliente, pagos y comprobante numerado. Como el taller solo atiende a la flota interna, hay que decidir si queda, o si basta con el costo interno de cada orden | Necesita los datos del taller y los precios del catálogo |
| 5, por decidir | Facturación electrónica (DTE) | Firma, envío a Hacienda y sello de recepción | Solo si queda el cobro; sin clientes externos probablemente no aplica |
| 6 | Tiempos de mecánicos | Mecánicos asignados a la orden, inicio, pausa y fin de su trabajo, y horas por mecánico y por orden frente a la mano de obra cobrada | No impide cobrar y depende de que los mecánicos lo adopten en el taller |
| Después | Panel completo y citas | Ingresos, repuestos más usados y productividad. Citas agendadas desde WhatsApp | El panel crece con los datos de cada módulo |

Decisiones pendientes, a tomar antes del sprint que las necesita:
- **Facturación:** qué queda de ella ahora que no hay clientes externos (cobro, costo interno por vehículo o nada).
- **API real de la flota:** cuando llegue, reemplaza al proveedor simulado; ver [Combustible: proveedor de la flota](#combustible-proveedor-de-la-flota).
- **Mecánicos:** si registran sus tiempos ellos mismos o lo hace recepción.
- **Licencia:** el repositorio todavía no tiene `LICENSE`; hay que decidirla antes de compartirlo.

## Requisitos

- PHP 8.3 o superior, con las extensiones `pdo_mysql`, `mbstring`, `openssl`, `fileinfo` y `curl`
- Composer 2
- MySQL 8 o MariaDB 10.6+
- Node.js 22.18+ o 24.12+ y npm

## Base de datos

Crea la base de la aplicación y la de pruebas:

```sql
CREATE DATABASE erp_taller CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE erp_taller_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Las pruebas usan `erp_taller_test` (definido en `backend/phpunit.xml`) y la vacían en cada ejecución. No apuntes las pruebas a la base de trabajo.

### Órdenes de trabajo

Las tablas, las reglas y la [API](#api) están completas, y la interfaz cubre todo el ciclo: se abre desde la ficha del vehículo de la flota, se trabaja en su detalle y se cierra al entregarla o cancelarla.

- **`work_orders`**:
  - apunta al vehículo de la flota (`fleet_vehicle_id`), al conductor que tenía ese día (`driver_id`, que puede ser `null` si no tenía) y al usuario que la creó;
  - guarda el estado (`received`, `in_progress`, `completed`, `delivered` o `cancelled`), el kilometraje de entrada, el problema reportado, el diagnóstico, las notas y las fechas de promesa, inicio, terminación, entrega y cancelación.
- **`work_order_items`**: las líneas de la orden, con cantidad y precio unitario en `DECIMAL`. Son repuestos (`type`: `part`); las de mano de obra (`labor`) ya no se agregan, y las de órdenes anteriores se conservan, suman al total y se pueden editar o quitar mientras la orden esté abierta.
- **No hay folio ni total en la base:**
  - el folio `OT-000123` sale del id;
  - el total se calcula con las líneas.
- **Las órdenes no se borran, se cancelan.** Por eso no se puede borrar un vehículo de la flota, un conductor o un usuario con órdenes; los de la flota tampoco se borran: la sincronización los desactiva. Las líneas sí se borran junto con su orden.

Estados y sus cambios:

```
recibida ──► en proceso ──► terminada ──► entregada
    │             │
    └─────────────┴──► cancelada
```

Entregada y cancelada son finales. Cada cambio guarda su fecha (`started_at`, `completed_at`, `delivered_at` o `cancelled_at`); la de recibida es `created_at`.

Reglas (`WorkOrderService`):

| Regla | Si no se cumple |
|-------|-----------------|
| Solo se puede pasar a un estado permitido en el diagrama | `409 WORK_ORDER_INVALID_TRANSITION` |
| El vehículo está activo en la flota | `409 FLEET_VEHICLE_INACTIVE` |
| Un vehículo tiene como mucho una orden abierta (recibida o en proceso) | `409 VEHICLE_HAS_OPEN_WORK_ORDER` |
| El kilometraje de entrada no puede ser menor que el último conocido: el odómetro de la API o el de una orden anterior no cancelada, el mayor. La orden no cambia el odómetro, que es de la API | `422 MILEAGE_BELOW_VEHICLE` |
| Las líneas solo se agregan, editan o quitan con la orden recibida o en proceso | `409 WORK_ORDER_ITEMS_LOCKED` |
| Una orden entregada o cancelada ya no se edita | `409 WORK_ORDER_CLOSED` |

- **El conductor de la orden sale del vehículo** al abrirla y no cambia aunque después la API le asigne otro: la orden dice quién lo dejó. La ficha del vehículo muestra siempre el conductor actual.
- **El total** es la suma de cantidad × precio de cada línea, redondeada a 2 decimales con la mitad hacia arriba. Se calcula con `bcmath`, sin flotantes.
- **Dos peticiones simultáneas no se saltan las reglas:** cada operación bloquea la fila que protege (el vehículo al crear, la orden al cambiarla) dentro de una transacción.

### Inventario

Disponible desde el Sprint 3: [su API](#api), [sus pantallas](#qué-se-puede-hacer-hoy) y las líneas de repuesto de las órdenes, que eligen el producto del catálogo.

- **`products`**, el catálogo de repuestos:
  - código único, guardado sin espacios a los lados y en mayúsculas; conserva guiones y espacios internos (`FIL-123`, `90915 YZZD1`). Solo admite letras y números, separados por un espacio, guion, punto o diagonal;
  - nombre, descripción, unidad (pieza, litro…), costo de la última entrada, precio de venta y existencia mínima;
  - `stock`, la existencia, que solo cambia junto con un movimiento y no se puede asignar desde un formulario;
  - `is_active`: un producto con movimientos no se borra, se desactiva.
- **`stock_movements`**, el historial de existencias:
  - tipo (`entry` entrada, `adjustment` ajuste, `work_order_out` salida a orden o `work_order_return` devolución de orden), cantidad con signo y la existencia que quedó;
  - costo unitario en las entradas, motivo, usuario y fecha;
  - la orden y la línea de donde salió o a donde volvió la pieza. Si la línea se quita, el movimiento conserva la orden;
  - **no se edita ni se borra:** un error se corrige con otro movimiento. Por eso no se puede borrar un producto, un usuario ni una orden con movimientos.
- **`work_order_items.product_id`**: el producto de una línea de repuesto. Es opcional: las piezas compradas para un vehículo en particular no lo llevan. No se puede borrar un producto usado en una orden.
- **Existencia guardada y no calculada:** se lee sin sumar todo el historial, y como cambia en la misma transacción que su movimiento, siempre coincide con la suma de los movimientos.

Reglas de existencia (`StockService`):

| Operación | Efecto |
|-----------|--------|
| Entrada | Suma la cantidad; el costo del producto pasa a ser el de la entrada |
| Ajuste por conteo físico | Registra la diferencia entre lo contado y la existencia, con un motivo; si coinciden, no registra nada |
| Agregar a una orden una línea de repuesto del catálogo | Salida por su cantidad |
| Cambiar la cantidad de esa línea | Salida o devolución solo por la diferencia |
| Quitar la línea | Devolución completa |
| Cancelar la orden | Devolución de todas sus líneas del catálogo; las líneas se quedan en la orden |
| Terminar o entregar la orden | Nada: el repuesto ya salió |

| Regla | Si no se cumple |
|-------|-----------------|
| La existencia nunca queda en negativo; si la pieza sí está en el taller, primero se registra su entrada | `409 INSUFFICIENT_STOCK`, con la cantidad disponible |
| Un producto desactivado no se agrega a una orden | `409 PRODUCT_INACTIVE` |
| Una línea nueva es siempre un repuesto; no se agrega mano de obra | `422 VALIDATION_ERROR` en `type` |
| Una línea del catálogo no cambia de producto ni de tipo, y una línea escrita a mano no pasa a tener producto: se quita y se agrega otra | `409 ITEM_PRODUCT_LOCKED` |

- **Repuestos fuera del catálogo:** una línea de repuesto sin producto (una pieza comprada para un vehículo en particular) funciona como siempre y no toca el inventario.
- **Dos salidas simultáneas no comparten existencia:** cada operación bloquea la fila del producto, después de la de la orden. Al cancelar, los productos se bloquean en orden de id, para que dos cancelaciones con piezas en común no se bloqueen entre sí.
- **Si algo falla, no queda nada a medias:** la línea, el movimiento y la existencia se guardan en la misma transacción.
- **Catálogo de ejemplo:** `db:seed` crea 10 repuestos con su existencia inicial como entradas, a nombre del primer usuario. Algunos quedan en su mínimo o sin existencia, para probar los avisos.

### Datos del taller

`workshop_settings` guarda el nombre comercial, la razón social, el NIT, el NRC, el giro, la dirección, el teléfono y el correo del taller. El cobro y la factura los usarán.

- **Es una sola fila, con id 1,** y la crea su migración. La API solo la lee y la reemplaza: no hay ruta para crear ni borrar, así que nunca hay dos. Si la fila faltara (por ejemplo, una tabla vaciada a mano), se vuelve a crear vacía. Mientras no tenga nombre comercial, el taller está sin configurar (`configured: false`).
- **NIT y NRC se guardan solo con dígitos,** como los pide Hacienda en los DTE. Se aceptan escritos con guiones o espacios. El NIT tiene 14 dígitos, o 9 si es un DUI homologado; el NRC, de 2 a 8.
- **`updated_by`** guarda quién los cambió por última vez; como en las órdenes, ese usuario no se puede borrar.
- **Más adelante:** el logo llegará con el cobro, y el código de actividad económica, el departamento y el municipio que exige el DTE, con la facturación electrónica. Por ahora, el giro y la dirección son texto libre.

### Combustible: proveedor de la flota

Los vehículos de la flota y los conductores no se capturan en el ERP: vienen de una API externa, que se copia a una base interna con la [sincronización](#combustible-sincronización-de-la-flota). Todavía no hay API real, así que el módulo `Fuel` lee la flota a través de una interfaz, `FleetProvider`, y por ahora la cumple un proveedor simulado. Cuando llegue la documentación de la API se programa su proveedor, y el resto del módulo no cambia.

- **El proveedor se elige con `FLEET_PROVIDER`** (`config/fleet.php`). Por ahora el único valor es `fake`, que también es el valor por defecto.
- **`FleetProvider`** tiene dos métodos, `vehicles()` y `drivers()`. Devuelven todos los registros tal como llegan, incluidos los incompletos: decidir qué se omite le toca a la sincronización.
- **Si el proveedor no responde,** o responde algo que no se puede leer, lanza `FleetProviderUnavailableException` (`FLEET_PROVIDER_UNAVAILABLE`).

Contrato provisional, el formato que espera el ERP:

| Vehículo | Tipo | Nota |
|---|---|---|
| `external_id` | texto | Identificador en la API; obligatorio |
| `plate` | texto | Obligatoria; puede venir con espacios o guiones |
| `brand`, `model` | texto | |
| `year` | entero | |
| `fuel_type` | texto | `diesel`, `regular` o `special`; obligatorio |
| `tank_capacity` | texto o número | Galones; se guarda con 3 decimales, mitad hacia arriba. Opcional |
| `odometer` | entero | Km; opcional |
| `driver_external_id` | texto | Conductor asignado; opcional |
| `active` | booleano | `true` si no viene |

| Conductor | Tipo | Nota |
|---|---|---|
| `external_id` | texto | Obligatorio |
| `name` | texto | Obligatorio |
| `license_number` | texto | Opcional |
| `active` | booleano | `true` si no viene |

Un registro al que le falta un dato obligatorio, o que trae un combustible desconocido, sigue llegando con la lista de sus problemas (`problems()`), para que la sincronización lo omita y lo anote. Un texto vacío cuenta como faltante, y un número que no se puede leer queda vacío sin tumbar el registro.

**Proveedor simulado (`FakeFleetProvider`):**
- Lee `storage/app/fleet-mock/vehicles.json` y `drivers.json` en cada llamada, cada uno con la forma `{ "data": [ ... ] }`. La carpeta se cambia con `FLEET_MOCK_PATH`.
- Los datos iniciales viven en el repositorio, en `database/data/fleet-mock/`: 15 vehículos con los tres combustibles y 10 conductores. Hay un vehículo y un conductor inactivos, y vehículos sin capacidad del tanque, sin odómetro o sin conductor.
- Si la carpeta no tiene datos, la primera lectura copia los iniciales.

`php artisan fleet:mock <acción>` cambia la API simulada para probar la sincronización. Solo funciona con `FLEET_PROVIDER=fake`; con otro valor termina con un error y no toca nada:

| Acción | Qué hace |
|---|---|
| `agregar` | Un vehículo nuevo (`FL-0016`, `FL-0017`…) válido y activo |
| `modificar` | Suma 250 km al odómetro del vehículo y le asigna el siguiente conductor activo |
| `retirar` | Quita el vehículo de la lista: la sincronización lo desactivará |
| `invalido` | Agrega dos vehículos inválidos: uno sin placa y otro con combustible `glp` |
| `caida` | La API queda caída: cada lectura falla hasta `reiniciar` |
| `reiniciar` | Vuelve a los datos iniciales y quita la caída |

- Con `--conductor`, `agregar`, `modificar`, `retirar` e `invalido` actúan sobre un conductor. `modificar` le cambia el número de licencia, e `invalido` agrega uno sin nombre.
- Con `--id=FL-0003`, `modificar` y `retirar` actúan sobre ese registro. Sin `--id`, `modificar` toma el primero y `retirar`, el último.

### Combustible: sincronización de la flota

La sincronización copia la flota y los conductores del proveedor a tres tablas internas. Los despachos apuntarán a esa copia, así que se puede seguir despachando aunque la API esté caída.

- **`drivers`**: el conductor del proveedor (`external_id` único, nombre y licencia).
- **`fleet_vehicles`**: el vehículo del proveedor (`external_id` único, placa normalizada en mayúsculas sin espacios ni guiones, marca, modelo, año, combustible, capacidad del tanque, odómetro y conductor), más dos datos propios del ERP:
  - `local_tank_capacity`, que se usa cuando el proveedor no trae la capacidad;
  - `expected_km_per_gallon`, el rendimiento esperado.
- **`fleet_sync_runs`**: la bitácora. Guarda quién la inició (tarea programada o botón), el resultado, cuántos registros se crearon, actualizaron, reactivaron, desactivaron u omitieron, los omitidos con sus problemas y el error si lo hubo.

Además:
- **Enlace que resuelve el ERP:** `driver_id` apunta al conductor por su `external_id`. Se revisa en cada sincronización, porque el conductor puede aparecer después que el vehículo o cambiar en la API.
- **Huella y fecha:** cada registro guarda su huella (`content_hash`) y `synced_at`, la última vez que se escribieron sus datos.

Reglas (`FleetSyncService`):

| Caso | Qué hace |
|---|---|
| Registro nuevo | Lo crea |
| Registro que cambió (huella distinta) | Lo actualiza |
| Registro que viene inactivo o que ya no viene | Lo desactiva; nunca lo borra |
| Registro inactivo que vuelve activo | Lo reactiva |
| Registro inválido: sin identificador, sin placa, con combustible desconocido, conductor sin nombre o identificador repetido | Lo omite, sin tocar su copia si ya existía, y lo anota en la bitácora |
| El proveedor falla | No cambia nada y anota el error |
| Llega sin ningún vehículo, o sin ningún conductor, con identificador, y hay copias activas | Lo trata como una falla: no cambia nada y anota el error, para no desactivar toda la flota |

- **Los datos del proveedor son de solo lectura;** la sincronización nunca toca los datos propios del ERP.
- **Sincronizar dos veces sin cambios no escribe nada,** ni siquiera `updated_at`.
- **Todo o nada:** se guarda en una transacción. Si algo falla al guardar, no queda nada a medias, el error se anota en la bitácora y el detalle va al registro del servidor.
- **Nunca corren dos a la vez:** un candado de caché (`fleet-sync`) se lo impide. Si se pide una mientras corre otra, responde `409 FLEET_SYNC_IN_PROGRESS`.
- **Lo que no cabe en la columna:** un texto que no cabe se recorta, y un año fuera de 1900–2100 queda vacío. Un identificador de más de 64 caracteres o una placa que solo trae separadores se omiten.

**Tarea programada:** `php artisan fleet:sync` sincroniza y muestra qué cambió, y termina con error si el proveedor falló. Está programado cada hora en `routes/console.php`, sin solaparse. Para que corra solo, el servidor debe ejecutar `schedule:run` cada minuto; ver [Tareas programadas](#tareas-programadas). El Panel avisa si la última sincronización terminada falló o tiene más de 3 horas (`stale_after_hours` en `config/fleet.php`). En local se puede dejar corriendo `php artisan schedule:work`.

### Combustible: tanques

Los tanques propios de la empresa, con su existencia y su costo promedio. Siguen el patrón del [inventario](#inventario): la existencia está guardada, cambia solo junto con un movimiento y siempre coincide con la suma del historial.

- **`fuel_tanks`**: nombre único (sin distinguir mayúsculas ni tildes), combustible (diésel, regular o especial), capacidad, existencia mínima, `stock` (la existencia), `average_cost` (el costo promedio por galón) e `is_active`. Un tanque nuevo empieza vacío; no se borra, se desactiva.
- **`fuel_movements`**, el historial:
  - guarda el tipo (`entry` entrada, `adjustment` ajuste, `dispatch` despacho, `void` anulación), los galones con signo, el costo por galón y el total con signo;
  - también la existencia y el costo promedio que quedaron, el proveedor y el número de factura en las entradas, el motivo en los ajustes, el usuario y la fecha;
  - **no se edita ni se borra:** un error se corrige con otro movimiento;
  - los [despachos](#combustible-despachos) y sus anulaciones también dejan aquí su movimiento.

**Precisión:** los galones llevan 3 decimales, y el costo por galón y los totales en dinero, 4. El resto del ERP sigue con 2. Los cálculos usan `bcmath` (`FuelDecimal`), redondean con la mitad hacia arriba y en la API viajan como texto (`"1500.000"`, `"3.9000"`).

Reglas (`FuelStockService` y `FuelTankService`):

| Operación | Efecto |
|---|---|
| Entrada (`fuel.stock`) | Suma los galones a su costo. El costo promedio pasa a ser el ponderado: (existencia × promedio + galones × costo) ÷ existencia nueva. Un tanque vacío toma el costo de la entrada |
| Ajuste por medición (`fuel.stock`) | Registra la diferencia entre lo medido y la existencia al costo promedio, que no cambia; el motivo es obligatorio. Si coinciden, no registra nada |
| Crear o editar un tanque (`fuel.manage`) | Cambia nombre, combustible, capacidad, mínimo y si está activo; nunca la existencia ni el costo |

| Regla | Si no se cumple |
|---|---|
| La existencia nunca pasa la capacidad: ni con una entrada, ni con una medición, ni bajando la capacidad por debajo de lo que hay | `422 TANK_OVER_CAPACITY`, ligado al campo, con la capacidad y la existencia |
| Un tanque desactivado no recibe movimientos | `409 FUEL_TANK_INACTIVE` |
| El combustible de un tanque con movimientos no cambia, para no mezclar tipos en su costo | `409 TANK_FUEL_TYPE_LOCKED` |
| El nombre no se repite | `409 FUEL_TANK_NAME_TAKEN` |

- **Dos entradas simultáneas no comparten existencia:** cada operación, también editar el tanque, bloquea su fila dentro de una transacción. La segunda espera a la primera y no se pierden galones.

### Combustible: despachos

Un despacho saca combustible de un tanque para un vehículo de la flota, con su conductor.

**`fuel_dispatches`** guarda:
- el tanque, el vehículo y el conductor;
- los galones (3 decimales) y el kilometraje;
- la distancia y el rendimiento desde el despacho anterior del vehículo;
- las lecturas del medidor (opcionales, van juntas; la pantalla de despachar no las pide);
- el costo por galón y el total (4 decimales);
- quién despachó y cuándo;
- `source` (`manual` ahora y `pump` cuando llegue la bomba) y `external_ref`, único, para que la bomba no registre dos veces el mismo despacho;
- los datos de la anulación.

Cada despacho tiene su movimiento `dispatch` en el historial del tanque (`fuel_movements.fuel_dispatch_id`). No se edita ni se borra.

Reglas (`FuelDispatchService`):

| Regla | Si no se cumple |
|---|---|
| Los galones no pasan de la existencia del tanque | `409 INSUFFICIENT_FUEL`, con lo disponible |
| El combustible del tanque es el del vehículo | `409 FUEL_TYPE_MISMATCH` |
| El vehículo y el conductor están activos | `409 FLEET_VEHICLE_INACTIVE` / `409 DRIVER_INACTIVE` |
| El tanque está activo | `409 FUEL_TANK_INACTIVE` |
| El kilometraje no es menor que el último registrado: el del despacho vigente anterior o, en el primero, el del proveedor | `422 MILEAGE_BELOW_LAST`, con el último kilometraje |
| El kilometraje no sube más de `FUEL_MAX_DISTANCE` km (1,500 por defecto) desde ese último, para que un número mal escrito no bloquee los despachos siguientes. Si es correcto, se reenvía con `odometer_confirmed: true` | `422 MILEAGE_JUMP`, con el último kilometraje y el límite |
| Los galones caben en el tanque del vehículo (la capacidad del proveedor o, si no la trae, la propia; sin capacidad, no se revisa) | `422 EXCEEDS_TANK_CAPACITY` |

- **Costo:** el costo promedio del tanque en ese momento; total = galones × costo, a 4 decimales. Despachar no cambia el costo promedio.
- **Rendimiento:** km recorridos desde el despacho vigente anterior ÷ galones de este despacho. Si el vehículo tiene rendimiento esperado y el resultado se sale de ±`FUEL_EFFICIENCY_TOLERANCE` % (20 por defecto, en `config/fuel.php`), el despacho se guarda igual y la respuesta trae el aviso `EFFICIENCY_OUT_OF_RANGE` en `warnings`, con el rango.
- **Anulación** (`fuel.manage`):
  - solo el mismo día del despacho, en la zona horaria del taller (`WORKSHOP_TIMEZONE`), y el motivo es obligatorio;
  - devuelve exactamente los galones al tanque con un movimiento `void`, a su mismo costo; el costo promedio se recalcula como en una entrada;
  - un despacho anulado no cuenta como el anterior para el kilometraje ni el rendimiento;
  - **errores:** anular dos veces responde `409 DISPATCH_VOIDED`, otro día `409 VOID_WINDOW_CLOSED`, y si los galones ya no caben en el tanque, `422 TANK_OVER_CAPACITY`.
- **Dos despachos simultáneos no dejan el tanque en negativo:** cada despacho bloquea el tanque y el vehículo dentro de una transacción. El segundo espera al primero y revisa las reglas con la existencia y el kilometraje vigentes.

### Combustible: reportes

Los reportes (`FuelReportService`) solo leen, y piden `fuel.view`. Piden un período de días del taller, `from` y `to`, incluidos, en la zona de `WORKSHOP_TIMEZONE`. Ninguno cuenta los despachos anulados.

- **Consumo:** despachos, galones y costo por vehículo o por conductor, del que más gastó al que menos. El costo suma los totales guardados de cada despacho, con sus 4 decimales, sin recalcularlos ni redondearlos otra vez.
- **Rendimiento:** kilómetros ÷ galones de cada vehículo, frente a su rendimiento esperado y con el mismo rango que el aviso del despacho (`FUEL_EFFICIENCY_TOLERANCE`):
  - los kilómetros van desde el despacho vigente anterior, aunque sea de antes del período. Se calculan con los odómetros y no con la distancia guardada en cada despacho, que no cambia si el anterior se anula después;
  - el primer despacho de un vehículo no tiene con qué medirse, así que sus galones no cuentan;
  - `status` es `in_range`, `below`, `above` o `unknown` (sin rendimiento esperado o sin nada que medir).
- **Conciliación:** existencia inicial + entradas − despachos ± ajustes = existencia final, por tanque. Las existencias son las que dejó el último movimiento, no una suma, así que `difference` distinta de cero indica que alguien cambió el historial por fuera del ERP. Un tanque que todavía no tenía movimientos al terminar el período no sale.

Con `format=csv` el reporte se descarga con los mismos datos y todos sus decimales, listo para Excel: UTF-8 con BOM, punto decimal y el separador de `CSV_SEPARATOR`. Un texto que Excel tomaría como fórmula lleva un apóstrofo delante.

## Backend

```bash
cd backend
composer install
cp .env.example .env        # ajusta DB_USERNAME y DB_PASSWORD
php artisan key:generate
php artisan migrate
php artisan users:create    # crea el primer usuario; pide la contraseña
php artisan db:seed         # opcional: sincroniza la flota simulada, un catálogo de repuestos y órdenes de ejemplo a nombre del primer usuario
php artisan serve           # http://localhost:8000
```

**Si ya tenías la base con clientes y vehículos:** la migración `work_orders_on_fleet_vehicles` quita esas tablas y pasa las órdenes a la flota. Como eran datos de prueba, se niega a correr si hay órdenes guardadas; en ese caso rehaz la base con `php artisan migrate:fresh`, vuelve a crear el usuario con `php artisan users:create` y, si quieres datos de ejemplo, `php artisan db:seed`.

Comprobaciones rápidas:

- `http://localhost:8000` muestra la página de bienvenida.
- `GET http://localhost:8000/api/work-orders` sin sesión responde `401` en JSON.
- `GET http://localhost:8000/api/auth/me` sin sesión responde `401` en JSON.

### Tareas programadas

Al desplegar hay que programar una sola tarea, `schedule:run`, cada minuto; Laravel decide qué toca correr. Hoy es la [sincronización de la flota](#combustible-sincronización-de-la-flota), cada hora.

En Linux, en el crontab del usuario que corre la aplicación:

```cron
* * * * * cd /ruta/erp-taller/backend && php artisan schedule:run >> /dev/null 2>&1
```

En Windows con XAMPP, en una terminal abierta como administrador (ajusta las rutas):

```bat
schtasks /Create /TN "ERP Taller" /SC MINUTE /MO 1 /RU SYSTEM /TR "C:\xampp\php\php.exe C:\xampp\htdocs\erp-taller\backend\artisan schedule:run"
```

`php artisan schedule:list` muestra las tareas y cuándo corre cada una. Si la tarea se detiene, el Panel lo avisa a las 3 horas.

### Usuarios y sesión

No hay usuarios de ejemplo ni contraseñas en el repositorio. El primer administrador se crea desde la terminal; los demás, desde la terminal o en Configuración → Usuarios:

```bash
php artisan users:create                       # administrador
php artisan users:create --role=reception      # o mechanic, inventory_manager, fuel_dispatcher
php artisan users:create-root                  # la única cuenta root
php artisan users:root-password                # contraseña nueva para root, si se pierde
```

El comando pide nombre, correo y contraseña. La contraseña se escribe oculta, se pide dos veces y debe tener al menos 8 caracteres. Sin `--role` crea un administrador.

Un usuario desactivado no puede iniciar sesión, y si tenía una sesión abierta, se cierra en su siguiente petición.

Reglas de los usuarios (`UserService`):
- No se borran, porque las órdenes y los movimientos guardan quién los registró: se desactivan y se pueden reactivar.
- El correo se guarda en minúsculas y no se repite. La contraseña tiene al menos 8 caracteres, la misma regla para el comando y para la API.
- El administrador no puede desactivarse ni cambiarse el rol, y siempre queda al menos un administrador activo. Para que dos cambios simultáneos no dejen cero, la revisión bloquea las filas de los administradores activos.
- Root es una sola cuenta (`users.is_root`, única en la base), no un rol: un administrador que además puede [simular otros roles](#simular-un-rol). Solo se crea desde la terminal. En Usuarios aparece como «Root» y nadie la edita, la desactiva ni le asigna contraseña (`ROOT_LOCKED`); la suya la cambia en «Mi cuenta».
- Desactivar a un usuario o asignarle una contraseña nueva cierra todas sus sesiones. Cambiar la propia contraseña («Mi cuenta») cierra las demás y deja abierta la actual. Las sesiones se cierran borrando sus filas de `sessions`, porque `SESSION_DRIVER=database`.

### Roles y permisos

Cada usuario tiene uno de cinco roles fijos. Cada módulo pide un permiso para verlo (`.view`) y otro para cada cosa que modifica datos. Un rol con una acción necesita también el `.view` de su módulo.

| Acción | Administrador | Recepción | Mecánico | Encargado de inventario | Despachador de combustible |
|---|:-:|:-:|:-:|:-:|:-:|
| Ver el Panel, con las tarjetas de sus módulos | ✅ | ✅ | ✅ | ✅ | ✅ |
| Ver la flota y sus conductores, y buscar por placa (`fleet.view`) | ✅ | ✅ | ✅ | ✅ | ✅ |
| Ver órdenes (`work_orders.view`) | ✅ | ✅ | ✅ | — | — |
| Ver inventario (`products.view`) | ✅ | ✅ | — | ✅ | — |
| Ver combustible (`fuel.view`) | ✅ | — | — | ✅ | ✅ |
| Ver en el Panel el total en dinero de lo entregado (`work_orders.close`) | ✅ | ✅ | — | — | — |
| Abrir órdenes desde la flota; editar la falla y la fecha prometida | ✅ | ✅ | — | — | — |
| Editar el diagnóstico y las notas | ✅ | ✅ | ✅ | — | — |
| Iniciar y terminar órdenes | ✅ | ✅ | ✅ | — | — |
| Entregar y cancelar órdenes | ✅ | ✅ | — | — | — |
| Agregar, editar y quitar líneas | ✅ | ✅ | — | — | — |
| Crear, editar, desactivar y reactivar productos | ✅ | — | — | ✅ | — |
| Registrar entradas y ajustes por conteo | ✅ | — | — | ✅ | — |
| Registrar despachos de combustible (`fuel.dispatch`) | ✅ | — | — | — | ✅ |
| Entradas y ajustes por medición de los tanques (`fuel.stock`) | ✅ | — | — | ✅ | ✅ |
| Tanques, sincronización de la flota, datos propios de vehículos y conductores, y anular despachos (`fuel.manage`) | ✅ | — | — | — | — |
| Ver los costos del combustible (`fuel.costs`) | ✅ | — | — | ✅ | — |
| Datos del taller y usuarios | ✅ | — | — | — | — |

La matriz vive en un solo lugar: `Role::permissions()` (`app/Modules/Auth/Enums/Role.php`). Cada permiso es un Gate con el nombre de su valor (`fleet.view`, `work_orders.progress`, `stock.manage`…), y las rutas lo piden con `->can()`. `GET /api/auth/me` devuelve el rol y la lista de permisos del usuario, para que el frontend no repita la matriz.

En el frontend, `usePermissions().can('work_orders.manage')` consulta esa lista para mostrar u ocultar cada botón, y cada ruta exige el suyo con `meta.permission`. El menú pide el mismo permiso que la ruta (`config/navigation.ts`), y `ModuleLink` muestra como texto un enlace a una ruta que el rol no puede abrir. Los cambios de estado de una orden (`allowed_transitions`) ya vienen filtrados por la API según quién pregunta: el permiso que pide cada estado está en `WorkOrderStatus::permissionToMoveHere()`. Ocultar un botón no protege nada: la API vuelve a revisar cada acción.

#### Simular un rol

La cuenta root tiene una barra «Simular rol» sobre el contenido, para probar los demás roles sin cambiar de usuario. Al elegir uno, la interfaz y la API se comportan como con ese rol, y la barra queda resaltada con el botón «Salir».

- El rol simulado se guarda en la sesión (`ApplySimulatedRole`), no en `users.role`. Vale para todas las pestañas de esa sesión y termina al salir de la simulación o al cerrar sesión.
- No es un modo de prueba de los datos: lo que se guarda es real y queda a nombre de root.
- Quién puede simular lo decide `users.is_root`, no el rol simulado, así que se puede salir desde cualquier rol simulado.

#### Cookie de sesión

La sesión usa una cookie de Sanctum, no tokens. Para que funcione:
- El frontend y la API deben abrirse con el mismo host: `localhost` en ambos. Si uno usa `localhost` y el otro `127.0.0.1`, la cookie no se comparte.
- `backend/.env` define el origen del frontend:

| Variable                   | Ejemplo                  | Uso                                              |
|----------------------------|--------------------------|--------------------------------------------------|
| `FRONTEND_URL`             | `http://localhost:5173`  | Único origen que CORS deja llamar a la API       |
| `SANCTUM_STATEFUL_DOMAINS` | `localhost:5173`         | Orígenes que reciben la cookie de sesión         |
| `SESSION_DOMAIN`           | `null`                   | Vacío en local; en producción, el dominio común  |

`WORKSHOP_TIMEZONE` (por defecto `America/El_Salvador`) es la zona horaria del taller: define qué es «este mes» en el Panel y hasta cuándo se puede anular un despacho de combustible. La base y la API siguen en UTC.

`FLEET_PROVIDER` (por defecto `fake`) elige de dónde salen la flota y los conductores; ver [Combustible: proveedor de la flota](#combustible-proveedor-de-la-flota).

`FUEL_EFFICIENCY_TOLERANCE` (por defecto `20`) es el porcentaje alrededor del rendimiento esperado de un vehículo fuera del cual un despacho trae un aviso; ver [Combustible: despachos](#combustible-despachos).

`CSV_SEPARATOR` (por defecto `;`) separa las columnas de los CSV. Debe ser el separador de listas de la configuración regional de Windows, que es el que usa Excel: en español (El Salvador), el punto y coma. Si un archivo se abre con todo en una columna, usa `,`.

Pruebas:

```bash
php artisan test
```

## Frontend

Necesita el backend en marcha y un usuario creado con `php artisan users:create` (ver [Usuarios y sesión](#usuarios-y-sesión)).

```bash
cd frontend
npm install
cp .env.example .env        # VITE_API_BASE_URL apunta a la API
npm run dev                 # http://localhost:5173
```

Abre `http://localhost:5173`, no `http://127.0.0.1:5173`: la cookie de sesión solo se comparte si el frontend y la API usan el mismo host.

Compilación de producción (incluye la verificación de tipos, también de las pruebas):

```bash
npm run build
```

Pruebas (Vitest con jsdom; no necesitan el backend):

```bash
npm run test:unit           # una corrida, la que exige la definición de terminado
npm run test:unit:watch     # se repiten al guardar
```

Las pruebas viven junto al código que prueban, en carpetas `__tests__` con archivos `*.spec.ts`, y no entran al build de producción. Corren de 2 en 2 (`maxWorkers` en `vitest.config.ts`): cada archivo prepara su propio jsdom, y con más procesos a la vez algunos no llegaban a arrancar en Windows.

### Variables de entorno

| Variable            | Ejemplo                        | Uso                     |
|---------------------|--------------------------------|-------------------------|
| `VITE_API_BASE_URL` | `http://localhost:8000/api`    | URL base de la API      |

## API

Todas las rutas cuelgan de `/api` y reciben y responden JSON. Salvo el login, todas exigen sesión. Cada módulo pide su permiso de ver, y lo que modifica datos pide además el suyo, según el [rol](#roles-y-permisos) del usuario. Se pagina de 15 en 15 (`?page=N&per_page=N`, máximo 100). La actualización es `PUT`: reemplaza el recurso completo, así que un campo opcional que se omite queda vacío. La única excepción es `PATCH /fleet/vehicles/{id}`, que cambia solo los datos propios del ERP que se envían, porque los demás son del proveedor.

| Método   | Ruta                           | Descripción                                   |
|----------|--------------------------------|-----------------------------------------------|
| `POST`   | `/auth/login`                  | Iniciar sesión con `email` y `password`; máximo 5 intentos por minuto |
| `POST`   | `/auth/logout`                 | Cerrar la sesión                              |
| `GET`    | `/auth/me`                     | Usuario de la sesión, con su rol (`role`, `role_label`) y sus permisos (`permissions`) |
| `PUT`    | `/auth/password`               | Mi cuenta: cambiar la propia contraseña con `current_password`, `password` y `password_confirmation`; responde `204` |
| `PUT`    | `/auth/simulated-role`         | Simular un rol en esta sesión: `role`; solo root. Devuelve el usuario con los permisos de ese rol, y `simulation` |
| `DELETE` | `/auth/simulated-role`         | Volver al rol propio |
| `GET`    | `/dashboard`                   | [Panel](#panel), con las secciones que el rol puede ver: órdenes por estado, atrasadas, entregadas en el mes con su total, productos bajo el mínimo y combustible |
| `GET`    | `/users?search={texto}&include_inactive=1` | Usuarios, solo el administrador. Listado paginado por nombre; `search` busca por nombre o correo; sin `include_inactive`, solo los activos |
| `GET`    | `/users/roles`                 | Los roles que se pueden asignar, con su nombre y qué hace cada uno (`value`, `label`, `description`) |
| `POST`   | `/users`                       | Crear un usuario: `name`, `email`, `role`, `password` y `password_confirmation`; nace activo |
| `GET`    | `/users/{id}`                  | Detalle de un usuario; nunca incluye la contraseña |
| `PUT`    | `/users/{id}`                  | Reemplazar `name`, `email`, `role` e `is_active`; no hay `DELETE`, un usuario se desactiva |
| `PUT`    | `/users/{id}/password`         | Asignar una contraseña nueva a otro usuario y cerrar sus sesiones |
| `GET`    | `/settings/workshop`           | [Datos del taller](#datos-del-taller), para todos; `configured` dice si ya tiene nombre comercial y `updated_by`, quién los cambió |
| `PUT`    | `/settings/workshop`           | Reemplazar los datos del taller; solo el administrador |
| `GET`    | `/work-orders?status={estado}&fleet_vehicle_id={id}&overdue=1` | Órdenes, de la más reciente a la más antigua, con su vehículo, su conductor y su total, sin sus líneas; `overdue=1` deja solo las [atrasadas](#panel) |
| `POST`   | `/work-orders`                 | Abrir una orden con `fleet_vehicle_id`, `mileage_in`, `reported_issue` y `promised_at` opcional |
| `GET`    | `/work-orders/{id}`            | Detalle con vehículo, conductor de ese día, creador, líneas, total y lo que se puede hacer |
| `PUT`    | `/work-orders/{id}`            | Reemplazar falla, diagnóstico, notas y fecha prometida |
| `POST`   | `/work-orders/{id}/status`     | Cambiar el estado con `status`                |
| `POST`   | `/work-orders/{id}/items`      | Agregar una línea; responde con la orden completa |
| `PUT`    | `/work-orders/{id}/items/{item}` | Reemplazar una línea; responde con la orden completa |
| `DELETE` | `/work-orders/{id}/items/{item}` | Quitar una línea; responde con la orden completa |
| `GET`    | `/products?search={texto}&low_stock=1&include_inactive=1` | Catálogo por nombre; `search` busca por código o nombre |
| `POST`   | `/products`                    | Registrar un producto, sin existencia         |
| `GET`    | `/products/{id}`               | Detalle de un producto                        |
| `PUT`    | `/products/{id}`               | Reemplazar los datos de un producto, incluido `is_active` para desactivarlo |
| `POST`   | `/products/{id}/entries`       | Registrar una entrada con `quantity`, `unit_cost` y `note` opcional |
| `POST`   | `/products/{id}/adjustments`   | Ajustar con un conteo físico: `counted_stock` y `reason` |
| `GET`    | `/products/{id}/movements`     | Historial de existencias, del más reciente al más antiguo |
| `GET`    | `/fleet/vehicles?search={texto}&fuel_type={combustible}&include_inactive=1` | Flota por placa, con su conductor; `search` busca por placa (escrita como sea), marca, modelo, identificador externo o nombre del conductor asignado, si está activo; sin `include_inactive`, solo los activos |
| `GET`    | `/fleet/vehicles/search?plate={placa}` | Buscar un vehículo de la flota por placa, escrita como sea; si hay dos con la misma placa, el activo |
| `GET`    | `/fleet/vehicles/{id}`         | Detalle con su conductor actual y la capacidad del tanque que vale (`tank_capacity` y `tank_capacity_source`) |
| `GET`    | `/fleet/vehicles/{id}/workshop` | Lo que el taller sabe del vehículo: `is_active`, `last_mileage` (el último kilometraje conocido, o `null`) y `open_work_order` (`id`, `folio`, `status`, o `null`). Pide `work_orders.view` |
| `PATCH`  | `/fleet/vehicles/{id}`         | Cambiar los datos propios del ERP que se envían: `local_tank_capacity` (galones, hasta 3 decimales) y `expected_km_per_gallon` (hasta 2); `null` los vacía. Pide `fuel.manage` |
| `GET`    | `/fleet/drivers?search={texto}&include_inactive=1` | Conductores por nombre; `search` busca por nombre, licencia o identificador externo |
| `POST`   | `/fleet/sync`                  | Sincronizar en el momento; responde `200` con el resultado, también si el proveedor falló (`status: failed` y su `error`). Pide `fuel.manage` |
| `GET`    | `/fleet/sync-runs`             | Bitácora de sincronizaciones, de la más reciente a la más antigua |
| `GET`    | `/fuel/tanks?search={texto}&fuel_type={combustible}&include_inactive=1&low_stock=1` | Tanques por nombre, con existencia, costo promedio, lo que cabe (`free_capacity`), lo que vale (`stock_value`), si están en su mínimo (`low_stock`) y si el combustible ya no se puede cambiar (`fuel_type_locked`) |
| `POST`   | `/fuel/tanks`                  | Registrar un tanque, vacío: `name`, `fuel_type`, `capacity` y `min_stock` opcional. Pide `fuel.manage` |
| `GET`    | `/fuel/tanks/{id}`             | Detalle de un tanque |
| `PUT`    | `/fuel/tanks/{id}`             | Reemplazar los datos de un tanque, incluido `is_active` para desactivarlo. Pide `fuel.manage` |
| `POST`   | `/fuel/tanks/{id}/entries`     | Registrar una entrada con `gallons` (hasta 3 decimales), `unit_cost` (hasta 4), y `supplier` e `invoice_number` opcionales. Pide `fuel.stock` |
| `POST`   | `/fuel/tanks/{id}/adjustments` | Ajustar con una medición: `measured_stock` y `reason`. Responde `201`, o `200` si la medición coincidía. Pide `fuel.stock` |
| `GET`    | `/fuel/tanks/{id}/movements?type={tipo}` | Historial del tanque, del más reciente al más antiguo. `type` opcional: `entry`, `adjustment`, `dispatch` o `void` |
| `GET`    | `/fuel/dispatches?from={AAAA-MM-DD}&to={AAAA-MM-DD}&fleet_vehicle_id={id}&driver_id={id}&fuel_tank_id={id}&voided={0\|1}` | Despachos, del más reciente al más antiguo; las fechas son días del taller, incluidos; `voided=1` solo anulados y `voided=0` solo vigentes |
| `POST`   | `/fuel/dispatches`             | Despachar: `fuel_tank_id`, `fleet_vehicle_id`, `driver_id`, `gallons` (hasta 3 decimales), `odometer`, y `odometer_confirmed`, `meter_start` y `meter_end` opcionales. Responde `201` con el despacho y sus avisos (`warnings`). Pide `fuel.dispatch` |
| `GET`    | `/fuel/dispatches/{id}`        | Detalle de un despacho, con `voidable` si todavía se puede anular |
| `POST`   | `/fuel/dispatches/{id}/void`   | Anular con `reason`, el mismo día; devuelve los galones al tanque. Pide `fuel.manage` |
| `GET`    | `/fuel/reports/consumption?from={AAAA-MM-DD}&to={AAAA-MM-DD}&group_by={vehicle\|driver}` | Galones y costo del período por vehículo (por defecto) o conductor, con los totales. Con `format=csv`, para Excel |
| `GET`    | `/fuel/reports/efficiency?from={AAAA-MM-DD}&to={AAAA-MM-DD}` | Km por galón de cada vehículo en el período, frente al esperado; `out_of_range=1` deja solo los que se salen de su rango. Con `format=csv`, para Excel |
| `GET`    | `/fuel/reports/reconciliation?from={AAAA-MM-DD}&to={AAAA-MM-DD}` | Existencia inicial, entradas, despachos, ajustes y existencia final de cada tanque. Con `format=csv`, para Excel |

Sobre las órdenes de trabajo:
- **No se borran:** `DELETE /work-orders/{id}` responde `405`; se cancelan con un cambio de estado.
- **Los montos viajan como texto con 2 decimales** (`"quantity": "1.25"`, `"total": "24.99"`). Un número JSON se vuelve flotante en JavaScript y pierde exactitud, así que el frontend los muestra tal cual. Al enviarlos se aceptan número o texto, con hasta 2 decimales.
- **Las rutas de líneas devuelven la orden completa,** con el total recalculado, para no tener que pedirla otra vez.
- **El detalle dice qué se puede hacer con la orden,** para que el frontend no repita las reglas:
  - `allowed_transitions`: los estados a los que puede pasar (vacío si está entregada o cancelada);
  - `editable`: si se pueden cambiar falla, diagnóstico, notas y fecha prometida;
  - `items_editable`: si se pueden agregar, editar o quitar líneas.
- **El conductor sale del vehículo y el creador de la sesión;** si se envían, se ignoran.
- **Una línea de repuesto puede venir del catálogo** con `product_id` (ver [reglas de existencia](#inventario)):
  - si no se envían `description` o `unit_price`, salen del producto; si se envían, se respetan (un descuento, por ejemplo);
  - en el `PUT`, omitir `product_id` conserva el producto de la línea, y entonces van descripción y precio;
  - cada línea del detalle trae `product` (`id`, `code` y `unit`), o `null` si no viene del catálogo.

Sobre el inventario:
- **Los productos no se borran:** `DELETE /products/{id}` responde `405`; se desactivan con `is_active: false`. Un producto desactivado sigue en su historial y en las órdenes que ya lo usaron, pero no se agrega a una orden nueva.
- **El listado muestra solo productos activos;** `include_inactive=1` incluye los desactivados y `low_stock=1` deja solo los que están en su mínimo o por debajo.
- **La existencia y el costo no se editan con `PUT`:** cambian con entradas, ajustes y las líneas de las órdenes, y si se envían, se ignoran. Cada movimiento queda a nombre del usuario de la sesión.
- **Entradas y ajustes responden con el producto,** con su existencia nueva: `201`, o `200` si el conteo coincidía con la existencia y no se registró nada.
- **Cada producto trae `low_stock`,** que dice si la existencia está en su mínimo o por debajo, para que el frontend no repita la regla.
- **Cada movimiento del historial** trae su tipo, la cantidad con signo, la existencia que quedó, el usuario y, si salió o volvió de una orden, su `id` y su folio.

Sobre el combustible:
- **Sin `fuel.costs`, el dinero viaja en `null`:** `unit_cost`, `total`, `average_cost`, `average_cost_after` y `stock_value`. El CSV de consumo sale sin la columna «Costo».

### Panel

`GET /dashboard` responde:

```json
{
  "data": {
    "work_orders": { "received": 3, "in_progress": 2, "completed": 1, "overdue": 1 },
    "delivered_this_month": { "month": "2026-12", "count": 5, "total": "1234.50" },
    "low_stock_products": 4,
    "fuel": {
      "low_stock_tanks": 1,
      "this_month": { "from": "2026-12-01", "to": "2026-12-15", "dispatches": 12, "gallons": "1500.500", "out_of_range_vehicles": 2 },
      "fleet_sync": { "status": "ok", "last_run_at": "2026-12-15T15:00:00+00:00" }
    },
    "timezone": "America/El_Salvador"
  }
}
```

- **Cada sección** (`work_orders`, `delivered_this_month`, `low_stock_products` y `fuel`) es `null` si el rol no puede ver su módulo. `delivered_this_month.total` es `null` sin `work_orders.close`.
- **Por estado** cuenta las recibidas, en proceso y terminadas (por entregar). Un estado sin órdenes sale en 0.
- **Atrasada** es una orden con fecha prometida anterior a este momento que todavía no se entrega ni se cancela. Una orden sin fecha prometida nunca está atrasada. `GET /work-orders?overdue=1` usa la misma regla.
- **Entregadas en el mes** va del día 1 a las 00:00 al día 1 del mes siguiente, en la [zona horaria del taller](#backend). El total suma el de cada orden con la misma regla que su detalle: cada línea se redondea a 2 decimales y luego se suman.
- **Bajo el mínimo** cuenta los productos activos en su mínimo o por debajo: los mismos que lista `GET /products?low_stock=1`.
- **Tanques bajo el mínimo** cuenta los activos en su mínimo o por debajo: los mismos que lista `GET /fuel/tanks?low_stock=1`. Un tanque con mínimo 0 no avisa, aunque esté vacío.
- **Combustible del mes** va del día 1 a hoy, en la zona horaria del taller y sin los despachos anulados. `out_of_range_vehicles` cuenta los mismos vehículos que `GET /fuel/reports/efficiency?out_of_range=1` con esas fechas.
- **Sincronización de la flota:** `status` sale de la última sincronización que ya terminó: `failed` si falló, `stale` si empezó hace más de 3 horas, `never` si no hay ninguna, y `ok` en los demás casos.
- **Son ocho consultas fijas como máximo,** sin importar cuántas órdenes, productos o despachos haya.

Los errores siempre tienen la misma forma:

```json
{
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Los datos enviados no son válidos.",
    "details": [{ "field": "phone", "message": "El campo teléfono es obligatorio." }]
  }
}
```

Códigos HTTP que usa la API:

| Código | Significado                                                |
|--------|------------------------------------------------------------|
| `200`  | Respuesta correcta                                         |
| `201`  | Recurso creado                                             |
| `204`  | Recurso eliminado o sesión cerrada                         |
| `400`  | Login fuera del frontend, sin cookie de sesión (`SESSION_UNAVAILABLE`) |
| `401`  | Sin sesión (`UNAUTHENTICATED`), o la cuenta se desactivó con la sesión abierta (`ACCOUNT_DISABLED`) |
| `403`  | El rol no permite la acción (`FORBIDDEN`); si el mecánico cambia algo más que el diagnóstico y las notas, `details` dice qué campo. Al iniciar sesión, una cuenta desactivada (`ACCOUNT_DISABLED`) |
| `419`  | Falta o venció el token CSRF (`CSRF_TOKEN_MISMATCH`); se pide de nuevo `/sanctum/csrf-cookie` |
| `404`  | Recurso no encontrado, como un producto (`PRODUCT_NOT_FOUND`), un usuario (`USER_NOT_FOUND`), un vehículo de la flota (`FLEET_VEHICLE_NOT_FOUND`), un tanque (`FUEL_TANK_NOT_FOUND`) o un despacho (`FUEL_DISPATCH_NOT_FOUND`) |
| `405`  | Método no permitido, como borrar una orden de trabajo o un producto |
| `409`  | Conflicto con una regla: en órdenes de trabajo un salto de estado inválido, un vehículo inactivo (`FLEET_VEHICLE_INACTIVE`), una segunda orden abierta, líneas de una orden terminada o editar una orden cerrada ([ver reglas](#órdenes-de-trabajo)); en el inventario, un código repetido (`PRODUCT_CODE_TAKEN`), existencia insuficiente (`INSUFFICIENT_STOCK`), un producto desactivado (`PRODUCT_INACTIVE`) o cambiar el producto de una línea (`ITEM_PRODUCT_LOCKED`) ([ver reglas](#inventario)); en usuarios, un correo repetido (`USER_EMAIL_TAKEN`), quitarse el propio rol o desactivarse (`OWN_ACCESS_LOCKED`), quedarse sin administradores (`LAST_ADMIN`) o asignarse la propia contraseña sin pasar por Mi cuenta (`USE_ACCOUNT_PASSWORD`) o modificar la cuenta root (`ROOT_LOCKED`) ([ver reglas](#usuarios-y-sesión)); en la flota, una sincronización que ya está en curso (`FLEET_SYNC_IN_PROGRESS`); en los tanques, un nombre repetido (`FUEL_TANK_NAME_TAKEN`), un tanque desactivado (`FUEL_TANK_INACTIVE`) o cambiar el combustible de un tanque con movimientos (`TANK_FUEL_TYPE_LOCKED`) ([ver reglas](#combustible-tanques)); en los despachos, combustible insuficiente (`INSUFFICIENT_FUEL`), otro combustible (`FUEL_TYPE_MISMATCH`), un vehículo o conductor inactivo (`FLEET_VEHICLE_INACTIVE`, `DRIVER_INACTIVE`), un despacho ya anulado (`DISPATCH_VOIDED`) o anularlo otro día (`VOID_WINDOW_CLOSED`) ([ver reglas](#combustible-despachos)) |
| `422`  | Datos inválidos, correo o contraseña incorrectos (`INVALID_CREDENTIALS`), un kilometraje de entrada menor que el último conocido del vehículo (`MILEAGE_BELOW_VEHICLE`), combustible que no cabe en el tanque (`TANK_OVER_CAPACITY`) o en el del vehículo (`EXCEEDS_TANK_CAPACITY`), un kilometraje menor que el último del vehículo (`MILEAGE_BELOW_LAST`), o uno que sube demasiado y hay que confirmar (`MILEAGE_JUMP`) |
| `429`  | Demasiados intentos, por ejemplo más de 5 logins por minuto |

## Arquitectura

### Backend

Cada entidad es un módulo en `backend/app/Modules/<Entidad>/` con capas de responsabilidad única:

| Capa              | Responsabilidad                                                   |
|-------------------|-------------------------------------------------------------------|
| `Http/Controllers` | Recibe la petición y delega; sin consultas ni reglas de negocio  |
| `Http/Requests`   | Validación y normalización de la entrada (Form Requests)          |
| `Http/Middleware` | Filtros de la petición del módulo, como rechazar a un usuario desactivado |
| `Services`        | Reglas de negocio; no conoce la petición HTTP                     |
| `Repositories`    | Acceso a datos con Eloquent                                       |
| `Models`          | Modelos y relaciones                                              |
| `Enums`           | Valores fijos de una columna, como el estado de una orden          |
| `Support`         | Reglas sin estado del módulo, como normalizar una placa o un código |
| `Console`         | Comandos de Artisan del módulo, registrados en `bootstrap/app.php` |
| `Integrations`    | Fuentes de datos externas detrás de una interfaz, como el proveedor de la flota |

Los módulos son `Auth` (sesión, roles y usuarios), `WorkOrders`, `Inventory`, `Settings` (datos del taller), `Fuel` (combustible y la flota de la API) y `Dashboard` (el Panel, que solo lee de los demás). Lo compartido entre módulos vive en `backend/app/Shared/`. El modelo `User` se queda en `backend/app/Models/`, donde lo espera la configuración de autenticación de Laravel; el módulo `Auth` lo usa desde ahí.

Los servicios lanzan excepciones de dominio, y solo `bootstrap/app.php` las convierte en respuestas HTTP con el formato de error común.

### Frontend

| Carpeta           | Contenido                                                        |
|-------------------|------------------------------------------------------------------|
| `src/services/`   | Cliente HTTP único (Axios) y servicios por entidad               |
| `src/views/`      | Vistas de cada ruta                                              |
| `src/components/` | Layout, componentes de interfaz y formularios por entidad        |
| `src/config/`     | Menú de navegación y estados de las órdenes (nombre y valor en la URL) |
| `src/utils/`      | Formatos de kilometraje, dinero y fechas                         |
| `src/composables/` | Estado reutilizable de peticiones y avisos                      |
| `src/styles/`     | Tema propio sobre Bootstrap 5, compilado desde SCSS              |

Todo error de la API llega a las vistas como un `ApiError` con el mensaje en español, incluso si el servidor no responde.

Montos y fechas:
- **Montos:** la API los envía como texto (`"1234.50"`) y `formatMoney` los muestra como `$1,234.50` sin convertirlos a número, para no perder exactitud.
- **Fechas:** la API las envía en UTC y se muestran en la hora local del navegador. La fecha prometida se elige en hora local y se envía con `toISOString()`.
- **Pruebas:** Vitest corre con `TZ=America/El_Salvador` (en `vitest.config.ts`), para que las fechas den lo mismo en cualquier máquina.

## Flujo de trabajo

- `main`: producción. Solo recibe PRs desde `develop` al cerrar un sprint.
- `develop`: integración diaria.
- `feature/<issue>-<nombre-corto>`: una rama por Issue, con PR hacia `develop`.

Los commits siguen [Conventional Commits](https://www.conventionalcommits.org/es/) con descripción en español. Los archivos `.env` nunca se suben al repositorio.

Antes de abrir un PR deben pasar:
- `php artisan test` en `backend/`;
- `npm run test:unit` en `frontend/`;
- `npm run build` en `frontend/`.
