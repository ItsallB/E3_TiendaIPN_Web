-- ============================================================================
-- IPN_STORE — MySQL / MariaDB (XAMPP)
-- ----------------------------------------------------------------------------
-- Traducción del SQL original de Ema (T-SQL / SQL Server) a MySQL, con las
-- correcciones de la revisión del 30 nov 2026.
--
-- Motor: MySQL o MariaDB en XAMPP, en local (localhost, usuario root,
-- sin contraseña). Requiere MySQL 8.0.16+ o MariaDB 10.2.1+ para que los
-- CHECK se hagan cumplir (el XAMPP actual los cumple).
--
-- Cómo usarlo: abre phpMyAdmin (http://localhost/phpmyadmin), pestaña
-- "Importar", elige este archivo y dale a "Continuar". O desde consola:
--   mysql -u root < database/IPN_STORE_mysql.sql
-- Se puede importar varias veces sin romper nada (IF NOT EXISTS + INSERT IGNORE).
--
-- Cuentas demo (SOLO para probar en local; cambia sus contraseñas):
--   Administrador: admin@ipn.mx / Admin1234
--   Trabajador:    trabajador@ipn.mx / Trabajador1234
-- Los clientes se registran desde la página de registro.
--
-- Correcciones aplicadas respecto al original:
--  1. Estado de pedido por defecto: 'PENDIENTE' (antes 'PAGADO').
--  2. movimientos_inventario: la cantidad lleva signo y se hace cumplir por
--     tipo — VENTA negativa, REABASTECIMIENTO positiva, AJUSTE cualquiera
--     menos cero. Así el stock se calcula sumando movimientos.
--  3. Oferta y descuento ligados: sin oferta el descuento es 0; con oferta
--     el descuento es mayor que 0.
--  4. Datos iniciales (INSERTs): roles, métodos de pago, categorías y
--     colores. Sin esto la base no sirve: no se puede registrar ni un
--     usuario porque la llave foránea a roles fallaría.
--  5. El índice único de numero_empleado ya no necesita filtro: en MySQL
--     un índice UNIQUE permite varios NULL, así que los alumnos sin número
--     de empleado no chocan entre sí.
--
-- Pendiente de decidir con el equipo (no incluido aquí):
--  - Tallas: el modelo tiene color pero no talla. Si venden ropa, falta
--    una tabla tallas y stock por talla.
--  - descripcion e imagen siguen siendo obligatorias en productos.
-- ============================================================================

CREATE DATABASE IF NOT EXISTS ipn_store
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE ipn_store;

CREATE TABLE IF NOT EXISTS roles (
    id_rol TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(20) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS categorias (
    id_categoria TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(30) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS colores (
    id_color TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(20) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS metodos_pago (
    id_metodo_pago TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(40) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS usuarios (
    id_usuario INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_rol TINYINT UNSIGNED NOT NULL,
    nombre_completo VARCHAR(100) NOT NULL,
    correo VARCHAR(120) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    telefono CHAR(10) NULL,
    numero_empleado VARCHAR(20) NULL,
    fecha_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_usuarios_rol
        FOREIGN KEY (id_rol) REFERENCES roles (id_rol)
        ON UPDATE CASCADE ON DELETE NO ACTION,
    UNIQUE INDEX uq_usuarios_numero_empleado (numero_empleado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS productos (
    id_producto INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(20) NOT NULL UNIQUE,
    id_categoria TINYINT UNSIGNED NOT NULL,
    id_color TINYINT UNSIGNED NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    descripcion VARCHAR(500) NOT NULL,
    precio DECIMAL(10, 2) NOT NULL CHECK (precio > 0),
    stock INT NOT NULL DEFAULT 0 CHECK (stock >= 0),
    imagen VARCHAR(255) NOT NULL,
    en_oferta TINYINT(1) NOT NULL DEFAULT 0,
    porcentaje_descuento TINYINT UNSIGNED NOT NULL DEFAULT 0 CHECK (porcentaje_descuento <= 100),
    activo TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT fk_productos_categoria
        FOREIGN KEY (id_categoria) REFERENCES categorias (id_categoria)
        ON UPDATE CASCADE ON DELETE NO ACTION,
    CONSTRAINT fk_productos_color
        FOREIGN KEY (id_color) REFERENCES colores (id_color)
        ON UPDATE CASCADE ON DELETE NO ACTION,
    CONSTRAINT ck_productos_oferta
        CHECK ((en_oferta = 0 AND porcentaje_descuento = 0)
            OR (en_oferta = 1 AND porcentaje_descuento > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS carrito_items (
    id_usuario INT UNSIGNED NOT NULL,
    id_producto INT UNSIGNED NOT NULL,
    cantidad INT NOT NULL CHECK (cantidad > 0),
    fecha_agregado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_usuario, id_producto),
    CONSTRAINT fk_carrito_usuario
        FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)
        ON DELETE CASCADE,
    CONSTRAINT fk_carrito_producto
        FOREIGN KEY (id_producto) REFERENCES productos (id_producto)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pedidos (
    id_pedido INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT UNSIGNED NOT NULL,
    id_metodo_pago TINYINT UNSIGNED NOT NULL,
    fecha_pedido DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    direccion VARCHAR(180) NOT NULL,
    ciudad VARCHAR(80) NOT NULL,
    codigo_postal CHAR(5) NOT NULL,
    subtotal DECIMAL(10, 2) NOT NULL CHECK (subtotal >= 0),
    iva DECIMAL(10, 2) NOT NULL CHECK (iva >= 0),
    total DECIMAL(10, 2) NOT NULL CHECK (total >= 0),
    estado VARCHAR(20) NOT NULL DEFAULT 'PENDIENTE'
        CHECK (estado IN ('PENDIENTE', 'PAGADO', 'ENVIADO', 'ENTREGADO', 'CANCELADO')),
    CONSTRAINT fk_pedidos_usuario
        FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)
        ON UPDATE CASCADE ON DELETE NO ACTION,
    CONSTRAINT fk_pedidos_metodo
        FOREIGN KEY (id_metodo_pago) REFERENCES metodos_pago (id_metodo_pago)
        ON UPDATE CASCADE ON DELETE NO ACTION
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS detalle_pedido (
    id_pedido INT UNSIGNED NOT NULL,
    id_producto INT UNSIGNED NOT NULL,
    cantidad INT NOT NULL CHECK (cantidad > 0),
    precio_unitario DECIMAL(10, 2) NOT NULL CHECK (precio_unitario > 0),
    PRIMARY KEY (id_pedido, id_producto),
    CONSTRAINT fk_detalle_pedido
        FOREIGN KEY (id_pedido) REFERENCES pedidos (id_pedido)
        ON DELETE CASCADE,
    CONSTRAINT fk_detalle_producto
        FOREIGN KEY (id_producto) REFERENCES productos (id_producto)
        ON UPDATE CASCADE ON DELETE NO ACTION
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS movimientos_inventario (
    id_movimiento INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_producto INT UNSIGNED NOT NULL,
    id_usuario INT UNSIGNED NOT NULL,
    tipo VARCHAR(20) NOT NULL
        CHECK (tipo IN ('REABASTECIMIENTO', 'VENTA', 'AJUSTE')),
    -- Convención de signo: VENTA resta stock (negativo),
    -- REABASTECIMIENTO suma (positivo), AJUSTE según el caso.
    cantidad INT NOT NULL,
    fecha_movimiento DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_mov_producto
        FOREIGN KEY (id_producto) REFERENCES productos (id_producto)
        ON UPDATE CASCADE ON DELETE NO ACTION,
    CONSTRAINT fk_mov_usuario
        FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)
        ON UPDATE CASCADE ON DELETE NO ACTION,
    CONSTRAINT ck_movimientos_signo
        CHECK ((tipo = 'VENTA' AND cantidad < 0)
            OR (tipo = 'REABASTECIMIENTO' AND cantidad > 0)
            OR (tipo = 'AJUSTE' AND cantidad <> 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------------------
-- Datos iniciales. Los nombres de categorías y colores son una propuesta
-- (el catálogo actual solo filtra Ropa y Accesorios); cámbialos si el
-- equipo ya tenía otros en mente.
-- ----------------------------------------------------------------------------

INSERT IGNORE INTO roles (nombre) VALUES
    ('Administrador'),
    ('Trabajador'),
    ('Cliente');

INSERT IGNORE INTO metodos_pago (nombre) VALUES
    ('Efectivo'),
    ('Tarjeta'),
    ('Transferencia');

INSERT IGNORE INTO categorias (nombre) VALUES
    ('Ropa'),
    ('Accesorios'),
    ('Papelería'),
    ('Souvenirs'),
    ('Tecnología');

INSERT IGNORE INTO colores (nombre) VALUES
    ('Guinda'),
    ('Blanco'),
    ('Negro'),
    ('Gris'),
    ('Azul'),
    ('Café'),
    ('Verde');

-- ----------------------------------------------------------------------------
-- Catálogo inicial: los 15 productos del prototipo (antes vivían en
-- scripts/app.js). Los primeros cuatro están en oferta con 10 % de descuento,
-- igual que en el catálogo original.
-- ----------------------------------------------------------------------------

INSERT IGNORE INTO productos (codigo, id_categoria, id_color, nombre, descripcion, precio, stock, imagen, en_oferta, porcentaje_descuento) VALUES
    ('IPN-001', (SELECT id_categoria FROM categorias WHERE nombre = 'Ropa'), (SELECT id_color FROM colores WHERE nombre = 'Guinda'), 'Playera Guinda IPN', 'Playera de algodón color guinda.', 476, 50, 'ipn1.png', 1, 10),
    ('IPN-002', (SELECT id_categoria FROM categorias WHERE nombre = 'Ropa'), (SELECT id_color FROM colores WHERE nombre = 'Negro'), 'Sudadera Negra IPN', 'Sudadera de algodón para días frescos.', 680, 35, 'ipn2.png', 1, 10),
    ('IPN-003', (SELECT id_categoria FROM categorias WHERE nombre = 'Ropa'), (SELECT id_color FROM colores WHERE nombre = 'Negro'), 'Playera de Calaca Chida IPN', 'Playera de algodón con estampado.', 900, 12, 'ipn3.png', 1, 10),
    ('IPN-004', (SELECT id_categoria FROM categorias WHERE nombre = 'Accesorios'), (SELECT id_color FROM colores WHERE nombre = 'Guinda'), 'Gorra ESCA Guinda IPN', 'Gorra de algodón para días soleados.', 360, 3, 'ipn4.png', 1, 10),
    ('IPN-005', (SELECT id_categoria FROM categorias WHERE nombre = 'Accesorios'), (SELECT id_color FROM colores WHERE nombre = 'Guinda'), 'Bolsa ERA IPN', 'Totebag de algodón con estampado glitter.', 150, 25, 'ipn5.png', 0, 0),
    ('IPN-006', (SELECT id_categoria FROM categorias WHERE nombre = 'Ropa'), (SELECT id_color FROM colores WHERE nombre = 'Blanco'), 'Playera E=mc² IPN', 'Playera con estampado de la ecuación.', 250, 40, 'ipn6.png', 0, 0),
    ('IPN-007', (SELECT id_categoria FROM categorias WHERE nombre = 'Ropa'), (SELECT id_color FROM colores WHERE nombre = 'Blanco'), 'Playera Elementos', 'Playera con iniciales de elementos.', 250, 20, 'ipn7.png', 0, 0),
    ('IPN-008', (SELECT id_categoria FROM categorias WHERE nombre = 'Ropa'), (SELECT id_color FROM colores WHERE nombre = 'Negro'), 'Playera Ecuación IPN', 'Playera con estampado matemático.', 250, 15, 'ipn8.png', 0, 0),
    ('IPN-009', (SELECT id_categoria FROM categorias WHERE nombre = 'Ropa'), (SELECT id_color FROM colores WHERE nombre = 'Gris'), 'Sudadera HUÉLUM', 'Sudadera de algodón acid wash.', 500, 10, 'ipn9.png', 0, 0),
    ('IPN-010', (SELECT id_categoria FROM categorias WHERE nombre = 'Papelería'), (SELECT id_color FROM colores WHERE nombre = 'Azul'), 'Libreta Tapa Dura ESIME', 'Libreta con logo de ESIME IPN.', 120, 4, 'ipn10.png', 0, 0),
    ('IPN-011', (SELECT id_categoria FROM categorias WHERE nombre = 'Accesorios'), (SELECT id_color FROM colores WHERE nombre = 'Guinda'), 'Funda de Celular IPN', 'Funda de silicona con diseño IPN.', 180, 18, 'ipn11.png', 0, 0),
    ('IPN-012', (SELECT id_categoria FROM categorias WHERE nombre = 'Ropa'), (SELECT id_color FROM colores WHERE nombre = 'Negro'), 'Playera Burrito Día de Muertos', 'Playera de algodón con diseño festivo.', 300, 30, 'ipn12.png', 0, 0),
    ('IPN-013', (SELECT id_categoria FROM categorias WHERE nombre = 'Ropa'), (SELECT id_color FROM colores WHERE nombre = 'Guinda'), 'Chamarra Universitaria IPN', 'Chamarra de algodón con diseño IPN.', 850, 22, 'ipn13.png', 0, 0),
    ('IPN-014', (SELECT id_categoria FROM categorias WHERE nombre = 'Souvenirs'), (SELECT id_color FROM colores WHERE nombre = 'Café'), 'Peluche Burrito Politécnico', 'Peluche del burrito Politécnico.', 350, 2, 'ipn14.png', 0, 0),
    ('IPN-015', (SELECT id_categoria FROM categorias WHERE nombre = 'Ropa'), (SELECT id_color FROM colores WHERE nombre = 'Verde'), 'Sudadera Verde IPN', 'Sudadera de algodón color verde.', 600, 45, 'ipn15.png', 0, 0);

-- ----------------------------------------------------------------------------
-- Cuentas demo (contraseñas cifradas con password_hash de PHP).
-- Admin1234 y Trabajador1234. SOLO para probar en local.
-- ----------------------------------------------------------------------------

INSERT IGNORE INTO usuarios (id_rol, nombre_completo, correo, password_hash, numero_empleado) VALUES
    ((SELECT id_rol FROM roles WHERE nombre = 'Administrador'), 'Administrador IPN', 'admin@ipn.mx', '$2y$10$Rb8OhCE89Zre12F4N/JSCe4tIU2L9chnDemOk6UjnQuGixQp/yqtC', '1001'),
    ((SELECT id_rol FROM roles WHERE nombre = 'Trabajador'), 'Trabajador IPN', 'trabajador@ipn.mx', '$2y$10$tu0Hk4KN2jnkakngD.Fbw.GSlH9GA3anw40elw6dD7EYvz1ohSR2m', '1002');
