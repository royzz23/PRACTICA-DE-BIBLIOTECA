-- Base principal de Roy Ordoñez: préstamos de biblioteca
-- Ejecutar este archivo en una instalación limpia de MySQL 8+.

CREATE DATABASE IF NOT EXISTS biblioteca_roy_ordonez
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE biblioteca_roy_ordonez;

CREATE TABLE IF NOT EXISTS socios (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(30) NOT NULL UNIQUE,
  nombres VARCHAR(120) NOT NULL,
  apellidos VARCHAR(120) NOT NULL,
  correo VARCHAR(160) NOT NULL UNIQUE,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS usuarios (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  socio_id BIGINT UNSIGNED NULL,
  nombre VARCHAR(120) NOT NULL,
  correo VARCHAR(160) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  rol ENUM('cliente','admin') NOT NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_usuarios_socio FOREIGN KEY (socio_id) REFERENCES socios(id)
) ENGINE=InnoDB;
-- Migra cuentas de la versión anterior a los nuevos roles.
ALTER TABLE usuarios MODIFY rol ENUM('socio','bibliotecario','cliente','admin') NOT NULL;
UPDATE usuarios SET rol='admin' WHERE rol='bibliotecario';
UPDATE usuarios SET rol='cliente' WHERE rol='socio';
ALTER TABLE usuarios MODIFY rol ENUM('cliente','admin') NOT NULL;

CREATE TABLE IF NOT EXISTS libros (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(30) NOT NULL UNIQUE,
  titulo VARCHAR(180) NOT NULL,
  autor VARCHAR(160) NOT NULL,
  editorial VARCHAR(120) NULL,
  anio SMALLINT UNSIGNED NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ejemplares (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  libro_id BIGINT UNSIGNED NOT NULL,
  codigo VARCHAR(30) NOT NULL UNIQUE,
  estado ENUM('disponible','prestado','mantenimiento') NOT NULL DEFAULT 'disponible',
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_ejemplares_libro FOREIGN KEY (libro_id) REFERENCES libros(id),
  INDEX idx_ejemplares_estado (estado),
  INDEX idx_ejemplares_libro (libro_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS prestamos (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  socio_id BIGINT UNSIGNED NOT NULL,
  ejemplar_id BIGINT UNSIGNED NOT NULL,
  fecha_entrega DATE NOT NULL,
  fecha_vencimiento DATE NOT NULL,
  fecha_devolucion DATE NULL,
  estado ENUM('activo','devuelto') NOT NULL DEFAULT 'activo',
  registrado_por BIGINT UNSIGNED NOT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_prestamos_socio FOREIGN KEY (socio_id) REFERENCES socios(id),
  CONSTRAINT fk_prestamos_ejemplar FOREIGN KEY (ejemplar_id) REFERENCES ejemplares(id),
  CONSTRAINT fk_prestamos_usuario FOREIGN KEY (registrado_por) REFERENCES usuarios(id),
  INDEX idx_prestamos_socio_estado (socio_id, estado),
  INDEX idx_prestamos_ejemplar_estado (ejemplar_id, estado)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS movimientos (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  prestamo_id BIGINT UNSIGNED NOT NULL,
  usuario_id BIGINT UNSIGNED NOT NULL,
  tipo ENUM('prestamo','devolucion') NOT NULL,
  detalle VARCHAR(255) NULL,
  fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_movimientos_prestamo FOREIGN KEY (prestamo_id) REFERENCES prestamos(id),
  CONSTRAINT fk_movimientos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
  INDEX idx_movimientos_prestamo (prestamo_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notificaciones (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id BIGINT UNSIGNED NOT NULL,
  prestamo_id BIGINT UNSIGNED NULL,
  titulo VARCHAR(120) NOT NULL,
  mensaje VARCHAR(500) NOT NULL,
  leida TINYINT(1) NOT NULL DEFAULT 0,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_notificaciones_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  CONSTRAINT fk_notificaciones_prestamo FOREIGN KEY (prestamo_id) REFERENCES prestamos(id) ON DELETE SET NULL,
  INDEX idx_notificaciones_usuario_fecha (usuario_id, creado_en),
  INDEX idx_notificaciones_usuario_leida (usuario_id, leida)
) ENGINE=InnoDB;

INSERT IGNORE INTO socios (codigo,nombres,apellidos,correo) VALUES
('SOC-001','Ana María','Quispe Flores','ana.quispe@demo.test'),
('SOC-002','Luis Alberto','Mamani Rojas','luis.mamani@demo.test');

INSERT IGNORE INTO libros (codigo,titulo,autor,editorial,anio) VALUES
('LIBRO-001','Cien años de soledad','Gabriel García Márquez','Sudamericana',1967),
('LIBRO-002','La ciudad y los perros','Mario Vargas Llosa','Seix Barral',1963),
('LIBRO-003','El principito','Antoine de Saint-Exupéry','Reynal & Hitchcock',1943);

INSERT IGNORE INTO ejemplares (libro_id,codigo,estado)
SELECT id,'LIB-001','disponible' FROM libros WHERE codigo='LIBRO-001';
INSERT IGNORE INTO ejemplares (libro_id,codigo,estado)
SELECT id,'LIB-002','disponible' FROM libros WHERE codigo='LIBRO-001';
INSERT IGNORE INTO ejemplares (libro_id,codigo,estado)
SELECT id,'LIB-003','disponible' FROM libros WHERE codigo='LIBRO-002';
INSERT IGNORE INTO ejemplares (libro_id,codigo,estado)
SELECT id,'LIB-004','disponible' FROM libros WHERE codigo='LIBRO-003';



