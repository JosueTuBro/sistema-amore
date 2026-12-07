-- =============================================================================
-- UNIVERSIDAD AUTÓNOMA GABRIEL RENÉ MORENO - FICCT
-- PROYECTO: SISTEMA WEB AMORE (Pedidos Personalizados, Envíos y Contabilidad)
-- MOTOR: MySQL
-- CONTRASEÑA DE PRUEBA PARA TODAS LAS CUENTAS DEMO: 123456
-- =============================================================================

DROP DATABASE IF EXISTS amore_bd;
CREATE DATABASE amore_bd CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE amore_bd;

-- =============================================================================
-- 1. CREACIÓN DE TABLAS (DDL)
-- =============================================================================

-- Tabla 1: Roles de Usuario (rol)
CREATE TABLE rol (
    id_rol INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL UNIQUE,
    descripcion VARCHAR(150) NULL
) ENGINE=InnoDB;

-- Tabla 2: Usuarios del Sistema (usuario)
CREATE TABLE usuario (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    nombre_completo VARCHAR(100) NOT NULL,
    correo VARCHAR(100) NOT NULL UNIQUE,
    contrasena VARCHAR(255) NOT NULL,
    telefono VARCHAR(20) NULL,
    empresa VARCHAR(100) NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    fecha_registro DATETIME NOT NULL,
    id_rol INT NOT NULL,
    FOREIGN KEY (id_rol) REFERENCES rol(id_rol)
) ENGINE=InnoDB;

-- Tabla 3: Zonas de Cobertura y Envío (zona_entrega)
CREATE TABLE zona_entrega (
    id_zona INT AUTO_INCREMENT PRIMARY KEY,
    nombre_zona VARCHAR(100) NOT NULL,
    costo_envio DECIMAL(10,2) NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB;

-- Tabla 4: Direcciones de Clientes (direccion_cliente)
CREATE TABLE direccion_cliente (
    id_direccion INT AUTO_INCREMENT PRIMARY KEY,
    etiqueta VARCHAR(50) NOT NULL,
    direccion VARCHAR(200) NOT NULL,
    referencia VARCHAR(200) NULL,
    id_usuario INT NOT NULL,
    id_zona INT NOT NULL,
    FOREIGN KEY (id_usuario) REFERENCES usuario(id_usuario),
    FOREIGN KEY (id_zona) REFERENCES zona_entrega(id_zona)
) ENGINE=InnoDB;

-- Tabla 5: Categorías de Productos (categoria)
CREATE TABLE categoria (
    id_categoria INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL UNIQUE,
    descripcion VARCHAR(200) NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB;

-- Tabla 6: Productos del Catálogo (producto)
CREATE TABLE producto (
    id_producto INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(30) NOT NULL UNIQUE,
    nombre VARCHAR(120) NOT NULL,
    descripcion TEXT NULL,
    precio_venta DECIMAL(10,2) NOT NULL,
    costo_produccion DECIMAL(10,2) NOT NULL,
    imagen_url VARCHAR(255) NULL,
    opciones_personalizacion VARCHAR(255) NULL,
    tiempo_elaboracion_horas INT NOT NULL,
    permite_combo BOOLEAN NOT NULL DEFAULT TRUE,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    id_categoria INT NOT NULL,
    FOREIGN KEY (id_categoria) REFERENCES categoria(id_categoria)
) ENGINE=InnoDB;

-- Tabla 7: Promociones y Descuentos (promocion)
CREATE TABLE promocion (
    id_promocion INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    porcentaje_descuento DECIMAL(5,2) NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    id_producto INT NULL,
    id_categoria INT NULL,
    FOREIGN KEY (id_producto) REFERENCES producto(id_producto),
    FOREIGN KEY (id_categoria) REFERENCES categoria(id_categoria)
) ENGINE=InnoDB;

-- Tabla 8: Pedidos Personalizados (pedido)
CREATE TABLE pedido (
    id_pedido INT AUTO_INCREMENT PRIMARY KEY,
    codigo_pedido VARCHAR(30) NOT NULL UNIQUE,
    fecha_pedido DATETIME NOT NULL,
    modalidad_entrega VARCHAR(30) NOT NULL,
    direccion_entrega VARCHAR(200) NOT NULL,
    referencia_entrega VARCHAR(200) NULL,
    nombre_destinatario VARCHAR(100) NOT NULL,
    telefono_destinatario VARCHAR(20) NOT NULL,
    fecha_entrega DATE NOT NULL,
    horario_entrega VARCHAR(50) NOT NULL,
    mensaje_tarjeta VARCHAR(255) NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    descuento DECIMAL(10,2) NOT NULL,
    costo_envio DECIMAL(10,2) NOT NULL,
    total DECIMAL(10,2) NOT NULL,
    anticipo_minimo DECIMAL(10,2) NOT NULL,
    estado VARCHAR(40) NOT NULL,
    motivo_estado VARCHAR(255) NULL,
    foto_entrega_url VARCHAR(255) NULL,
    id_cliente INT NOT NULL,
    id_repartidor INT NULL,
    id_zona INT NOT NULL,
    FOREIGN KEY (id_cliente) REFERENCES usuario(id_usuario),
    FOREIGN KEY (id_repartidor) REFERENCES usuario(id_usuario),
    FOREIGN KEY (id_zona) REFERENCES zona_entrega(id_zona)
) ENGINE=InnoDB;

-- Tabla 9: Detalle de Productos por Pedido (detalle_pedido)
CREATE TABLE detalle_pedido (
    id_detalle_pedido INT AUTO_INCREMENT PRIMARY KEY,
    cantidad INT NOT NULL,
    precio_unitario DECIMAL(10,2) NOT NULL,
    personalizacion VARCHAR(255) NOT NULL,
    imagen_referencia_url VARCHAR(255) NULL,
    subtotal_item DECIMAL(10,2) NOT NULL,
    id_pedido INT NOT NULL,
    id_producto INT NOT NULL,
    FOREIGN KEY (id_pedido) REFERENCES pedido(id_pedido),
    FOREIGN KEY (id_producto) REFERENCES producto(id_producto)
) ENGINE=InnoDB;

-- Tabla 10: Pagos y Comprobantes (pago_comprobante)
CREATE TABLE pago_comprobante (
    id_pago INT AUTO_INCREMENT PRIMARY KEY,
    monto_pagado DECIMAL(10,2) NOT NULL,
    metodo_pago VARCHAR(40) NOT NULL,
    archivo_comprobante VARCHAR(255) NOT NULL,
    fecha_subida DATETIME NOT NULL,
    estado_pago VARCHAR(30) NOT NULL,
    motivo_rechazo VARCHAR(200) NULL,
    nro_comprobante_venta VARCHAR(40) NULL UNIQUE,
    fecha_verificacion DATETIME NULL,
    id_pedido INT NOT NULL,
    id_verificador INT NULL,
    FOREIGN KEY (id_pedido) REFERENCES pedido(id_pedido),
    FOREIGN KEY (id_verificador) REFERENCES usuario(id_usuario)
) ENGINE=InnoDB;

-- Tabla 11: Historial de Estados del Pedido (historial_estado_pedido)
CREATE TABLE historial_estado_pedido (
    id_historial INT AUTO_INCREMENT PRIMARY KEY,
    estado_anterior VARCHAR(40) NULL,
    estado_nuevo VARCHAR(40) NOT NULL,
    observacion VARCHAR(200) NULL,
    fecha_cambio DATETIME NOT NULL,
    id_pedido INT NOT NULL,
    id_usuario INT NOT NULL,
    FOREIGN KEY (id_pedido) REFERENCES pedido(id_pedido),
    FOREIGN KEY (id_usuario) REFERENCES usuario(id_usuario)
) ENGINE=InnoDB;

-- Tabla 12: Pedidos de Material a Proveedores (pedido_material)
CREATE TABLE pedido_material (
    id_pedido_material INT AUTO_INCREMENT PRIMARY KEY,
    codigo_material VARCHAR(30) NOT NULL UNIQUE,
    fecha_solicitud DATETIME NOT NULL,
    fecha_limite DATE NOT NULL,
    fecha_entrega_oferta DATE NULL,
    monto_total DECIMAL(10,2) NULL,
    estado VARCHAR(40) NOT NULL,
    observaciones VARCHAR(255) NULL,
    id_admin INT NOT NULL,
    id_proveedor INT NOT NULL,
    FOREIGN KEY (id_admin) REFERENCES usuario(id_usuario),
    FOREIGN KEY (id_proveedor) REFERENCES usuario(id_usuario)
) ENGINE=InnoDB;

-- Tabla 13: Detalle de Materiales Solicitados (detalle_pedido_material)
CREATE TABLE detalle_pedido_material (
    id_detalle_material INT AUTO_INCREMENT PRIMARY KEY,
    nombre_insumo VARCHAR(120) NOT NULL,
    cantidad INT NOT NULL,
    unidad VARCHAR(30) NOT NULL,
    especificaciones VARCHAR(200) NULL,
    precio_unitario DECIMAL(10,2) NULL,
    disponible BOOLEAN NULL,
    id_pedido_material INT NOT NULL,
    FOREIGN KEY (id_pedido_material) REFERENCES pedido_material(id_pedido_material)
) ENGINE=InnoDB;

-- Tabla 14: Movimientos Contables (Ingresos y Egresos) (movimiento_contable)
CREATE TABLE movimiento_contable (
    id_movimiento INT AUTO_INCREMENT PRIMARY KEY,
    tipo VARCHAR(20) NOT NULL,
    categoria_contable VARCHAR(50) NOT NULL,
    concepto VARCHAR(200) NOT NULL,
    monto DECIMAL(10,2) NOT NULL,
    fecha_movimiento DATETIME NOT NULL,
    id_pedido INT NULL,
    id_pedido_material INT NULL,
    id_usuario INT NOT NULL,
    FOREIGN KEY (id_pedido) REFERENCES pedido(id_pedido),
    FOREIGN KEY (id_pedido_material) REFERENCES pedido_material(id_pedido_material),
    FOREIGN KEY (id_usuario) REFERENCES usuario(id_usuario)
) ENGINE=InnoDB;

-- Tabla 15: Bitácora de Auditoría (bitacora_operacion)
CREATE TABLE bitacora_operacion (
    id_bitacora INT AUTO_INCREMENT PRIMARY KEY,
    tipo_operacion VARCHAR(60) NOT NULL,
    detalle VARCHAR(255) NOT NULL,
    fecha_hora DATETIME NOT NULL,
    id_usuario INT NOT NULL,
    FOREIGN KEY (id_usuario) REFERENCES usuario(id_usuario)
) ENGINE=InnoDB;

-- =============================================================================
-- 2. POBLADO DE DATOS DE PRUEBA (DML - SANTA CRUZ DE LA SIERRA, BOLIVIA)
-- =============================================================================

-- 2.1 Roles del sistema
INSERT INTO rol (nombre, descripcion) VALUES
('Administrador', 'Propietaria del emprendimiento Amore con acceso total al sistema'),
('Cliente', 'Usuario registrado que solicita y personaliza pedidos y sube comprobantes'),
('Repartidor', 'Encargado de pedidos que realiza entregas por delivery desde su celular'),
('Proveedor', 'Proveedor externo que atiende pedidos de materiales e insumos');

-- 2.2 Usuarios registrados (Contraseña de prueba para todos: 123456)
INSERT INTO usuario (nombre_completo, correo, contrasena, telefono, empresa, activo, fecha_registro, id_rol) VALUES
('Valentina Suárez Roca', 'admin@amore.bo', '$2y$10$K3RgH7RUbmGUyOxMJH3H0.veuF95ttUrHNIeRoK3ukr3VYranDbh.', '76011223', 'Amore Detalles', TRUE, '2026-09-01 08:30:00', 1),
('Camila Adriana Galviz Aramayo', 'camila@amore.bo', '$2y$10$K3RgH7RUbmGUyOxMJH3H0.veuF95ttUrHNIeRoK3ukr3VYranDbh.', '75022334', NULL, TRUE, '2026-09-05 10:15:00', 2),
('Mel Ballesteros Delfin', 'mel@amore.bo', '$2y$10$K3RgH7RUbmGUyOxMJH3H0.veuF95ttUrHNIeRoK3ukr3VYranDbh.', '77033445', NULL, TRUE, '2026-09-06 11:20:00', 2),
('Josue Ribera Baltazar', 'josue@amore.bo', '$2y$10$K3RgH7RUbmGUyOxMJH3H0.veuF95ttUrHNIeRoK3ukr3VYranDbh.', '78044556', NULL, TRUE, '2026-09-07 14:40:00', 2),
('Andrea Justiniano Paz', 'andrea.j@gmail.com', '$2y$10$K3RgH7RUbmGUyOxMJH3H0.veuF95ttUrHNIeRoK3ukr3VYranDbh.', '71055667', NULL, TRUE, '2026-09-12 16:05:00', 2),
('Carlos Saucedo Banzer', 'carlos.s@gmail.com', '$2y$10$K3RgH7RUbmGUyOxMJH3H0.veuF95ttUrHNIeRoK3ukr3VYranDbh.', '72166778', NULL, TRUE, '2026-09-15 09:50:00', 2),
('Diego Mercado Vaca', 'repartidor@amore.bo', '$2y$10$K3RgH7RUbmGUyOxMJH3H0.veuF95ttUrHNIeRoK3ukr3VYranDbh.', '76377889', 'Delivery Amore', TRUE, '2026-09-02 09:00:00', 3),
('Luis Fernando Terrazas', 'luis.rep@amore.bo', '$2y$10$K3RgH7RUbmGUyOxMJH3H0.veuF95ttUrHNIeRoK3ukr3VYranDbh.', '77688990', 'Delivery Express', TRUE, '2026-09-03 09:30:00', 3),
('Lucía Méndez Hurtado', 'proveedor@flores.bo', '$2y$10$K3RgH7RUbmGUyOxMJH3H0.veuF95ttUrHNIeRoK3ukr3VYranDbh.', '70899112', 'Flores & Rosas del Oriente', TRUE, '2026-09-02 10:00:00', 4),
('Roberto Gutiérrez Chávez', 'empaques@oriente.bo', '$2y$10$K3RgH7RUbmGUyOxMJH3H0.veuF95ttUrHNIeRoK3ukr3VYranDbh.', '70911224', 'Empaques y Cintas Finas SCZ', TRUE, '2026-09-02 10:30:00', 4),
('Marco Antonio Rojas', 'inactivo@amore.bo', '$2y$10$K3RgH7RUbmGUyOxMJH3H0.veuF95ttUrHNIeRoK3ukr3VYranDbh.', '70000111', NULL, FALSE, '2026-08-20 08:00:00', 3);

-- 2.3 Zonas de entrega en Santa Cruz de la Sierra
INSERT INTO zona_entrega (nombre_zona, costo_envio, activo) VALUES
('Recojo en Tienda Local (Calle René Moreno #245)', 0.00, TRUE),
('1er y 2do Anillo Central', 15.00, TRUE),
('Equipetrol / Barrio Sirari', 20.00, TRUE),
('3er y 4to Anillo', 22.00, TRUE),
('5to y 6to Anillo', 28.00, TRUE),
('Urubó / Zona Norte Condominios', 35.00, TRUE);

-- 2.4 Direcciones frecuentes de clientes
INSERT INTO direccion_cliente (etiqueta, direccion, referencia, id_usuario, id_zona) VALUES
('Casa', 'Av. Busch entre 2do y 3er Anillo #410', 'Portón blanco frente a farmacia', 2, 2),
('Universidad', 'Módulos UAGRM Av. Centenario 2do Anillo', 'Ingreso peatonal módulo 236', 2, 2),
('Domicilio', 'Av. San Martín Calle Los Gomeros #88, Equipetrol', 'Edificio Torre Rosa Piso 3', 3, 3),
('Trabajo', 'Av. Beni 4to Anillo Calle 3 #120', 'Casa esquinera de ladrillo visto', 4, 4),
('Casa Mamá', 'Av. Banzer 5to Anillo Barrio Hamacas C/4 #55', 'A media cuadra del parque', 5, 5),
('Oficina', 'Condominio Jardines del Urubó Casa #19', 'Anunciar en portería principal', 6, 6);

-- 2.5 Categorías del catálogo
INSERT INTO categoria (nombre, descripcion, activo) VALUES
('Arreglos Florales', 'Ramos y boxes de rosas naturales, eternas y girasoles seleccionados', TRUE),
('Cajas Sorpresa', 'Cajas personalizadas con fotografías, dulces importados y dedicatorias', TRUE),
('Desayunos Personalizados', 'Bandejas artesanales para cumpleaños y aniversarios con globo personalizado', TRUE),
('Peluches y Globos', 'Peluches tiernos y globos burbuja con vinilo personalizado', TRUE),
('Recuerdos y Eventos', 'Detalles personalizados en acrílico y cajitas para fechas especiales', TRUE);

-- 2.6 Productos personalizados del catálogo Amore
INSERT INTO producto (codigo, nombre, descripcion, precio_venta, costo_produccion, imagen_url, opciones_personalizacion, tiempo_elaboracion_horas, permite_combo, activo, id_categoria) VALUES
('AMR-001', 'Box Rosas Eternas & Ferrero', 'Elegante caja cilíndrica gamuzada con 12 rosas rojas seleccionadas, 8 bombones Ferrero Rocher y lazo de satén.', 185.00, 92.00, 'assets/img/prod_box_rosas.svg', 'Color de rosas (rojo, rosado, blanco), frase dorada en la caja', 24, TRUE, TRUE, 1),
('AMR-002', 'Bouquet Primavera 24 Rosas', 'Ramo coreano envuelto en papel coreano impermeable con 24 rosas frescas, follaje de eucalipto y cinta personalizada.', 160.00, 78.00, 'assets/img/prod_bouquet_rosas.svg', 'Tono de envoltura (rosa pastel, beige, negro) y texto en cinta', 12, TRUE, TRUE, 1),
('AMR-003', 'Arreglo Girasoles & Vino Tinto', 'Caja de madera rústica con 6 girasoles radiantes, botella de vino tinto reserva y chocolates artesanales.', 215.00, 110.00, 'assets/img/prod_girasoles_vino.svg', 'Nombre grabado en etiqueta de vino y frase en madera', 24, TRUE, TRUE, 1),
('AMR-004', 'Caja Explosiva de Recuerdos & Fotos', 'Caja sorpresa desplegable con 12 fotografías impresas tipo Polaroid, chocolates surtidos y mensaje central.', 145.00, 65.00, 'assets/img/prod_caja_fotos.svg', 'Colores de cartulina, frase central y fotos de referencia', 36, TRUE, TRUE, 2),
('AMR-005', 'Mini Box Dulce Detalle Amore', 'Cajita corazón con fresas bañadas en chocolate belga, mini arreglo floral y tarjeta dedicatoria.', 95.00, 44.00, 'assets/img/prod_minibox_fresas.svg', 'Cobertura (chocolate blanco, leche o rosado) e iniciales', 12, TRUE, TRUE, 2),
('AMR-006', 'Desayuno Sorpresa Amore Deluxe', 'Bandeja de pino grabada con taza personalizada, jugo natural, croissant relleno, postre artesanal, frutas y globo metalizado.', 230.00, 115.00, 'assets/img/prod_desayuno.svg', 'Nombre en la taza, color de globo y mensaje en bandeja', 24, TRUE, TRUE, 3),
('AMR-007', 'Globo Burbuja LED Personalizado', 'Globo cristal transparente de 24 pulgadas con confeti, luces micro-LED cálidas y mensaje en vinilo adhesivo.', 85.00, 35.00, 'assets/img/prod_globo_led.svg', 'Color de confeti/globos internos y frase personalizada en vinilo', 12, TRUE, TRUE, 4),
('AMR-008', 'Oso Peluche Ternura con Cinta Grabada', 'Peluche hipoalergénico de 55 cm con moño de cinta satinada impresa con el nombre o frase especial.', 175.00, 88.00, 'assets/img/prod_peluche.svg', 'Color del peluche (crema o caramelo) y texto en cinta', 12, TRUE, TRUE, 4),
('AMR-009', 'Set 12 Recuerdos Acrílicos Dorados', 'Docena de recuerdos en acrílico cristal con grabado láser personalizado, flores secas y cajita individual.', 190.00, 90.00, 'assets/img/prod_recuerdos.svg', 'Evento (bautizo, graduación, aniversario), nombres y fecha', 48, FALSE, TRUE, 5),
('AMR-010', 'Edición Invierno Clásica (Inactivo)', 'Modelo de temporada anterior conservado únicamente para historial de ventas.', 130.00, 65.00, 'assets/img/prod_box_rosas.svg', 'Sin personalización vigente', 24, FALSE, FALSE, 2);

-- 2.7 Promociones y descuentos por producto o categoría
INSERT INTO promocion (nombre, porcentaje_descuento, fecha_inicio, fecha_fin, activo, id_producto, id_categoria) VALUES
('Promo Mes del Amor y Aniversarios', 10.00, '2026-01-01', '2026-12-31', TRUE, 1, NULL),
('Especial Desayunos Sorpresa', 8.00, '2026-06-01', '2026-12-31', TRUE, NULL, 3),
('Descuento Cajas Fotográficas', 12.00, '2026-10-01', '2026-12-20', TRUE, 4, NULL),
('Promo Invierno Finalizada', 15.00, '2026-06-01', '2026-07-31', FALSE, 2, NULL);

-- 2.8 Pedidos personalizados (Cubriendo todos los estados del flujo To-Be)
INSERT INTO pedido (codigo_pedido, fecha_pedido, modalidad_entrega, direccion_entrega, referencia_entrega, nombre_destinatario, telefono_destinatario, fecha_entrega, horario_entrega, mensaje_tarjeta, subtotal, descuento, costo_envio, total, anticipo_minimo, estado, motivo_estado, foto_entrega_url, id_cliente, id_repartidor, id_zona) VALUES
('PED-2026-001', '2026-11-18 09:20:00', 'Delivery', 'Av. Busch entre 2do y 3er Anillo #410', 'Portón blanco frente a farmacia', 'Mariana Galviz', '75022334', '2026-11-20', '10:00 - 12:00', '¡Feliz cumpleaños hermanita! Con todo mi cariño.', 185.00, 18.50, 15.00, 181.50, 90.75, 'Entregado', NULL, 'assets/img/entrega_demo.svg', 2, 7, 2),
('PED-2026-002', '2026-11-20 11:10:00', 'Delivery', 'Av. San Martín Calle Los Gomeros #88, Equipetrol', 'Edificio Torre Rosa Piso 3', 'Valeria Delfin', '77033445', '2026-11-22', '14:00 - 19:00', 'Gracias por cada momento especial juntos.', 270.00, 13.50, 20.00, 276.50, 138.25, 'Entregado', NULL, 'assets/img/entrega_demo.svg', 3, 7, 3),
('PED-2026-003', '2026-11-23 15:40:00', 'Delivery', 'Av. Beni 4to Anillo Calle 3 #120', 'Casa esquinera ladrillo visto', 'Laura Ribera', '78044556', '2026-11-25', '14:00 - 19:00', '¡Mucho éxito en tu defensa de grado!', 230.00, 18.40, 22.00, 233.60, 116.80, 'En ruta', NULL, NULL, 4, 7, 4),
('PED-2026-004', '2026-11-24 10:00:00', 'Delivery', 'Av. Banzer 5to Anillo Barrio Hamacas C/4 #55', 'A media cuadra del parque', 'Elena Roca de Justiniano', '71055667', '2026-11-26', '10:00 - 12:00', 'Feliz aniversario mamá y papá, los amamos.', 215.00, 0.00, 28.00, 243.00, 121.50, 'Terminado', NULL, NULL, 5, 8, 5),
('PED-2026-005', '2026-11-24 16:30:00', 'Recojo en local', 'Tienda Local Amore - Calle René Moreno #245', 'Centro de Santa Cruz', 'Carlos Saucedo Banzer', '72166778', '2026-11-26', '14:00 - 19:00', 'Para la persona que ilumina mis días.', 145.00, 17.40, 0.00, 127.60, 63.80, 'En producción', NULL, NULL, 6, NULL, 1),
('PED-2026-006', '2026-11-25 08:45:00', 'Delivery', 'Av. Busch entre 2do y 3er Anillo #410', 'Portón blanco', 'Camila Adriana Galviz', '75022334', '2026-11-27', '10:00 - 12:00', 'Un detalle dulce para alegrar tu semana.', 160.00, 0.00, 15.00, 175.00, 87.50, 'Pago en revisión', NULL, NULL, 2, NULL, 2),
('PED-2026-007', '2026-11-25 11:15:00', 'Delivery', 'Condominio Jardines del Urubó Casa #19', 'Anunciar en portería', 'Fernanda Paz', '72166778', '2026-11-28', '14:00 - 19:00', '¡Felicidades por tu nuevo logro profesional!', 190.00, 0.00, 35.00, 225.00, 112.50, 'Pendiente de pago', NULL, NULL, 6, NULL, 6),
('PED-2026-008', '2026-11-19 13:00:00', 'Recojo en local', 'Tienda Local Amore - Calle René Moreno #245', 'Centro', 'Mel Ballesteros', '77033445', '2026-11-21', '10:00 - 12:00', 'Sin mensaje adicional', 95.00, 0.00, 0.00, 95.00, 47.50, 'Cancelado', 'Cancelado por el cliente antes de realizar el pago', NULL, 3, NULL, 1);

-- 2.9 Detalle de productos por pedido (Incluye combo personalizado de 2 productos en PED-2026-002)
INSERT INTO detalle_pedido (cantidad, precio_unitario, personalizacion, imagen_referencia_url, subtotal_item, id_pedido, id_producto) VALUES
(1, 185.00, 'Rosas rojas intensas, frase dorada: Feliz Cumple Mari', NULL, 185.00, 1, 1),
(1, 185.00, 'Rosas rosadas pastel, cinta perla', NULL, 185.00, 2, 1),
(1, 85.00, 'Globo burbuja con confeti rosa oro y texto: Te Quiero Vale', NULL, 85.00, 2, 7),
(1, 230.00, 'Taza con nombre Ing. Laura, globo dorado estrella', NULL, 230.00, 3, 6),
(1, 215.00, 'Etiqueta grabada Bodas de Plata Familia Justiniano', NULL, 215.00, 4, 3),
(1, 145.00, 'Cartulina negra y dorada, frase Nuestra Historia', NULL, 145.00, 5, 4),
(1, 160.00, 'Envoltura rosa pastel coreana, cinta blanca', NULL, 160.00, 6, 2),
(1, 190.00, 'Grabado láser Graduación 2026 Ing. Sistemas', NULL, 190.00, 7, 9),
(1, 95.00, 'Fresas con chocolate blanco e iniciales MB', NULL, 95.00, 8, 5);

-- 2.10 Comprobantes de pago y recibos de venta
INSERT INTO pago_comprobante (monto_pagado, metodo_pago, archivo_comprobante, fecha_subida, estado_pago, motivo_rechazo, nro_comprobante_venta, fecha_verificacion, id_pedido, id_verificador) VALUES
(181.50, 'Pago QR', 'assets/img/comprobante_qr_demo.svg', '2026-11-18 09:35:00', 'Aprobado', NULL, 'CV-2026-001', '2026-11-18 10:00:00', 1, 1),
(276.50, 'Transferencia Bancaria', 'assets/img/comprobante_qr_demo.svg', '2026-11-20 11:30:00', 'Aprobado', NULL, 'CV-2026-002', '2026-11-20 12:05:00', 2, 1),
(120.00, 'Pago QR', 'assets/img/comprobante_qr_demo.svg', '2026-11-23 16:00:00', 'Aprobado', NULL, 'CV-2026-003', '2026-11-23 16:25:00', 3, 1),
(243.00, 'Pago QR', 'assets/img/comprobante_qr_demo.svg', '2026-11-24 10:20:00', 'Aprobado', NULL, 'CV-2026-004', '2026-11-24 10:50:00', 4, 1),
(127.60, 'Transferencia Bancaria', 'assets/img/comprobante_qr_demo.svg', '2026-11-24 16:45:00', 'Aprobado', NULL, 'CV-2026-005', '2026-11-24 17:10:00', 5, 1),
(100.00, 'Pago QR', 'assets/img/comprobante_qr_demo.svg', '2026-11-25 09:00:00', 'En revisión', NULL, NULL, NULL, 6, NULL);

-- 2.11 Historial de estados de pedidos (Trazabilidad RN-16)
INSERT INTO historial_estado_pedido (estado_anterior, estado_nuevo, observacion, fecha_cambio, id_pedido, id_usuario) VALUES
(NULL, 'Pendiente de pago', 'Pedido registrado por la clienta desde el catálogo', '2026-11-18 09:20:00', 1, 2),
('Pendiente de pago', 'Pago en revisión', 'Comprobante QR subido a la plataforma', '2026-11-18 09:35:00', 1, 2),
('Pago en revisión', 'Confirmado', 'Pago del 100% verificado y aprobado', '2026-11-18 10:00:00', 1, 1),
('Confirmado', 'En producción', 'Elaboración iniciada en taller Amore', '2026-11-19 14:00:00', 1, 1),
('En producción', 'Terminado', 'Detalle verificado y asignado a repartidor', '2026-11-20 09:15:00', 1, 1),
('Terminado', 'En ruta', 'Repartidor recogió el pedido rumbo a Av. Busch', '2026-11-20 10:10:00', 1, 7),
('En ruta', 'Entregado', 'Entregado conforme en manos de la destinataria', '2026-11-20 10:55:00', 1, 7),
(NULL, 'Pendiente de pago', 'Combo de 2 productos registrado con 5% descuento', '2026-11-20 11:10:00', 2, 3),
('Pago en revisión', 'Confirmado', 'Transferencia aprobada con comprobante CV-2026-002', '2026-11-20 12:05:00', 2, 1),
('En ruta', 'Entregado', 'Entrega exitosa en Equipetrol', '2026-11-22 15:40:00', 2, 7),
('Terminado', 'En ruta', 'En camino a Av. Beni 4to Anillo', '2026-11-25 14:15:00', 3, 7),
('En producción', 'Terminado', 'Listo para despacho y asignado a repartidor Luis', '2026-11-25 13:30:00', 4, 1),
('Confirmado', 'En producción', 'Impresión de fotos Polaroid y armado en curso', '2026-11-25 09:30:00', 5, 1),
('Pendiente de pago', 'Pago en revisión', 'Cliente adjuntó captura de pago QR de Bs 100.00', '2026-11-25 09:00:00', 6, 2),
(NULL, 'Pendiente de pago', 'Reserva pendiente del anticipo mínimo de Bs 112.50', '2026-11-25 11:15:00', 7, 6),
('Pendiente de pago', 'Cancelado', 'Cancelado por el cliente antes del pago', '2026-11-19 15:20:00', 8, 3);

-- 2.12 Pedidos de material e insumos a proveedores
INSERT INTO pedido_material (codigo_material, fecha_solicitud, fecha_limite, fecha_entrega_oferta, monto_total, estado, observaciones, id_admin, id_proveedor) VALUES
('MAT-2026-001', '2026-11-10 09:00:00', '2026-11-13', '2026-11-12', 380.00, 'Recibido', 'Lote L-901 inspeccionado bajo criterio de calidad IFS conforme.', 1, 9),
('MAT-2026-002', '2026-11-15 10:30:00', '2026-11-18', '2026-11-17', 265.00, 'Recibido', 'Cajas cilíndricas y cintas satinadas recibidas sin mermas.', 1, 10),
('MAT-2026-003', '2026-11-23 11:00:00', '2026-11-26', '2026-11-26', 310.00, 'Ofertado', 'Proveedor ofertó disponibilidad inmediata de rosas y girasoles.', 1, 9),
('MAT-2026-004', '2026-11-25 08:15:00', '2026-11-29', NULL, NULL, 'Pendiente', 'Reposición semanal de globos burbuja LED y papel coreano.', 1, 10);

-- 2.13 Detalle de insumos por pedido de material
INSERT INTO detalle_pedido_material (nombre_insumo, cantidad, unidad, especificaciones, precio_unitario, disponible, id_pedido_material) VALUES
('Paquete de 24 Rosas Rojas Exportación', 5, 'paquetes', 'Tallo largo 60cm frescas sin pétalos dañados (Lote IFS)', 52.00, TRUE, 1),
('Docena de Girasoles Grandes', 3, 'docenas', 'Flor abierta fresca de primera selección', 40.00, TRUE, 1),
('Cajas Cilíndricas Gamuzadas Amore', 15, 'unidades', 'Diámetro 20cm color rosa viejo y negro con tapa', 13.00, TRUE, 2),
('Rollo Cinta Satinada Doble Cara 2.5cm', 5, 'rollos', 'Colores dorado, rosa pastel y crema de 25 metros', 14.00, TRUE, 2),
('Paquete Rosas Rosadas Pastel', 4, 'paquetes', 'Calidad exportación tallo limpio', 55.00, TRUE, 3),
('Follaje Eucalipto Fresco', 6, 'amarros', 'Hojas verdes aromáticas seleccionadas', 15.00, TRUE, 3),
('Globos Burbuja Cristal 24 pulgadas', 20, 'unidades', 'PVC transparente alta resistencia con guía LED', NULL, NULL, 4),
('Pliegos Papel Coreano Impermeable', 40, 'pliegos', 'Borde dorado tonos nude y rosa', NULL, NULL, 4);

-- 2.14 Movimientos contables (Ingresos y Egresos consolidados)
INSERT INTO movimiento_contable (tipo, categoria_contable, concepto, monto, fecha_movimiento, id_pedido, id_pedido_material, id_usuario) VALUES
('Egreso', 'Compra de material', 'Recepción confirmada de flores frescas MAT-2026-001', 380.00, '2026-11-12 16:00:00', NULL, 1, 1),
('Egreso', 'Compra de material', 'Recepción confirmada de cajas y cintas MAT-2026-002', 265.00, '2026-11-17 15:30:00', NULL, 2, 1),
('Ingreso', 'Cobro de pedido', 'Pago total aprobado pedido PED-2026-001 (CV-2026-001)', 181.50, '2026-11-18 10:00:00', 1, NULL, 1),
('Egreso', 'Gasto de envío', 'Pago delivery urbano 2do Anillo pedido PED-2026-001', 15.00, '2026-11-20 11:10:00', 1, NULL, 1),
('Ingreso', 'Cobro de pedido', 'Pago total aprobado combo PED-2026-002 (CV-2026-002)', 276.50, '2026-11-20 12:05:00', 2, NULL, 1),
('Egreso', 'Gasto de envío', 'Pago delivery Equipetrol pedido PED-2026-002', 20.00, '2026-11-22 16:00:00', 2, NULL, 1),
('Ingreso', 'Cobro de pedido', 'Anticipo aprobado (>50%) pedido PED-2026-003 (CV-2026-003)', 120.00, '2026-11-23 16:25:00', 3, NULL, 1),
('Ingreso', 'Cobro de pedido', 'Pago total aprobado pedido PED-2026-004 (CV-2026-004)', 243.00, '2026-11-24 10:50:00', 4, NULL, 1),
('Ingreso', 'Cobro de pedido', 'Pago total aprobado pedido PED-2026-005 (CV-2026-005)', 127.60, '2026-11-24 17:10:00', 5, NULL, 1),
('Egreso', 'Otro', 'Compra de tarjetas kraft para dedicatorias gratuitas e insumos menores', 45.00, '2026-11-21 18:00:00', NULL, NULL, 1);

-- 2.15 Bitácora de operaciones críticas (Auditoría)
INSERT INTO bitacora_operacion (tipo_operacion, detalle, fecha_hora, id_usuario) VALUES
('Gestión de usuario', 'Se desactivó la cuenta del ex-repartidor inactivo@amore.bo conservando su historial', '2026-11-05 09:15:00', 1),
('Cambio de precio', 'Actualización de precio AMR-001 Box Rosas Eternas de Bs 180.00 a Bs 185.00', '2026-11-10 11:00:00', 1),
('Recepción de material', 'Confirmación de recepción MAT-2026-001 por Bs 380.00 y asiento de egreso', '2026-11-12 16:00:00', 1),
('Verificación de pago', 'Aprobación de comprobante CV-2026-001 por Bs 181.50 para PED-2026-001', '2026-11-18 10:00:00', 1),
('Verificación de pago', 'Aprobación de comprobante CV-2026-002 por Bs 276.50 para PED-2026-002', '2026-11-20 12:05:00', 1),
('Cambio de estado', 'Entrega registrada con éxito por repartidor Diego en PED-2026-002', '2026-11-22 15:40:00', 7),
('Verificación de pago', 'Aprobación de anticipo Bs 120.00 (CV-2026-003) para PED-2026-003', '2026-11-23 16:25:00', 1),
('Verificación de pago', 'Aprobación de pago Bs 243.00 (CV-2026-004) para PED-2026-004', '2026-11-24 10:50:00', 1);

-- =============================================================================
-- 3. CONSULTAS SQL DE EJEMPLO (VARIABLES Y OPERACIONES MÁS USADAS)
-- =============================================================================

-- Variable de ejemplo para filtrar un rango de fechas en reportes:
SET @fecha_inicio = '2026-11-01';
SET @fecha_fin    = '2026-11-30';

-- Consulta A: Balance Financiero (Ingresos, Egresos y Ganancia Real del período)
SELECT
    SUM(CASE WHEN tipo = 'Ingreso' THEN monto ELSE 0 END) AS total_ingresos_bs,
    SUM(CASE WHEN tipo = 'Egreso'  THEN monto ELSE 0 END) AS total_egresos_bs,
    SUM(CASE WHEN tipo = 'Ingreso' THEN monto ELSE -monto END) AS ganancia_neta_bs
FROM movimiento_contable
WHERE DATE(fecha_movimiento) BETWEEN @fecha_inicio AND @fecha_fin;

-- Consulta B: Ranking de Productos Más Vendidos (CU24)
SELECT p.codigo, p.nombre, c.nombre AS categoria, SUM(dp.cantidad) AS unidades_vendidas, SUM(dp.subtotal_item) AS monto_generado_bs
FROM detalle_pedido dp
INNER JOIN producto p ON dp.id_producto = p.id_producto
INNER JOIN categoria c ON p.id_categoria = c.id_categoria
INNER JOIN pedido ped ON dp.id_pedido = ped.id_pedido
WHERE ped.estado NOT IN ('Cancelado', 'Anulado')
GROUP BY p.id_producto, p.codigo, p.nombre, c.nombre
ORDER BY unidades_vendidas DESC, monto_generado_bs DESC;
