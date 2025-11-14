<?php
require_once __DIR__ . '/../config.php';

header('Content-Type: application/json');

$resp = [
    'success' => true,
    'tablas' => []
];

try {
    $conn = getDBConnection();
    
    foreach (['tiempos', 'pausas'] as $tabla) {
        try {
            $sql = "DESCRIBE `$tabla`";
            $stmt = $conn->prepare($sql);
            $stmt->execute();
            $columnas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $resp['tablas'][$tabla] = [
                'existe' => true,
                'columnas' => $columnas,
                'nombres_columnas' => array_column($columnas, 'Field')
            ];
            
            // Intentar contar registros
            $sql_cnt = "SELECT COUNT(*) as cnt FROM `$tabla` LIMIT 1";
            $stmt_cnt = $conn->prepare($sql_cnt);
            $stmt_cnt->execute();
            $cnt = $stmt_cnt->fetch(PDO::FETCH_ASSOC);
            $resp['tablas'][$tabla]['registros'] = (int)($cnt['cnt'] ?? 0);
            
            // Mostrar un registro de ejemplo si existe
            if ($resp['tablas'][$tabla]['registros'] > 0) {
                $sql_ejemplo = "SELECT * FROM `$tabla` LIMIT 1";
                $stmt_ejemplo = $conn->prepare($sql_ejemplo);
                $stmt_ejemplo->execute();
                $ejemplo = $stmt_ejemplo->fetch(PDO::FETCH_ASSOC);
                $resp['tablas'][$tabla]['ejemplo'] = $ejemplo;
            }
        } catch (PDOException $e) {
            $resp['tablas'][$tabla] = [
                'existe' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    echo json_encode($resp, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $resp['success'] = false;
    $resp['error'] = $e->getMessage();
    echo json_encode($resp, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}

