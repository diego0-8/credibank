<?php
/**
 * Script de prueba para verificar la generación de CSV de reportes
 * Verifica encoding, caracteres especiales y formato correcto
 */

require_once dirname(__DIR__) . '/config.php';

// Simular sesión de coordinador para las pruebas
$_SESSION['rol'] = 'coordinador';
$_SESSION['usuario_id'] = 'test_coord';

echo "=== PRUEBA DE EXPORTE CSV ===\n\n";

// Función para limpiar UTF-8
$limpiarUTF8 = function($texto) {
    if ($texto === null || $texto === '') return '';
    
    // Convertir a string si no lo es
    $texto = (string)$texto;
    
    // Verificar y convertir encoding si es necesario
    if (!mb_check_encoding($texto, 'UTF-8')) {
        // Intentar detectar y convertir desde varios encodings comunes
        $detected = mb_detect_encoding($texto, ['UTF-8', 'ISO-8859-1', 'Windows-1252', 'ASCII'], true);
        if ($detected && $detected !== 'UTF-8') {
            $texto = mb_convert_encoding($texto, 'UTF-8', $detected);
        } else {
            // Si no se puede detectar, forzar conversión
            $texto = mb_convert_encoding($texto, 'UTF-8', 'auto');
        }
    }
    
    // Normalizar caracteres Unicode (NFC) si está disponible
    if (function_exists('normalizer_normalize')) {
        $texto = @normalizer_normalize($texto, Normalizer::FORM_C) ?: $texto;
    }
    
    // Limpiar caracteres de control excepto saltos de línea y tabuladores
    $texto = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $texto);
    
    // Limpiar espacios en blanco al inicio y final
    $texto = trim($texto);
    
    return $texto;
};

// Función para escapar correctamente valores CSV
$escaparCSV = function($valor) use ($limpiarUTF8) {
    // Limpiar UTF-8 primero
    $valor = $limpiarUTF8($valor);
    
    // Si contiene comas, comillas dobles o saltos de línea, encerrar en comillas
    if (strpos($valor, ',') !== false || strpos($valor, '"') !== false || strpos($valor, "\n") !== false || strpos($valor, "\r") !== false) {
        // Escapar comillas dobles duplicándolas
        $valor = str_replace('"', '""', $valor);
        // Encerrar en comillas
        $valor = '"' . $valor . '"';
    }
    
    return $valor;
};

echo "1. Probando función limpiarUTF8:\n";
$test_cases = [
    'Sesión' => 'Sesión',
    'Clasificación' => 'Clasificación',
    'Correo Físico' => 'Correo Físico',
    'prueba del sistema 1' => 'prueba del sistema 1',
    'Ninguna (Cliente no quiso pagar ninguna)' => 'Ninguna (Cliente no quiso pagar ninguna)',
    'HACER LLAMADA' => 'HACER LLAMADA',
    'YA PAGO' => 'YA PAGO'
];

foreach ($test_cases as $input => $expected) {
    $resultado = $limpiarUTF8($input);
    $status = ($resultado === $expected) ? '✓' : '✗';
    echo "   {$status} '{$input}' -> '{$resultado}'\n";
}

echo "\n2. Probando función escaparCSV:\n";
$test_escapar = [
    'Texto simple' => 'Texto simple',
    'Texto con, coma' => '"Texto con, coma"',
    'Texto con "comillas"' => '"Texto con ""comillas"""',
    'Ninguna (Cliente no quiso pagar ninguna)' => '"Ninguna (Cliente no quiso pagar ninguna)"',
    'WhatsApp, Correo Físico' => '"WhatsApp, Correo Físico"',
    'prueba del sistema 1' => 'prueba del sistema 1'
];

foreach ($test_escapar as $input => $expected) {
    $resultado = $escaparCSV($input);
    echo "   Input: '{$input}'\n";
    echo "   Output: '{$resultado}'\n";
    echo "   Expected: '{$expected}'\n";
    echo "\n";
}

echo "3. Probando escritura de CSV con fputcsv:\n";
$test_file = dirname(__DIR__) . '/exports/test_export.csv';
$test_dir = dirname($test_file);

if (!is_dir($test_dir)) {
    mkdir($test_dir, 0777, true);
}

// Crear archivo de prueba
$fp = fopen($test_file, 'w');

// Agregar BOM UTF-8
fwrite($fp, "\xEF\xBB\xBF");

// Encabezados de prueba
$encabezados = [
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

// Función auxiliar para escribir CSV correctamente (igual que en index.php)
$escribirCSV = function($fila) use ($limpiarUTF8) {
    $valores = [];
    foreach ($fila as $valor) {
        // Limpiar UTF-8
        $valor = $limpiarUTF8($valor);
        
        // Siempre encerrar en comillas si:
        // - Contiene comas, comillas, saltos de línea
        // - Contiene paréntesis (puede confundir a algunos parsers)
        // - Tiene espacios al inicio o final
        // - Es una cadena larga o compleja
        $necesita_comillas = (
            strpos($valor, ',') !== false || 
            strpos($valor, '"') !== false || 
            strpos($valor, "\n") !== false || 
            strpos($valor, "\r") !== false ||
            strpos($valor, '(') !== false ||
            strpos($valor, ')') !== false ||
            trim($valor) !== $valor ||
            strlen($valor) > 30
        );
        
        if ($necesita_comillas) {
            // Escapar comillas dobles duplicándolas (estándar CSV)
            $valor = str_replace('"', '""', $valor);
            $valor = '"' . $valor . '"';
        }
        $valores[] = $valor;
    }
    return implode(',', $valores) . "\r\n";
};

// Limpiar encabezados y escribir
$encabezados_limpios = array_map($limpiarUTF8, $encabezados);
fwrite($fp, $escribirCSV($encabezados_limpios));

// Datos de prueba con casos problemáticos
$fila_prueba = [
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
];

// Escribir fila usando función personalizada
fwrite($fp, $escribirCSV($fila_prueba));

fclose($fp);

echo "   Archivo de prueba creado: {$test_file}\n";
echo "   Tamaño: " . filesize($test_file) . " bytes\n\n";

// Leer y mostrar el archivo
echo "4. Contenido del archivo CSV generado:\n";
$content = file_get_contents($test_file);
// Mostrar primeros bytes (incluyendo BOM)
echo "   Primeros 100 bytes (hex): " . bin2hex(substr($content, 0, 100)) . "\n";
echo "   Primeros 200 caracteres:\n";
echo "   " . substr($content, 0, 200) . "\n\n";

// Verificar encoding
echo "5. Verificación de encoding:\n";
$encoding = mb_detect_encoding($content, ['UTF-8', 'ISO-8859-1', 'Windows-1252'], true);
echo "   Encoding detectado: {$encoding}\n";
echo "   Es UTF-8 válido: " . (mb_check_encoding($content, 'UTF-8') ? 'Sí' : 'No') . "\n";

// Verificar BOM
$has_bom = (substr($content, 0, 3) === "\xEF\xBB\xBF");
echo "   Tiene BOM UTF-8: " . ($has_bom ? 'Sí' : 'No') . "\n\n";

// Analizar estructura del CSV
echo "6. Análisis de estructura CSV:\n";
$lines = explode("\n", $content);
echo "   Total de líneas: " . count($lines) . "\n";
foreach ($lines as $i => $line) {
    if (empty(trim($line))) continue;
    $columns = str_getcsv($line, ',', '"');
    echo "   Línea " . ($i + 1) . ": " . count($columns) . " columnas\n";
    if ($i === 0) {
        echo "      Encabezados: " . implode(' | ', array_slice($columns, 0, 5)) . "...\n";
    } else {
        echo "      Datos: " . implode(' | ', array_slice($columns, 0, 5)) . "...\n";
    }
}

// Verificar que el CSV se puede leer correctamente
echo "\n7. Verificación de lectura CSV:\n";
$fp_test = fopen($test_file, 'r');
$line_num = 0;
while (($line = fgets($fp_test)) !== false && $line_num < 5) {
    $line_num++;
    // Remover BOM si existe en primera línea
    if ($line_num === 1) {
        $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
    }
    $columns = str_getcsv($line, ',', '"');
    echo "   Línea {$line_num}: " . count($columns) . " columnas\n";
    if ($line_num === 1) {
        echo "      Encabezados:\n";
        foreach ($columns as $i => $col) {
            echo "         Col " . ($i + 1) . ": '{$col}'\n";
        }
    } else {
        echo "      Datos:\n";
        foreach ($columns as $i => $col) {
            $col_short = mb_substr($col, 0, 30);
            echo "         Col " . ($i + 1) . ": '{$col_short}'\n";
        }
    }
}
fclose($fp_test);

echo "\n=== FIN DE LA PRUEBA ===\n";
echo "Revisa el archivo: {$test_file}\n";
echo "\nInstrucciones:\n";
echo "1. Abre el archivo CSV en Excel\n";
echo "2. Verifica que las columnas NO se mezclen\n";
echo "3. Verifica que los caracteres especiales (á, é, í, ó, ú, ñ) se muestren correctamente\n";
echo "4. Verifica que valores con comas (como 'WhatsApp, Correo Físico') estén en una sola celda\n";

