<?php
include 'conexion.php';
session_start();

if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$error = "";
$success = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'];
    
    if ($accion === 'registro') {
        $id_elegido  = trim($conn->real_escape_string($_POST['id_usuario']));
        $nombre      = trim($conn->real_escape_string($_POST['nombre']));
        $password    = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $grado       = trim($conn->real_escape_string($_POST['grado']));
        $seccion     = trim($conn->real_escape_string($_POST['seccion']));
        $clave       = intval($_POST['clave']);
        $especialidad = trim($conn->real_escape_string($_POST['especialidad']));

        if (!empty($id_elegido) && !empty($nombre) && !empty($_POST['password'])) {
            if (strtolower($id_elegido) === 'winderbot') {
                $error = "Ese ID está reservado.";
            } else {
                $verificar = $conn->query("SELECT id FROM usuarios WHERE id = '$id_elegido'");
                if ($verificar->num_rows > 0) {
                    $error = "El ID '<strong>$id_elegido</strong>' ya está ocupado. Intenta con otro.";
                } else {
                    $colores = ['#198754','#dc3545','#fd7e14','#0d6efd','#6f42c1','#db2777','#0891b2','#7c3aed'];
                    $avatar_color = $colores[array_rand($colores)];
                    $sql = "INSERT INTO usuarios (id, nombre, password, grado, seccion, clave, especialidad, avatar_color) 
                            VALUES ('$id_elegido', '$nombre', '$password', '$grado', '$seccion', $clave, '$especialidad', '$avatar_color')";
                    if ($conn->query($sql)) {
                        $success = "¡Registro exitoso! Ya puedes ingresar con tu ID: <strong>$id_elegido</strong>";
                    } else {
                        $error = "Error al registrar. Intenta de nuevo.";
                    }
                }
            }
        } else {
            $error = "Por favor completa todos los campos.";
        }
        
    } elseif ($accion === 'login') {
        $id_ingresado = trim($conn->real_escape_string($_POST['id_usuario']));
        $password = $_POST['password'];
        $res = $conn->query("SELECT * FROM usuarios WHERE id = '$id_ingresado'");
        if ($res && $res->num_rows === 1) {
            $user = $res->fetch_assoc();
            if (password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                $conn->query("UPDATE usuarios SET en_linea = 1 WHERE id = '$id_ingresado'");
                header("Location: index.php");
                exit();
            } else { $error = "Contraseña incorrecta."; }
        } else { $error = "El ID de usuario no existe."; }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WinderChat — Ingreso</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500;600;700&family=Syne:wght@700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #6c47ff;
            --primary-dark: #4f2fde;
            --accent: #00e5a0;
            --bg: #0d0d1a;
            --card: #161628;
            --card2: #1e1e38;
            --text: #e8e8f5;
            --muted: #7a7a9d;
            --border: #2a2a4a;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background: var(--bg);
            min-height: 100vh;
            font-family: 'Space Grotesk', sans-serif;
            color: var(--text);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            overflow: hidden;
        }
        /* Animated background */
        body::before {
            content: '';
            position: fixed; inset: 0; z-index: 0;
            background: radial-gradient(ellipse at 20% 50%, rgba(108,71,255,0.15) 0%, transparent 60%),
                        radial-gradient(ellipse at 80% 20%, rgba(0,229,160,0.1) 0%, transparent 50%),
                        radial-gradient(ellipse at 60% 80%, rgba(108,71,255,0.08) 0%, transparent 50%);
            animation: bgShift 8s ease-in-out infinite alternate;
        }
        @keyframes bgShift {
            0% { opacity: 0.7; }
            100% { opacity: 1; }
        }
        .grid-bg {
            position: fixed; inset: 0; z-index: 0;
            background-image: linear-gradient(var(--border) 1px, transparent 1px),
                              linear-gradient(90deg, var(--border) 1px, transparent 1px);
            background-size: 40px 40px;
            opacity: 0.3;
        }
        .auth-wrapper {
            position: relative; z-index: 1;
            width: 100%; max-width: 480px;
        }
        .brand {
            text-align: center; margin-bottom: 32px;
        }
        .brand-logo {
            font-family: 'Syne', sans-serif;
            font-size: 2.6rem; font-weight: 800;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            -webkit-background-clip: text; -webkit-text-fill-color: transparent;
            letter-spacing: -1px; line-height: 1;
        }
        .brand-sub { color: var(--muted); font-size: 0.88rem; margin-top: 6px; }

        .auth-card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 20px;
            padding: 36px;
            box-shadow: 0 24px 64px rgba(0,0,0,0.5), 0 0 0 1px rgba(108,71,255,0.1);
        }
        .tab-switch {
            display: flex; gap: 4px;
            background: var(--bg); border-radius: 12px;
            padding: 4px; margin-bottom: 28px;
        }
        .tab-btn {
            flex: 1; padding: 10px;
            border: none; background: transparent;
            color: var(--muted); font-family: 'Space Grotesk', sans-serif;
            font-size: 0.9rem; font-weight: 600;
            border-radius: 9px; cursor: pointer;
            transition: all 0.2s;
        }
        .tab-btn.active {
            background: var(--primary);
            color: #fff;
            box-shadow: 0 4px 12px rgba(108,71,255,0.4);
        }
        .form-group { margin-bottom: 16px; }
        .form-label {
            display: block; margin-bottom: 6px;
            font-size: 0.82rem; font-weight: 600;
            color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px;
        }
        .form-control {
            width: 100%; padding: 12px 14px;
            background: var(--card2); border: 1px solid var(--border);
            border-radius: 10px; color: var(--text);
            font-family: 'Space Grotesk', sans-serif; font-size: 0.95rem;
            transition: all 0.2s; outline: none;
        }
        .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(108,71,255,0.2);
        }
        .form-control::placeholder { color: var(--muted); }
        .row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .row-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px; }
        .btn-primary {
            width: 100%; padding: 14px;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            border: none; border-radius: 12px;
            color: #fff; font-family: 'Space Grotesk', sans-serif;
            font-size: 1rem; font-weight: 700; cursor: pointer;
            transition: all 0.2s; margin-top: 8px;
            box-shadow: 0 8px 24px rgba(108,71,255,0.35);
        }
        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 28px rgba(108,71,255,0.5);
        }
        .btn-primary:active { transform: translateY(0); }
        .alert {
            padding: 12px 16px; border-radius: 10px;
            font-size: 0.88rem; margin-bottom: 16px;
        }
        .alert-danger { background: rgba(220,53,69,0.15); border: 1px solid rgba(220,53,69,0.3); color: #f87171; }
        .alert-success { background: rgba(0,229,160,0.1); border: 1px solid rgba(0,229,160,0.3); color: var(--accent); }
        .d-none { display: none !important; }
        .hint { font-size: 0.78rem; color: var(--muted); margin-top: 4px; }
        .register-fields { display: none; }
        .register-fields.show { display: block; }
    </style>
</head>
<body>
<div class="grid-bg"></div>

<div class="auth-wrapper">
    <div class="brand">
        <div class="brand-logo">💬 WinderChat</div>
        <p class="brand-sub">La red social de tu campus escolar</p>
    </div>

    <div class="auth-card">
        <div class="tab-switch">
            <button class="tab-btn active" id="btnLogin" onclick="setMode('login')">Iniciar Sesión</button>
            <button class="tab-btn" id="btnReg" onclick="setMode('registro')">Crear Cuenta</button>
        </div>

        <?php if(!empty($error)): ?>
            <div class="alert alert-danger"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= $error ?></div>
        <?php endif; ?>
        <?php if(!empty($success)): ?>
            <div class="alert alert-success"><i class="bi bi-check-circle-fill me-2"></i><?= $success ?></div>
        <?php endif; ?>

        <form action="login.php" method="POST" id="mainForm">
            <input type="hidden" name="accion" id="accionField" value="login">

            <div class="form-group">
                <label class="form-label" id="labelId">Tu ID de usuario</label>
                <input type="text" name="id_usuario" class="form-control" placeholder="ej: alex99" required autocomplete="off">
                <p class="hint" id="hintId">Usa este ID para que tus amigos te encuentren</p>
            </div>

            <div class="form-group register-fields" id="fieldNombre">
                <label class="form-label">Nombre Completo</label>
                <input type="text" name="nombre" class="form-control" placeholder="Tu nombre real" autocomplete="off">
            </div>

            <div class="form-group">
                <label class="form-label">Contraseña</label>
                <input type="password" name="password" class="form-control" placeholder="••••••••" required>
            </div>

            <div class="register-fields" id="fieldsEscolares">
                <div class="row-2">
                    <div class="form-group">
                        <label class="form-label">Grado</label>
                        <input type="text" name="grado" class="form-control" placeholder="5to Bach.">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Sección</label>
                        <input type="text" name="seccion" class="form-control" placeholder="A">
                    </div>
                </div>
                <div class="row-2">
                    <div class="form-group">
                        <label class="form-label">Clave</label>
                        <input type="number" name="clave" class="form-control" placeholder="15">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Especialidad</label>
                        <input type="text" name="especialidad" class="form-control" placeholder="Computación">
                    </div>
                </div>
            </div>

            <button type="submit" class="btn-primary" id="submitBtn">
                <i class="bi bi-box-arrow-in-right me-2"></i>Ingresar
            </button>
        </form>
    </div>
</div>

<script>
function setMode(mode) {
    const isReg = mode === 'registro';
    document.getElementById('accionField').value = mode;
    document.getElementById('btnLogin').classList.toggle('active', !isReg);
    document.getElementById('btnReg').classList.toggle('active', isReg);
    document.querySelectorAll('.register-fields').forEach(el => {
        el.classList.toggle('show', isReg);
        el.querySelectorAll('input').forEach(i => i.required = isReg);
    });
    document.getElementById('labelId').textContent = isReg ? 'Inventa tu ID único' : 'Tu ID de usuario';
    document.getElementById('hintId').textContent = isReg ? 'Este ID lo usarán tus amigos para agregarte' : 'Ingresa el ID con el que te registraste';
    document.getElementById('submitBtn').innerHTML = isReg
        ? '<i class="bi bi-person-plus me-2"></i>Crear mi cuenta'
        : '<i class="bi bi-box-arrow-in-right me-2"></i>Ingresar';
}
<?php if(!empty($success)): ?>setMode('login');<?php endif; ?>
<?php if(!empty($error) && isset($_POST['accion']) && $_POST['accion']==='registro'): ?>setMode('registro');<?php endif; ?>
</script>
</body>
</html>
