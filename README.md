# IPN Store - Tienda y control de inventario

Tienda en línea con identidad IPN para mostrar productos, administrar el catálogo y simular un proceso de compra. Proyecto de Tecnologías para el Desarrollo de Aplicaciones Web (ESCOM, IPN), Equipo Web #3.

> Estado actual: aplicación completa con backend en PHP y base de datos MySQL (XAMPP). El catálogo, el carrito, las sesiones y los pedidos viven en la base de datos; el pago con tarjeta y el captcha son simulaciones.

## Contenido

- [Cómo ejecutar el proyecto](#cómo-ejecutar-el-proyecto)
- [Cuentas demo](#cuentas-demo)
- [Mapa de páginas](#mapa-de-páginas)
- [API (backend PHP)](#api-backend-php)
- [Base de datos](#base-de-datos)
- [Flujo de compra](#flujo-de-compra)
- [Flujo de autenticación y roles](#flujo-de-autenticación-y-roles)
- [Estructura del repositorio](#estructura-del-repositorio)
- [Scripts JavaScript](#scripts-javascript)
- [Hojas de estilo](#hojas-de-estilo)
- [Qué es simulado](#qué-es-simulado)
- [Checklist antes de hacer commit](#checklist-antes-de-hacer-commit)

## Cómo ejecutar el proyecto

Requisitos: [XAMPP](https://www.apachefriends.org/) con Apache y MySQL corriendo.

1. **Importa la base de datos.** En phpMyAdmin (`http://localhost/phpmyadmin`), pestaña **Importar**, elige `database/IPN_STORE_mysql.sql` y dale a **Continuar**. Esto crea la base `ipn_store` con sus 10 tablas, los catálogos, los 15 productos y las cuentas demo. Se puede importar varias veces sin romper nada.
2. **Copia el proyecto a `htdocs`.** Por ejemplo, en Windows:
   ```powershell
   xcopy /E /I E3_TiendaIPN_Web C:\xampp\htdocs\E3_TiendaIPN_Web
   ```
3. **Verifica la conexión.** Abre `http://localhost/E3_TiendaIPN_Web/api/test_conexion.php`: debe decir "Conexión OK" y listar las 10 tablas con sus filas.
4. **Abre la tienda:** `http://localhost/E3_TiendaIPN_Web/`

La conexión es `localhost`, usuario `root`, sin contraseña (la configuración por defecto de XAMPP). Está en `api/conexion.php`.

## Cuentas demo

> Solo para probar en local. Cambia sus contraseñas antes de cualquier entrega pública.

| Rol | Correo | Contraseña |
|---|---|---|
| Administrador | `admin@ipn.mx` | `Admin1234` |
| Trabajador | `trabajador@ipn.mx` | `Trabajador1234` |

Los clientes se registran desde la página de registro. Las contraseñas se guardan cifradas con `password_hash` de PHP.

## Mapa de páginas

| Ruta | Página | Acceso | Descripción |
|---|---|---|---|
| `/` | Inicio | Público | Presentación, carrusel, categorías y accesos rápidos |
| `/catalogo/` | Catálogo | Público | Busca, filtra, agrega productos y ajusta cantidades con controles − / + |
| `/carrito/` | Carrito y pago | Cliente autenticado | Muestra totales, pago simulado y mis pedidos |
| `/perfil/` | Mi perfil | Sesión | Datos de la cuenta, edición de datos/contraseña y compras con su estado |
| `/login/` | Inicio de sesión | Público | Identifica clientes y trabajadores |
| `/registro/` | Registro | Público | Muestra los datos para Aceptar/Modificar antes de crear la cuenta de cliente |
| `/admin-login/` | Acceso administrativo | Público | Inicio de sesión de administrador |
| `/captcha/` | Verificación | Pendiente de login | Captcha simulado estilo reCAPTCHA y activación de sesión |
| `/panel-admin/` | Administración | Solo `admin` | Indicadores, inventario completo, CRUD de productos, alta confirmada de clientes/trabajadores y gestión de usuarios |
| `/panel-trabajador/` | Inventario | `worker` o `admin` | Existencias bajas, reabastecimiento, alta de productos con confirmación, cambio de estado de pedidos y movimientos |

## API (backend PHP)

Todos los endpoints responden JSON y usan mysqli procedural. Cuando una consulta lleva datos del usuario, se prepara con `mysqli_prepare`, `mysqli_stmt_bind_param` y `mysqli_stmt_execute`. La sesión es de PHP; el frontend la consulta con `api/auth/sesion.php`.

| Endpoint | Método | Acceso | Descripción |
|---|---|---|---|
| `api/conexion.php` | — | — | Conexión mysqli a `ipn_store` (localhost, root, sin contraseña) |
| `api/test_conexion.php` | GET | Público | Muestra "Conexión OK" y filas por tabla |
| `api/auth/registro.php` | POST | Público | Crea un cliente (rol siempre Cliente) |
| `api/auth/login.php` | POST | Público | Verifica credenciales y deja la sesión pendiente |
| `api/auth/captcha.php` | POST | Pendiente | Activa la sesión pendiente tras la verificación |
| `api/auth/sesion.php` | GET | Público | Devuelve la sesión activa o `null` |
| `api/auth/logout.php` | POST | Sesión | Cierra la sesión |
| `api/productos.php` | GET | Público | Lista con filtros (`q`, `categoria`, `color`, `precio_max`, `ofertas`), detalle y estadísticas (`?accion=stats`, admin) |
| `api/productos.php` | POST | Trabajador/Admin | Crea un producto (valida código duplicado, categoría y color) |
| `api/productos.php` | PATCH | Admin | Actualiza el producto completo (también acepta solo precio) |
| `api/productos.php` | DELETE | Admin | Elimina un producto (no si ya tiene pedidos) |
| `api/productos.php?accion=reabastecer` | POST | Trabajador/Admin | Suma stock y registra el movimiento |
| `api/carrito.php` | GET/POST/PATCH/DELETE | Cliente | Ver, agregar, cambiar cantidad, quitar y vaciar el carrito |
| `api/pedidos.php` | POST | Cliente | Checkout: calcula subtotal, IVA 16 % y total en el servidor, descuenta stock en una transacción, registra ventas y vacía el carrito |
| `api/pedidos.php?accion=todos` | GET | Trabajador/Admin | Lista todos los pedidos con cliente, entrega y detalle |
| `api/pedidos.php` | PATCH | Trabajador/Admin | Cambia el estado del pedido; cancelar devuelve stock y reactivar lo descuenta |
| `api/pedidos.php?accion=mis-pedidos` | GET | Cliente | Pedidos del usuario con su detalle |
| `api/trabajadores.php` | GET/POST | Admin | Lista y registra trabajadores (contraseña cifrada) |
| `api/usuarios.php` | GET/POST/DELETE | Admin | Lista usuarios, crea clientes o trabajadores y elimina uno (no a sí mismo ni con pedidos o movimientos) |
| `api/perfil.php` | GET/PATCH | Sesión | Consulta y actualiza datos del usuario; cambio de contraseña con verificación de la actual |
| `api/movimientos.php` | GET | Trabajador/Admin | Historial de movimientos de inventario |
| `api/catalogos.php?tipo=` | GET | Público | Listas de `categorias`, `colores` y `metodos_pago` |
| `api/subir_imagen.php` | POST | Trabajador/Admin | Sube la imagen de un producto a `imgs/` (PNG/JPG/GIF/SVG, máx. 2 MB) |

## Base de datos

Archivo: `database/IPN_STORE_mysql.sql` (MySQL/MariaDB).

Tablas: `roles`, `categorias`, `colores`, `metodos_pago`, `usuarios`, `productos`, `carrito_items`, `pedidos`, `detalle_pedido`, `movimientos_inventario`.

Reglas que se hacen cumplir en la base:

- El único método de pago en línea es tarjeta simulada; los pedidos nuevos nacen con estado `PAGADO`.
- Los movimientos llevan signo: `VENTA` negativo, `REABASTECIMIENTO` positivo, `AJUSTE` distinto de cero.
- Un producto en oferta siempre tiene descuento mayor que cero, y sin oferta el descuento es cero.
- El precio de cada línea de pedido queda guardado (`precio_unitario`), así que un cambio de precio no altera pedidos anteriores.

El archivo incluye los datos iniciales: roles, métodos de pago, categorías, colores, los 15 productos del catálogo y las cuentas demo.

## Flujo de compra

```mermaid
sequenceDiagram
  actor Cliente
  participant Catalogo as Catálogo
  participant API as API PHP
  participant BD as MySQL
  participant Carrito as Carrito

  Cliente->>Catalogo: Busca o filtra productos
  Catalogo->>API: GET /api/productos.php
  API->>BD: Lee productos con filtros
  Cliente->>Catalogo: Agregar producto
  Catalogo->>API: POST /api/carrito.php
  API->>BD: Guarda el carrito
  Cliente->>Carrito: Abrir carrito
  Carrito->>API: GET /api/carrito.php
  Cliente->>Carrito: Captura pago y entrega
  Carrito->>API: POST /api/pedidos.php
  API->>BD: Transacción: pedido, detalle, stock y movimientos
  API->>BD: Vacía el carrito
```

El pago con tarjeta es una simulación interactiva: vista previa de la tarjeta en vivo, validación Luhn de los 16 dígitos y estados de procesamiento. Para probar se puede usar `4111 1111 1111 1111`, una fecha futura y cualquier CVV de 3 dígitos. No conecta una pasarela, no procesa cargos ni transmite datos bancarios.

## Flujo de autenticación y roles

```mermaid
flowchart LR
  L["Formulario de login"] --> V["POST /api/auth/login.php"]
  V -->|Credenciales correctas| P["Sesión pendiente"]
  P --> C["Captcha simulado"]
  C --> S["Sesión activa (rol de la base de datos)"]
  S --> R{"Rol"}
  R -->|Cliente| I["Inicio"]
  R -->|Trabajador| TW["Panel trabajador"]
  R -->|Administrador| AD["Panel administrador"]
```

El rol viene de la tabla `roles` de la base de datos. El dominio del correo **no** otorga ningún rol por sí solo. Las contraseñas se verifican con `password_verify` y se guardan con `password_hash`.

## Estructura del repositorio

```text
.
├── index.html                 Inicio y carrusel
├── catalogo/index.html        Catálogo, filtros y carrito
├── carrito/index.html         Pago simulado y mis pedidos
├── perfil/index.html          Mi perfil: datos, edición de cuenta y compras con estado
├── login/index.html           Inicio de sesión de cliente/trabajador
├── registro/index.html        Registro de cuenta
├── admin-login/index.html     Inicio de sesión administrativo
├── captcha/index.html         Verificación simulada estilo reCAPTCHA
├── panel-admin/index.html     Administración, estadísticas y gestión de usuarios
├── panel-trabajador/index.html Existencias bajas, alta de productos con confirmación y movimientos
├── api/                       Backend PHP (conexión, auth, productos, carrito, pedidos, perfil, usuarios)
├── database/
│   └── IPN_STORE_mysql.sql    Esquema MySQL + datos iniciales
├── scripts/
│   ├── app.js                 Núcleo compartido: API, sesión, validaciones
│   └── bootstrap.bundle.min.js Componentes Bootstrap y Popper
├── styles/
│   ├── bootstrap.min.css      Framework Bootstrap
│   └── estilos.css            Identidad visual y estilos propios
├── imgs/                      Productos y logotipos
├── manual-diseno-web-ipn-2025.pdf
└── README.md
```

## Scripts JavaScript

### `scripts/app.js`

Es el núcleo compartido cargado por todas las páginas. Expone el objeto global `window.IPNStore`. El HTML está indentado con tabulaciones y el JavaScript usa funciones, ciclos `for` e `if/else` con comentarios en español para que el equipo pueda explicarlo.

Responsabilidades:

- Cliente de la API (`IPNStore.api`) con la sesión de PHP.
- Sesión actual (`getSession`, `logout`) y contador del carrito. El contador del navbar (`updateCartBadge`) se actualiza después de cada cambio en el carrito (agregar, cambiar cantidad, quitar, vaciar y confirmar la compra), sin recargar la página.
- El alta de productos y de usuarios pide confirmación antes de guardar: muestra todos los datos ingresados con las opciones Aceptar y Modificar; solo al aceptar se guarda en la base de datos (en productos, también se sube la imagen).
- Productos y carrito desde la base de datos (`getProducts`, `getCart`, `addToCart`, `setCartQty`, `removeFromCart`, `clearCart`).
- Renderiza dinámicamente la barra de navegación y el pie institucional.
- Muestra la opción de panel correspondiente al rol activo.
- Define formatos compartidos de validación: nombres, correos, teléfono, códigos, contraseñas (mínimo 8 caracteres, una letra y un dígito), tarjeta, CVV y dirección.
- Ejecuta automáticamente formularios que tengan `data-validate` y `data-action`.
- Escapa texto para reducir problemas de HTML al renderizar nombres y descripciones.

El atributo `data-root` del `<body>` indica la ruta base desde la página actual. Su valor debe ser `../` en todas las páginas dentro de subdirectorios y `./` en `index.html`.

### `scripts/bootstrap.bundle.min.js`

Distribución minificada de Bootstrap que incluye el código de Popper. Se usa para componentes Bootstrap, como el colapso responsivo del menú y carruseles.

No editar este archivo. Las modificaciones visuales deben hacerse en `styles/estilos.css`.

## Hojas de estilo

### `styles/bootstrap.min.css`

Framework de Bootstrap distribuido localmente. Proporciona el sistema de rejilla, componentes, formularios, tablas y utilidades de margen, tamaño y texto.

### `styles/estilos.css`

Contiene la identidad visual propia del proyecto:

- Portada y carrusel.
- Encabezado institucional.
- Marca IPN y ESCOM.
- Navegación responsiva.
- Formularios.
- Tarjetas de inicio y catálogo.
- Botón guinda IPN.
- Pie institucional y divisores.
- Ajustes móviles inferiores a `991.98px` y `575.98px`.
- Widget del captcha simulado, tarjeta de pago y pantalla de éxito.

Todas las páginas cargan primero Bootstrap y después `estilos.css`, permitiendo que los estilos propios sobrescriban los de Bootstrap.

## Qué es simulado

- **Pago con tarjeta:** la validación (formato, Luhn, vencimiento) y la animación de procesamiento ocurren en el navegador; el pedido sí se guarda real en la base de datos, pero no se realiza ningún cargo.
- **Captcha:** imita el aspecto del widget reCAPTCHA v2. No se conecta con Google. La sesión se activa en el servidor solo si antes se inició sesión con credenciales válidas.
- **Sin tallas:** los productos no tienen tallas. Si el equipo decide agregarlas, hace falta una tabla de tallas con stock por talla; es un cambio de modelo de datos, no solo de vista.

## Checklist antes de hacer commit

1. Ejecuta `git --no-pager status --short` y verifica que no haya archivos temporales o eliminaciones accidentales.
2. Abre el sitio desde XAMPP (`http://localhost/E3_TiendaIPN_Web/`), no directamente con `file://` (la API y las sesiones necesitan Apache y PHP).
3. Prueba navegación, carrusel, filtros y agregados al catálogo.
4. Prueba el flujo de cliente: registro, login, captcha, pago simulado, y confirma que el stock disminuya, el pedido aparezca en "Mis pedidos" y el carrito se vacíe.
5. Prueba el acceso de administrador y de trabajador con las cuentas demo, y que un cliente no pueda abrir los paneles.
6. Prueba el panel de trabajador: reabastecer, registrar un producto con imagen y revisar los movimientos.
7. Comprueba móvil y escritorio, especialmente menú, tablas y pie institucional.
8. Busca rutas rotas a `../styles/`, `../scripts/`, `../api/` e `imgs/`.
9. No incluye contraseñas reales, datos bancarios, archivos personales ni respaldos en el commit.
