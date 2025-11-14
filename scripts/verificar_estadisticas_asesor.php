<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../controller/AsesorController.php';
require_once __DIR__ . '/../controller/AuthController.php';
require_once __DIR__ . '/../models/Usuario.php';

header('Content-Type: application/json');

$salida = [
    'success' => false,
    'input' => [
        'criterio' => null,
        'valor' => null,
    ],
    'advisor' => null,
    'estadisticas' => null,
    'mensaje' => '',
];

try {
    $asesorController = new AsesorController();
    $usuarioModel = new Usuario();

    // Permitir ejecución por CLI (php script.php "Fernanda Garces") o via HTTP (?q=...)
    $query = null;
    $cedula = null;

    if (PHP_SAPI === 'cli') {
        global $argv;
        // $argv[1] puede ser nombre o cédula
        if (isset($argv[1])) {
            $query = trim($argv[1]);
        }
    } else {
        $query = isset($_GET['q']) ? trim($_GET['q']) : null;
        $cedula = isset($_GET['cedula']) ? trim($_GET['cedula']) : null;
    }

    $salida['input']['criterio'] = $cedula ? 'cedula' : 'query';
    $salida['input']['valor'] = $cedula ?: $query;

    // Buscar asesor
    $asesorSeleccionado = null;
    $usuarios = $usuarioModel->obtenerTodos();
    $asesores = array_filter($usuarios, function($u) {
        return isset($u['rol']) && $u['rol'] === 'asesor' && ($u['estado'] ?? 'activo') === 'activo';
    });

    if ($cedula) {
        foreach ($asesores as $a) {
            if ((string)$a['cedula'] === (string)$cedula) {
                $asesorSeleccionado = $a;
                break;
            }
        }
    } elseif ($query) {
        $qLower = mb_strtolower($query);
        foreach ($asesores as $a) {
            $nombre = mb_strtolower($a['nombre_completo'] ?? '');
            $usuario = mb_strtolower($a['usuario'] ?? '');
            if (strpos($nombre, $qLower) !== false || strpos($usuario, $qLower) !== false || (string)$a['cedula'] === $query) {
                $asesorSeleccionado = $a;
                break;
            }
        }
    } else {
        // Por defecto, tomar el primer asesor activo
        $asesorSeleccionado = reset($asesores) ?: null;
    }

    if (!$asesorSeleccionado) {
        $salida['mensaje'] = 'No se encontró un asesor activo que coincida con el criterio';
        echo json_encode($salida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }

    $salida['advisor'] = [
        'cedula' => $asesorSeleccionado['cedula'],
        'nombre' => $asesorSeleccionado['nombre_completo'] ?? '',
        'usuario' => $asesorSeleccionado['usuario'] ?? ''
    ];

    // Obtener estadísticas reales (tareas no completadas -> comercios asignados)
    $stats = $asesorController->obtenerEstadisticas($asesorSeleccionado['cedula']);
    $salida['estadisticas'] = $stats;
    $salida['success'] = true;
    $salida['mensaje'] = 'Estadísticas obtenidas correctamente desde AsesorController->obtenerEstadisticas()';

    echo json_encode($salida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $salida['success'] = false;
    $salida['mensaje'] = 'Error: ' . $e->getMessage();
    echo json_encode($salida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}

