-- ====================================================
-- WinderChat Database - Versión 2.0 COMPLETA
-- ====================================================
CREATE DATABASE IF NOT EXISTS winderchat_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE winderchat_db;

-- 1. Tabla de Usuarios
CREATE TABLE IF NOT EXISTS usuarios (
    id VARCHAR(50) PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    password VARCHAR(255) NOT NULL,
    grado VARCHAR(50) NOT NULL,
    seccion VARCHAR(10) NOT NULL,
    clave INT NOT NULL,
    especialidad VARCHAR(100) NOT NULL,
    avatar_color VARCHAR(30) DEFAULT '#0d6efd',
    estado VARCHAR(300) DEFAULT '¡Estudiando y usando WinderChat!',
    foto_perfil VARCHAR(255) DEFAULT NULL,
    en_linea TINYINT(1) DEFAULT 0,
    ultimo_acceso TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. Tabla de Amistades
CREATE TABLE IF NOT EXISTS amigos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id VARCHAR(50) NOT NULL,
    amigo_id VARCHAR(50) NOT NULL,
    estado ENUM('pendiente','aceptado') DEFAULT 'aceptado',
    fecha_amistad TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (amigo_id) REFERENCES usuarios(id) ON DELETE CASCADE ON UPDATE CASCADE,
    UNIQUE KEY Columns_Unicas (usuario_id, amigo_id)
) ENGINE=InnoDB;

-- 3. Tabla de Mensajes del Chat (texto, archivos, audio)
CREATE TABLE IF NOT EXISTS mensajes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    remitente_id VARCHAR(50) NOT NULL,
    destinatario_id VARCHAR(50) NOT NULL,
    mensaje TEXT NULL,
    archivo VARCHAR(255) DEFAULT NULL,
    nombre_original_archivo VARCHAR(255) DEFAULT NULL,
    tipo_archivo ENUM('zip','imagen','audio','video','otro') DEFAULT NULL,
    eliminado TINYINT(1) DEFAULT 0,
    fecha_envio TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (remitente_id) REFERENCES usuarios(id) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (destinatario_id) REFERENCES usuarios(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 4. Tabla de Publicaciones (Muro)
CREATE TABLE IF NOT EXISTS publicaciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id VARCHAR(50) NOT NULL,
    contenido LONGTEXT NOT NULL,
    imagen VARCHAR(255) DEFAULT NULL,
    video VARCHAR(255) DEFAULT NULL,
    audio_pub VARCHAR(255) DEFAULT NULL,
    editado TINYINT(1) DEFAULT 0,
    fecha_editado TIMESTAMP NULL,
    eliminado TINYINT(1) DEFAULT 0,
    fecha_post TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 5. Tabla de Reacciones (evita doble reacción)
CREATE TABLE IF NOT EXISTS reacciones_post (
    id INT AUTO_INCREMENT PRIMARY KEY,
    publicacion_id INT NOT NULL,
    usuario_id VARCHAR(50) NOT NULL,
    tipo ENUM('like','corazon') NOT NULL,
    fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY una_reaccion (publicacion_id, usuario_id, tipo),
    FOREIGN KEY (publicacion_id) REFERENCES publicaciones(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 6. Tabla de Comentarios
CREATE TABLE IF NOT EXISTS comentarios_post (
    id INT AUTO_INCREMENT PRIMARY KEY,
    publicacion_id INT NOT NULL,
    usuario_id VARCHAR(50) NOT NULL,
    comentario TEXT NOT NULL,
    eliminado TINYINT(1) DEFAULT 0,
    fecha_comentario TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (publicacion_id) REFERENCES publicaciones(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 7. Tabla de Grabaciones de Llamada/Audio
CREATE TABLE IF NOT EXISTS grabaciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id VARCHAR(50) NOT NULL,
    participante_id VARCHAR(50) DEFAULT NULL,
    tipo ENUM('audio','video_llamada','audio_publicacion') NOT NULL,
    archivo VARCHAR(255) NOT NULL,
    duracion_segundos INT DEFAULT 0,
    fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 8. Tabla de Notificaciones
CREATE TABLE IF NOT EXISTS notificaciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_destino VARCHAR(50) NOT NULL,
    usuario_origen VARCHAR(50) NOT NULL,
    tipo VARCHAR(50) NOT NULL,
    mensaje VARCHAR(300) NOT NULL,
    leido TINYINT(1) DEFAULT 0,
    referencia_id INT DEFAULT NULL,
    fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_destino) REFERENCES usuarios(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 9. Registro de WinderBot (asistente IA)
INSERT INTO usuarios (id, nombre, password, grado, seccion, clave, especialidad, avatar_color, estado) VALUES 
('winderbot', 'Winder IA 🤖', 'no_pass', 'Sistema', 'A', 0, 'Asistente Virtual', '#00a884', '¡Hola! Soy Winder, tu asistente de IA. ¿En qué puedo ayudarte hoy?')
ON DUPLICATE KEY UPDATE nombre = 'Winder IA 🤖';
