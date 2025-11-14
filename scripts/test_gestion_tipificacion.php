<?php
/**
 * SCRIPT DE PRUEBA PARA VERIFICAR EL GUARDADO DE GESTIONES
 * CON EL NUEVO ÁRBOL DE TIPIFICACIÓN Y CAMPOS FECHA/VALOR
 * 
 * Este script prueba:
 * 1. Verificar que la tabla gestiones tiene los campos fecha_pago y valor_pago
 * 2. Probar guardar una gestión con ACUERDO DE PAGO (con fecha y valor)
 * 3. Probar guardar una gestión con COMPROMISO DE PAGO (con fecha y valor)
 * 4. Probar guardar una gestión normal (sin fecha ni valor)
 * 5. Verificar que los datos se guardan correctamente
 */

// Ajustar ruta según desde dónde se ejecute el script
$base_path = dirname(__DIR__);
require_once $base_path . '/config.php';

echo "=== PRUEBA DE GESTIONES CON NUEVO ÁRBOL DE TIPIFICACIÓN ===\n\n";

try {
    $conn = getDBConnection();
    
    // ============================================
    // 1. VERIFICAR ESTRUCTURA DE LA TABLA
    // ============================================
    echo "1. Verificando estructura de la tabla gestiones...\n";
    
    $sql_estructura = "SHOW COLUMNS FROM gestiones LIKE '%pago%'";
    $stmt = $conn->query($sql_estructura);
    $campos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $tiene_fecha_pago = false;
    $tiene_valor_pago = false;
    
    foreach ($campos as $campo) {
        if ($campo['Field'] === 'fecha_pago') {
            $tiene_fecha_pago = true;
            echo "   ✓ Campo 'fecha_pago' encontrado (Tipo: {$campo['Type']})\n";
        }
        if ($campo['Field'] === 'valor_pago') {
            $tiene_valor_pago = true;
            echo "   ✓ Campo 'valor_pago' encontrado (Tipo: {$campo['Type']})\n";
        }
    }
    
    if (!$tiene_fecha_pago || !$tiene_valor_pago) {
        echo "   ✗ ERROR: Faltan campos fecha_pago o valor_pago.\n";
        echo "   Por favor ejecute: mysql -u root crediBanco < database/agregar_campos_fecha_valor_gestiones.sql\n\n";
        exit(1);
    }
    
    echo "\n";
    
    // ============================================
    // 2. OBTENER UN ASESOR Y CLIENTE PARA PRUEBAS
    // ============================================
    echo "2. Obteniendo datos de prueba (asesor y cliente)...\n";
    
    // Obtener primer asesor activo
    $sql_asesor = "SELECT cedula, nombre_completo FROM usuarios WHERE rol = 'asesor' AND estado = 'activo' LIMIT 1";
    $stmt = $conn->query($sql_asesor);
    $asesor = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$asesor) {
        echo "   ✗ ERROR: No hay asesores activos en la base de datos.\n";
        exit(1);
    }
    echo "   ✓ Asesor encontrado: {$asesor['nombre_completo']} (Cédula: {$asesor['cedula']})\n";
    
    // Obtener primer comercio/cliente
    $sql_cliente = "SELECT id, nombre_comercio FROM comercio LIMIT 1";
    $stmt = $conn->query($sql_cliente);
    $cliente = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$cliente) {
        echo "   ✗ ERROR: No hay clientes/comercios en la base de datos.\n";
        exit(1);
    }
    echo "   ✓ Cliente encontrado: {$cliente['nombre_comercio']} (ID: {$cliente['id']})\n\n";
    
    // ============================================
    // 3. PRUEBA 1: GESTIÓN CON ACUERDO DE PAGO
    // ============================================
    echo "3. PRUEBA 1: Guardando gestión con ACUERDO DE PAGO (fecha y valor)...\n";
    
    require_once $base_path . '/models/Gestion.php';
    
    $datos_acuerdo = [
        'asesor_cedula' => $asesor['cedula'],
        'cliente_id' => $cliente['id'],
        'canal_contacto' => 'llamada',
        'contrato_id' => null,
        'nivel1_tipo' => 'hacer_llamada',
        'nivel2_clasificacion' => '1.1', // ACUERDO DE PAGO
        'nivel3_detalle' => '1',
        'observaciones' => 'PRUEBA: Acuerdo de pago por $500.000 el 2025-02-15',
        'llamada_telefonica' => 'si',
        'whatsapp' => 'no',
        'correo_electronico' => 'no',
        'sms' => 'no',
        'correo_fisico' => 'no',
        'mensajeria_aplicacion' => 'no',
        'duracion_segundos' => 120,
        'fecha_pago' => '2025-02-15',
        'valor_pago' => 500000.00
    ];
    
    $resultado_acuerdo = Gestion::crear($datos_acuerdo);
    
    if ($resultado_acuerdo['success']) {
        echo "   ✓ Gestión guardada exitosamente (ID: {$resultado_acuerdo['id']})\n";
        
        // Verificar que se guardó correctamente
        $sql_verificar = "SELECT * FROM gestiones WHERE id = ?";
        $stmt = $conn->prepare($sql_verificar);
        $stmt->execute([$resultado_acuerdo['id']]);
        $gestion_verificada = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($gestion_verificada) {
            echo "   ✓ Verificación:\n";
            echo "     - Nivel 1: {$gestion_verificada['nivel1_tipo']}\n";
            echo "     - Nivel 2: {$gestion_verificada['nivel2_clasificacion']}\n";
            echo "     - Nivel 3: {$gestion_verificada['nivel3_detalle']}\n";
            echo "     - Fecha Pago: " . ($gestion_verificada['fecha_pago'] ?? 'NULL') . "\n";
            echo "     - Valor Pago: " . ($gestion_verificada['valor_pago'] ?? 'NULL') . "\n";
            
            if ($gestion_verificada['fecha_pago'] === '2025-02-15' && $gestion_verificada['valor_pago'] == 500000.00) {
                echo "   ✓✓✓ FECHA Y VALOR GUARDADOS CORRECTAMENTE\n";
            } else {
                echo "   ✗ ERROR: Fecha o valor no se guardaron correctamente\n";
            }
        }
    } else {
        echo "   ✗ ERROR al guardar: {$resultado_acuerdo['message']}\n";
    }
    
    echo "\n";
    
    // ============================================
    // 4. PRUEBA 2: GESTIÓN CON COMPROMISO DE PAGO
    // ============================================
    echo "4. PRUEBA 2: Guardando gestión con COMPROMISO DE PAGO (fecha y valor)...\n";
    
    $datos_compromiso = [
        'asesor_cedula' => $asesor['cedula'],
        'cliente_id' => $cliente['id'],
        'canal_contacto' => 'whatsapp',
        'contrato_id' => null,
        'nivel1_tipo' => 'interaccion',
        'nivel2_clasificacion' => '1.2', // COMPROMISO DE PAGO
        'nivel3_detalle' => '1',
        'observaciones' => 'PRUEBA: Compromiso de pago por $750.000 el 2025-03-01',
        'llamada_telefonica' => 'no',
        'whatsapp' => 'si',
        'correo_electronico' => 'no',
        'sms' => 'no',
        'correo_fisico' => 'no',
        'mensajeria_aplicacion' => 'no',
        'duracion_segundos' => 180,
        'fecha_pago' => '2025-03-01',
        'valor_pago' => 750000.50
    ];
    
    $resultado_compromiso = Gestion::crear($datos_compromiso);
    
    if ($resultado_compromiso['success']) {
        echo "   ✓ Gestión guardada exitosamente (ID: {$resultado_compromiso['id']})\n";
        
        // Verificar que se guardó correctamente
        $sql_verificar = "SELECT * FROM gestiones WHERE id = ?";
        $stmt = $conn->prepare($sql_verificar);
        $stmt->execute([$resultado_compromiso['id']]);
        $gestion_verificada = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($gestion_verificada) {
            echo "   ✓ Verificación:\n";
            echo "     - Nivel 1: {$gestion_verificada['nivel1_tipo']}\n";
            echo "     - Nivel 2: {$gestion_verificada['nivel2_clasificacion']}\n";
            echo "     - Nivel 3: {$gestion_verificada['nivel3_detalle']}\n";
            echo "     - Fecha Pago: " . ($gestion_verificada['fecha_pago'] ?? 'NULL') . "\n";
            echo "     - Valor Pago: " . ($gestion_verificada['valor_pago'] ?? 'NULL') . "\n";
            
            if ($gestion_verificada['fecha_pago'] === '2025-03-01' && abs($gestion_verificada['valor_pago'] - 750000.50) < 0.01) {
                echo "   ✓✓✓ FECHA Y VALOR GUARDADOS CORRECTAMENTE\n";
            } else {
                echo "   ✗ ERROR: Fecha o valor no se guardaron correctamente\n";
            }
        }
    } else {
        echo "   ✗ ERROR al guardar: {$resultado_compromiso['message']}\n";
    }
    
    echo "\n";
    
    // ============================================
    // 5. PRUEBA 3: GESTIÓN NORMAL (SIN FECHA/VALOR)
    // ============================================
    echo "5. PRUEBA 3: Guardando gestión normal (YA PAGO, sin fecha ni valor)...\n";
    
    $datos_normal = [
        'asesor_cedula' => $asesor['cedula'],
        'cliente_id' => $cliente['id'],
        'canal_contacto' => 'llamada',
        'contrato_id' => null,
        'nivel1_tipo' => 'hacer_llamada',
        'nivel2_clasificacion' => '1.0', // YA PAGO
        'nivel3_detalle' => '1',
        'observaciones' => 'PRUEBA: Cliente ya pagó, no requiere fecha ni valor',
        'llamada_telefonica' => 'si',
        'whatsapp' => 'no',
        'correo_electronico' => 'no',
        'sms' => 'no',
        'correo_fisico' => 'no',
        'mensajeria_aplicacion' => 'no',
        'duracion_segundos' => 90,
        'fecha_pago' => null,
        'valor_pago' => null
    ];
    
    $resultado_normal = Gestion::crear($datos_normal);
    
    if ($resultado_normal['success']) {
        echo "   ✓ Gestión guardada exitosamente (ID: {$resultado_normal['id']})\n";
        
        // Verificar que se guardó correctamente
        $sql_verificar = "SELECT * FROM gestiones WHERE id = ?";
        $stmt = $conn->prepare($sql_verificar);
        $stmt->execute([$resultado_normal['id']]);
        $gestion_verificada = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($gestion_verificada) {
            echo "   ✓ Verificación:\n";
            echo "     - Nivel 1: {$gestion_verificada['nivel1_tipo']}\n";
            echo "     - Nivel 2: {$gestion_verificada['nivel2_clasificacion']}\n";
            echo "     - Fecha Pago: " . ($gestion_verificada['fecha_pago'] ?? 'NULL') . "\n";
            echo "     - Valor Pago: " . ($gestion_verificada['valor_pago'] ?? 'NULL') . "\n";
            
            if (is_null($gestion_verificada['fecha_pago']) && is_null($gestion_verificada['valor_pago'])) {
                echo "   ✓✓✓ FECHA Y VALOR NULL CORRECTAMENTE (como debe ser)\n";
            } else {
                echo "   ✗ ERROR: Fecha o valor deberían ser NULL\n";
            }
        }
    } else {
        echo "   ✗ ERROR al guardar: {$resultado_normal['message']}\n";
    }
    
    echo "\n";
    
    // ============================================
    // 6. RESUMEN
    // ============================================
    echo "=== RESUMEN DE PRUEBAS ===\n";
    echo "✓ Estructura de tabla: OK\n";
    echo ($resultado_acuerdo['success'] ? "✓ Prueba ACUERDO DE PAGO: OK\n" : "✗ Prueba ACUERDO DE PAGO: FALLÓ\n");
    echo ($resultado_compromiso['success'] ? "✓ Prueba COMPROMISO DE PAGO: OK\n" : "✗ Prueba COMPROMISO DE PAGO: FALLÓ\n");
    echo ($resultado_normal['success'] ? "✓ Prueba gestión normal: OK\n" : "✗ Prueba gestión normal: FALLÓ\n");
    
    echo "\n=== PRUEBAS COMPLETADAS ===\n";
    
} catch (Exception $e) {
    echo "ERROR FATAL: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
?>

