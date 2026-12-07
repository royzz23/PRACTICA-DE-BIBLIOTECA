<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Config/database.php';

$db = Database::connect();
$db->exec(<<<'SQL'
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
) ENGINE=InnoDB
SQL);

echo "Tabla notificaciones lista en la base configurada.\n";
