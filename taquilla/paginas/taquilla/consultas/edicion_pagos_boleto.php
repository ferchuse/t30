<?php
function responderEdicionBoleto($codigo, $datos) {
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

function requerirPermisoEdicionBoleto($link) {
    $usuario = filter_var($_COOKIE['id_usuarios'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (!$usuario) { responderEdicionBoleto(401, ['error'=>'La sesión ha caducado.']); }
    require_once __DIR__ . '/../../../funciones/dame_permiso.php';
    if (!in_array(dame_permiso('boletos_vendidos.php', $link), ['Administrador','Supervisor','Escritura'], true)) {
        responderEdicionBoleto(403, ['error'=>'No tienes permiso para editar boletos.']);
    }
    return $usuario;
}

function cargarAnticiposBoleto($link, $folio, $bloquear = false) {
    $q = mysqli_prepare($link, 'SELECT id_recoleccion, anticipo, forma_pago, referencia, restante FROM recolecciones WHERE id_boletos=? ORDER BY id_recoleccion' . ($bloquear ? ' FOR UPDATE' : ''));
    $folioTexto = (string)$folio;
    if (!$q || !mysqli_stmt_bind_param($q, 's', $folioTexto) || !mysqli_stmt_execute($q)) {
        throw new RuntimeException('No se pudo consultar el anticipo.');
    }
    $resultado = mysqli_stmt_get_result($q);
    $recolecciones = [];
    $centavos = 0;
    while ($fila = $resultado->fetch_assoc()) {
        $recolecciones[] = $fila;
        $centavos += (int)round((float)$fila['anticipo'] * 100);
    }
    mysqli_stmt_close($q);
    return ['recolecciones'=>$recolecciones, 'anticipo_centavos'=>$centavos];
}

function importeEdicionCentavos($valor) {
    if (!is_string($valor) || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $valor)) {
        throw new InvalidArgumentException('Verifica que los importes tengan hasta dos decimales y no sean negativos.');
    }
    return (int)round((float)$valor * 100);
}
