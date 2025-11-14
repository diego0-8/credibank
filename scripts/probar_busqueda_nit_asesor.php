<?php
// Script de prueba: verificar buscador con NIT CXC para un asesor específico por nombre
// Ejecutar: php scripts/probar_busqueda_nit_asesor.php "Fernanda Garces" 901327994

header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../controller/AsesorController.php';

$asesorNombre = $argv[1] ?? 'Fernanda Garces';
$nitPrueba = $argv[2] ?? '901327994';

$resultado = [
    'success' => true,
    'asesor' => $asesorNombre,
    'nit_consultado' => $nitPrueba,
    'asesor_encontrado' => null,
    'coincidencias' => [],
    'error' => null
];

try {
    $conn = getDBConnection();

    // Buscar asesor por nombre (o usuario) activo
    $stmt = $conn->prepare("SELECT cedula, nombre_completo, usuario, estado FROM usuarios WHERE rol='asesor' AND estado='activo' AND (nombre_completo LIKE ? OR usuario LIKE ? ) LIMIT 1");
    $like = "%{$asesorNombre}%";
    $stmt->execute([$like, $like]);
    $asesor = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$asesor) {
        $resultado['success'] = false;
        $resultado['error'] = 'Asesor no encontrado o inactivo';
        echo json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }

    $resultado['asesor_encontrado'] = $asesor;

    $asesorController = new AsesorController();
    $coinc = $asesorController->buscarCliente($asesor['cedula'], 'auto', $nitPrueba);
    $resultado['coincidencias'] = $coinc;
    $resultado['success'] = is_array($coinc) && count($coinc) > 0;

    if (!$resultado['success']) {
        $resultado['error'] = 'No hubo resultados para el NIT indicado con el asesor dado.';
    }

    echo json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Excepción al ejecutar la prueba: ' . $e->getMessage()
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}


