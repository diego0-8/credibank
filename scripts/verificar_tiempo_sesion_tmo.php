<?php
require_once dirname(__DIR__) . '/config.php';

echo "========================================\n";
echo "VERIFICACIÓN: Tiempo de Sesión en Exporte TMO\n";
echo "========================================\n\n";

$conn = getDBConnection();

// Función para formatear segundos a HH:MM:SS
function formatSecondsToHMS($seconds) {
    if ($seconds === null || $seconds < 0) return '00:00:00';
    $hours = floor($seconds / 3600);
    $minutes = floor(($seconds % 3600) / 60);
    $secs = $seconds % 60;
    return sprintf('%d:%02d:%02d', $hours, $minutes, $secs);
}

// Función para convertir HH:MM:SS a segundos
function hmsToSeconds($hms) {
    $parts = explode(':', $hms);
    if (count($parts) != 3) return 0;
    return (int)$parts[0] * 3600 + (int)$parts[1] * 60 + (int)$parts[2];
}

// --- 1. Obtener cédula del asesor "Fernanda Garcés" ---
echo "1. BUSCANDO ASESOR 'Fernanda Garcés'...\n";
$stmt_asesor = $conn->prepare("SELECT cedula, nombre_completo FROM usuarios WHERE nombre_completo LIKE '%Fernanda%Garcés%' OR nombre_completo LIKE '%Fernanda Garcés%' LIMIT 1");
$stmt_asesor->execute();
$asesor_data = $stmt_asesor->fetch(PDO::FETCH_ASSOC);

if (!$asesor_data) {
    echo "   ✗ Asesor 'Fernanda Garcés' no encontrado.\n";
    exit();
}

$asesor_cedula = $asesor_data['cedula'];
$asesor_nombre = $asesor_data['nombre_completo'];
echo "   ✓ Asesor encontrado: {$asesor_nombre} (Cédula: {$asesor_cedula})\n\n";

// --- 2. Obtener sesiones del 6/11/2025 ---
echo "2. OBTENIENDO SESIONES DEL 6/11/2025...\n";
$fecha_analisis = '2025-11-06';

$sql_sesiones = "SELECT
                    id as sesion_id,
                    fecha,
                    hora_inicio_sesion,
                    hora_fin_sesion,
                    tiempo_total_sesion,
                    tiempo_activo,
                    tiempo_pausas,
                    estado
                FROM tiempos
                WHERE asesor_cedula = ? AND fecha = ?
                ORDER BY hora_inicio_sesion";
$stmt_sesiones = $conn->prepare($sql_sesiones);
$stmt_sesiones->execute([$asesor_cedula, $fecha_analisis]);
$sesiones = $stmt_sesiones->fetchAll(PDO::FETCH_ASSOC);

if (empty($sesiones)) {
    echo "   ✗ No se encontraron sesiones para {$asesor_nombre} el {$fecha_analisis}.\n";
    exit();
}

echo "   ✓ Se encontraron " . count($sesiones) . " sesión(es).\n\n";

// --- 3. Analizar cada sesión ---
foreach ($sesiones as $idx => $sesion) {
    $sesion_id = $sesion['sesion_id'];
    $hora_inicio = $sesion['hora_inicio_sesion'];
    $hora_fin = $sesion['hora_fin_sesion'];
    
    echo "========================================\n";
    echo "SESIÓN #" . ($idx + 1) . " (ID: {$sesion_id})\n";
    echo "========================================\n";
    echo "Hora Inicio Sesión: {$hora_inicio}\n";
    echo "Hora Fin Sesión: " . ($hora_fin ?? 'NULL (Sesión Activa)') . "\n";
    echo "Estado: {$sesion['estado']}\n\n";
    
    // --- 3.1. Calcular tiempo total transcurrido ---
    echo "3.1. CÁLCULO DE TIEMPO TOTAL:\n";
    echo "   --------------------------------------------------\n";
    
    $fecha_inicio_dt = new DateTime($fecha_analisis . ' ' . $hora_inicio);
    $tiempo_total_calculado = 0;
    
    if (!empty($hora_fin)) {
        $fecha_fin_dt = new DateTime($fecha_analisis . ' ' . $hora_fin);
        $tiempo_total_calculado = $fecha_fin_dt->getTimestamp() - $fecha_inicio_dt->getTimestamp();
        echo "   Hora Fin existe: {$hora_fin}\n";
        echo "   Tiempo Total = Fin - Inicio\n";
    } else {
        $ahora_dt = new DateTime();
        $tiempo_total_calculado = $ahora_dt->getTimestamp() - $fecha_inicio_dt->getTimestamp();
        echo "   Hora Fin es NULL (Sesión Activa)\n";
        echo "   Tiempo Total = NOW() - Inicio\n";
        echo "   Hora Actual (NOW): " . $ahora_dt->format('H:i:s') . "\n";
    }
    
    $tiempo_total_calculado = max(0, $tiempo_total_calculado);
    echo "   Tiempo Total Calculado: {$tiempo_total_calculado} segundos (" . formatSecondsToHMS($tiempo_total_calculado) . ")\n";
    echo "   Tiempo Total en BD: " . ($sesion['tiempo_total_sesion'] ?? 'NULL') . " segundos (" . formatSecondsToHMS($sesion['tiempo_total_sesion'] ?? 0) . ")\n\n";
    
    // --- 3.2. Obtener y sumar todas las pausas ---
    echo "3.2. CÁLCULO DE TIEMPO DE PAUSAS:\n";
    echo "   --------------------------------------------------\n";
    
    $sql_pausas = "SELECT
                        id,
                        tipo_pausa,
                        hora_inicio,
                        hora_fin,
                        duracion_segundos,
                        estado
                    FROM pausas
                    WHERE sesion_id = ?
                    ORDER BY hora_inicio";
    $stmt_pausas = $conn->prepare($sql_pausas);
    $stmt_pausas->execute([$sesion_id]);
    $pausas = $stmt_pausas->fetchAll(PDO::FETCH_ASSOC);
    
    $total_pausas_segundos = 0;
    if (empty($pausas)) {
        echo "   No hay pausas registradas para esta sesión.\n";
    } else {
        echo "   Total de pausas: " . count($pausas) . "\n";
        foreach ($pausas as $pausa) {
            $duracion = $pausa['duracion_segundos'] ?? 0;
            $total_pausas_segundos += $duracion;
            $hora_pausa = $pausa['hora_inicio'] ? date('H:i:s', strtotime($pausa['hora_inicio'])) : 'N/A';
            echo "     - {$pausa['tipo_pausa']}: {$duracion}s (" . formatSecondsToHMS($duracion) . ") - Hora: {$hora_pausa}\n";
        }
    }
    
    echo "   Suma Total de Pausas: {$total_pausas_segundos} segundos (" . formatSecondsToHMS($total_pausas_segundos) . ")\n";
    echo "   Tiempo Pausas en BD: " . ($sesion['tiempo_pausas'] ?? 'NULL') . " segundos (" . formatSecondsToHMS($sesion['tiempo_pausas'] ?? 0) . ")\n\n";
    
    // --- 3.3. Calcular tiempo activo esperado ---
    echo "3.3. CÁLCULO DE TIEMPO ACTIVO:\n";
    echo "   --------------------------------------------------\n";
    
    $tiempo_activo_calculado = max(0, $tiempo_total_calculado - $total_pausas_segundos);
    $tiempo_activo_bd = $sesion['tiempo_activo'] ?? 0;
    
    echo "   Fórmula: Tiempo Activo = Tiempo Total - Tiempo Pausas\n";
    echo "   Tiempo Activo Calculado: {$tiempo_activo_calculado} segundos (" . formatSecondsToHMS($tiempo_activo_calculado) . ")\n";
    echo "   Tiempo Activo en BD: {$tiempo_activo_bd} segundos (" . formatSecondsToHMS($tiempo_activo_bd) . ")\n\n";
    
    // --- 3.4. Simular lo que hace el exporte TMO ---
    echo "3.4. SIMULACIÓN DEL EXPORTE TMO:\n";
    echo "   --------------------------------------------------\n";
    
    // Simular la lógica del exporte
    $tiempo_pausas_exporte = $total_pausas_segundos;
    $tiempo_total_exporte = 0;
    $es_sesion_activa = empty($hora_fin);
    
    if (!empty($hora_inicio) && !empty($fecha_analisis)) {
        if (!empty($hora_fin)) {
            $fecha_inicio_str = $fecha_analisis . ' ' . $hora_inicio;
            $fecha_fin_str = $fecha_analisis . ' ' . $hora_fin;
            $inicio_timestamp = strtotime($fecha_inicio_str);
            $fin_timestamp = strtotime($fecha_fin_str);
            if ($inicio_timestamp && $fin_timestamp && $fin_timestamp > $inicio_timestamp) {
                $tiempo_total_exporte = $fin_timestamp - $inicio_timestamp;
            }
        } else {
            $fecha_inicio_str = $fecha_analisis . ' ' . $hora_inicio;
            $inicio_timestamp = strtotime($fecha_inicio_str);
            if ($inicio_timestamp) {
                $tiempo_total_exporte = time() - $inicio_timestamp;
            }
        }
    }
    
    if ($tiempo_total_exporte == 0 && !$es_sesion_activa) {
        $tiempo_total_exporte = $sesion['tiempo_total_sesion'] ?? 0;
    }
    
    $tiempo_sesion_exporte = max(0, $tiempo_total_exporte - $tiempo_pausas_exporte);
    
    echo "   Lógica del Exporte:\n";
    echo "     - Es Sesión Activa: " . ($es_sesion_activa ? 'Sí' : 'No') . "\n";
    echo "     - Tiempo Total (Exporte): {$tiempo_total_exporte} segundos (" . formatSecondsToHMS($tiempo_total_exporte) . ")\n";
    echo "     - Tiempo Pausas (Exporte): {$tiempo_pausas_exporte} segundos (" . formatSecondsToHMS($tiempo_pausas_exporte) . ")\n";
    echo "     - Tiempo Sesión (Exporte) = Total - Pausas: {$tiempo_sesion_exporte} segundos (" . formatSecondsToHMS($tiempo_sesion_exporte) . ")\n\n";
    
    // --- 3.5. Comparación y verificación ---
    echo "3.5. VERIFICACIÓN Y COMPARACIÓN:\n";
    echo "   --------------------------------------------------\n";
    
    $diferencia = abs($tiempo_sesion_exporte - $tiempo_activo_calculado);
    $diferencia_porcentaje = $tiempo_activo_calculado > 0 ? ($diferencia / $tiempo_activo_calculado) * 100 : 0;
    
    echo "   Tiempo Activo Esperado (Calculado): " . formatSecondsToHMS($tiempo_activo_calculado) . "\n";
    echo "   Tiempo Sesión que mostrará Exporte: " . formatSecondsToHMS($tiempo_sesion_exporte) . "\n";
    echo "   Diferencia: {$diferencia} segundos (" . formatSecondsToHMS($diferencia) . ") - {$diferencia_porcentaje}%\n\n";
    
    if ($diferencia <= 5) {
        echo "   ✓ CORRECTO: El exporte mostrará el tiempo correcto (diferencia <= 5 segundos)\n";
    } elseif ($diferencia <= 60) {
        echo "   ⚠ ADVERTENCIA: Hay una pequeña diferencia (diferencia <= 1 minuto)\n";
    } else {
        echo "   ✗ ERROR: Hay una diferencia significativa (diferencia > 1 minuto)\n";
        echo "   Posibles causas:\n";
        echo "     - El tiempo_total no se está calculando correctamente\n";
        echo "     - Las pausas no se están sumando correctamente\n";
        echo "     - Hay un problema con la zona horaria o el formato de fecha/hora\n";
    }
    
    // Verificar si tiempo_total - tiempo_pausas = tiempo_activo
    $verificacion_formula = ($tiempo_total_calculado - $total_pausas_segundos) == $tiempo_activo_calculado;
    if ($verificacion_formula) {
        echo "   ✓ La fórmula (Tiempo Total - Pausas = Tiempo Activo) es correcta\n";
    } else {
        echo "   ✗ ERROR: La fórmula no coincide\n";
        echo "     Tiempo Total ({$tiempo_total_calculado}) - Pausas ({$total_pausas_segundos}) = " . ($tiempo_total_calculado - $total_pausas_segundos) . "\n";
        echo "     Pero Tiempo Activo Calculado = {$tiempo_activo_calculado}\n";
    }
    
    echo "\n";
}

echo "========================================\n";
echo "FIN DE LA VERIFICACIÓN\n";
echo "========================================\n";

