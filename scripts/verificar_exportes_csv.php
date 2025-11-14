<?php
/**
 * Script de verificación de exportes CSV
 * Verifica que no haya código duplicado y que los CSV se generen correctamente
 */

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/csv_helper.php';

echo "=== VERIFICACIÓN DE EXPORTES CSV ===\n\n";

$errores = [];
$warnings = [];

// 1. Verificar que las funciones auxiliares existen
echo "1. Verificando funciones auxiliares...\n";
$funciones_requeridas = ['limpiarUTF8', 'escribirCSV', 'configurarHeadersCSV', 'escribirBOMUTF8', 'generarCSV'];
foreach ($funciones_requeridas as $func) {
    if (function_exists($func)) {
        echo "   ✓ Función '{$func}' existe\n";
    } else {
        $errores[] = "Función '{$func}' no existe";
        echo "   ✗ Función '{$func}' NO existe\n";
    }
}

// 2. Verificar que index.php no tenga código duplicado
echo "\n2. Verificando código duplicado en index.php...\n";
$index_content = file_get_contents(dirname(__DIR__) . '/index.php');

// Buscar funciones duplicadas
$patrones_duplicados = [
    'limpiarUTF8' => '/function.*limpiarUTF8|\\$limpiarUTF8\s*=\s*function/',
    'escribirCSV' => '/function.*escribirCSV|\\$escribirCSV\s*=\s*function/',
    'BOM UTF-8' => '/\\xEF\\xBB\\xBF/',
    'Content-Type.*csv' => '/Content-Type.*text\/csv.*charset.*utf-8/i'
];

$duplicados_encontrados = [];
foreach ($patrones_duplicados as $nombre => $patron) {
    $matches = [];
    preg_match_all($patron, $index_content, $matches);
    $count = count($matches[0]);
    if ($count > 2) { // Más de 2 ocurrencias sugiere duplicación
        $duplicados_encontrados[$nombre] = $count;
        $warnings[] = "Posible código duplicado: '{$nombre}' aparece {$count} veces";
        echo "   ⚠ '{$nombre}' aparece {$count} veces (posible duplicación)\n";
    } else {
        echo "   ✓ '{$nombre}' no tiene duplicación evidente\n";
    }
}

// 3. Verificar que los encabezados se escriban correctamente
echo "\n3. Verificando formato de encabezados...\n";
$encabezados_test = [
    'Fecha y Hora',
    'Asesor',
    'Comercio/Cliente',
    'NIT CXC',
    'Canal de Contacto',
    'Factura/Contrato',
    'Nivel 1 - Tipo',
    'Nivel 2 - Clasificación',
    'Nivel 3 - Detalle',
    'Fecha Pago',
    'Valor Pago',
    'Canales Autorizados',
    'Duración Gestión',
    'Observaciones'
];

$encabezados_limpios = array_map('limpiarUTF8', $encabezados_test);
$csv_line = escribirCSV($encabezados_limpios);

// Verificar que no tenga caracteres especiales problemáticos
if (strpos($csv_line, 'ï»¿') !== false) {
    $errores[] = "BOM UTF-8 visible en línea CSV (debería estar solo al inicio del archivo)";
    echo "   ✗ BOM UTF-8 visible en línea CSV\n";
} else {
    echo "   ✓ BOM UTF-8 no está en líneas individuales\n";
}

// Verificar encoding
if (mb_check_encoding($csv_line, 'UTF-8')) {
    echo "   ✓ Encoding UTF-8 válido\n";
} else {
    $errores[] = "Encoding no válido en línea CSV";
    echo "   ✗ Encoding no válido\n";
}

// 4. Verificar que valores con comas se escapen correctamente
echo "\n4. Verificando escape de valores con comas...\n";
$test_valores = [
    'Texto simple',
    'Texto con, coma',
    'WhatsApp, Correo Físico',
    'Ninguna (Cliente no quiso pagar ninguna)',
    'Texto con "comillas"'
];

foreach ($test_valores as $valor) {
    $fila_test = [$valor];
    $csv_test = escribirCSV($fila_test);
    
    // Verificar que si contiene coma, esté entre comillas
    if (strpos($valor, ',') !== false && strpos($csv_test, '"') === false) {
        $errores[] = "Valor con coma no está entre comillas: '{$valor}'";
        echo "   ✗ '{$valor}' no está entre comillas\n";
    } else {
        echo "   ✓ '{$valor}' correctamente escapado\n";
    }
}

// 5. Verificar que el BOM se escriba correctamente
echo "\n5. Verificando BOM UTF-8...\n";
ob_start();
escribirBOMUTF8();
$bom_output = ob_get_clean();

if ($bom_output === "\xEF\xBB\xBF") {
    echo "   ✓ BOM UTF-8 correcto\n";
} else {
    $errores[] = "BOM UTF-8 incorrecto";
    echo "   ✗ BOM UTF-8 incorrecto\n";
}

// 6. Crear archivo CSV de prueba completo
echo "\n6. Generando archivo CSV de prueba completo...\n";
$test_file = dirname(__DIR__) . '/exports/test_completo_' . date('YmdHis') . '.csv';
$test_dir = dirname($test_file);

if (!is_dir($test_dir)) {
    mkdir($test_dir, 0777, true);
}

$fp = fopen($test_file, 'w');

// Escribir BOM
fwrite($fp, "\xEF\xBB\xBF");

// Escribir encabezados
$encabezados_limpios = array_map('limpiarUTF8', $encabezados_test);
fwrite($fp, escribirCSV($encabezados_limpios));

// Escribir datos de prueba
$datos_test = [
    [
        '5/11/2025 9:50',
        'jessica perez',
        'N/A',
        'N/A',
        'Llamada',
        'Ninguna (Cliente no quiso pagar ninguna)',
        'HACER LLAMADA',
        'YA PAGO',
        'TITULAR / ENCARGADO',
        '',
        '',
        'WhatsApp, Correo Físico',
        '0:00:56',
        'prueba del sistema 1'
    ]
];

foreach ($datos_test as $fila) {
    fwrite($fp, escribirCSV($fila));
}

fclose($fp);

echo "   ✓ Archivo de prueba creado: {$test_file}\n";
echo "   Tamaño: " . filesize($test_file) . " bytes\n";

// Verificar que el archivo se puede leer correctamente
echo "\n7. Verificando lectura del archivo CSV generado...\n";
$content = file_get_contents($test_file);

// Verificar BOM
if (substr($content, 0, 3) === "\xEF\xBB\xBF") {
    echo "   ✓ BOM UTF-8 presente al inicio\n";
} else {
    $errores[] = "BOM UTF-8 no presente en archivo";
    echo "   ✗ BOM UTF-8 NO presente\n";
}

// Verificar encoding
if (mb_check_encoding($content, 'UTF-8')) {
    echo "   ✓ Archivo es UTF-8 válido\n";
} else {
    $errores[] = "Archivo no es UTF-8 válido";
    echo "   ✗ Archivo NO es UTF-8 válido\n";
}

// Leer CSV y verificar estructura
$lines = explode("\n", $content);
$line_count = 0;
foreach ($lines as $line) {
    if (empty(trim($line))) continue;
    $line_count++;
    // Remover BOM de primera línea
    if ($line_count === 1) {
        $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
    }
    $columns = str_getcsv($line, ',', '"');
    if ($line_count === 1) {
        echo "   Encabezados: " . count($columns) . " columnas\n";
        if (count($columns) !== count($encabezados_test)) {
            $errores[] = "Número de columnas en encabezados incorrecto";
            echo "      ✗ Esperado: " . count($encabezados_test) . ", Obtenido: " . count($columns) . "\n";
        } else {
            echo "      ✓ Número correcto de columnas\n";
        }
    } else {
        echo "   Fila de datos: " . count($columns) . " columnas\n";
        if (count($columns) !== count($encabezados_test)) {
            $errores[] = "Número de columnas en datos incorrecto";
            echo "      ✗ Esperado: " . count($encabezados_test) . ", Obtenido: " . count($columns) . "\n";
        } else {
            echo "      ✓ Número correcto de columnas\n";
        }
    }
}

// Resumen
echo "\n=== RESUMEN ===\n";
if (empty($errores) && empty($warnings)) {
    echo "✓ Todos los tests pasaron correctamente\n";
    echo "✓ No se encontraron errores\n";
    echo "✓ El código está correctamente estructurado\n";
} else {
    if (!empty($warnings)) {
        echo "⚠ Warnings encontrados:\n";
        foreach ($warnings as $warning) {
            echo "   - {$warning}\n";
        }
    }
    if (!empty($errores)) {
        echo "\n✗ Errores encontrados:\n";
        foreach ($errores as $error) {
            echo "   - {$error}\n";
        }
    }
}

echo "\nArchivo de prueba: {$test_file}\n";
echo "Abre este archivo en Excel para verificar visualmente que:\n";
echo "1. Los encabezados aparecen correctamente\n";
echo "2. Los caracteres especiales (á, é, í, ó, ú, ñ) se muestran bien\n";
echo "3. Las columnas NO se mezclan\n";
echo "4. Valores con comas están en una sola celda\n";

exit(empty($errores) ? 0 : 1);


