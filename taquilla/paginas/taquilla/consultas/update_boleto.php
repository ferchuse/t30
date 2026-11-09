<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../../conexi.php';
require_once __DIR__ . '/edicion_pagos_boleto.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { responderEdicionBoleto(405, ['error'=>'Método no permitido.']); }
$usuario = requerirPermisoEdicionBoleto($link);
$folio = filter_var($_POST['id_boletos'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
if (!$folio) { responderEdicionBoleto(400, ['error'=>'Folio inválido.']); }

mysqli_begin_transaction($link);
try {
    $resultado = mysqli_query($link, "SELECT * FROM boletos WHERE id_boletos={$folio} FOR UPDATE");
    if (!$resultado) { throw new RuntimeException('No se pudo consultar el boleto.'); }
    $anterior = $resultado->fetch_assoc();
    if (!$anterior) { throw new InvalidArgumentException('Boleto no encontrado.'); }

    $anticipos = cargarAnticiposBoleto($link, $folio, true);
    $anticipo = $anticipos['anticipo_centavos'];
    $vinculadas = array_column($anticipos['recolecciones'], null, 'id_recoleccion');
    $anticiposNuevos = $_POST['anticipos'] ?? [];
    if (!is_array($anticiposNuevos)) { throw new InvalidArgumentException('Los anticipos no son válidos.'); }
    $cambiosAnticipo = [];
    foreach ($anticiposNuevos as $id => $datos) {
        if (!isset($vinculadas[$id]) || !is_array($datos)) {
            throw new InvalidArgumentException('La recolección no está vinculada a este boleto.');
        }
        $previo = $vinculadas[$id];
        $importe = importeEdicionCentavos($datos['importe'] ?? '');
        $importeAnterior = (int)round((float)$previo['anticipo'] * 100);
        $forma = $datos['forma_pago'] ?? '';
        $referencia = $datos['referencia'] ?? '';
        if (!is_string($forma) || !is_string($referencia) || strlen($referencia) > 255) {
            throw new InvalidArgumentException('Verifica la forma de pago y la referencia del anticipo.');
        }
        if ($importe !== $importeAnterior || $forma !== (string)$previo['forma_pago'] || $referencia !== (string)$previo['referencia']) {
            if (!in_array($forma, ['Efectivo','Tarjeta','Transferencia'], true) && ($forma !== '' || $importe > 0)) {
                throw new InvalidArgumentException('Selecciona una forma de pago válida para el anticipo.');
            }
            $cambiosAnticipo[$id] = [number_format($importe / 100, 2, '.', ''), $forma === '' ? null : $forma, $referencia];
        }
        $anticipo += $importe - $importeAnterior;
    }
    $total = importeEdicionCentavos($_POST['total'] ?? '');
    $liquidacion = 0;
    foreach (['efectivo','tarjeta','transferencia'] as $campo) {
        $pago = $_POST[$campo] ?? (string)$anterior[$campo];
        $liquidacion += importeEdicionCentavos($pago === '' ? '0' : $pago);
    }
    if ($anticipo + $liquidacion !== $total) {
        throw new InvalidArgumentException('El anticipo más los pagos de liquidación deben sumar el importe total del boleto.');
    }

    $campos = ['num_eco','total','efectivo','tarjeta','transferencia','id_conductores','id_usuarios','destino','origen','facturar','taquilla','id_terminal','forma_pago'];
    $cambios = [];
    foreach ($campos as $campo) {
        if (!isset($_POST[$campo]) || !is_string($_POST[$campo])) { continue; }
        $valor = $_POST[$campo];
        if (in_array($campo, ['efectivo','tarjeta','transferencia'], true) && $valor === '') { $valor = '0'; }
        if (in_array($campo, ['num_eco','id_conductores','id_usuarios','id_terminal'], true) && $valor === '') {
            $valor = '0';
        }
        if ($valor == $anterior[$campo]) { continue; }
        $nuevo = mysqli_real_escape_string($link, $valor);
        $previo = mysqli_real_escape_string($link, (string)$anterior[$campo]);
        $cambios[] = "{$campo}='{$nuevo}'";
        if (!mysqli_query($link, "INSERT INTO boletos_historial (id_boletos,fecha_historial,campo,valor_anterior,valor_nuevo,id_usuarios)
            VALUES ({$folio},NOW(),'{$campo}','{$previo}','{$nuevo}',{$usuario})")) {
            throw new RuntimeException('No se pudo guardar el historial.');
        }
    }
    if ($cambios && !mysqli_query($link, 'UPDATE boletos SET ' . implode(', ', $cambios) . " WHERE id_boletos={$folio}")) {
        throw new RuntimeException('No se pudo guardar el boleto.');
    }
    if ($cambiosAnticipo) {
        $q = mysqli_prepare($link, 'UPDATE recolecciones SET anticipo=?, forma_pago=?, referencia=? WHERE id_recoleccion=? AND id_boletos=?');
        if (!$q) { throw new RuntimeException('No se pudo preparar el guardado del anticipo.'); }
        $folioTexto = (string)$folio;
        foreach ($cambiosAnticipo as $id => $datos) {
            list($importe, $forma, $referencia) = $datos;
            if (!mysqli_stmt_bind_param($q, 'sssis', $importe, $forma, $referencia, $id, $folioTexto) || !mysqli_stmt_execute($q)) {
                throw new RuntimeException('No se pudo guardar el anticipo.');
            }
        }
        mysqli_stmt_close($q);
    }
    mysqli_commit($link);
    responderEdicionBoleto(200, ['estatus'=>'success','mensaje'=>'Guardado correctamente.']);
} catch (InvalidArgumentException $e) {
    mysqli_rollback($link);
    responderEdicionBoleto(200, ['estatus'=>'error','error'=>$e->getMessage()]);
} catch (Exception $e) {
    mysqli_rollback($link);
    error_log('update_boleto: ' . $e->getMessage());
    responderEdicionBoleto(500, ['estatus'=>'error','error'=>'No fue posible guardar el boleto.']);
}
