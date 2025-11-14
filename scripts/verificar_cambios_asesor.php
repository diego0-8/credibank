<?php
// Verificación de cambios recientes para la vista asesor_dashboard.php y duplicidades
header('Content-Type: application/json');

$basePath = dirname(__DIR__);

function readFileSafe($path) {
    if (!file_exists($path)) {
        return [false, "Archivo no encontrado: {$path}"];
    }
    $content = file_get_contents($path);
    if ($content === false) {
        return [false, "No se pudo leer el archivo: {$path}"];
    }
    return [true, $content];
}

$results = [
    'success' => true,
    'checks' => [],
    'errors' => []
];

// 1) Verificar vista asesor_dashboard.php
$viewPath = $basePath . '/views/asesor_dashboard.php';
list($ok, $viewContent) = readFileSafe($viewPath);
if (!$ok) {
    $results['success'] = false;
    $results['errors'][] = $viewContent;
} else {
    $checks = [
        'tabla_clientes_usa_comercio' => (bool)preg_match('/<th>Comercio<\/th>/', $viewContent),
        'tabla_muestra_nit' => (bool)preg_match('/NIT CXC:/', $viewContent),
        'tabla_usa_id_comercio' => (bool)preg_match('/data-comercio-id=/', $viewContent),
        'campo_cel_visible' => (bool)preg_match('/phone-number/', $viewContent),
    ];
    $results['checks']['asesor_dashboard.php'] = $checks;
    if (in_array(false, $checks, true)) {
        $results['success'] = false;
        $results['errors'][] = 'La vista asesor_dashboard.php no refleja todos los cambios esperados (Comercio/NIT/ID_COMERCIO/CEL).';
    }
}

// 2) Verificar controlador AsesorController - obtenerClientes solo_tareas usa comercio + JSON_CONTAINS
$controllerPath = $basePath . '/controller/AsesorController.php';
list($ok, $controllerContent) = readFileSafe($controllerPath);
if (!$ok) {
    $results['success'] = false;
    $results['errors'][] = $controllerContent;
} else {
    $checks = [
        'solo_tareas_con_comercio' => (bool)preg_match('/FROM\s+comercio\s+c/i', $controllerContent),
        'json_contains_en_asignaciones' => (bool)preg_match('/JSON_CONTAINS\(aa\.clientes_asignados,\s*JSON_OBJECT\(\'id\',\s*c\.id\)\)/i', $controllerContent),
        'buscarCliente_usa_nit' => (bool)preg_match('/c\.nit_cxc\s*=\s*\?/i', $controllerContent),
        'buscarCliente_usa_factura' => (bool)preg_match('/f\.numero_factura\s*=\s*\?/i', $controllerContent),
        'detectarTipo_nit' => (bool)preg_match('/return\s*\'nit_cxc\'/', $controllerContent),
        'detectarTipo_factura' => (bool)preg_match('/return\s*\'numero_factura\'/', $controllerContent),
    ];
    $results['checks']['AsesorController.php'] = $checks;
    if (in_array(false, $checks, true)) {
        $results['success'] = false;
        $results['errors'][] = 'AsesorController no contiene una o más de las validaciones: comercio/JSON_CONTAINS/NIT/FACTURA.';
    }
}

// 3) Verificar que index.php no tenga duplicado el case obtener_historial
$indexPath = $basePath . '/index.php';
list($ok, $indexContent) = readFileSafe($indexPath);
if (!$ok) {
    $results['success'] = false;
    $results['errors'][] = $indexContent;
} else {
    preg_match_all('/case\s*\'obtener_historial\'\s*:/', $indexContent, $m);
    $dupCount = count($m[0]);
    $results['checks']['index.php'] = [
        'obtener_historial_casos' => $dupCount
    ];
    if ($dupCount !== 1) {
        $results['success'] = false;
        $results['errors'][] = 'Se encontró duplicidad en case "obtener_historial" en index.php (esperado 1).';
    }
}

// 4) Verificar rutas de asesor_dashboard preparadas: obtenerClientes solo_tareas
$asesorDashboardCheck = (bool)preg_match('/obtenerClientes\(\$usuario_actual\[\'cedula\'\],\s*\'solo_tareas\'\)/', $indexContent);
$results['checks']['asesor_dashboard_route'] = [ 'solo_tareas_en_index' => $asesorDashboardCheck ];
if (!$asesorDashboardCheck) {
    $results['success'] = false;
    $results['errors'][] = 'La ruta asesor_dashboard no llama a obtenerClientes con "solo_tareas" en index.php.';
}

echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
?>


