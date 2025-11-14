<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../controller/AsesorController.php';
require_once __DIR__ . '/../models/Usuario.php';

header('Content-Type: application/json');

$resp = [
    'success' => false,
    'input' => null,
    'asesor' => null,
    'asignaciones_activas' => [],
    'clientes_ids_en_tareas' => [],
    'clientes_validos_en_comercio' => [],
    'obtenerClientes_solo_tareas' => [],
    'inconsistencias' => [],
    'mensaje' => ''
];

try {
    $asesorController = new AsesorController();
    $usuarioModel = new Usuario();
    $conn = getDBConnection();

    // Entrada: por CLI (arg1) o GET (?q= o ?cedula=)
    $q = null; $cedula = null;
    if (PHP_SAPI === 'cli') {
        global $argv;
        $q = $argv[1] ?? null;
    } else {
        $q = $_GET['q'] ?? null;
        $cedula = $_GET['cedula'] ?? null;
    }
    $resp['input'] = $cedula ?: $q;

    // Resolver asesor
    $usuarios = $usuarioModel->obtenerTodos();
    $asesores = array_filter($usuarios, fn($u) => ($u['rol'] ?? '') === 'asesor' && ($u['estado'] ?? 'activo') === 'activo');
    $asesor = null;
    if ($cedula) {
        foreach ($asesores as $a) if ((string)$a['cedula'] === (string)$cedula) { $asesor = $a; break; }
    } elseif ($q) {
        $qLower = mb_strtolower($q);
        foreach ($asesores as $a) {
            if ((string)$a['cedula'] === $q || strpos(mb_strtolower($a['nombre_completo'] ?? ''), $qLower) !== false) { $asesor = $a; break; }
        }
    } else {
        $asesor = reset($asesores) ?: null;
    }
    if (!$asesor) {
        $resp['mensaje'] = 'No se encontró asesor activo';
        echo json_encode($resp, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }
    $resp['asesor'] = ['cedula' => $asesor['cedula'], 'nombre' => $asesor['nombre_completo'] ?? ''];

    // 1) Traer asignaciones activas del asesor
    $sqlAsign = "SELECT id, estado, fecha_asignacion, clientes_asignados, base_id
                  FROM asignaciones_asesores
                  WHERE CAST(asesor_cedula AS CHAR)=CAST(? AS CHAR) AND estado IN('pendiente','en_progreso')";
    $st = $conn->prepare($sqlAsign);
    $st->execute([$asesor['cedula']]);
    $asignaciones = $st->fetchAll(PDO::FETCH_ASSOC);
    $resp['asignaciones_activas'] = $asignaciones;

    // 2) Parsear clientes de las asignaciones
    $ids = [];
    foreach ($asignaciones as $a) {
        $j = $a['clientes_asignados'];
        $d = json_decode($j, true);
        if (is_array($d)) {
            // Formato esperado { clientes: [ { id: N }, ... ] }
            if (isset($d['clientes']) && is_array($d['clientes'])) {
                foreach ($d['clientes'] as $c) {
                    if (isset($c['id'])) { $ids[] = (int)$c['id']; }
                }
            }
            // Formatos alternativos: array plano de ids
            if (empty($ids) && array_keys($d) === range(0, count($d)-1)) {
                foreach ($d as $v) { if (is_numeric($v)) $ids[] = (int)$v; }
            }
        }
    }
    $ids = array_values(array_unique(array_filter($ids, fn($x)=>$x>0)));
    $resp['clientes_ids_en_tareas'] = $ids;

    // 3) Validar existencia de esos IDs en comercio
    $validos = [];
    if ($ids) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stc = $conn->prepare("SELECT id, nit_cxc, nombre_comercio FROM comercio WHERE id IN ($ph)");
        $stc->execute($ids);
        $validos = $stc->fetchAll(PDO::FETCH_ASSOC);
    }
    $resp['clientes_validos_en_comercio'] = $validos;

    // 4) Ejecutar obtenerClientes(solo_tareas)
    $lista = $asesorController->obtenerClientes($asesor['cedula'], 'solo_tareas');
    $resp['obtenerClientes_solo_tareas'] = $lista;

    // 5) Inconsistencias
    if ($ids && empty($lista)) {
        $resp['inconsistencias'][] = 'Hay clientes en tareas pero la consulta solo_tareas devolvió 0. Posible JSON mal formado o estados marcados como completada o ids que no existen en comercio.';
    }
    if (!$ids && !empty($asignaciones)) {
        $resp['inconsistencias'][] = 'Asignaciones activas sin clientes_asignados válidos.';
    }

    $resp['success'] = true;
    echo json_encode($resp, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $resp['success'] = false;
    $resp['mensaje'] = 'Error: ' . $e->getMessage();
    echo json_encode($resp, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}

