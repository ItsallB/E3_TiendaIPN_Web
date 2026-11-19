# IPN Store - Tienda y control de inventario

Aplicación web estática para mostrar productos con identidad IPN, administrar un catálogo y simular un proceso de compra. El proyecto está orientado a las Tecnologías para el Desarrollo de Aplicaciones Web de ESCOM y no requiere backend ni instalación de paquetes.

> Estado actual: prototipo frontend. Los datos se mantienen en el navegador mediante `localStorage` y `sessionStorage`.

## Contenido

- [Cómo ejecutar el proyecto](#cómo-ejecutar-el-proyecto)
- [Mapa de páginas](#mapa-de-páginas)
- [Diagrama de contexto](#diagrama-de-contexto)
- [Diagrama de navegación](#diagrama-de-navegación)
- [Flujo de compra](#flujo-de-compra)
- [Flujo de autenticación y roles](#flujo-de-autenticación-y-roles)
- [Estructura del repositorio](#estructura-del-repositorio)
- [Scripts JavaScript](#scripts-javascript)
- [Hojas de estilo](#hojas-de-estilo)
- [Datos almacenados en el navegador](#datos-almacenados-en-el-navegador)
- [Responsabilidades por página](#responsabilidades-por-página)
- [Convenciones y rutas](#convenciones-y-rutas)
- [Limitaciones conocidas](#limitaciones-conocidas)
- [Cómo limpiar el entorno de pruebas](#cómo-limpiar-el-entorno-de-pruebas)
- [Checklist antes de hacer commit](#checklist-antes-de-hacer-commit)

## Cómo ejecutar el proyecto

Se recomienda utilizar un servidor local; abrir los archivos directamente puede provocar diferencias en rutas o comportamiento del navegador.

Desde la raíz del repositorio en Windows:

```powershell
cd C:\Users\Eduardo\Documents\Computacion\Web\E3_TiendaIPN_Web
python -m http.server 5500
```

Después abre:

- Inicio: `http://localhost:5500/`
- Catálogo: `http://localhost:5500/catalogo/`
- Carrito: `http://localhost:5500/carrito/`
- Inicio de sesión: `http://localhost:5500/login/`

La ejecución con Live Server de VS Code también es válida. Mantén la carpeta raíz como origen del servidor para que `../imgs/`, `../styles/` y `../scripts/` se resuelvan correctamente.

## Mapa de páginas

| Ruta | Página | Acceso | Descripción |
|---|---|---|---|
| `/` | Inicio | Público | Presentación, carrusel, categorías y accesos rápidos |
| `/catalogo/` | Catálogo | Público | Busca, filtra y agrega productos al carrito |
| `/carrito/` | Carrito y pago | Cliente autenticado | Muestra totales, entrega y confirmación simulada |
| `/login/` | Inicio de sesión | Público | Identifica clientes y trabajadores |
| `/registro/` | Registro | Público | Valida datos y registra un correo en el navegador |
| `/admin-login/` | Acceso administrativo | Público | Obtiene una sesión de administrador |
| `/captcha/` | Verificación | Pendiente de login | Confirma el código generado y activa la sesión |
| `/panel-admin/` | Administración | Solo `admin` | Estadísticas, precios, eliminación y registro de trabajadores |
| `/panel-trabajador/` | Inventario | Solo `worker` | Reabastecimiento y alta de productos |

## Diagrama de contexto

```mermaid
flowchart LR
  Usuario["Visitante o cliente"] --> Inicio["IPN Store"]
  Inicio --> Catalogo["Catálogo"]
  Inicio --> Login["Inicio de sesión"]
  Catalogo --> Carrito["Carrito"]
  Login --> Captcha["Verificación"]
  Captcha --> Cliente["Sesión cliente"]
  Captcha --> Trabajador["Sesión trabajador"]
  Captcha --> Admin["Sesión administrador"]
  Trabajador --> PanelTrabajo["Panel de inventario"]
  Admin --> PanelAdmin["Panel administrativo"]
  PanelAdmin --> PanelTrabajo
  Inicio -. "HTML, CSS y JavaScript" .-> Navegador["Navegador web"]
  Navegador -. "localStorage y sessionStorage" .-> Datos["Estado local"]
```

No existe comunicación con un servidor de aplicaciones, API REST ni base de datos. El navegador actúa como interfaz y almacén del prototipo.

## Diagrama de navegación

```mermaid
flowchart TD
  A["Inicio /"] --> B["Catálogo /catalogo/"]
  A --> C["Iniciar sesión /login/"]
  A --> D["Carrito /carrito/"]
  B --> D
  C --> E["Registro /registro/"]
  C --> F["Acceso administrador /admin-login/"]
  C --> V["Captcha /captcha/"]
  F --> V
  E --> C
  V -->|Cliente| A
  V -->|Correo @ipn.mx| PT["Panel trabajador /panel-trabajador/"]
  V -->|Administrador| PA["Panel administrador /panel-admin/"]
  PA --> PT
  D -->|Sin sesión| C
  D -->|Con sesión| Pago["Formulario de pago"]
```

Las variables `ipnSession` e `ipnPending` controlan los cambios de sesión. Los paneles verifican el rol al cargar y redirigen al inicio si no corresponde.

## Flujo de compra

```mermaid
sequenceDiagram
  actor Cliente
  participant Catalogo as Catálogo
  participant Store as IPNStore
  participant Local as localStorage
  participant Carrito as Carrito
  participant Captcha as Login/Captcha

  Cliente->>Catalogo: Busca o filtra productos
  Catalogo->>Store: getProducts()
  Store->>Local: Lee ipnProducts
  Cliente->>Catalogo: Agregar producto
  Catalogo->>Store: getCart() y saveCart()
  Store->>Local: Guarda ipnCart
  Cliente->>Carrito: Abrir carrito
  alt No hay sesión
    Carrito->>Captcha: Solicita iniciar sesión
  else Hay sesión
    Carrito->>Store: Lee productos y carrito
    Cliente->>Carrito: Captura pago y entrega
    Carrito->>Local: Descuenta stock y vacía ipnCart
  end
```

El pago es una simulación: no conecta una pasarela, no procesa cargos ni transmite datos bancarios.

## Flujo de autenticación y roles

```mermaid
flowchart LR
  L["Formulario de login"] --> Q{"¿Correo @ipn.mx?"}
  Q -->|Sí| W["role = worker"]
  Q -->|No| U["role = cliente"]
  A["Login de administrador"] --> M["role = admin"]
  W --> P["ipnPending"]
  U --> P
  M --> P
  P --> C["Página captcha"]
  C -->|Código correcto| S["ipnSession"]
  S --> R{"Destino y rol"}
  R -->|Cliente| I["Inicio"]
  R -->|Worker| TW["Panel trabajador"]
  R -->|Admin| AD["Panel administrador"]
```

Las contraseñas se validan parcialmente por coincidencia en el registro, pero no se autentican contra una base de datos ni se almacenan en el prototipo actual.

## Estructura del repositorio

```text
.
├── index.html                 Inicio y carrusel
├── catalogo/index.html        Catálogo, filtros y carrito
├── carrito/index.html         Pago y entrega simulados
├── login/index.html           Inicio de sesión de cliente/trabajador
├── registro/index.html        Registro de cuenta
├── admin-login/index.html     Inicio de sesión administrativo
├── captcha/index.html         Verificación posterior al login
├── panel-admin/index.html     Administración y estadísticas
├── panel-trabajador/index.html Inventario y alta de productos
├── scripts/
│   ├── app.js                 Núcleo compartido del sitio
│   ├── bootstrap.bundle.min.js Componentes Bootstrap y Popper
│   └── script.js              Script legado de validación administrativa
├── styles/
│   ├── bootstrap.min.css      Framework Bootstrap
│   └── estilos.css            Identidad visual y estilos propios
├── imgs/                      Productos y logotipos
├── Equipo3_Proyecto_PrimeraEntrega.pdf
├── manual-diseno-web-ipn-2025.pdf
├── .gitignore
└── README.md
```

La carpeta `trash/` está excluida por `.gitignore` y contiene respaldos o archivos históricos que no forman parte de la aplicación web.

## Scripts JavaScript

### `scripts/app.js`

Es el núcleo compartido cargado por todas las páginas. Expone el objeto global `window.IPNStore`.

Responsabilidades:

- Inicializa 15 productos semilla la primera vez que no existe `ipnProducts`.
- Lee y guarda productos con `getProducts()` y `saveProducts()`.
- Lee y guarda el carrito con `getCart()` y `saveCart()`.
- Actualiza el contador visible del carrito.
- Renderiza dinámicamente la barra de navegación y el pie institucional.
- Muestra la opción de panel correspondiente al rol activo.
- Permite cerrar sesión eliminando `ipnSession`.
- Define formatos compartidos de validación: nombres, correos, teléfono, códigos, precios, tarjeta, CVV y dirección.
- Ejecuta automáticamente formularios que tengan `data-validate` y `data-action`.
- Escapa texto para reducir problemas de HTML al renderizar nombres y descripciones.

El atributo `data-root` del `<body>` indica la ruta base desde la página actual. Su valor debe ser `../` en todas las páginas dentro de subdirectorios y `./` en `index.html`.

### `scripts/bootstrap.bundle.min.js`

Distribución minificada de Bootstrap que incluye el código de Popper. Se usa para componentes Bootstrap, como el colapso responsivo del menú y carruseles.

No editar este archivo. Las modificaciones visuales deben hacerse en `styles/estilos.css`.

### `scripts/script.js`

Conserva la función histórica `validarAdmin()`, creada para comprobar que un correo termine en `@ipn.mx`.

Actualmente no está enlazado desde las páginas activas. Las páginas nuevas usan las reglas declarativas de `app.js`, por lo que este archivo debe considerarse legado hasta que se elimine o reutilice con una prueba documentada.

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

Todas las páginas cargan primero Bootstrap y después `estilos.css`, permitiendo que los estilos propios sobrescriban los de Bootstrap.

## Datos almacenados en el navegador

| Clave | Tipo | Contenido | Alcance |
|---|---|---|---|
| `ipnProducts` | `localStorage` | Array de productos, precio, stock y categoría | Persistente |
| `ipnCart` | `localStorage` | IDs y cantidades agregados al carrito | Persistente |
| `ipnUser` | `localStorage` | Correo registrado en el prototipo | Persistente |
| `ipnWorkers` | `localStorage` | Trabajadores registrados desde el panel administrativo | Persistente |
| `ipnPending` | `sessionStorage` | Datos temporales entre login y captcha | Se elimina al cerrar pestaña |
| `ipnSession` | `sessionStorage` | Correo y rol de la sesión activa | Se elimina al cerrar pestaña |

`ipnProducts` usa los identificadores `IPN-n` y normaliza identificadores antiguos con prefijo `PROD-`. Para reiniciar productos, stock y carrito puede eliminarse su clave desde las herramientas de desarrollo.

## Responsabilidades por página

### Inicio

La portada contiene Bootstrap para el carrusel y carga `scripts/app.js` para el menú dinámico, contador y pie compartido.

### Catálogo

`catalogo/index.html`:

- Filtra por texto, categoría, color, precio máximo y ofertas.
- Obtiene productos desde `IPNStore`.
- Impide agregar unidades que excedan el stock.
- Guarda cantidades en `ipnCart`.
- Renderiza una nueva tarjeta después de cada cambio.

### Carrito

`carrito/index.html`:

- Oculta el checkout si no existe `ipnSession`.
- Calcula subtotal, IVA de 16% y total.
- Permite seleccionar tarjeta, transferencia o efectivo.
- Descuenta existencias al confirmar.
- Vacía `ipnCart` después de una compra simulada.

### Login y registro

- El login clasifica automáticamente los correos `@ipn.mx` como trabajadores y los demás como clientes.
- El registro guarda únicamente el correo en `ipnUser`; no crea una sesión ni autentica credenciales.
- Ambos envían datos temporales a `ipnPending` y continúan a `/captcha/`.

### Panel administrativo

- Requiere `session.role === "admin"`.
- Calcula cantidad de productos, valor del inventario, existencias bajas y categorías.
- Permite cambiar precios y eliminar productos.
- Registra empleados en `ipnWorkers`.
- Enlaza al formulario de registro de producto del panel de trabajador.

### Panel de trabajador

- Requiere `session.role === "worker"`.
- Muestra existencias y alertas de stock menor o igual a 5.
- Permite sumar unidades a un producto.
- Permite registrar productos nuevos desde el formulario.

Al registrar una imagen, el formulario guarda en el catálogo el nombre del archivo seleccionado, no los bytes de la imagen. Para que la imagen sea visible en `/catalogo/`, el archivo debe colocarse previamente en `imgs/`.

## Convenciones y rutas

- Los directorios usan `index.html` para rutas limpias como `/catalogo/`.
- Desde una página dentro de un subdirectorio, se usa `../` para recursos compartidos.
- Desde `index.html`, se usa `./` o rutas relativas directas.
- Los enlaces internos a páginas usan rutas terminadas en `/`.
- Los nombres visibles se escriben en español.
- Los identificadores de datos usan el prefijo `IPN-`.
- Los formularios compartidos usan `data-pattern`, `data-error`, `data-validate` y `data-action`.
- Los elementos que el JavaScript reemplaza usan atributos `data-*`: `data-site-nav`, `data-site-footer`, `data-cart-count` y `data-role-nav`.
- Antes de insertar texto recibido del usuario, utiliza `IPNStore.escapeHtml()` en el HTML generado.

## Limitaciones conocidas

- No hay autenticación real ni cifrado de contraseñas.
- No hay backend, API, base de datos ni persistencia compartida entre equipos o dispositivos.
- No hay redención de órdenes ni procesamiento real de pagos.
- El CAPTCHA es una demostración aleatoria en la página; no protege contra automatización.
- `ipnProducts` puede quedar desincronizado si se abre una sesión antigua del navegador.
- El archivo seleccionado en "Imagen del producto" no se sube ni se copia al servidor.
- `scripts/script.js` es heredado y no está conectado a las páginas actuales.
- Hay archivos históricos eliminados o respaldados en el cambio local; revisar `git status` antes de preparar cambios.

## Cómo limpiar el entorno de pruebas

En DevTools del navegador, en **Application > Storage**, elimina las claves de este sitio:

- `ipnProducts`
- `ipnCart`
- `ipnUser`
- `ipnWorkers`
- `ipnPending`
- `ipnSession`

También puedes ejecutar en la consola:

```javascript
["ipnProducts", "ipnCart", "ipnUser", "ipnWorkers", "ipnPending", "ipnSession"]
  .forEach((key) => localStorage.removeItem(key));

sessionStorage.clear();
location.reload();
```

Eliminar `ipnProducts` hará que `app.js` genere otra vez los 15 productos semilla.

## Checklist antes de hacer commit

1. Ejecuta `git --no-pager status --short` y verifica que no haya archivos temporales o eliminaciones accidentales.
2. Abre el sitio desde un servidor local, no directamente con `file://`.
3. Prueba navegación, carrusel, filtros y agregados al catálogo.
4. Prueba el flujo de cliente y confirma que el stock disminuya y el carrito se vacíe.
5. Prueba el login con una cuenta normal y con un correo `@ipn.mx`.
6. Prueba el acceso de administrador y su protección contra otros roles.
7. Prueba el panel de trabajador: reabastecer, registrar y revisar existencias.
8. Comprueba móvil y escritorio, especialmente menú, tablas y pie institucional.
9. Busca rutas rotas a `../styles/`, `../scripts/` e `imgs/`.
10. No incluye contraseñas reales, datos bancarios, archivos personales ni respaldos en el commit.