<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../../conexi.php';
require_once __DIR__ . '/edicion_pagos_boleto.php';
requerirPermisoEdicionBoleto($link);
$folio = filter_var($_GET['id_boletos'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
if (!$folio) { responderEdicionBoleto(400, ['error'=>'Folio inválido.']); }
try {
    $resultado = mysqli_query($link, "SELECT * FROM boletos WHERE id_boletos={$folio}");
    if (!$resultado) { throw new RuntimeException('No se pudo consultar el boleto.'); }
    $boleto = $resultado->fetch_assoc();
    if (!$boleto) { responderEdicionBoleto(404, ['error'=>'Boleto no encontrado.']); }
    responderEdicionBoleto(200, ['data'=>$boleto] + cargarAnticiposBoleto($link, $folio));
} catch (Exception $e) {
    responderEdicionBoleto(500, ['error'=>'No fue posible cargar los datos del boleto.']);
}
