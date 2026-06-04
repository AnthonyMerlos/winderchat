<?php
include 'conexion.php';

$mi_id = isset($_GET['mi_id']) ? $conn->real_escape_string($_GET['mi_id']) : '';
$chat_con_id = isset($_GET['chat_con_id']) ? $conn->real_escape_string($_GET['chat_con_id']) : '';
if (empty($mi_id) || empty($chat_con_id)) exit;

// Cargar nombres
$usuarios_nombres = [];
$usuarios_colores = [];
$res_n = $conn->query("SELECT id, nombre, avatar_color FROM usuarios");
while($r = $res_n->fetch_assoc()) {
    $usuarios_nombres[$r['id']] = $r['nombre'];
    $usuarios_colores[$r['id']] = $r['avatar_color'];
}

// ============ PROCESAR ENVÍO ============
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $txt_mensaje = isset($_POST['nuevo_mensaje']) ? $conn->real_escape_string($_POST['nuevo_mensaje']) : '';
    $nombre_archivo = null;
    $nombre_original = null;
    $tipo_arch = null;

    if (isset($_FILES['archivo']) && $_FILES['archivo']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['archivo']['name'], PATHINFO_EXTENSION));
        $ruta = 'uploads/';
        $nombre_original = $conn->real_escape_string($_FILES['archivo']['name']);
        $nombre_archivo = time().'_'.rand(100,999).'.'.$ext;
        
        $img_exts = ['jpg','jpeg','png','gif','webp'];
        $audio_exts = ['mp3','wav','ogg','webm','m4a'];
        $video_exts = ['mp4','webm','mov','avi'];

        if ($ext === 'zip') $tipo_arch = 'zip';
        elseif (in_array($ext, $img_exts)) $tipo_arch = 'imagen';
        elseif (in_array($ext, $audio_exts)) $tipo_arch = 'audio';
        elseif (in_array($ext, $video_exts)) $tipo_arch = 'video';
        else $tipo_arch = 'otro';

        move_uploaded_file($_FILES['archivo']['tmp_name'], $ruta.$nombre_archivo);
    }

    if (!empty($txt_mensaje) || $nombre_archivo !== null) {
        $conn->query("INSERT INTO mensajes (remitente_id, destinatario_id, mensaje, archivo, nombre_original_archivo, tipo_archivo) 
                      VALUES ('$mi_id', '$chat_con_id', '$txt_mensaje', ".($nombre_archivo?"'$nombre_archivo'":'NULL').", ".($nombre_original?"'$nombre_original'":'NULL').", ".($tipo_arch?"'$tipo_arch'":'NULL').")");
        
        // ===== WINDER BOT IA =====
        if ($chat_con_id === 'winderbot') {
            $pregunta = $_POST['nuevo_mensaje'] ?? '';
            $respuesta = getWinderBotReply($pregunta, $nombre_archivo, $tipo_arch);
            $resp_escaped = $conn->real_escape_string($respuesta);
            $conn->query("INSERT INTO mensajes (remitente_id, destinatario_id, mensaje) VALUES ('winderbot', '$mi_id', '$resp_escaped')");
        }
    }
    exit;
}

// ============ RENDERIZAR HISTORIAL ============
$query = "SELECT * FROM mensajes 
          WHERE eliminado=0 AND (
            (remitente_id='$mi_id' AND destinatario_id='$chat_con_id') 
            OR (remitente_id='$chat_con_id' AND destinatario_id='$mi_id')
          ) ORDER BY fecha_envio ASC";
$resultado = $conn->query($query);

if ($resultado && $resultado->num_rows > 0) {
    $prev_date = '';
    while ($msg = $resultado->fetch_assoc()) {
        $es_mio = ($msg['remitente_id'] === $mi_id);
        $clase = $es_mio ? 'mine' : 'theirs';
        $color = $usuarios_colores[$msg['remitente_id']] ?? '#6c47ff';
        $nombre = htmlspecialchars($usuarios_nombres[$msg['remitente_id']] ?? 'Usuario');
        $es_bot = ($msg['remitente_id'] === 'winderbot');

        // Separador de fecha
        $fecha_msg = date('d M Y', strtotime($msg['fecha_envio']));
        if ($fecha_msg !== $prev_date) {
            echo "<div style='text-align:center;margin:14px 0;'><span style='background:rgba(255,255,255,0.05);padding:4px 14px;border-radius:20px;font-size:0.72rem;color:#7a7a9d;'>$fecha_msg</span></div>";
            $prev_date = $fecha_msg;
        }

        $bot_class = $es_bot ? ' bot-msg' : '';
        echo "<div class='msg-row $clase'>";
        if (!$es_mio) {
            echo "<div style='width:28px;height:28px;border-radius:50%;background:$color;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:0.72rem;flex-shrink:0;align-self:flex-end;margin-right:6px;'>".strtoupper(substr($usuarios_nombres[$msg['remitente_id']]??'U',0,1))."</div>";
        }
        echo "<div class='msg-bubble$bot_class'>";
        if (!$es_mio) echo "<div class='msg-sender'>$nombre</div>";
        
        if (!empty($msg['mensaje'])) {
            echo "<div>".nl2br(htmlspecialchars($msg['mensaje']))."</div>";
        }

        // Renderizar archivo adjunto
        if (!empty($msg['archivo'])) {
            $tipo = $msg['tipo_archivo'];
            $file_url = "uploads/".htmlspecialchars($msg['archivo']);
            $orig = htmlspecialchars($msg['nombre_original_archivo'] ?? $msg['archivo']);
            
            if ($tipo === 'imagen') {
                echo "<img src='$file_url' style='max-width:220px;max-height:200px;border-radius:10px;margin-top:6px;display:block;'>";
            } elseif ($tipo === 'audio') {
                echo "<audio src='$file_url' controls class='msg-audio' style='margin-top:6px;'></audio>";
            } elseif ($tipo === 'video') {
                echo "<video src='$file_url' controls style='max-width:240px;border-radius:10px;margin-top:6px;'></video>";
            } else {
                $icon = $tipo === 'zip' ? '🗜️' : '📎';
                echo "<div class='msg-file'>
                    <span class='msg-file-icon'>$icon</span>
                    <div class='msg-file-info'>
                        <div class='msg-file-name'>$orig</div>
                        <div class='msg-file-sub'>".strtoupper($tipo ?? 'Archivo')."</div>
                    </div>
                    <a href='$file_url' download='$orig' class='msg-dl-btn'>⬇</a>
                </div>";
            }
        }

        echo "<div class='msg-time'>".date('h:i A', strtotime($msg['fecha_envio']))."</div>";
        echo "</div></div>";
    }
} else {
    echo "<div style='text-align:center;color:#5a5a7d;font-size:0.88rem;padding:32px;'>No hay mensajes aún. ¡Sé el primero en escribir!</div>";
}

// ============ WINDER BOT REPLIES ============
function getWinderBotReply($msg, $archivo, $tipo) {
    $msg = strtolower(trim($msg));
    
    if (!empty($archivo)) {
        $tipos = ['zip'=>'¡Archivo ZIP recibido correctamente! 📦 Puedo ayudarte a saber qué contiene o cómo usarlo.',
                  'imagen'=>'¡Imagen recibida! 🖼️ Qué bonita foto.',
                  'audio'=>'¡Audio recibido! 🎵 He escuchado tu grabación.',
                  'video'=>'¡Video recibido! 🎬 Gracias por compartirlo.'];
        return $tipos[$tipo] ?? '¡Archivo recibido! ✅';
    }
    
    if (empty($msg)) return 'Hola, ¿en qué te puedo ayudar hoy? 😊';
    
    $respuestas = [
        'hola' => '¡Hola! Soy Winder, tu asistente virtual de WinderChat. ¿En qué puedo ayudarte hoy? 🤖',
        'buenos días' => '¡Buenos días! ☀️ Espero que tengas un excelente día en el campus.',
        'buenas tardes' => '¡Buenas tardes! 🌤️ ¿Cómo va tu día?',
        'buenas noches' => '¡Buenas noches! 🌙 Descansa bien.',
        'como estas' => 'Estoy perfecto, funcionando al 100%! ⚡ ¿Y tú?',
        'ayuda' => "Puedo ayudarte con:\n📌 Cómo agregar amigos (ve a Chats → escribe su ID)\n📌 Cómo publicar en el muro (pestaña Muro)\n📌 Cómo enviar archivos en el chat\n📌 Información sobre WinderChat\n¿Qué necesitas saber?",
        'amigos' => 'Para agregar amigos: ve a la pestaña **Chats** y escribe el ID de tu compañero en la caja "Agregar amigo". Ese ID lo ven en su badge en la barra superior. 👥',
        'publicar' => 'Para publicar en el muro: haz clic en la pestaña **Muro**, escribe tu mensaje en la caja de texto, puedes agregar foto, video o audio, y presiona "Publicar". ✍️',
        'chat' => 'Para chatear: ve a la pestaña **Chats**, selecciona a un amigo de la lista y escribe tu mensaje. Puedes enviar texto, fotos, audios, videos y archivos ZIP. 💬',
        'llamada' => 'Para hacer una llamada: abre un chat con un amigo y presiona el botón de teléfono (voz) o cámara (video) en la parte superior derecha del chat. 📞',
        'gracias' => '¡De nada! Para eso estoy. 😊 ¿Necesitas algo más?',
        'quien eres' => 'Soy **Winder**, el asistente virtual de WinderChat. Estoy aquí para ayudarte a usar la plataforma y responder tus dudas. 🤖',
        'winderchat' => 'WinderChat es la red social de tu campus. Puedes publicar en el muro, chatear con amigos, compartir archivos, grabar audios y hacer llamadas. ¡Todo en un solo lugar! 🏫',
        'id' => 'Tu ID de usuario es el nombre único con el que te registraste. Lo puedes ver en la barra superior (el badge oscuro). Tus amigos necesitan ese ID para agregarte. 🔑',
        'perfil' => 'Para ver tu perfil completo, haz clic en tu avatar (el círculo con tu inicial) en la barra superior derecha. 👤',
        'estado' => 'Puedes cambiar tu estado en el muro: en el panel derecho verás "Mi estado" donde puedes escribir algo y guardarlo. ✏️',
    ];
    
    foreach ($respuestas as $keyword => $resp) {
        if (strpos($msg, $keyword) !== false) return $resp;
    }
    
    // Respuesta genérica
    $genericas = [
        "Interesante pregunta. 🤔 Como asistente de WinderChat, mi especialidad es ayudarte con la plataforma. ¿Tienes alguna duda sobre cómo usarla?",
        "¡Recibido! Si necesitas ayuda con WinderChat, solo escribe **ayuda** y te digo todo lo que puedo hacer. 🤖",
        "Hmm, no estoy seguro de cómo responder eso. Pero si tienes dudas sobre WinderChat, escribe **ayuda** y te oriento. 😊",
        "¡Entendido! Recuerda que puedes explorar el **Muro** para ver publicaciones de tus compañeros y el apartado de **Chats** para mensajes privados. 📱",
    ];
    return $genericas[array_rand($genericas)];
}
?>
