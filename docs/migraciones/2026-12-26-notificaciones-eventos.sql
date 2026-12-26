-- Avisos de la campanita sobre eventos: al administrador cuando se sube uno, y
-- a quien lo subió y a quien coordina la pastoral cuando se autoriza y cuando
-- se publica (modules/eventos/NotificacionModel.php).
--
-- Aplicar en phpMyAdmin antes de subir el código.

CREATE TABLE IF NOT EXISTS notificaciones (
    id          INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    usuario_id  INT UNSIGNED     NOT NULL,
    tipo        ENUM('nuevo','revision','autorizado','publicado') NOT NULL,
    -- NULL cuando el aviso resume varios eventos de una sola vez.
    evento_id   INT UNSIGNED     NULL,
    pastoral_id TINYINT UNSIGNED NULL,
    titulo      VARCHAR(200)     NOT NULL,
    detalle     VARCHAR(300)     NOT NULL,
    leida_at    DATETIME         NULL,
    created_at  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_not_usuario (usuario_id, leida_at),
    CONSTRAINT fk_not_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_not_evento  FOREIGN KEY (evento_id)  REFERENCES eventos(id)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
