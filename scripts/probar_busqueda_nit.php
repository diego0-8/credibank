<?php
// Script de prueba: verificar buscador (Resumen de Actividad) con NIT CXC 901327994
// Ejecutar: php scripts/probar_busqueda_nit.php

header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../controller/AsesorController.php';

$nitPrueba = '901327994';
$resultado = [
    'success' => true,
    'nit_consultado' => $nitPrueba,
    'asesores_evaluados' => 0,
    'coincidencias' => [],
    'errores' => []
];

try {
    $conn = getDBConnection();

    // Obtener asesores activos
    $stmt = $conn->prepare("SELECT cedula, nombre_completo, usuario FROM usuarios WHERE rol = 'asesor' AND estado = 'activo'");
    $stmt->execute();
    $asesores = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $resultado['asesores_evaluados'] = count($asesores);

    $asesorController = new AsesorController();

    foreach ($asesores as $asesor) {
        $cedula = $asesor['cedula'];
        try {
            // Buscar por auto-detección (debe resolver a nit_cxc)
            $coinc = $asesorController->buscarCliente($cedula, 'auto', $nitPrueba);
            if (is_array($coinc) && count($coinc) > 0) {
                $resultado['coincidencias'][] = [
                    'asesor_cedula' => $cedula,
                    'asesor_nombre' => $asesor['nombre_completo'],
                    'asesor_usuario' => $asesor['usuario'],
                    'resultados' => $coinc
                ];
            }
        } catch (Throwable $te) {
            $resultado['errores'][] = 'Error con asesor ' . $cedula . ': ' . $te->getMessage();
            $resultado['success'] = false;
        }
    }

    if (empty($resultado['coincidencias'])) {
        $resultado['success'] = false;
        $resultado['mensaje'] = 'No se encontraron comercios asignados con el NIT indicado para los asesores activos.';
    } else {
        $resultado['mensaje'] = 'Búsqueda completada con coincidencias.';
    }

    echo json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Excepción al ejecutar la prueba: ' . $e->getMessage()
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}


