<?php
include 'conexion.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php"); exit();
}

$mi_id = $conn->real_escape_string($_SESSION['user_id']);
$conn->query("UPDATE usuarios SET en_linea = 1, ultimo_acceso = NOW() WHERE id = '$mi_id'");

$status_msg = "";

// ===================== ACCIONES POST =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // --- CREAR PUBLICACIÓN ---
    if ($action === 'crear_post') {
        $contenido = $conn->real_escape_string($_POST['contenido_post'] ?? '');
        $nombre_imagen = null; $nombre_video = null; $nombre_audio_pub = null;
        $ruta = 'uploads/';

        if (isset($_FILES['imagen_post']) && $_FILES['imagen_post']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['imagen_post']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png','gif','webp'];
            if (in_array($ext, $allowed)) {
                $nombre_imagen = time().'_'.rand(100,999).'.'.$ext;
                move_uploaded_file($_FILES['imagen_post']['tmp_name'], $ruta.$nombre_imagen);
            }
        }
        if (isset($_FILES['video_post']) && $_FILES['video_post']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['video_post']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['mp4','webm','ogg'])) {
                $nombre_video = time().'_'.rand(100,999).'.'.$ext;
                move_uploaded_file($_FILES['video_post']['tmp_name'], $ruta.$nombre_video);
            }
        }
        if (isset($_FILES['audio_pub_post']) && $_FILES['audio_pub_post']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['audio_pub_post']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['mp3','wav','ogg','webm'])) {
                $nombre_audio_pub = time().'_'.rand(100,999).'.'.$ext;
                move_uploaded_file($_FILES['audio_pub_post']['tmp_name'], $ruta.$nombre_audio_pub);
            }
        }
        if (!empty($contenido) || $nombre_imagen || $nombre_video || $nombre_audio_pub) {
            $conn->query("INSERT INTO publicaciones (usuario_id, contenido, imagen, video, audio_pub) VALUES ('$mi_id', '$contenido', ".($nombre_imagen?"'$nombre_imagen'":'NULL').", ".($nombre_video?"'$nombre_video'":'NULL').", ".($nombre_audio_pub?"'$nombre_audio_pub'":'NULL').")");
        }
    }

    // --- EDITAR PUBLICACIÓN ---
    if ($action === 'editar_post') {
        $post_id = intval($_POST['post_id']);
        $nuevo_contenido = $conn->real_escape_string($_POST['nuevo_contenido']);
        $conn->query("UPDATE publicaciones SET contenido='$nuevo_contenido', editado=1, fecha_editado=NOW() WHERE id=$post_id AND usuario_id='$mi_id'");
    }

    // --- ELIMINAR PUBLICACIÓN ---
    if ($action === 'eliminar_post') {
        $post_id = intval($_POST['post_id']);
        $conn->query("UPDATE publicaciones SET eliminado=1 WHERE id=$post_id AND usuario_id='$mi_id'");
    }

    // --- REACCIONAR (toggle único por usuario) ---
    if ($action === 'reaccionar') {
        $post_id = intval($_POST['post_id']);
        $tipo = $conn->real_escape_string($_POST['tipo_reaccion']);
        $check = $conn->query("SELECT id FROM reacciones_post WHERE publicacion_id=$post_id AND usuario_id='$mi_id' AND tipo='$tipo'");
        if ($check->num_rows > 0) {
            $conn->query("DELETE FROM reacciones_post WHERE publicacion_id=$post_id AND usuario_id='$mi_id' AND tipo='$tipo'");
        } else {
            $conn->query("INSERT INTO reacciones_post (publicacion_id, usuario_id, tipo) VALUES ($post_id, '$mi_id', '$tipo')");
        }
    }

    // --- COMENTAR ---
    if ($action === 'crear_comentario') {
        $post_id = intval($_POST['post_id']);
        $comentario = $conn->real_escape_string($_POST['txt_comentario']);
        if (!empty($comentario)) {
            $conn->query("INSERT INTO comentarios_post (publicacion_id, usuario_id, comentario) VALUES ($post_id, '$mi_id', '$comentario')");
            // Notificar al autor del post
            $autor = $conn->query("SELECT usuario_id FROM publicaciones WHERE id=$post_id")->fetch_assoc();
            if ($autor && $autor['usuario_id'] !== $mi_id) {
                $notif_msg = $conn->real_escape_string("comentó en tu publicación");
                $conn->query("INSERT INTO notificaciones (usuario_destino, usuario_origen, tipo, mensaje, referencia_id) VALUES ('{$autor['usuario_id']}', '$mi_id', 'comentario', '$notif_msg', $post_id)");
            }
        }
    }

    // --- ELIMINAR COMENTARIO ---
    if ($action === 'eliminar_comentario') {
        $com_id = intval($_POST['comentario_id']);
        $conn->query("UPDATE comentarios_post SET eliminado=1 WHERE id=$com_id AND usuario_id='$mi_id'");
    }

    // --- AGREGAR AMIGO ---
    if ($action === 'agregar_amigo') {
        $id_buscar = trim($conn->real_escape_string($_POST['id_amigo']));
        $busqueda = $conn->query("SELECT id FROM usuarios WHERE id='$id_buscar' AND id!='$mi_id' AND id!='winderbot'");
        if ($busqueda && $busqueda->num_rows === 1) {
            $check = $conn->query("SELECT id FROM amigos WHERE usuario_id='$mi_id' AND amigo_id='$id_buscar'");
            if ($check->num_rows === 0) {
                $conn->query("INSERT INTO amigos (usuario_id, amigo_id) VALUES ('$mi_id', '$id_buscar')");
                $conn->query("INSERT INTO amigos (usuario_id, amigo_id) VALUES ('$id_buscar', '$mi_id')");
                $notif_msg = $conn->real_escape_string("te ha agregado como amigo");
                $conn->query("INSERT INTO notificaciones (usuario_destino, usuario_origen, tipo, mensaje) VALUES ('$id_buscar', '$mi_id', 'amistad', '$notif_msg')");
                $status_msg = "<div class='wc-alert success'><i class='bi bi-person-check-fill'></i> ¡Amigo agregado exitosamente!</div>";
            } else {
                $status_msg = "<div class='wc-alert warning'><i class='bi bi-info-circle'></i> Ya tienes a ese amigo agregado.</div>";
            }
        } else {
            $status_msg = "<div class='wc-alert danger'><i class='bi bi-x-circle'></i> El ID de usuario no existe.</div>";
        }
    }

    // --- ACTUALIZAR ESTADO/PERFIL ---
    if ($action === 'actualizar_estado') {
        $nuevo_estado = $conn->real_escape_string(substr($_POST['nuevo_estado'], 0, 300));
        $conn->query("UPDATE usuarios SET estado='$nuevo_estado' WHERE id='$mi_id'");
    }

    // --- MARCAR NOTIFICACIONES LEÍDAS ---
    if ($action === 'marcar_notif') {
        $conn->query("UPDATE notificaciones SET leido=1 WHERE usuario_destino='$mi_id'");
    }

    $_SESSION['status_msg'] = $status_msg;
    $tab = $_POST['current_tab'] ?? 'muro';
    $chat_con = $_GET['chat_con'] ?? '';
    header("Location: index.php?tab=$tab&chat_con=$chat_con");
    exit();
}

if (isset($_SESSION['status_msg'])) {
    $status_msg = $_SESSION['status_msg'];
    unset($_SESSION['status_msg']);
}

// =================== DATOS DE PÁGINA ===================
$mi_perfil = $conn->query("SELECT * FROM usuarios WHERE id='$mi_id'")->fetch_assoc();
$active_tab = $_GET['tab'] ?? 'muro';
$chat_con_id = isset($_GET['chat_con']) ? $conn->real_escape_string($_GET['chat_con']) : '';

$amigos_query = "SELECT id, nombre, avatar_color, estado, en_linea FROM usuarios WHERE id='winderbot'
                 UNION
                 SELECT u.id, u.nombre, u.avatar_color, u.estado, u.en_linea 
                 FROM usuarios u JOIN amigos a ON u.id = a.amigo_id WHERE a.usuario_id='$mi_id'
                 ORDER BY en_linea DESC, nombre ASC";
$usuarios_lista = $conn->query($amigos_query);

$chat_actual = null;
if (!empty($chat_con_id)) {
    $chat_actual = $conn->query("SELECT id, nombre, avatar_color, estado, en_linea FROM usuarios WHERE id='$chat_con_id'")->fetch_assoc();
}

// Notificaciones no leídas
$notif_count = $conn->query("SELECT COUNT(*) as c FROM notificaciones WHERE usuario_destino='$mi_id' AND leido=0")->fetch_assoc()['c'];

// Conteo de amigos
$amigos_count = $conn->query("SELECT COUNT(*) as c FROM amigos WHERE usuario_id='$mi_id'")->fetch_assoc()['c'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WinderChat — Campus</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500;600;700&family=Syne:wght@700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #6c47ff;
            --primary-dark: #4f2fde;
            --accent: #00e5a0;
            --bg: #0d0d1a;
            --surface: #161628;
            --surface2: #1e1e38;
            --surface3: #252540;
            --text: #e8e8f5;
            --text2: #a0a0c0;
            --muted: #5a5a7d;
            --border: #2a2a4a;
            --green: #00e5a0;
            --red: #ff4f6a;
            --yellow: #ffb347;
            --blue: #47b3ff;
            --sidebar-w: 300px;
            --navbar-h: 64px;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background: var(--bg);
            font-family: 'Space Grotesk', sans-serif;
            color: var(--text);
            height: 100vh;
            overflow: hidden;
        }
        /* ===== NAVBAR ===== */
        .navbar-wc {
            position: fixed; top: 0; left: 0; right: 0; z-index: 999;
            height: var(--navbar-h);
            background: rgba(22,22,40,0.95);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--border);
            display: flex; align-items: center;
            padding: 0 20px; gap: 16px;
        }
        .nav-brand {
            font-family: 'Syne', sans-serif;
            font-size: 1.5rem; font-weight: 800;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            -webkit-background-clip: text; -webkit-text-fill-color: transparent;
            white-space: nowrap;
        }
        .nav-id-badge {
            background: var(--surface3); border: 1px solid var(--border);
            padding: 4px 10px; border-radius: 20px;
            font-size: 0.78rem; color: var(--text2); white-space: nowrap;
        }
        .nav-spacer { flex: 1; }
        .nav-tabs-main {
            display: flex; gap: 4px;
            background: var(--surface3); padding: 4px; border-radius: 12px;
        }
        .nav-tab-btn {
            padding: 8px 16px; border: none; border-radius: 9px;
            background: transparent; color: var(--text2);
            font-family: 'Space Grotesk', sans-serif;
            font-size: 0.88rem; font-weight: 600;
            cursor: pointer; transition: all 0.2s;
            display: flex; align-items: center; gap: 6px; white-space: nowrap;
        }
        .nav-tab-btn.active {
            background: var(--primary); color: #fff;
            box-shadow: 0 4px 12px rgba(108,71,255,0.35);
        }
        .nav-tab-btn:hover:not(.active) { background: var(--surface2); color: var(--text); }
        .nav-actions { display: flex; align-items: center; gap: 8px; }
        .notif-btn {
            position: relative; width: 38px; height: 38px;
            background: var(--surface3); border: 1px solid var(--border);
            border-radius: 50%; display: flex; align-items: center; justify-content: center;
            cursor: pointer; transition: all 0.2s; color: var(--text2);
        }
        .notif-btn:hover { background: var(--surface2); color: var(--text); }
        .notif-badge {
            position: absolute; top: -2px; right: -2px;
            background: var(--red); color: #fff;
            font-size: 0.65rem; font-weight: 700;
            width: 18px; height: 18px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
        }
        .avatar-nav {
            width: 38px; height: 38px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            color: #fff; font-weight: 700; font-size: 0.9rem;
            cursor: pointer; transition: transform 0.2s;
            border: 2px solid transparent;
        }
        .avatar-nav:hover { transform: scale(1.08); border-color: var(--primary); }
        .btn-logout {
            padding: 8px 14px; background: transparent;
            border: 1px solid var(--border); border-radius: 10px;
            color: var(--text2); font-family: 'Space Grotesk', sans-serif;
            font-size: 0.82rem; cursor: pointer; transition: all 0.2s;
            display: flex; align-items: center; gap: 6px;
            text-decoration: none;
        }
        .btn-logout:hover { border-color: var(--red); color: var(--red); }

        /* ===== MAIN LAYOUT ===== */
        .main-layout {
            margin-top: var(--navbar-h);
            height: calc(100vh - var(--navbar-h));
            display: flex;
        }
        .tab-panel { display: none; width: 100%; height: 100%; }
        .tab-panel.active { display: flex; }

        /* ===== MURO ===== */
        .muro-layout {
            width: 100%; height: 100%;
            display: flex; gap: 0;
        }
        .muro-left-sidebar {
            width: 260px; min-width: 260px;
            height: 100%; overflow-y: auto;
            border-right: 1px solid var(--border);
            padding: 20px 16px;
            background: var(--surface);
        }
        .muro-center {
            flex: 1; height: 100%; overflow-y: auto;
            padding: 20px;
        }
        .muro-right-sidebar {
            width: 240px; min-width: 240px;
            height: 100%; overflow-y: auto;
            border-left: 1px solid var(--border);
            padding: 20px 16px;
            background: var(--surface);
        }

        /* ===== CARDS ===== */
        .wc-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 14px; padding: 18px;
            margin-bottom: 14px;
        }
        .wc-card-header {
            font-size: 0.75rem; font-weight: 700;
            text-transform: uppercase; letter-spacing: 0.6px;
            color: var(--muted); margin-bottom: 12px;
            display: flex; align-items: center; gap: 6px;
        }

        /* ===== PERFIL LATERAL ===== */
        .profile-mini {
            display: flex; flex-direction: column; align-items: center;
            padding: 20px 10px; text-align: center;
            background: var(--surface2); border-radius: 14px;
            border: 1px solid var(--border); margin-bottom: 14px;
        }
        .avatar-big {
            width: 64px; height: 64px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            color: #fff; font-weight: 800; font-size: 1.4rem;
            cursor: pointer; transition: all 0.2s;
            border: 3px solid var(--border); margin-bottom: 10px;
        }
        .avatar-big:hover { border-color: var(--primary); transform: scale(1.05); }
        .profile-name { font-size: 0.95rem; font-weight: 700; margin-bottom: 2px; }
        .profile-id { font-size: 0.75rem; color: var(--text2); margin-bottom: 6px; }
        .profile-estado { font-size: 0.8rem; color: var(--text2); font-style: italic; line-height: 1.3; }
        .profile-stats { display: flex; gap: 12px; margin-top: 12px; }
        .stat-item { text-align: center; }
        .stat-num { font-size: 1rem; font-weight: 700; color: var(--text); }
        .stat-label { font-size: 0.7rem; color: var(--muted); }

        /* ===== PUBLICAR ===== */
        .create-post-box {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 14px; padding: 16px;
            margin-bottom: 16px;
        }
        .create-post-top {
            display: flex; align-items: flex-start; gap: 10px; margin-bottom: 12px;
        }
        .post-textarea {
            width: 100%; background: var(--surface2);
            border: 1px solid var(--border); border-radius: 10px;
            padding: 12px; color: var(--text);
            font-family: 'Space Grotesk', sans-serif;
            font-size: 0.92rem; resize: none; outline: none;
            transition: border-color 0.2s; min-height: 80px;
        }
        .post-textarea:focus { border-color: var(--primary); }
        .post-textarea::placeholder { color: var(--muted); }
        .post-actions-bar {
            display: flex; align-items: center; gap: 8px;
            padding-top: 10px; border-top: 1px solid var(--border);
        }
        .post-action-btn {
            display: flex; align-items: center; gap: 5px;
            padding: 7px 12px; border-radius: 8px;
            background: transparent; border: 1px solid var(--border);
            color: var(--text2); font-family: 'Space Grotesk', sans-serif;
            font-size: 0.82rem; cursor: pointer; transition: all 0.2s;
        }
        .post-action-btn:hover { background: var(--surface2); color: var(--text); }
        .post-action-btn input[type=file] { display: none; }
        .post-submit-btn {
            margin-left: auto; padding: 9px 20px;
            background: var(--primary); border: none; border-radius: 10px;
            color: #fff; font-family: 'Space Grotesk', sans-serif;
            font-size: 0.88rem; font-weight: 700; cursor: pointer;
            transition: all 0.2s;
        }
        .post-submit-btn:hover { background: var(--primary-dark); }
        .file-preview {
            display: none; margin: 8px 0;
            background: var(--surface3); border-radius: 8px; padding: 8px 12px;
            font-size: 0.82rem; color: var(--text2);
            align-items: center; gap: 8px;
        }
        .file-preview.show { display: flex; }

        /* ===== POST CARD ===== */
        .post-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 14px;
            margin-bottom: 14px; overflow: hidden;
            transition: border-color 0.2s;
        }
        .post-card:hover { border-color: rgba(108,71,255,0.3); }
        .post-header {
            padding: 14px 16px 10px;
            display: flex; align-items: center; justify-content: space-between;
        }
        .post-author { display: flex; align-items: center; gap: 10px; }
        .avatar-sm {
            width: 38px; height: 38px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            color: #fff; font-weight: 700; font-size: 0.85rem; flex-shrink: 0;
        }
        .post-author-info h6 { font-size: 0.9rem; font-weight: 700; margin: 0; }
        .post-author-info span { font-size: 0.75rem; color: var(--text2); }
        .post-menu-btn {
            background: none; border: none; color: var(--muted);
            cursor: pointer; padding: 4px 8px; border-radius: 6px;
            transition: all 0.2s; font-size: 1rem;
        }
        .post-menu-btn:hover { background: var(--surface2); color: var(--text); }
        .post-content {
            padding: 0 16px 12px;
            font-size: 0.92rem; line-height: 1.6; color: var(--text);
            white-space: pre-wrap; word-break: break-word;
        }
        .post-media {
            width: 100%; max-height: 420px; object-fit: cover;
            display: block; background: var(--surface3);
        }
        .post-reactions {
            padding: 8px 16px;
            display: flex; align-items: center; gap: 4px;
            border-top: 1px solid var(--border);
        }
        .react-btn {
            display: flex; align-items: center; gap: 5px;
            padding: 7px 14px; border-radius: 8px;
            background: none; border: 1px solid var(--border);
            color: var(--text2); font-family: 'Space Grotesk', sans-serif;
            font-size: 0.85rem; font-weight: 600; cursor: pointer;
            transition: all 0.2s;
        }
        .react-btn:hover { background: var(--surface2); }
        .react-btn.liked { background: rgba(108,71,255,0.1); border-color: var(--primary); color: var(--primary); }
        .react-btn.hearted { background: rgba(255,79,106,0.1); border-color: var(--red); color: var(--red); }
        .react-count { font-weight: 700; }
        .comment-toggle-btn {
            margin-left: auto; padding: 7px 12px;
            background: none; border: 1px solid var(--border);
            border-radius: 8px; color: var(--text2);
            font-family: 'Space Grotesk', sans-serif;
            font-size: 0.82rem; cursor: pointer; transition: all 0.2s;
            display: flex; align-items: center; gap: 5px;
        }
        .comment-toggle-btn:hover { background: var(--surface2); }
        .comments-section {
            border-top: 1px solid var(--border);
            padding: 12px 16px;
            background: var(--surface2);
            display: none;
        }
        .comments-section.open { display: block; }
        .comment-item {
            display: flex; align-items: flex-start; gap: 8px;
            margin-bottom: 10px;
        }
        .comment-bubble {
            background: var(--surface3); border-radius: 10px;
            padding: 8px 12px; flex: 1;
            font-size: 0.84rem;
        }
        .comment-author { font-weight: 700; color: var(--primary); font-size: 0.8rem; margin-bottom: 2px; }
        .comment-text { color: var(--text); line-height: 1.4; }
        .comment-input-row {
            display: flex; gap: 8px; margin-top: 8px;
        }
        .comment-input {
            flex: 1; background: var(--surface3); border: 1px solid var(--border);
            border-radius: 20px; padding: 8px 14px;
            color: var(--text); font-family: 'Space Grotesk', sans-serif;
            font-size: 0.85rem; outline: none; transition: border-color 0.2s;
        }
        .comment-input:focus { border-color: var(--primary); }
        .comment-send-btn {
            width: 36px; height: 36px; border-radius: 50%;
            background: var(--primary); border: none; color: #fff;
            cursor: pointer; transition: all 0.2s; flex-shrink: 0;
            display: flex; align-items: center; justify-content: center;
        }
        .comment-send-btn:hover { background: var(--primary-dark); }
        .edited-badge { font-size: 0.72rem; color: var(--muted); font-style: italic; }

        /* ===== CHAT LAYOUT ===== */
        .chat-layout {
            width: 100%; height: 100%; display: flex;
        }
        .chat-sidebar {
            width: var(--sidebar-w); min-width: var(--sidebar-w);
            height: 100%; border-right: 1px solid var(--border);
            display: flex; flex-direction: column;
            background: var(--surface);
        }
        .chat-sidebar-top {
            padding: 16px; border-bottom: 1px solid var(--border);
        }
        .chat-sidebar-title {
            font-size: 0.75rem; font-weight: 700;
            text-transform: uppercase; letter-spacing: 0.5px;
            color: var(--muted); margin-bottom: 10px;
        }
        .add-friend-row { display: flex; gap: 6px; }
        .input-sm {
            flex: 1; padding: 9px 12px;
            background: var(--surface2); border: 1px solid var(--border);
            border-radius: 9px; color: var(--text);
            font-family: 'Space Grotesk', sans-serif; font-size: 0.85rem;
            outline: none; transition: border-color 0.2s;
        }
        .input-sm:focus { border-color: var(--primary); }
        .btn-add {
            width: 36px; height: 36px; border-radius: 9px;
            background: var(--primary); border: none; color: #fff;
            cursor: pointer; transition: all 0.2s;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
        }
        .btn-add:hover { background: var(--primary-dark); }
        .chat-list { flex: 1; overflow-y: auto; padding: 8px; }
        .chat-item {
            display: flex; align-items: center; gap: 10px;
            padding: 10px 10px; border-radius: 10px;
            text-decoration: none; color: var(--text);
            transition: all 0.2s; margin-bottom: 2px;
        }
        .chat-item:hover { background: var(--surface2); }
        .chat-item.active { background: rgba(108,71,255,0.15); border: 1px solid rgba(108,71,255,0.3); }
        .chat-item-info { flex: 1; min-width: 0; }
        .chat-item-name { font-size: 0.88rem; font-weight: 600; margin: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .chat-item-sub { font-size: 0.72rem; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .online-dot {
            width: 9px; height: 9px; border-radius: 50%;
            background: var(--green); flex-shrink: 0;
            box-shadow: 0 0 6px var(--green);
        }
        .offline-dot { background: var(--muted); box-shadow: none; }

        /* ===== CHAT WINDOW ===== */
        .chat-window {
            flex: 1; display: flex; flex-direction: column; height: 100%;
        }
        .chat-header {
            padding: 12px 20px; border-bottom: 1px solid var(--border);
            display: flex; align-items: center; gap: 12px;
            background: var(--surface);
        }
        .chat-header-info { flex: 1; }
        .chat-header-name { font-weight: 700; font-size: 0.95rem; margin: 0; }
        .chat-header-status { font-size: 0.75rem; color: var(--text2); }
        .chat-header-actions { display: flex; gap: 8px; }
        .call-btn {
            width: 36px; height: 36px; border-radius: 9px;
            border: 1px solid var(--border); background: var(--surface2);
            color: var(--text2); cursor: pointer; transition: all 0.2s;
            display: flex; align-items: center; justify-content: center;
        }
        .call-btn:hover { border-color: var(--green); color: var(--green); background: rgba(0,229,160,0.08); }
        .chat-messages {
            flex: 1; overflow-y: auto; padding: 16px 20px;
            background: var(--bg);
        }
        .msg-row { display: flex; margin-bottom: 10px; }
        .msg-row.mine { justify-content: flex-end; }
        .msg-bubble {
            max-width: 65%; padding: 10px 14px;
            border-radius: 14px; font-size: 0.88rem; line-height: 1.5;
        }
        .msg-row.theirs .msg-bubble { background: var(--surface2); border-bottom-left-radius: 4px; }
        .msg-row.mine .msg-bubble { background: rgba(108,71,255,0.25); border: 1px solid rgba(108,71,255,0.3); border-bottom-right-radius: 4px; }
        .msg-sender { font-size: 0.72rem; font-weight: 700; color: var(--primary); margin-bottom: 4px; }
        .msg-time { font-size: 0.7rem; color: var(--muted); text-align: right; margin-top: 4px; }
        .msg-file {
            display: flex; align-items: center; gap: 10px;
            padding: 10px; background: var(--surface3);
            border-radius: 10px; margin-top: 6px; max-width: 260px;
        }
        .msg-file-icon { font-size: 1.6rem; flex-shrink: 0; }
        .msg-file-info { flex: 1; min-width: 0; }
        .msg-file-name { font-size: 0.82rem; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .msg-file-sub { font-size: 0.72rem; color: var(--muted); }
        .msg-dl-btn {
            width: 32px; height: 32px; border-radius: 50%;
            background: var(--primary); border: none; color: #fff;
            cursor: pointer; display: flex; align-items: center; justify-content: center;
            font-size: 0.85rem; text-decoration: none; flex-shrink: 0;
        }
        .msg-audio { width: 100%; max-width: 260px; margin-top: 6px; }
        .chat-input-area {
            padding: 12px 16px; border-top: 1px solid var(--border);
            background: var(--surface);
        }
        .chat-input-row {
            display: flex; gap: 8px; align-items: flex-end;
        }
        .chat-text-input {
            flex: 1; padding: 10px 14px;
            background: var(--surface2); border: 1px solid var(--border);
            border-radius: 12px; color: var(--text);
            font-family: 'Space Grotesk', sans-serif; font-size: 0.9rem;
            outline: none; resize: none; max-height: 100px;
            transition: border-color 0.2s;
        }
        .chat-text-input:focus { border-color: var(--primary); }
        .chat-action-btn {
            width: 40px; height: 40px; border-radius: 10px;
            background: var(--surface2); border: 1px solid var(--border);
            color: var(--text2); cursor: pointer; transition: all 0.2s;
            display: flex; align-items: center; justify-content: center;
            font-size: 1rem;
        }
        .chat-action-btn:hover { background: var(--surface3); color: var(--text); }
        .chat-send-btn {
            width: 40px; height: 40px; border-radius: 10px;
            background: var(--primary); border: none; color: #fff;
            cursor: pointer; transition: all 0.2s;
            display: flex; align-items: center; justify-content: center;
            font-size: 1rem;
        }
        .chat-send-btn:hover { background: var(--primary-dark); }
        .chat-extra-row {
            display: flex; gap: 6px; margin-top: 8px;
            align-items: center; flex-wrap: wrap;
        }
        .chat-extra-label { font-size: 0.75rem; color: var(--muted); display: flex; align-items: center; gap: 4px; }
        .record-btn {
            padding: 6px 12px; border-radius: 8px;
            background: transparent; border: 1px solid var(--border);
            color: var(--text2); font-family: 'Space Grotesk', sans-serif;
            font-size: 0.78rem; cursor: pointer; transition: all 0.2s;
            display: flex; align-items: center; gap: 5px;
        }
        .record-btn:hover { border-color: var(--red); color: var(--red); }
        .record-btn.recording { background: rgba(255,79,106,0.15); border-color: var(--red); color: var(--red); animation: pulse 1s infinite; }
        @keyframes pulse { 0%,100% { opacity: 1; } 50% { opacity: 0.5; } }
        .chat-empty {
            flex: 1; display: flex; align-items: center; justify-content: center;
            flex-direction: column; gap: 12px; color: var(--muted);
        }
        .chat-empty i { font-size: 3rem; opacity: 0.4; }
        .chat-empty p { font-size: 0.9rem; }

        /* ===== CALL MODAL ===== */
        .call-overlay {
            display: none; position: fixed; inset: 0;
            background: rgba(13,13,26,0.95); z-index: 9999;
            flex-direction: column; align-items: center; justify-content: center;
            gap: 20px;
        }
        .call-overlay.active { display: flex; }
        .call-avatar {
            width: 100px; height: 100px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 2.5rem; font-weight: 800; color: #fff;
            animation: callPulse 1.5s ease-in-out infinite;
            border: 3px solid var(--primary);
        }
        @keyframes callPulse {
            0% { box-shadow: 0 0 0 0 rgba(108,71,255,0.7); }
            70% { box-shadow: 0 0 0 20px rgba(108,71,255,0); }
            100% { box-shadow: 0 0 0 0 rgba(108,71,255,0); }
        }
        .call-name { font-size: 1.4rem; font-weight: 700; }
        .call-status { color: var(--text2); font-size: 0.9rem; }
        .call-actions { display: flex; gap: 20px; margin-top: 20px; }
        .call-end-btn {
            width: 60px; height: 60px; border-radius: 50%;
            background: var(--red); border: none; color: #fff;
            font-size: 1.4rem; cursor: pointer; transition: all 0.2s;
            display: flex; align-items: center; justify-content: center;
        }
        .call-end-btn:hover { transform: scale(1.1); }
        .video-container {
            display: none; width: 80vw; height: 50vh; max-width: 800px;
            border-radius: 16px; overflow: hidden; position: relative;
        }
        .video-container.show { display: block; }
        #localVideo {
            width: 160px; height: 120px;
            position: absolute; bottom: 12px; right: 12px;
            border-radius: 10px; z-index: 2; border: 2px solid var(--primary);
        }
        #remoteVideo { width: 100%; height: 100%; background: #000; }

        /* ===== WINDER BOT ===== */
        .bot-msg { background: rgba(0,229,160,0.08); border-left: 3px solid var(--accent); }

        /* ===== ALERTS ===== */
        .wc-alert {
            padding: 10px 14px; border-radius: 10px;
            font-size: 0.85rem; margin-bottom: 10px;
            display: flex; align-items: center; gap: 8px;
        }
        .wc-alert.success { background: rgba(0,229,160,0.1); border: 1px solid rgba(0,229,160,0.3); color: var(--accent); }
        .wc-alert.warning { background: rgba(255,179,71,0.1); border: 1px solid rgba(255,179,71,0.3); color: var(--yellow); }
        .wc-alert.danger { background: rgba(255,79,106,0.1); border: 1px solid rgba(255,79,106,0.3); color: var(--red); }

        /* ===== DROPDOWN MENU ===== */
        .dropdown-menu-wc {
            position: absolute; right: 0; top: 36px;
            background: var(--surface2); border: 1px solid var(--border);
            border-radius: 10px; padding: 4px;
            min-width: 160px; z-index: 10;
            box-shadow: 0 8px 24px rgba(0,0,0,0.4);
            display: none;
        }
        .dropdown-menu-wc.open { display: block; }
        .dropdown-item-wc {
            display: flex; align-items: center; gap: 8px;
            padding: 8px 12px; border-radius: 7px;
            font-size: 0.85rem; color: var(--text2); cursor: pointer;
            transition: all 0.2s; background: none; border: none; width: 100%;
            text-align: left; font-family: 'Space Grotesk', sans-serif;
        }
        .dropdown-item-wc:hover { background: var(--surface3); color: var(--text); }
        .dropdown-item-wc.danger:hover { color: var(--red); }
        .post-menu-wrap { position: relative; }

        /* ===== MODAL ===== */
        .modal-overlay {
            display: none; position: fixed; inset: 0;
            background: rgba(0,0,0,0.7); z-index: 5000;
            align-items: center; justify-content: center;
        }
        .modal-overlay.open { display: flex; }
        .modal-box {
            background: var(--surface); border: 1px solid var(--border);
            border-radius: 18px; padding: 28px;
            width: 90%; max-width: 480px;
            box-shadow: 0 24px 64px rgba(0,0,0,0.5);
        }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .modal-title { font-size: 1.05rem; font-weight: 700; }
        .modal-close { background: none; border: none; color: var(--muted); cursor: pointer; font-size: 1.2rem; }
        .modal-close:hover { color: var(--text); }
        .modal-body { margin-bottom: 20px; }
        .modal-footer { display: flex; gap: 8px; justify-content: flex-end; }
        .btn-secondary {
            padding: 10px 18px; background: var(--surface3);
            border: 1px solid var(--border); border-radius: 10px;
            color: var(--text2); font-family: 'Space Grotesk', sans-serif;
            font-size: 0.88rem; cursor: pointer; transition: all 0.2s;
        }
        .btn-secondary:hover { color: var(--text); }
        .btn-danger {
            padding: 10px 18px; background: rgba(255,79,106,0.15);
            border: 1px solid var(--red); border-radius: 10px;
            color: var(--red); font-family: 'Space Grotesk', sans-serif;
            font-size: 0.88rem; cursor: pointer; transition: all 0.2s;
        }
        .btn-save {
            padding: 10px 18px; background: var(--primary);
            border: none; border-radius: 10px; color: #fff;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 0.88rem; font-weight: 700; cursor: pointer; transition: all 0.2s;
        }
        .btn-save:hover { background: var(--primary-dark); }
        .form-control-dark {
            width: 100%; padding: 10px 14px;
            background: var(--surface2); border: 1px solid var(--border);
            border-radius: 10px; color: var(--text);
            font-family: 'Space Grotesk', sans-serif; font-size: 0.92rem;
            outline: none; resize: vertical; transition: border-color 0.2s;
        }
        .form-control-dark:focus { border-color: var(--primary); }
        .form-label-dark { font-size: 0.78rem; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px; display: block; }

        /* ===== SIDEBAR ITEMS ===== */
        .sidebar-section-title {
            font-size: 0.72rem; font-weight: 700; text-transform: uppercase;
            letter-spacing: 0.5px; color: var(--muted); margin-bottom: 8px;
            display: flex; align-items: center; gap: 6px;
        }
        .friend-item {
            display: flex; align-items: center; gap: 8px;
            padding: 8px; border-radius: 8px; transition: all 0.2s;
        }
        .friend-item:hover { background: var(--surface2); }

        /* ===== NOTIF PANEL ===== */
        .notif-panel {
            position: absolute; top: 52px; right: 60px;
            width: 320px; max-height: 400px; overflow-y: auto;
            background: var(--surface); border: 1px solid var(--border);
            border-radius: 14px; padding: 4px;
            box-shadow: 0 12px 40px rgba(0,0,0,0.5); z-index: 1100;
            display: none;
        }
        .notif-panel.open { display: block; }
        .notif-item {
            padding: 10px 14px; border-radius: 10px;
            font-size: 0.85rem; transition: all 0.2s;
            display: flex; align-items: flex-start; gap: 10px;
        }
        .notif-item:hover { background: var(--surface2); }
        .notif-item.unread { background: rgba(108,71,255,0.07); }

        /* ===== SCROLLBAR ===== */
        ::-webkit-scrollbar { width: 5px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: var(--border); border-radius: 99px; }
        ::-webkit-scrollbar-thumb:hover { background: var(--muted); }

        /* AUDIO PLAYER */
        audio { filter: invert(1) hue-rotate(180deg) brightness(0.85); width: 100%; max-width: 280px; }
    </style>
</head>
<body>

<!-- ===== NAVBAR ===== -->
<nav class="navbar-wc">
    <span class="nav-brand">💬 WinderChat</span>
    <span class="nav-id-badge"><i class="bi bi-person-fill me-1"></i><?= htmlspecialchars($mi_perfil['id']) ?></span>
    
    <div class="nav-tabs-main">
        <button class="nav-tab-btn <?= $active_tab==='muro'?'active':'' ?>" onclick="switchTab('muro')">
            <i class="bi bi-collection-fill"></i> Muro
        </button>
        <button class="nav-tab-btn <?= $active_tab==='chats'?'active':'' ?>" onclick="switchTab('chats')">
            <i class="bi bi-chat-fill"></i> Chats
        </button>
    </div>

    <div class="nav-spacer"></div>

    <div class="nav-actions">
        <!-- Notificaciones -->
        <div class="notif-btn" onclick="toggleNotifPanel()" title="Notificaciones">
            <i class="bi bi-bell-fill" style="font-size:0.95rem;"></i>
            <?php if($notif_count > 0): ?>
                <span class="notif-badge"><?= $notif_count > 9 ? '9+' : $notif_count ?></span>
            <?php endif; ?>
        </div>

        <!-- Panel de notificaciones -->
        <div class="notif-panel" id="notifPanel">
            <div style="padding:12px 14px 6px; font-size:0.78rem; font-weight:700; text-transform:uppercase; letter-spacing:0.5px; color:var(--muted); display:flex; justify-content:space-between;">
                Notificaciones
                <form method="POST" action="index.php?tab=<?=$active_tab?>" style="display:inline;">
                    <input type="hidden" name="action" value="marcar_notif">
                    <button type="submit" style="background:none;border:none;color:var(--primary);font-size:0.75rem;cursor:pointer;font-family:'Space Grotesk',sans-serif;">Marcar leídas</button>
                </form>
            </div>
            <?php
            $notifs = $conn->query("SELECT n.*, u.nombre as origen_nombre, u.avatar_color FROM notificaciones n JOIN usuarios u ON n.usuario_origen = u.id WHERE n.usuario_destino='$mi_id' ORDER BY n.fecha DESC LIMIT 20");
            if ($notifs->num_rows === 0): ?>
                <div style="padding:20px; text-align:center; color:var(--muted); font-size:0.85rem;">Sin notificaciones nuevas</div>
            <?php else: while($n = $notifs->fetch_assoc()): ?>
                <div class="notif-item <?= !$n['leido']?'unread':'' ?>">
                    <div class="avatar-sm" style="background:<?= $n['avatar_color'] ?>; width:32px; height:32px; font-size:0.8rem; flex-shrink:0;"><?= strtoupper(substr($n['origen_nombre'],0,1)) ?></div>
                    <div>
                        <strong><?= htmlspecialchars($n['origen_nombre']) ?></strong> <?= htmlspecialchars($n['mensaje']) ?>
                        <div style="font-size:0.72rem; color:var(--muted); margin-top:2px;"><?= date('d M, h:i A', strtotime($n['fecha'])) ?></div>
                    </div>
                </div>
            <?php endwhile; endif; ?>
        </div>

        <div class="avatar-nav" style="background:<?= $mi_perfil['avatar_color'] ?>;" onclick="openModal('modalPerfil')" title="Mi perfil">
            <?= strtoupper(substr($mi_perfil['nombre'],0,1)) ?>
        </div>
        <a href="logout.php" class="btn-logout"><i class="bi bi-box-arrow-right"></i> Salir</a>
    </div>
</nav>

<!-- ===== MAIN LAYOUT ===== -->
<div class="main-layout">

    <!-- ========================================== -->
    <!-- TAB: MURO -->
    <!-- ========================================== -->
    <div class="tab-panel <?= $active_tab==='muro'?'active':'' ?>" id="tab-muro">
        <div class="muro-layout">

            <!-- Sidebar izquierdo -->
            <div class="muro-left-sidebar">
                <div class="profile-mini">
                    <div class="avatar-big" style="background:<?= $mi_perfil['avatar_color'] ?>;" onclick="openModal('modalPerfil')">
                        <?= strtoupper(substr($mi_perfil['nombre'],0,1)) ?>
                    </div>
                    <div class="profile-name"><?= htmlspecialchars($mi_perfil['nombre']) ?></div>
                    <div class="profile-id">@<?= htmlspecialchars($mi_perfil['id']) ?></div>
                    <div class="profile-estado">"<?= htmlspecialchars($mi_perfil['estado']) ?>"</div>
                    <div class="profile-stats">
                        <div class="stat-item">
                            <div class="stat-num"><?= $conn->query("SELECT COUNT(*) as c FROM publicaciones WHERE usuario_id='$mi_id' AND eliminado=0")->fetch_assoc()['c'] ?></div>
                            <div class="stat-label">Posts</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-num"><?= $amigos_count ?></div>
                            <div class="stat-label">Amigos</div>
                        </div>
                    </div>
                </div>

                <div class="sidebar-section-title"><i class="bi bi-people-fill"></i> Mis Amigos</div>
                <?php
                $amigos_sidebar = $conn->query("SELECT u.id, u.nombre, u.avatar_color, u.en_linea FROM usuarios u JOIN amigos a ON u.id = a.amigo_id WHERE a.usuario_id='$mi_id' ORDER BY u.en_linea DESC, u.nombre ASC LIMIT 15");
                if ($amigos_sidebar->num_rows === 0): ?>
                    <div style="font-size:0.8rem; color:var(--muted); text-align:center; padding:12px;">Aún no tienes amigos agregados.</div>
                <?php else: while($af = $amigos_sidebar->fetch_assoc()): ?>
                    <div class="friend-item">
                        <div class="avatar-sm" style="background:<?= $af['avatar_color'] ?>; width:30px; height:30px; font-size:0.75rem;"><?= strtoupper(substr($af['nombre'],0,1)) ?></div>
                        <span style="font-size:0.84rem; flex:1;"><?= htmlspecialchars($af['nombre']) ?></span>
                        <div class="<?= $af['en_linea']?'online-dot':'online-dot offline-dot' ?>" style="width:8px;height:8px;"></div>
                    </div>
                <?php endwhile; endif; ?>
            </div>

            <!-- Centro: publicaciones -->
            <div class="muro-center">

                <!-- Crear publicación -->
                <div class="create-post-box">
                    <form id="formCrearPost" action="index.php?tab=muro" method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="crear_post">
                        <div class="create-post-top">
                            <div class="avatar-sm" style="background:<?= $mi_perfil['avatar_color'] ?>; width:40px; height:40px; flex-shrink:0;"><?= strtoupper(substr($mi_perfil['nombre'],0,1)) ?></div>
                            <textarea name="contenido_post" class="post-textarea" id="postTextarea" placeholder="¿Qué está pasando en el campus, <?= htmlspecialchars(explode(' ',$mi_perfil['nombre'])[0]) ?>?" maxlength="99999999999999999"></textarea>
                        </div>
                        <div id="imgPreview" class="file-preview"><i class="bi bi-image text-info"></i> <span id="imgPreviewName"></span></div>
                        <div id="vidPreview" class="file-preview"><i class="bi bi-camera-video-fill text-warning"></i> <span id="vidPreviewName"></span></div>
                        <div id="audPreview" class="file-preview"><i class="bi bi-mic-fill text-success"></i> <span id="audPreviewName"></span></div>

                        <div class="post-actions-bar">
                            <label class="post-action-btn" title="Imagen">
                                <i class="bi bi-image"></i> Foto
                                <input type="file" name="imagen_post" id="inputImgPost" accept="image/*" onchange="showPreview('img',this)">
                            </label>
                            <label class="post-action-btn" title="Video">
                                <i class="bi bi-camera-video"></i> Video
                                <input type="file" name="video_post" id="inputVidPost" accept="video/*" onchange="showPreview('vid',this)">
                            </label>
                            <label class="post-action-btn" title="Audio">
                                <i class="bi bi-mic"></i> Audio
                                <input type="file" name="audio_pub_post" id="inputAudPost" accept="audio/*" onchange="showPreview('aud',this)">
                            </label>
                            <button type="submit" class="post-submit-btn"><i class="bi bi-send-fill me-1"></i> Publicar</button>
                        </div>
                    </form>
                </div>

                <!-- Feed de publicaciones -->
                <?php
                $posts = $conn->query("SELECT p.*, u.nombre, u.avatar_color, u.especialidad 
                    FROM publicaciones p JOIN usuarios u ON p.usuario_id = u.id 
                    WHERE p.eliminado=0 ORDER BY p.id DESC");
                while($p_row = $posts->fetch_assoc()):
                    $p_id = $p_row['id'];
                    $liked = $conn->query("SELECT id FROM reacciones_post WHERE publicacion_id=$p_id AND usuario_id='$mi_id' AND tipo='like'")->num_rows > 0;
                    $hearted = $conn->query("SELECT id FROM reacciones_post WHERE publicacion_id=$p_id AND usuario_id='$mi_id' AND tipo='corazon'")->num_rows > 0;
                    $total_likes = $conn->query("SELECT COUNT(*) as c FROM reacciones_post WHERE publicacion_id=$p_id AND tipo='like'")->fetch_assoc()['c'];
                    $total_hearts = $conn->query("SELECT COUNT(*) as c FROM reacciones_post WHERE publicacion_id=$p_id AND tipo='corazon'")->fetch_assoc()['c'];
                    $total_comments = $conn->query("SELECT COUNT(*) as c FROM comentarios_post WHERE publicacion_id=$p_id AND eliminado=0")->fetch_assoc()['c'];
                    $es_mio = ($p_row['usuario_id'] === $mi_id);
                ?>
                <div class="post-card" id="post-<?= $p_id ?>">
                    <div class="post-header">
                        <div class="post-author">
                            <div class="avatar-sm" style="background:<?= $p_row['avatar_color'] ?>;"><?= strtoupper(substr($p_row['nombre'],0,1)) ?></div>
                            <div class="post-author-info">
                                <h6><?= htmlspecialchars($p_row['nombre']) ?> <span style="font-size:0.72rem; color:var(--muted); font-weight:400;"><?= htmlspecialchars($p_row['especialidad']) ?></span></h6>
                                <span><?= date('d M, h:i A', strtotime($p_row['fecha_post'])) ?>
                                <?php if($p_row['editado']): ?> <span class="edited-badge">· editado</span><?php endif; ?>
                                </span>
                            </div>
                        </div>
                        <?php if($es_mio): ?>
                        <div class="post-menu-wrap">
                            <button class="post-menu-btn" onclick="togglePostMenu(<?=$p_id?>)"><i class="bi bi-three-dots"></i></button>
                            <div class="dropdown-menu-wc" id="postmenu-<?=$p_id?>">
                                <button class="dropdown-item-wc" onclick="openEditPost(<?=$p_id?>, `<?= addslashes(htmlspecialchars($p_row['contenido'])) ?>`)">
                                    <i class="bi bi-pencil"></i> Editar
                                </button>
                                <button class="dropdown-item-wc danger" onclick="deletePost(<?=$p_id?>)">
                                    <i class="bi bi-trash"></i> Eliminar
                                </button>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <?php if(!empty($p_row['contenido'])): ?>
                    <div class="post-content"><?= nl2br(htmlspecialchars($p_row['contenido'])) ?></div>
                    <?php endif; ?>

                    <?php if(!empty($p_row['imagen'])): ?>
                    <img src="uploads/<?= $p_row['imagen'] ?>" class="post-media" alt="Imagen de publicación">
                    <?php endif; ?>
                    <?php if(!empty($p_row['video'])): ?>
                    <video src="uploads/<?= $p_row['video'] ?>" class="post-media" controls></video>
                    <?php endif; ?>
                    <?php if(!empty($p_row['audio_pub'])): ?>
                    <div style="padding:8px 16px;"><audio src="uploads/<?= $p_row['audio_pub'] ?>" controls class="msg-audio"></audio></div>
                    <?php endif; ?>

                    <div class="post-reactions">
                        <form method="POST" action="index.php?tab=muro" style="display:inline;">
                            <input type="hidden" name="action" value="reaccionar">
                            <input type="hidden" name="post_id" value="<?= $p_id ?>">
                            <input type="hidden" name="tipo_reaccion" value="like">
                            <button type="submit" class="react-btn <?= $liked?'liked':'' ?>">
                                <i class="bi bi-hand-thumbs-up<?= $liked?'-fill':'' ?>"></i>
                                <span class="react-count"><?= $total_likes ?></span>
                            </button>
                        </form>
                        <form method="POST" action="index.php?tab=muro" style="display:inline;">
                            <input type="hidden" name="action" value="reaccionar">
                            <input type="hidden" name="post_id" value="<?= $p_id ?>">
                            <input type="hidden" name="tipo_reaccion" value="corazon">
                            <button type="submit" class="react-btn <?= $hearted?'hearted':'' ?>">
                                <i class="bi bi-heart<?= $hearted?'-fill':'' ?>"></i>
                                <span class="react-count"><?= $total_hearts ?></span>
                            </button>
                        </form>
                        <button class="comment-toggle-btn" onclick="toggleComments(<?=$p_id?>)">
                            <i class="bi bi-chat"></i> <?= $total_comments ?> comentario<?= $total_comments!=1?'s':'' ?>
                        </button>
                    </div>

                    <!-- Comentarios -->
                    <div class="comments-section" id="comments-<?=$p_id?>">
                        <?php
                        $coms = $conn->query("SELECT c.*, u.nombre, u.avatar_color FROM comentarios_post c JOIN usuarios u ON c.usuario_id = u.id WHERE c.publicacion_id=$p_id AND c.eliminado=0 ORDER BY c.id ASC");
                        while($c_row = $coms->fetch_assoc()):
                            $es_mi_com = ($c_row['usuario_id'] === $mi_id);
                        ?>
                            <div class="comment-item" id="comment-<?=$c_row['id']?>">
                                <div class="avatar-sm" style="background:<?=$c_row['avatar_color']?>;width:28px;height:28px;font-size:0.72rem;flex-shrink:0;"><?=strtoupper(substr($c_row['nombre'],0,1))?></div>
                                <div class="comment-bubble">
                                    <div class="comment-author"><?=htmlspecialchars($c_row['nombre'])?></div>
                                    <div class="comment-text"><?=htmlspecialchars($c_row['comentario'])?></div>
                                </div>
                                <?php if($es_mi_com): ?>
                                <form method="POST" action="index.php?tab=muro" style="align-self:center;">
                                    <input type="hidden" name="action" value="eliminar_comentario">
                                    <input type="hidden" name="comentario_id" value="<?=$c_row['id']?>">
                                    <button type="submit" style="background:none;border:none;color:var(--muted);cursor:pointer;padding:4px;" title="Eliminar comentario"><i class="bi bi-x"></i></button>
                                </form>
                                <?php endif; ?>
                            </div>
                        <?php endwhile; ?>

                        <form action="index.php?tab=muro" method="POST" class="comment-input-row">
                            <input type="hidden" name="action" value="crear_comentario">
                            <input type="hidden" name="post_id" value="<?=$p_id?>">
                            <div class="avatar-sm" style="background:<?=$mi_perfil['avatar_color']?>;width:28px;height:28px;font-size:0.72rem;flex-shrink:0;"><?=strtoupper(substr($mi_perfil['nombre'],0,1))?></div>
                            <input type="text" name="txt_comentario" class="comment-input" placeholder="Escribe un comentario..." required autocomplete="off">
                            <button type="submit" class="comment-send-btn"><i class="bi bi-send-fill" style="font-size:0.8rem;"></i></button>
                        </form>
                    </div>
                </div>
                <?php endwhile; ?>

            </div>

            <!-- Sidebar derecho -->
            <div class="muro-right-sidebar">
                <div class="wc-card-header"><i class="bi bi-person-plus-fill"></i> Agregar amigo</div>
                <?= $status_msg ?>
                <form action="index.php?tab=muro" method="POST" class="d-flex gap-2 mb-4">
                    <input type="hidden" name="action" value="agregar_amigo">
                    <input type="hidden" name="current_tab" value="muro">
                    <input type="text" name="id_amigo" class="input-sm" placeholder="ID del amigo..." required autocomplete="off">
                    <button type="submit" class="btn-add" title="Agregar"><i class="bi bi-plus-lg"></i></button>
                </form>

                <div class="wc-card-header" style="margin-top:8px;"><i class="bi bi-pencil-fill"></i> Mi estado</div>
                <form action="index.php?tab=muro" method="POST">
                    <input type="hidden" name="action" value="actualizar_estado">
                    <textarea name="nuevo_estado" class="form-control-dark" rows="2" maxlength="300" style="resize:none; font-size:0.85rem; margin-bottom:8px;"><?= htmlspecialchars($mi_perfil['estado']) ?></textarea>
                    <button type="submit" class="btn-save" style="width:100%;">Guardar estado</button>
                </form>

                <div class="wc-card-header" style="margin-top:20px;"><i class="bi bi-people-fill"></i> Amigos en línea</div>
                <?php
                $online_friends = $conn->query("SELECT u.id, u.nombre, u.avatar_color FROM usuarios u JOIN amigos a ON u.id=a.amigo_id WHERE a.usuario_id='$mi_id' AND u.en_linea=1 LIMIT 8");
                if($online_friends->num_rows === 0): ?>
                    <div style="font-size:0.8rem; color:var(--muted); text-align:center; padding:8px;">Ningún amigo en línea</div>
                <?php else: while($of = $online_friends->fetch_assoc()): ?>
                    <div class="friend-item">
                        <div class="avatar-sm" style="background:<?=$of['avatar_color']?>;width:28px;height:28px;font-size:0.72rem;"><?=strtoupper(substr($of['nombre'],0,1))?></div>
                        <span style="font-size:0.82rem; flex:1;"><?=htmlspecialchars($of['nombre'])?></span>
                        <div class="online-dot"></div>
                    </div>
                <?php endwhile; endif; ?>
            </div>

        </div>
    </div>

    <!-- ========================================== -->
    <!-- TAB: CHATS -->
    <!-- ========================================== -->
    <div class="tab-panel <?= $active_tab==='chats'?'active':'' ?>" id="tab-chats">
        <div class="chat-layout">

            <!-- Sidebar chats -->
            <div class="chat-sidebar">
                <div class="chat-sidebar-top">
                    <div class="chat-sidebar-title"><i class="bi bi-person-plus"></i> Agregar amigo</div>
                    <?= $status_msg ?>
                    <form action="index.php?tab=chats&chat_con=<?= $chat_con_id ?>" method="POST" class="add-friend-row">
                        <input type="hidden" name="action" value="agregar_amigo">
                        <input type="hidden" name="current_tab" value="chats">
                        <input type="text" name="id_amigo" class="input-sm" placeholder="ID del usuario..." required autocomplete="off">
                        <button type="submit" class="btn-add"><i class="bi bi-plus-lg"></i></button>
                    </form>
                </div>
                <div class="chat-sidebar-title" style="padding:12px 16px 4px;">Conversaciones</div>
                <div class="chat-list">
                    <?php
                    $usuarios_lista->data_seek(0);
                    while($amigo = $usuarios_lista->fetch_assoc()):
                        $last_msg = $conn->query("SELECT mensaje, tipo_archivo, fecha_envio FROM mensajes WHERE ((remitente_id='$mi_id' AND destinatario_id='{$amigo['id']}') OR (remitente_id='{$amigo['id']}' AND destinatario_id='$mi_id')) AND eliminado=0 ORDER BY id DESC LIMIT 1")->fetch_assoc();
                        $last_txt = $last_msg ? (empty($last_msg['mensaje']) ? '📎 Archivo' : mb_strimwidth($last_msg['mensaje'],0,35,'…')) : 'Sin mensajes';
                    ?>
                    <a href="index.php?tab=chats&chat_con=<?= $amigo['id'] ?>" class="chat-item <?= $chat_con_id===$amigo['id']?'active':'' ?>">
                        <div class="avatar-sm" style="background:<?= $amigo['avatar_color'] ?>; width:40px; height:40px; font-size:0.9rem; flex-shrink:0;"><?= strtoupper(substr($amigo['nombre'],0,1)) ?></div>
                        <div class="chat-item-info">
                            <p class="chat-item-name"><?= htmlspecialchars($amigo['nombre']) ?> <?= $amigo['id']==='winderbot'?'🤖':'' ?></p>
                            <p class="chat-item-sub"><?= htmlspecialchars($last_txt) ?></p>
                        </div>
                        <div class="<?= $amigo['en_linea']?'online-dot':'online-dot offline-dot' ?>"></div>
                    </a>
                    <?php endwhile; ?>
                </div>
            </div>

            <!-- Ventana de chat -->
            <div class="chat-window">
                <?php if($chat_actual): ?>
                <div class="chat-header">
                    <div class="avatar-sm" style="background:<?= $chat_actual['avatar_color'] ?>; width:40px; height:40px;"><?= strtoupper(substr($chat_actual['nombre'],0,1)) ?></div>
                    <div class="chat-header-info">
                        <p class="chat-header-name"><?= htmlspecialchars($chat_actual['nombre']) ?> <?= $chat_actual['id']==='winderbot'?'🤖':'' ?></p>
                        <span class="chat-header-status"><?= $chat_actual['en_linea']?'<span style="color:var(--green)">● En línea</span>':'Fuera de línea' ?>  · ID: <?= htmlspecialchars($chat_actual['id']) ?></span>
                    </div>
                    <?php if($chat_con_id !== 'winderbot'): ?>
                    <div class="chat-header-actions">
                        <button class="call-btn" onclick="startCall('audio')" title="Llamada de voz">
                            <i class="bi bi-telephone-fill"></i>
                        </button>
                        <button class="call-btn" onclick="startCall('video')" title="Videollamada">
                            <i class="bi bi-camera-video-fill"></i>
                        </button>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="chat-messages" id="box_mensajes_ajax"></div>

                <div class="chat-input-area">
                    <form id="form_chat_ajax" enctype="multipart/form-data">
                        <div class="chat-input-row">
                            <textarea id="input_msg_ajax" class="chat-text-input" placeholder="Escribe un mensaje..." rows="1" autocomplete="off"></textarea>
                            <label class="chat-action-btn" title="Adjuntar archivo">
                                <i class="bi bi-paperclip"></i>
                                <input type="file" id="input_file_ajax" accept=".zip,image/*,audio/*,.pdf" style="display:none;" onchange="showFileChip(this)">
                            </label>
                            <button type="submit" class="chat-send-btn"><i class="bi bi-send-fill"></i></button>
                        </div>
                        <div class="chat-extra-row">
                            <div id="fileChip" style="display:none; background:var(--surface3); padding:4px 10px; border-radius:6px; font-size:0.78rem; color:var(--text2); align-items:center; gap:6px;">
                                <i class="bi bi-paperclip"></i> <span id="fileChipName"></span>
                                <button type="button" onclick="clearFile()" style="background:none;border:none;color:var(--muted);cursor:pointer;">×</button>
                            </div>
                            <button type="button" class="record-btn" id="recordBtn" onclick="toggleRecord()">
                                <i class="bi bi-mic-fill"></i> Grabar audio
                            </button>
                            <span id="recordTimer" style="display:none; font-size:0.78rem; color:var(--red);"></span>
                        </div>
                    </form>
                </div>

                <?php else: ?>
                <div class="chat-empty">
                    <i class="bi bi-chat-dots"></i>
                    <p>Selecciona un chat o agrega un amigo para comenzar</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<!-- ===== MODAL PERFIL ===== -->
<div class="modal-overlay" id="modalPerfil">
    <div class="modal-box">
        <div class="modal-header">
            <span class="modal-title"><i class="bi bi-person-badge me-2"></i>Mi Perfil</span>
            <button class="modal-close" onclick="closeModal('modalPerfil')"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body" style="text-align:center;">
            <div style="width:72px;height:72px;border-radius:50%;background:<?=$mi_perfil['avatar_color']?>;display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.8rem;font-weight:800;margin:0 auto 14px;"><?=strtoupper(substr($mi_perfil['nombre'],0,1))?></div>
            <h5 style="font-weight:700;"><?=htmlspecialchars($mi_perfil['nombre'])?></h5>
            <span style="background:var(--surface3);padding:4px 12px;border-radius:20px;font-size:0.8rem;color:var(--text2);">ID: <?=htmlspecialchars($mi_perfil['id'])?></span>
            <table style="width:100%;margin-top:16px;border-collapse:collapse;font-size:0.88rem;text-align:left;">
                <?php foreach([['Especialidad',$mi_perfil['especialidad']],['Grado',$mi_perfil['grado']],['Sección','"'.$mi_perfil['seccion'].'"'],['Clave',$mi_perfil['clave']],['Estado','"'.$mi_perfil['estado'].'"']] as [$k,$v]): ?>
                <tr>
                    <td style="padding:7px 10px;background:var(--surface2);border-radius:6px;color:var(--muted);font-weight:600;width:40%;"><?=$k?></td>
                    <td style="padding:7px 10px;color:var(--text);"><?=htmlspecialchars($v)?></td>
                </tr>
                <?php endforeach; ?>
            </table>
        </div>
        <div class="modal-footer">
            <button class="btn-secondary" onclick="closeModal('modalPerfil')">Cerrar</button>
        </div>
    </div>
</div>

<!-- ===== MODAL EDITAR POST ===== -->
<div class="modal-overlay" id="modalEditPost">
    <div class="modal-box">
        <div class="modal-header">
            <span class="modal-title"><i class="bi bi-pencil me-2"></i>Editar Publicación</span>
            <button class="modal-close" onclick="closeModal('modalEditPost')"><i class="bi bi-x-lg"></i></button>
        </div>
        <form method="POST" action="index.php?tab=muro">
            <input type="hidden" name="action" value="editar_post">
            <input type="hidden" name="post_id" id="editPostId">
            <div class="modal-body">
                <label class="form-label-dark">Contenido</label>
                <textarea name="nuevo_contenido" id="editPostContent" class="form-control-dark" rows="5"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-secondary" onclick="closeModal('modalEditPost')">Cancelar</button>
                <button type="submit" class="btn-save">Guardar cambios</button>
            </div>
        </form>
    </div>
</div>

<!-- ===== MODAL ELIMINAR POST ===== -->
<div class="modal-overlay" id="modalDeletePost">
    <div class="modal-box" style="max-width:380px;">
        <div class="modal-header">
            <span class="modal-title"><i class="bi bi-trash me-2"></i>Eliminar Publicación</span>
            <button class="modal-close" onclick="closeModal('modalDeletePost')"><i class="bi bi-x-lg"></i></button>
        </div>
        <form method="POST" action="index.php?tab=muro">
            <input type="hidden" name="action" value="eliminar_post">
            <input type="hidden" name="post_id" id="deletePostId">
            <div class="modal-body" style="text-align:center; color:var(--text2); font-size:0.9rem;">
                ¿Seguro que deseas eliminar esta publicación? Esta acción no se puede deshacer.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-secondary" onclick="closeModal('modalDeletePost')">Cancelar</button>
                <button type="submit" class="btn-danger">Sí, eliminar</button>
            </div>
        </form>
    </div>
</div>

<!-- ===== CALL OVERLAY ===== -->
<div class="call-overlay" id="callOverlay">
    <div class="video-container" id="videoContainer">
        <video id="remoteVideo" autoplay playsinline></video>
        <video id="localVideo" autoplay playsinline muted></video>
    </div>
    <div class="call-avatar" id="callAvatar" style="background:<?= $chat_actual ? $chat_actual['avatar_color'] : '#6c47ff' ?>;">
        <?= $chat_actual ? strtoupper(substr($chat_actual['nombre'],0,1)) : '?' ?>
    </div>
    <div class="call-name" id="callName"><?= $chat_actual ? htmlspecialchars($chat_actual['nombre']) : '' ?></div>
    <div class="call-status" id="callStatus">Llamando...</div>
    <div class="call-actions">
        <button class="call-end-btn" onclick="endCall()"><i class="bi bi-telephone-x-fill"></i></button>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// ============ VARIABLES GLOBALES ============
const miId = '<?= $mi_id ?>';
const chatConId = '<?= $chat_con_id ?>';

// ============ TABS ============
function switchTab(tab) {
    document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.nav-tab-btn').forEach(b => b.classList.remove('active'));
    document.getElementById('tab-'+tab).classList.add('active');
    document.querySelectorAll('.nav-tab-btn').forEach(b => {
        if (b.textContent.trim().toLowerCase().includes(tab==='muro'?'muro':'chat')) b.classList.add('active');
    });
    window.history.replaceState({}, '', 'index.php?tab='+tab+(chatConId?'&chat_con='+chatConId:''));
}

// ============ MODALS ============
function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
document.querySelectorAll('.modal-overlay').forEach(m => {
    m.addEventListener('click', e => { if(e.target === m) m.classList.remove('open'); });
});

// ============ POST MENU ============
function togglePostMenu(id) {
    document.querySelectorAll('.dropdown-menu-wc').forEach(m => {
        if (m.id !== 'postmenu-'+id) m.classList.remove('open');
    });
    document.getElementById('postmenu-'+id).classList.toggle('open');
}
document.addEventListener('click', e => {
    if (!e.target.closest('.post-menu-wrap')) {
        document.querySelectorAll('.dropdown-menu-wc').forEach(m => m.classList.remove('open'));
    }
});

// ============ EDITAR/ELIMINAR POST ============
function openEditPost(id, content) {
    document.getElementById('editPostId').value = id;
    document.getElementById('editPostContent').value = content;
    openModal('modalEditPost');
    togglePostMenu(id);
}
function deletePost(id) {
    document.getElementById('deletePostId').value = id;
    openModal('modalDeletePost');
    togglePostMenu(id);
}

// ============ COMENTARIOS ============
function toggleComments(id) {
    const s = document.getElementById('comments-'+id);
    s.classList.toggle('open');
}

// ============ FILE PREVIEW EN POST ============
function showPreview(type, input) {
    const names = { img:'imgPreview', vid:'vidPreview', aud:'audPreview' };
    const nameSpans = { img:'imgPreviewName', vid:'vidPreviewName', aud:'audPreviewName' };
    const el = document.getElementById(names[type]);
    const span = document.getElementById(nameSpans[type]);
    if (input.files.length > 0) {
        span.textContent = input.files[0].name;
        el.classList.add('show');
    } else {
        el.classList.remove('show');
    }
}

// ============ NOTIFICACIONES ============
function toggleNotifPanel() {
    document.getElementById('notifPanel').classList.toggle('open');
}
document.addEventListener('click', e => {
    if (!e.target.closest('.notif-btn') && !e.target.closest('#notifPanel')) {
        document.getElementById('notifPanel').classList.remove('open');
    }
});

// ============ CHAT AJAX ============
function showFileChip(input) {
    const chip = document.getElementById('fileChip');
    const name = document.getElementById('fileChipName');
    if (input.files.length > 0) {
        name.textContent = input.files[0].name;
        chip.style.display = 'flex';
    }
}
function clearFile() {
    document.getElementById('input_file_ajax').value = '';
    document.getElementById('fileChip').style.display = 'none';
}

function refreshChat() {
    if (!chatConId) return;
    fetch(`obtener_mensajes.php?mi_id=${encodeURIComponent(miId)}&chat_con_id=${encodeURIComponent(chatConId)}`)
        .then(r => r.text())
        .then(html => {
            const box = document.getElementById('box_mensajes_ajax');
            if (!box) return;
            const atBottom = box.scrollTop + box.clientHeight >= box.scrollHeight - 80;
            box.innerHTML = html;
            if (atBottom || !box.dataset.init) {
                box.scrollTop = box.scrollHeight;
                box.dataset.init = '1';
            }
        });
}

if (chatConId) {
    document.getElementById('form_chat_ajax').addEventListener('submit', function(e) {
        e.preventDefault();
        const input = document.getElementById('input_msg_ajax');
        const file = document.getElementById('input_file_ajax');
        if (!input.value.trim() && file.files.length === 0 && !pendingAudioBlob) return;

        const fd = new FormData();
        fd.append('nuevo_mensaje', input.value.trim());
        if (file.files.length > 0) fd.append('archivo', file.files[0]);
        if (pendingAudioBlob) fd.append('archivo', pendingAudioBlob, 'audio_mensaje.webm');

        fetch(`obtener_mensajes.php?mi_id=${encodeURIComponent(miId)}&chat_con_id=${encodeURIComponent(chatConId)}`, { method:'POST', body: fd })
            .then(() => {
                input.value = ''; clearFile();
                pendingAudioBlob = null;
                document.getElementById('recordBtn').classList.remove('recording');
                document.getElementById('recordBtn').innerHTML = '<i class="bi bi-mic-fill"></i> Grabar audio';
                document.getElementById('recordTimer').style.display = 'none';
                refreshChat();
            });
    });
    setInterval(refreshChat, 1500);
    refreshChat();
}

// ============ GRABACIÓN DE AUDIO ============
let mediaRecorder = null;
let audioChunks = [];
let pendingAudioBlob = null;
let recordInterval = null;
let recordSeconds = 0;

function toggleRecord() {
    if (!mediaRecorder || mediaRecorder.state === 'inactive') {
        startRecord();
    } else {
        stopRecord();
    }
}

function startRecord() {
    navigator.mediaDevices.getUserMedia({ audio: true }).then(stream => {
        mediaRecorder = new MediaRecorder(stream);
        audioChunks = [];
        mediaRecorder.ondataavailable = e => audioChunks.push(e.data);
        mediaRecorder.onstop = () => {
            pendingAudioBlob = new Blob(audioChunks, { type:'audio/webm' });
            stream.getTracks().forEach(t => t.stop());
        };
        mediaRecorder.start();
        recordSeconds = 0;
        document.getElementById('recordBtn').classList.add('recording');
        document.getElementById('recordBtn').innerHTML = '<i class="bi bi-stop-fill"></i> Detener';
        document.getElementById('recordTimer').style.display = 'inline';
        recordInterval = setInterval(() => {
            recordSeconds++;
            const m = String(Math.floor(recordSeconds/60)).padStart(2,'0');
            const s = String(recordSeconds%60).padStart(2,'0');
            document.getElementById('recordTimer').textContent = m+':'+s;
        }, 1000);
    }).catch(() => alert('Permiso de micrófono denegado.'));
}

function stopRecord() {
    if (mediaRecorder) mediaRecorder.stop();
    clearInterval(recordInterval);
    document.getElementById('recordBtn').classList.remove('recording');
    document.getElementById('recordBtn').innerHTML = '<i class="bi bi-mic-fill"></i> Grabar audio';
    document.getElementById('recordTimer').style.display = 'none';
}

// ============ LLAMADAS ============
let localStream = null;

async function startCall(type) {
    const overlay = document.getElementById('callOverlay');
    const videoContainer = document.getElementById('videoContainer');
    document.getElementById('callStatus').textContent = type==='video' ? 'Videollamada en curso (simulado)' : 'Llamada de voz en curso (simulado)';

    overlay.classList.add('active');
    if (type === 'video') {
        videoContainer.classList.add('show');
        try {
            localStream = await navigator.mediaDevices.getUserMedia({ video:true, audio:true });
            document.getElementById('localVideo').srcObject = localStream;
        } catch(e) {
            alert('No se pudo acceder a cámara/micrófono.');
        }
    } else {
        videoContainer.classList.remove('show');
        try {
            localStream = await navigator.mediaDevices.getUserMedia({ audio:true });
        } catch(e) {}
    }
}

function endCall() {
    document.getElementById('callOverlay').classList.remove('active');
    document.getElementById('videoContainer').classList.remove('show');
    if (localStream) { localStream.getTracks().forEach(t => t.stop()); localStream = null; }
}

// ============ AUTO RESIZE TEXTAREA ============
const txtArea = document.getElementById('input_msg_ajax');
if (txtArea) {
    txtArea.addEventListener('input', function() {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 100) + 'px';
    });
}
</script>
</body>
</html>
