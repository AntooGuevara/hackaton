-- 1. creacion de la database
CREATE DATABASE IF NOT EXISTS inventario_entrega CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- base de datos recien entregada
USE inventario_entrega;

-- 2. TABLA: carritos (Gestiona el estado del activo físico)
CREATE TABLE IF NOT EXISTS carritos (
    carrito_id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL,
    estado ENUM('Limpio', 'Sucio', 'Dañado', 'Lleno', 'Entregado') NOT NULL DEFAULT 'Limpio',
    ubicacion VARCHAR(100),
    ultima_actualizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- 3. TABLA: pedidos (Representa la solicitud del QR escaneado)
-- Aquí se registrarán los datos que vienen del QR (ej: PEDIDO_XYZ_12345)
CREATE TABLE IF NOT EXISTS pedidos (
    pedido_id INT AUTO_INCREMENT PRIMARY KEY,
    codigo_qr VARCHAR(100) UNIQUE NOT NULL, -- El código QR que escaneas (PEDIDO_XYZ_12345)
    fecha_solicitud DATETIME DEFAULT CURRENT_TIMESTAMP,
    carrito_asignado_id INT, -- Referencia al carrito que lleva este pedido
    estado_pedido ENUM('Faltantes', 'En_Vuelo', 'Lleno', 'Entregado') NOT NULL DEFAULT 'Faltantes',

    FOREIGN KEY (carrito_asignado_id) REFERENCES carritos(carrito_id)
);

-- 4. TABLA: detalle_pedido (Los productos específicos que faltan y se deben enviar)
CREATE TABLE IF NOT EXISTS detalle_pedido (
    detalle_id INT AUTO_INCREMENT PRIMARY KEY,
    pedido_id INT NOT NULL,
    producto_nombre VARCHAR(255) NOT NULL,
    cantidad INT NOT NULL,
    origen VARCHAR(50) DEFAULT 'Avion', -- Indica que viene de la remesa especial
    
    FOREIGN KEY (pedido_id) REFERENCES pedidos(pedido_id)
);

-- 5. DATOS DE INSERCIÓN INICIAL (Opcional, para poblar la DB)
-- Inserción de carritos
INSERT INTO carritos (nombre, estado, ubicacion) VALUES 
('Carrito Alpha', 'Limpio', 'Almacén 1'),
('Carrito Beta', 'Dañado', 'Mantenimiento'),
('Carrito Gamma', 'Sucio', 'Zona de lavado');

-- Inserción de un pedido simulado (simulando que se detectaron los faltantes)
INSERT INTO pedidos (codigo_qr, estado_pedido) VALUES 
('PEDIDO_XYZ_12345', 'Faltantes'), -- Este QR será escaneado en el ejemplo de PHP
('PEDIDO_ABC_67890', 'Faltantes');

-- Inserción de los productos que faltan para esos pedidos
-- Faltantes para PEDIDO_XYZ_12345
INSERT INTO detalle_pedido (pedido_id, producto_nombre, cantidad) VALUES 
(1, 'Lápices', 50),
(1, 'Resmas de papel', 10);

-- Faltantes para PEDIDO_ABC_67890
INSERT INTO detalle_pedido (pedido_id, producto_nombre, cantidad) VALUES 
(2, 'Cartuchos de tinta', 2);