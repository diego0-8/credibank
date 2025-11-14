<?php
require_once dirname(__DIR__) . '/config.php';

echo "========================================\n";
echo "DIAGNÓSTICO: Tiempo de Sesión en Exportación TMO\n";
echo "========================================\n\n";

$conn = getDBConnection();

// --- 1. Obtener cédula del asesor "Fernanda Garcés" ---
echo "1. BUSCANDO CÉDULA DE ASESOR 'Fernanda Garcés'...\n";
$stmt_asesor = $conn->prepare("SELECT cedula, nombre_completo FROM usuarios WHERE nombre_completo LIKE '%Fernanda%Garcés%' OR nombre_completo LIKE '%Fernanda Garcés%' LIMIT 1");
$stmt_asesor->execute();
$asesor_data = $stmt_asesor->fetch(PDO::FETCH_ASSOC);

if (!$asesor_data) {
    echo "   ✗ Asesor 'Fernanda Garcés' no encontrado. Buscando variaciones...\n";
    $stmt_asesor2 = $conn->prepare("SELECT cedula, nombre_completo FROM usuarios WHERE nombre_completo LIKE '%Fernanda%' LIMIT 5");
    $stmt_asesor2->execute();
    $asesores = $stmt_asesor2->fetchAll(PDO::FETCH_ASSOC);
    if (empty($asesores)) {
        echo "   ✗ No se encontraron asesores con 'Fernanda' en el nombre.\n";
        exit();
    }
    echo "   Asesores encontrados:\n";
    foreach ($asesores as $a) {
        echo "     - {$a['nombre_completo']} (Cédula: {$a['cedula']})\n";
    }
    $asesor_data = $asesores[0];
}

$asesor_cedula = $asesor_data['cedula'];
$asesor_nombre = $asesor_data['nombre_completo'];
echo "   ✓ Asesor encontrado: {$asesor_nombre} (Cédula: {$asesor_cedula})\n\n";

// --- 2. Buscar sesiones del 6/11/2025 que inician a las 9:07:36 ---
echo "2. BUSCANDO SESIONES DEL 6/11/2025 QUE INICIAN A LAS 9:07:36...\n";
$fecha_sesion = '2025-11-06';
$hora_inicio_sesion = '09:07:36';

$stmt_sesion = $conn->prepare("SELECT
                                    id,
                                    fecha,
                                    hora_inicio_sesion,
                                    hora_fin_sesion,
                                    tiempo_total_sesion,
                                    tiempo_activo,
                                    tiempo_pausas,
                                    estado
                                FROM tiempos
                                WHERE asesor_cedula = ?
                                AND fecha = ?
                                AND hora_inicio_sesion = ?
                                ORDER BY id DESC");
$stmt_sesion->execute([$asesor_cedula, $fecha_sesion, $hora_inicio_sesion]);
$sesiones = $stmt_sesion->fetchAll(PDO::FETCH_ASSOC);

if (empty($sesiones)) {
    echo "   ✗ No se encontraron sesiones con esos criterios.\n";
    echo "   Buscando todas las sesiones del 6/11/2025 para este asesor...\n";
    $stmt_todas = $conn->prepare("SELECT
                                        id,
                                        fecha,
                                        hora_inicio_sesion,
                                        hora_fin_sesion,
                                        tiempo_total_sesion,
                                        tiempo_activo,
                                        tiempo_pausas,
                                        estado
                                    FROM tiempos
                                    WHERE asesor_cedula = ?
                                    AND fecha = ?
                                    ORDER BY hora_inicio_sesion");
    $stmt_todas->execute([$asesor_cedula, $fecha_sesion]);
    $sesiones = $stmt_todas->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($sesiones)) {
        echo "   ✗ No se encontraron sesiones para este asesor en esa fecha.\n";
        exit();
    }
}

echo "   ✓ Se encontraron " . count($sesiones) . " sesión(es).\n\n";

// --- 3. Analizar cada sesión ---
foreach ($sesiones as $idx => $sesion_db) {
    $num = $idx + 1;
    echo "3. SESIÓN #{$num} (ID: {$sesion_db['id']}):\n";
    echo "   --------------------------------------------------\n";
    echo "   ID Sesión: " . $sesion_db['id'] . "\n";
    echo "   Fecha: " . $sesion_db['fecha'] . "\n";
    echo "   Hora Inicio Sesión: " . $sesion_db['hora_inicio_sesion'] . "\n";
    echo "   Hora Fin Sesión: " . ($sesion_db['hora_fin_sesion'] ?? 'NULL') . "\n";
    echo "   tiempo_total_sesion (BD): " . ($sesion_db['tiempo_total_sesion'] ?? 'NULL') . " segundos\n";
    echo "   tiempo_pausas (BD): " . ($sesion_db['tiempo_pausas'] ?? 'NULL') . " segundos\n";
    echo "   tiempo_activo (BD): " . ($sesion_db['tiempo_activo'] ?? 'NULL') . " segundos\n";
    echo "   Estado: " . $sesion_db['estado'] . "\n\n";
    
    // --- 4. Obtener pausas de esta sesión ---
    echo "4. PAUSAS DE LA SESIÓN #{$num}:\n";
    echo "   --------------------------------------------------\n";
    $stmt_pausas = $conn->prepare("SELECT
                                        id,
                                        tipo_pausa,
                                        hora_inicio,
                                        hora_fin,
                                        duracion_segundos,
                                        estado
                                    FROM pausas
                                    WHERE sesion_id = ?
                                    ORDER BY hora_inicio");
    $stmt_pausas->execute([$sesion_db['id']]);
    $pausas = $stmt_pausas->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($pausas)) {
        echo "   No hay pausas registradas para esta sesión.\n";
        $tiempo_pausas_calculado = 0;
    } else {
        echo "   Total de pausas: " . count($pausas) . "\n";
        $tiempo_pausas_calculado = 0;
        foreach ($pausas as $pausa) {
            $duracion = $pausa['duracion_segundos'] ?? 0;
            $tiempo_pausas_calculado += $duracion;
            $horas = floor($duracion / 3600);
            $minutos = floor(($duracion % 3600) / 60);
            $segundos = $duracion % 60;
            $formato = sprintf('%d:%02d:%02d', $horas, $minutos, $segundos);
            echo "     - {$pausa['tipo_pausa']}: {$duracion}s ({$formato}) - Estado: {$pausa['estado']}\n";
        }
        echo "   Suma total de pausas: {$tiempo_pausas_calculado} segundos\n";
    }
    echo "\n";
    
    // --- 5. Calcular tiempos esperados manualmente ---
    echo "5. CÁLCULOS MANUALES ESPERADOS (Sesión #{$num}):\n";
    echo "   --------------------------------------------------\n";
    
    $inicio_dt = new DateTime($sesion_db['fecha'] . ' ' . $sesion_db['hora_inicio_sesion']);
    $fin_dt_manual = !empty($sesion_db['hora_fin_sesion']) 
        ? new DateTime($sesion_db['fecha'] . ' ' . $sesion_db['hora_fin_sesion']) 
        : new DateTime(); // Usar NOW si no hay hora_fin
    
    $total_sesion_calculado = $fin_dt_manual->getTimestamp() - $inicio_dt->getTimestamp();
    $activo_calculado = max(0, $total_sesion_calculado - $tiempo_pausas_calculado);
    
    // Función para formatear segundos a HH:MM:SS
    function formatSecondsToHMS($seconds) {
        if ($seconds === null || $seconds < 0) return '00:00:00';
        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);
        $secs = $seconds % 60;
        return sprintf('%d:%02d:%02d', $hours, $minutes, $secs);
    }
    
    echo "   Hora Inicio: " . $inicio_dt->format('H:i:s') . "\n";
    echo "   Hora Fin: " . $fin_dt_manual->format('H:i:s') . " (" . (empty($sesion_db['hora_fin_sesion']) ? 'NOW() - Sesión activa' : 'Desde BD') . ")\n";
    echo "   Tiempo Total Sesión (calculado): {$total_sesion_calculado} segundos (" . formatSecondsToHMS($total_sesion_calculado) . ")\n";
    echo "   Tiempo Pausas (suma de pausas): {$tiempo_pausas_calculado} segundos (" . formatSecondsToHMS($tiempo_pausas_calculado) . ")\n";
    echo "   Tiempo Activo (calculado): {$activo_calculado} segundos (" . formatSecondsToHMS($activo_calculado) . ")\n\n";
    
    // --- 6. Comparación con valores de BD ---
    echo "6. COMPARACIÓN CON VALORES DE BD (Sesión #{$num}):\n";
    echo "   --------------------------------------------------\n";
    
    $problemas_encontrados = false;
    
    $tiempo_total_bd = $sesion_db['tiempo_total_sesion'] ?? 0;
    $tiempo_activo_bd = $sesion_db['tiempo_activo'] ?? 0;
    $tiempo_pausas_bd = $sesion_db['tiempo_pausas'] ?? 0;
    
    if ($tiempo_total_bd != $total_sesion_calculado) {
        echo "   ⚠ DISCREPANCIA: tiempo_total_sesion en BD ({$tiempo_total_bd}s = " . formatSecondsToHMS($tiempo_total_bd) . ") difiere del calculado ({$total_sesion_calculado}s = " . formatSecondsToHMS($total_sesion_calculado) . ").\n";
        $problemas_encontrados = true;
    } else {
        echo "   ✓ tiempo_total_sesion en BD coincide con el calculado.\n";
    }
    
    if ($tiempo_activo_bd != $activo_calculado) {
        echo "   ⚠ DISCREPANCIA: tiempo_activo en BD ({$tiempo_activo_bd}s = " . formatSecondsToHMS($tiempo_activo_bd) . ") difiere del calculado ({$activo_calculado}s = " . formatSecondsToHMS($activo_calculado) . ").\n";
        echo "      Diferencia: " . abs($tiempo_activo_bd - $activo_calculado) . " segundos\n";
        $problemas_encontrados = true;
    } else {
        echo "   ✓ tiempo_activo en BD coincide con el calculado.\n";
    }
    
    if ($tiempo_pausas_bd != $tiempo_pausas_calculado) {
        echo "   ⚠ DISCREPANCIA: tiempo_pausas en BD ({$tiempo_pausas_bd}s) difiere de la suma de pausas ({$tiempo_pausas_calculado}s).\n";
        $problemas_encontrados = true;
    } else {
        echo "   ✓ tiempo_pausas en BD coincide con la suma de pausas.\n";
    }
    
    // --- 7. Simular lo que hace el exporte ---
    echo "\n7. SIMULACIÓN DEL EXPORTE TMO (Sesión #{$num}):\n";
    echo "   --------------------------------------------------\n";
    
    // Simular la lógica del exporte
    $tiempo_sesion_exporte = $sesion_db['tiempo_activo'] ?? 0;
    
    if ($tiempo_sesion_exporte == 0 || $tiempo_sesion_exporte === null) {
        echo "   ⚠ tiempo_activo es 0 o NULL, el exporte intentará calcularlo...\n";
        $tiempo_total = $sesion_db['tiempo_total_sesion'] ?? 0;
        $tiempo_pausas = $tiempo_pausas_calculado;
        
        if ($tiempo_total == 0) {
            // Calcular desde hora_inicio hasta hora_fin (o NOW)
            if (!empty($sesion_db['hora_fin_sesion'])) {
                $fecha_inicio = $sesion_db['fecha'] . ' ' . $sesion_db['hora_inicio_sesion'];
                $fecha_fin = $sesion_db['fecha'] . ' ' . $sesion_db['hora_fin_sesion'];
                $inicio_timestamp = strtotime($fecha_inicio);
                $fin_timestamp = strtotime($fecha_fin);
                if ($inicio_timestamp && $fin_timestamp && $fin_timestamp > $inicio_timestamp) {
                    $tiempo_total = $fin_timestamp - $inicio_timestamp;
                }
            } else {
                $fecha_inicio = $sesion_db['fecha'] . ' ' . $sesion_db['hora_inicio_sesion'];
                $inicio_timestamp = strtotime($fecha_inicio);
                if ($inicio_timestamp) {
                    $tiempo_total = time() - $inicio_timestamp;
                }
            }
        }
        
        $tiempo_sesion_exporte = max(0, $tiempo_total - $tiempo_pausas);
        echo "   Tiempo calculado por el exporte: {$tiempo_sesion_exporte}s (" . formatSecondsToHMS($tiempo_sesion_exporte) . ")\n";
    } else {
        echo "   Tiempo usado por el exporte (desde BD): {$tiempo_sesion_exporte}s (" . formatSecondsToHMS($tiempo_sesion_exporte) . ")\n";
    }
    
    echo "   Tiempo esperado (activo real): {$activo_calculado}s (" . formatSecondsToHMS($activo_calculado) . ")\n";
    
    if ($tiempo_sesion_exporte != $activo_calculado) {
        echo "   ⚠ PROBLEMA: El exporte mostrará " . formatSecondsToHMS($tiempo_sesion_exporte) . " pero debería mostrar " . formatSecondsToHMS($activo_calculado) . "\n";
    } else {
        echo "   ✓ El exporte mostrará el tiempo correcto.\n";
    }
    
    echo "\n";
}

echo "========================================\n";
echo "FIN DEL DIAGNÓSTICO\n";
echo "========================================\n";

