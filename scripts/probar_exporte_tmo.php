<?php
require_once __DIR__ . '/../config.php';

header('Content-Type: application/json');

$out = [
    'success' => false,
    'request' => [],
    'diagnostico' => [],
    'http' => [],
    'archivo' => null,
    'mensaje' => ''
];

try {
    // Rango por defecto: hoy
    $hoy = date('Y-m-d');
    $inicio = $argv[1] ?? ($_GET['inicio'] ?? $hoy);
    $fin = $argv[2] ?? ($_GET['fin'] ?? $hoy);

    $out['request'] = [ 'fecha_inicio' => $inicio, 'fecha_fin' => $fin ];

    // 1) Diagnóstico rápido de tablas tiempos_asesor y pausas_asesor
    $conn = getDBConnection();

    $diag = [];
    foreach ([
        'tiempos_asesor' => 'SELECT COUNT(*) cnt FROM tiempos_asesor WHERE DATE(fecha_inicio) BETWEEN ? AND ?',
        'pausas_asesor' => 'SELECT COUNT(*) cnt FROM pausas_asesor WHERE DATE(fecha_inicio) BETWEEN ? AND ?'
    ] as $tabla => $sql) {
        try {
            $st = $conn->prepare($sql);
            $st->execute([$inicio, $fin]);
            $diag[$tabla] = (int)($st->fetch(PDO::FETCH_ASSOC)['cnt'] ?? 0);
        } catch (Throwable $e) {
            $diag[$tabla] = 'error: ' . $e->getMessage();
        }
    }
    $out['diagnostico'] = $diag;

    // 2) Probar exporte: POST JSON a index.php?action=generar_reporte con tipo=tmo
    $url = (isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'])
        ? ( (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI'], 2) . '/index.php?action=generar_reporte' )
        : 'http://localhost/credibanco/index.php?action=generar_reporte';

    $payload = [
        'tipo' => 'tmo',
        'fecha_inicio' => $inicio,
        'fecha_fin' => $fin
    ];

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => json_encode($payload),
            'ignore_errors' => true,
            'timeout' => 30
        ]
    ]);

    $response = @file_get_contents($url, false, $context);
    $httpCode = 0;
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $h) {
            if (preg_match('/^HTTP\/\d+\.\d+\s+(\d+)/', $h, $m)) {
                $httpCode = (int)$m[1];
                break;
            }
        }
    }

    $out['http'] = [ 'url' => $url, 'code' => $httpCode ];

    // Si la respuesta parece CSV, guardar en exports/
    $isCsv = false;
    foreach (($http_response_header ?? []) as $h) {
        if (stripos($h, 'Content-Type: text/csv') !== false || stripos($h, 'Content-Disposition: attachment') !== false) {
            $isCsv = true; break;
        }
    }

    $dir = __DIR__ . '/../exports';
    if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
    $filename = $dir . '/reporte_tmo_test_' . $inicio . '_a_' . $fin . '.csv';

    if ($isCsv && $response !== false && strlen($response) > 0) {
        file_put_contents($filename, $response);
        $out['archivo'] = [ 'path' => realpath($filename), 'bytes' => filesize($filename) ];
        $out['success'] = true;
        $out['mensaje'] = 'CSV TMO descargado correctamente.';
    } else {
        // Respuesta JSON de error u otro
        $out['archivo'] = null;
        $out['success'] = false;
        $out['mensaje'] = 'La respuesta no fue CSV. Respuesta: ' . substr((string)$response, 0, 500);
    }

    echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $out['success'] = false;
    $out['mensaje'] = 'Error: ' . $e->getMessage();
    echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}

