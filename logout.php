<?php
include 'conexion.php';
session_start();
if (isset($_SESSION['user_id'])) {
    $uid = $conn->real_escape_string($_SESSION['user_id']);
    $conn->query("UPDATE usuarios SET en_linea = 0 WHERE id = '$uid'");
}
session_unset();
session_destroy();
header("Location: login.php");
exit;
?>
