<?php
/**
 * SCRIPT DE DIAGNÓSTICO PROFUNDO: Tiempo de Sesión en Exporte TMO
 * 
 * Este script investiga por qué el campo "Tiempo Sesion" aparece como 0:00:00
 * en el exporte TMO cuando otros campos de tiempo sí tienen valores.
 * 
 * Fecha: 2025-01-XX
 * Problema reportado: tiempo_total_sesion = 0 en exporte TMO
 */

require_once dirname(__DIR__) . '/config.php';

echo "========================================\n";
echo "DIAGNÓSTICO: Tiempo de Sesión en TMO\n";
echo "========================================\n\n";

try {
    $conn = getDBConnection();
    
    // ============================================
    // PASO 1: Verificar estructura de la tabla tiempos
    // ============================================
    echo "1. VERIFICANDO ESTRUCTURA DE LA TABLA 'tiempos'...\n";
    echo "   " . str_repeat("-", 50) . "\n";
    
    $query = "DESCRIBE tiempos";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $columnas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $columnas_relevantes = ['id', 'fecha', 'hora_inicio_sesion', 'hora_fin_sesion', 'tiempo_total_sesion', 'tiempo_activo', 'asesor_cedula', 'estado'];
    $columnas_encontradas = [];
    
    foreach ($columnas as $col) {
        $nombre = $col['Field'];
        if (in_array($nombre, $columnas_relevantes)) {
            $columnas_encontradas[$nombre] = $col;
            echo "   ✓ Campo '{$nombre}': {$col['Type']} " . 
                 ($col['Null'] === 'YES' ? '(NULL permitido)' : '(NOT NULL)') . 
                 " Default: " . ($col['Default'] ?? 'NULL') . "\n";
        }
    }
    
    // Verificar campos críticos
    $campos_criticos = ['hora_inicio_sesion', 'hora_fin_sesion', 'tiempo_total_sesion'];
    $campos_faltantes = [];
    foreach ($campos_criticos as $campo) {
        if (!isset($columnas_encontradas[$campo])) {
            $campos_faltantes[] = $campo;
        }
    }
    
    if (!empty($campos_faltantes)) {
        echo "   ⚠ ERROR: Faltan campos críticos: " . implode(', ', $campos_faltantes) . "\n";
    } else {
        echo "   ✓ Todos los campos críticos están presentes\n";
    }
    echo "\n";
    
    // ============================================
    // PASO 2: Analizar datos reales en la tabla tiempos
    // ============================================
    echo "2. ANALIZANDO DATOS EN LA TABLA 'tiempos'...\n";
    echo "   " . str_repeat("-", 50) . "\n";
    
    // Contar total de sesiones
    $query = "SELECT COUNT(*) as total FROM tiempos";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $total_sesiones = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    echo "   Total de sesiones: {$total_sesiones}\n";
    
    // Contar sesiones con tiempo_total_sesion = 0 o NULL
    $query = "SELECT COUNT(*) as total 
              FROM tiempos 
              WHERE tiempo_total_sesion IS NULL OR tiempo_total_sesion = 0";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $sesiones_sin_tiempo = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    echo "   Sesiones con tiempo_total_sesion = 0 o NULL: {$sesiones_sin_tiempo}\n";
    
    // Contar sesiones sin hora_fin_sesion
    $query = "SELECT COUNT(*) as total 
              FROM tiempos 
              WHERE hora_fin_sesion IS NULL OR hora_fin_sesion = ''";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $sesiones_sin_fin = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    echo "   Sesiones sin hora_fin_sesion: {$sesiones_sin_fin}\n";
    
    // Contar sesiones con hora_fin pero sin tiempo_total
    $query = "SELECT COUNT(*) as total 
              FROM tiempos 
              WHERE (hora_fin_sesion IS NOT NULL AND hora_fin_sesion != '')
              AND (tiempo_total_sesion IS NULL OR tiempo_total_sesion = 0)";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $sesiones_inconsistentes = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    echo "   Sesiones con hora_fin pero tiempo_total = 0: {$sesiones_inconsistentes}\n";
    
    // Contar sesiones con pausas pero sin tiempo_total
    $query = "SELECT COUNT(DISTINCT t.id) as total
              FROM tiempos t
              INNER JOIN pausas p ON t.id = p.sesion_id
              WHERE (t.tiempo_total_sesion IS NULL OR t.tiempo_total_sesion = 0)";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $sesiones_con_pausas_sin_tiempo = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    echo "   Sesiones con pausas pero tiempo_total = 0: {$sesiones_con_pausas_sin_tiempo}\n";
    echo "\n";
    
    // ============================================
    // PASO 3: Ejemplos específicos de sesiones problemáticas
    // ============================================
    echo "3. EJEMPLOS DE SESIONES PROBLEMÁTICAS...\n";
    echo "   " . str_repeat("-", 50) . "\n";
    
    // Buscar sesiones recientes con tiempo_total = 0 pero que tienen pausas
    $query = "SELECT 
                t.id,
                t.fecha,
                t.hora_inicio_sesion,
                t.hora_fin_sesion,
                t.tiempo_total_sesion,
                t.asesor_cedula,
                u.nombre_completo as asesor_nombre,
                COUNT(p.id) as total_pausas,
                COALESCE(SUM(p.duracion_segundos), 0) as tiempo_total_pausas
              FROM tiempos t
              LEFT JOIN usuarios u ON CAST(t.asesor_cedula AS CHAR) = CAST(u.cedula AS CHAR)
              LEFT JOIN pausas p ON t.id = p.sesion_id
              WHERE (t.tiempo_total_sesion IS NULL OR t.tiempo_total_sesion = 0)
              AND t.fecha >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
              GROUP BY t.id, t.fecha, t.hora_inicio_sesion, t.hora_fin_sesion, 
                       t.tiempo_total_sesion, t.asesor_cedula, u.nombre_completo
              ORDER BY t.fecha DESC, t.hora_inicio_sesion DESC
              LIMIT 10";
    
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $sesiones_problematicas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($sesiones_problematicas)) {
        echo "   ✓ No se encontraron sesiones problemáticas recientes\n";
    } else {
        echo "   Se encontraron " . count($sesiones_problematicas) . " sesiones problemáticas:\n\n";
        foreach ($sesiones_problematicas as $idx => $sesion) {
            $num = $idx + 1;
            echo "   Sesión #{$num}:\n";
            echo "      ID: {$sesion['id']}\n";
            echo "      Fecha: {$sesion['fecha']}\n";
            echo "      Asesor: {$sesion['asesor_nombre']} ({$sesion['asesor_cedula']})\n";
            echo "      Hora Inicio: " . ($sesion['hora_inicio_sesion'] ?? 'NULL') . "\n";
            echo "      Hora Fin: " . ($sesion['hora_fin_sesion'] ?? 'NULL') . "\n";
            echo "      Tiempo Total Sesión: " . ($sesion['tiempo_total_sesion'] ?? 'NULL') . " segundos\n";
            echo "      Total Pausas: {$sesion['total_pausas']}\n";
            echo "      Tiempo Total en Pausas: {$sesion['tiempo_total_pausas']} segundos\n";
            
            // Calcular tiempo que debería tener si hora_fin existe
            if (!empty($sesion['hora_fin_sesion']) && !empty($sesion['hora_inicio_sesion'])) {
                $inicio = strtotime($sesion['hora_inicio_sesion']);
                $fin = strtotime($sesion['hora_fin_sesion']);
                if ($inicio && $fin && $fin > $inicio) {
                    $tiempo_calculado = $fin - $inicio;
                    echo "      ⚠ Tiempo Calculado (fin - inicio): {$tiempo_calculado} segundos (" . 
                         gmdate('H:i:s', $tiempo_calculado) . ")\n";
                    echo "      ⚠ DIFERENCIA: tiempo_total_sesion debería ser {$tiempo_calculado} pero es " . 
                         ($sesion['tiempo_total_sesion'] ?? 'NULL') . "\n";
                }
            } else {
                echo "      ⚠ Sesión sin hora_fin_sesion - no se puede calcular tiempo\n";
            }
            echo "\n";
        }
    }
    echo "\n";
    
    // ============================================
    // PASO 4: Verificar lógica de cálculo en el código
    // ============================================
    echo "4. VERIFICANDO LÓGICA DE CÁLCULO EN EL CÓDIGO...\n";
    echo "   " . str_repeat("-", 50) . "\n";
    
    // Buscar funciones que actualizan tiempo_total_sesion
    $archivos_a_revisar = [
        'controller/AsesorController.php',
        'controller/CoordinadorController.php',
        'index.php'
    ];
    
    echo "   Buscando funciones que actualizan 'tiempo_total_sesion'...\n";
    foreach ($archivos_a_revisar as $archivo) {
        $ruta = dirname(__DIR__) . '/' . $archivo;
        if (file_exists($ruta)) {
            $contenido = file_get_contents($ruta);
            $matches = [];
            preg_match_all('/(UPDATE.*tiempos.*tiempo_total_sesion|tiempo_total_sesion.*=.*TIMESTAMPDIFF|TIMESTAMPDIFF.*tiempo_total_sesion)/i', $contenido, $matches);
            if (!empty($matches[0])) {
                echo "   ✓ Encontrado en {$archivo}:\n";
                foreach ($matches[0] as $match) {
                    echo "      - " . substr($match, 0, 100) . "...\n";
                }
            } else {
                echo "   ⚠ No se encontró lógica de actualización en {$archivo}\n";
            }
        }
    }
    echo "\n";
    
    // ============================================
    // PASO 5: Probar cálculo manual
    // ============================================
    echo "5. PRUEBA DE CÁLCULO MANUAL...\n";
    echo "   " . str_repeat("-", 50) . "\n";
    
    // Seleccionar una sesión problemática y calcular su tiempo manualmente
    $query = "SELECT 
                t.id,
                t.fecha,
                t.hora_inicio_sesion,
                t.hora_fin_sesion,
                t.tiempo_total_sesion,
                TIMESTAMPDIFF(SECOND, t.hora_inicio_sesion, t.hora_fin_sesion) as tiempo_calculado_sql
              FROM tiempos t
              WHERE t.hora_fin_sesion IS NOT NULL 
              AND t.hora_fin_sesion != ''
              AND (t.tiempo_total_sesion IS NULL OR t.tiempo_total_sesion = 0)
              LIMIT 5";
    
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $pruebas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($pruebas)) {
        echo "   No hay sesiones con hora_fin para probar cálculo manual\n";
    } else {
        echo "   Probando cálculo con SQL TIMESTAMPDIFF:\n";
        foreach ($pruebas as $prueba) {
            echo "   Sesión ID {$prueba['id']}:\n";
            echo "      hora_inicio: {$prueba['hora_inicio_sesion']}\n";
            echo "      hora_fin: {$prueba['hora_fin_sesion']}\n";
            echo "      tiempo_total_sesion (actual): " . ($prueba['tiempo_total_sesion'] ?? 'NULL') . "\n";
            echo "      tiempo_calculado (SQL): " . ($prueba['tiempo_calculado_sql'] ?? 'NULL') . " segundos\n";
            if ($prueba['tiempo_calculado_sql']) {
                $horas = floor($prueba['tiempo_calculado_sql'] / 3600);
                $minutos = floor(($prueba['tiempo_calculado_sql'] % 3600) / 60);
                $segundos = $prueba['tiempo_calculado_sql'] % 60;
                echo "      Formato H:MM:SS: " . sprintf('%d:%02d:%02d', $horas, $minutos, $segundos) . "\n";
            }
            echo "\n";
        }
    }
    echo "\n";
    
    // ============================================
    // PASO 6: Análisis del exporte TMO
    // ============================================
    echo "6. ANÁLISIS DE LA CONSULTA DEL EXPORTE TMO...\n";
    echo "   " . str_repeat("-", 50) . "\n";
    
    // Simular la consulta que usa el exporte TMO
    $fecha_inicio = date('Y-m-d', strtotime('-7 days'));
    $fecha_fin = date('Y-m-d');
    
    $query = "SELECT 
                t.id as sesion_id,
                t.asesor_cedula, 
                u.nombre_completo as asesor_nombre,
                t.fecha,
                t.hora_inicio_sesion,
                t.hora_fin_sesion,
                t.tiempo_total_sesion,
                t.tiempo_activo,
                t.estado
              FROM tiempos t
              LEFT JOIN usuarios u ON CAST(t.asesor_cedula AS CHAR) = CAST(u.cedula AS CHAR)
              WHERE t.fecha BETWEEN ? AND ?
              ORDER BY t.fecha, t.hora_inicio_sesion
              LIMIT 20";
    
    $stmt = $conn->prepare($query);
    $stmt->execute([$fecha_inicio, $fecha_fin]);
    $resultados_exporte = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "   Simulando consulta del exporte TMO (últimos 7 días, primeras 20 sesiones):\n";
    $con_cero = 0;
    $con_valor = 0;
    foreach ($resultados_exporte as $res) {
        if (empty($res['tiempo_total_sesion']) || $res['tiempo_total_sesion'] == 0) {
            $con_cero++;
            echo "   ⚠ Sesión ID {$res['sesion_id']} ({$res['asesor_nombre']}): tiempo_total_sesion = " . 
                 ($res['tiempo_total_sesion'] ?? 'NULL') . "\n";
        } else {
            $con_valor++;
        }
    }
    echo "   Resumen: {$con_cero} con tiempo = 0, {$con_valor} con tiempo > 0\n";
    echo "\n";
    
    // ============================================
    // PASO 7: CONCLUSIONES Y RECOMENDACIONES
    // ============================================
    echo "7. CONCLUSIONES Y RECOMENDACIONES...\n";
    echo "   " . str_repeat("-", 50) . "\n";
    
    $problemas_identificados = [];
    
    if ($sesiones_sin_tiempo > 0) {
        $problemas_identificados[] = "Hay {$sesiones_sin_tiempo} sesiones con tiempo_total_sesion = 0 o NULL";
    }
    
    if ($sesiones_inconsistentes > 0) {
        $problemas_identificados[] = "Hay {$sesiones_inconsistentes} sesiones con hora_fin pero sin tiempo_total calculado";
    }
    
    if ($sesiones_con_pausas_sin_tiempo > 0) {
        $problemas_identificados[] = "Hay {$sesiones_con_pausas_sin_tiempo} sesiones con pausas pero tiempo_total = 0";
    }
    
    if (empty($problemas_identificados)) {
        echo "   ✓ No se identificaron problemas evidentes en los datos\n";
    } else {
        echo "   PROBLEMAS IDENTIFICADOS:\n";
        foreach ($problemas_identificados as $idx => $problema) {
            echo "   " . ($idx + 1) . ". {$problema}\n";
        }
        echo "\n";
        
        echo "   RECOMENDACIONES:\n";
        echo "   1. Verificar que cuando se cierra una sesión (hora_fin_sesion se establece),\n";
        echo "      el tiempo_total_sesion se calcule y actualice correctamente.\n";
        echo "   2. Si hora_fin_sesion existe pero tiempo_total_sesion = 0, calcular:\n";
        echo "      tiempo_total_sesion = TIMESTAMPDIFF(SECOND, hora_inicio_sesion, hora_fin_sesion)\n";
        echo "   3. Para sesiones activas (sin hora_fin), considerar calcular tiempo hasta ahora:\n";
        echo "      tiempo_total_sesion = TIMESTAMPDIFF(SECOND, hora_inicio_sesion, NOW())\n";
        echo "   4. En el exporte TMO, agregar fallback para calcular tiempo si está en 0:\n";
        echo "      Si tiempo_total_sesion = 0 y hora_fin existe, calcular en PHP\n";
        echo "      Si tiempo_total_sesion = 0 y hora_fin no existe, usar tiempo hasta ahora\n";
    }
    
    echo "\n";
    echo "========================================\n";
    echo "FIN DEL DIAGNÓSTICO\n";
    echo "========================================\n";
    
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
}

