<?php
/**
 * Script de prueba para diagnosticar el procesamiento de CSV
 * Analiza el archivo plantilla2.csv y verifica el mapeo de campos
 */

require_once dirname(__DIR__) . '/config.php';

echo "=== DIAGNÓSTICO DE PROCESAMIENTO CSV ===\n\n";

// Rutas posibles del archivo CSV
$rutas_posibles = [
    'C:/Users/on-kbarbosad/Desktop/crm felipe/credibanco/plantilla2.csv',
    dirname(__DIR__) . '/../crm felipe/credibanco/plantilla2.csv',
    dirname(__DIR__) . '/plantilla2.csv',
    dirname(__DIR__) . '/../plantilla2.csv'
];

$csv_path = null;
foreach ($rutas_posibles as $ruta) {
    if (file_exists($ruta)) {
        $csv_path = $ruta;
        break;
    }
}

if (!$csv_path) {
    die("ERROR: No se encontró el archivo plantilla2.csv en ninguna de las rutas:\n" . implode("\n", $rutas_posibles) . "\n");
}

echo "1. Leyendo archivo CSV: {$csv_path}\n";
echo "   Tamaño: " . filesize($csv_path) . " bytes\n\n";

// Leer encabezados
$handle = fopen($csv_path, 'r');
if ($handle === false) {
    die("ERROR: No se pudo abrir el archivo CSV\n");
}

$encabezados = fgetcsv($handle);
if (!$encabezados) {
    die("ERROR: No se pudieron leer los encabezados\n");
}

echo "2. ENCABEZADOS DEL CSV:\n";
foreach ($encabezados as $index => $header) {
    $header_limpio = trim($header, "\xEF\xBB\xBF \t\n\r\0\x0B");
    echo "   [{$index}] '{$header}' -> limpio: '{$header_limpio}'\n";
}
echo "\n";

// Normalizar encabezados
$encabezados_normalizados = [];
$encabezados_map = [];

foreach ($encabezados as $index => $header) {
    $header_limpio = trim($header, "\xEF\xBB\xBF \t\n\r\0\x0B");
    $header_normalizado = strtolower(preg_replace('/\s+/', ' ', $header_limpio));
    $encabezados_normalizados[$index] = $header_limpio;
    $encabezados_map[$header_normalizado] = $index;
}

echo "3. MAPA DE ENCABEZADOS NORMALIZADOS:\n";
foreach ($encabezados_map as $normalizado => $index) {
    echo "   '{$normalizado}' -> índice [{$index}]\n";
}
echo "\n";

// Verificar encabezados requeridos
$encabezados_requeridos = [
    'nit cxc' => ['nit cxc', 'nit_cxc', 'nitcxc'],
    'numero factura' => ['numero factura', 'numero_factura', 'numerofactura', 'num factura'],
    'nombre del comercio' => ['nombre del comercio', 'nombre_comercio', 'nombrecomercio', 'comercio']
];

echo "4. VERIFICACIÓN DE ENCABEZADOS REQUERIDOS:\n";
$encabezados_encontrados = [];
foreach ($encabezados_requeridos as $req_nombre => $variantes) {
    $encontrado = false;
    foreach ($variantes as $variante) {
        $variante_normalizado = strtolower(preg_replace('/\s+/', ' ', trim($variante)));
        if (isset($encabezados_map[$variante_normalizado])) {
            $index = $encabezados_map[$variante_normalizado];
            echo "   ✓ '{$req_nombre}' encontrado como '{$variante}' en índice [{$index}]\n";
            $encabezados_encontrados[$req_nombre] = $index;
            $encontrado = true;
            break;
        }
    }
    if (!$encontrado) {
        echo "   ✗ '{$req_nombre}' NO ENCONTRADO\n";
    }
}
echo "\n";

// Función helper para buscar campo
$buscarCampo = function($fila_actual, $nombres_posibles) use ($encabezados_map) {
    foreach ($nombres_posibles as $nombre) {
        $nombre_normalizado = strtolower(preg_replace('/\s+/', ' ', trim($nombre)));
        if (isset($encabezados_map[$nombre_normalizado])) {
            $index = $encabezados_map[$nombre_normalizado];
            if (isset($fila_actual[$index])) {
                $valor = trim($fila_actual[$index]);
                if ($valor !== '' && $valor !== '#N/D') {
                    return $valor;
                }
            }
        }
    }
    return '';
};

// Procesar primeras 5 filas
echo "5. PROCESANDO PRIMERAS 5 FILAS:\n";
$fila_numero = 0;
$filas_validas = 0;
$filas_invalidas = 0;

while (($fila = fgetcsv($handle)) !== false && $fila_numero < 5) {
    $fila_numero++;
    
    echo "\n   --- FILA {$fila_numero} ---\n";
    echo "   Columnas: " . count($fila) . "\n";
    
    if (count($fila) < 7) {
        echo "   ✗ Fila incompleta (menos de 7 columnas)\n";
        $filas_invalidas++;
        continue;
    }
    
    // Mapear campos
    $nit_cxc = $buscarCampo($fila, ['nit cxc', 'nit_cxc', 'nitcxc']);
    $numero_factura = $buscarCampo($fila, ['numero factura', 'numero_factura', 'numerofactura', 'num factura']);
    $nombre_comercio = $buscarCampo($fila, ['nombre del comercio', 'nombre_comercio', 'nombrecomercio', 'comercio']);
    $dias_mora_str = $buscarCampo($fila, ['dias de mora factura', 'dias_mora_factura', 'diasmora', 'dias de mora']);
    $valor_factura_str = $buscarCampo($fila, ['valor de factura por pagar', 'valor_factura', 'valor', 'valor factura']);
    $franja = $buscarCampo($fila, ['franja']);
    $cel = $buscarCampo($fila, ['cel', 'celular', 'telefono', 'tel']);
    $email = $buscarCampo($fila, ['mail', 'email', 'correo']);
    
    echo "   NIT CXC: '{$nit_cxc}'\n";
    echo "   Número Factura: '{$numero_factura}'\n";
    echo "   Nombre Comercio: '{$nombre_comercio}'\n";
    echo "   Días Mora: '{$dias_mora_str}'\n";
    echo "   Valor Factura: '{$valor_factura_str}'\n";
    echo "   Franja: '{$franja}'\n";
    echo "   Cel: '{$cel}'\n";
    echo "   Email: '{$email}'\n";
    
    // Validar
    if (empty($nit_cxc)) {
        echo "   ✗ NIT CXC vacío\n";
        $filas_invalidas++;
        continue;
    }
    if (empty($numero_factura)) {
        echo "   ✗ Número de factura vacío\n";
        $filas_invalidas++;
        continue;
    }
    
    echo "   ✓ Fila válida\n";
    $filas_validas++;
    
    // Mostrar datos que se insertarían
    $dias_mora = (int)str_replace(['#N/D', '#N/A', 'N/D', 'N/A'], '0', $dias_mora_str);
    $valor_factura = (float)str_replace([',', '#N/D', '#N/A', 'N/D', 'N/A'], ['', '0', '0', '0', '0'], $valor_factura_str);
    
    echo "   Datos procesados:\n";
    echo "     - NIT: '{$nit_cxc}'\n";
    echo "     - Nombre: '{$nombre_comercio}'\n";
    echo "     - Cel: '{$cel}'\n";
    echo "     - Email: '{$email}'\n";
    echo "     - Factura: '{$numero_factura}'\n";
    echo "     - Días Mora: {$dias_mora}\n";
    echo "     - Valor: {$valor_factura}\n";
    echo "     - Franja: '{$franja}'\n";
}

fclose($handle);

echo "\n6. RESUMEN:\n";
echo "   Filas válidas: {$filas_validas}\n";
echo "   Filas inválidas: {$filas_invalidas}\n";
echo "   Total procesadas: {$fila_numero}\n";

// Verificar estructura de tablas
echo "\n7. VERIFICANDO ESTRUCTURA DE TABLAS:\n";
try {
    $conn = getDBConnection();
    
    // Verificar tabla comercio
    $stmt = $conn->query("DESCRIBE comercio");
    $columnas_comercio = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "\n   TABLA: comercio\n";
    echo "   Columnas requeridas para INSERT:\n";
    echo "     - nit_cxc (VARCHAR)\n";
    echo "     - nombre_comercio (VARCHAR)\n";
    echo "     - cel (VARCHAR, nullable)\n";
    echo "     - email (VARCHAR, nullable)\n";
    echo "     - estado (ENUM, default 'activo')\n";
    echo "     - base_id (INT, nullable)\n";
    
    echo "\n   Columnas en la base de datos:\n";
    foreach ($columnas_comercio as $col) {
        $null = $col['Null'] === 'YES' ? 'NULL' : 'NOT NULL';
        $default = $col['Default'] !== null ? " DEFAULT '{$col['Default']}'" : '';
        echo "     - {$col['Field']} ({$col['Type']}) {$null}{$default}\n";
    }
    
    // Verificar tabla factura
    $stmt = $conn->query("DESCRIBE factura");
    $columnas_factura = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "\n   TABLA: factura\n";
    echo "   Columnas requeridas para INSERT:\n";
    echo "     - numero_factura (VARCHAR)\n";
    echo "     - comercio_id (INT)\n";
    echo "     - dias_mora_factura (INT)\n";
    echo "     - franja (VARCHAR)\n";
    echo "     - valor_factura (DECIMAL)\n";
    echo "     - estado (ENUM, default 'vigente')\n";
    
    echo "\n   Columnas en la base de datos:\n";
    foreach ($columnas_factura as $col) {
        $null = $col['Null'] === 'YES' ? 'NULL' : 'NOT NULL';
        $default = $col['Default'] !== null ? " DEFAULT '{$col['Default']}'" : '';
        echo "     - {$col['Field']} ({$col['Type']}) {$null}{$default}\n";
    }
    
} catch (Exception $e) {
    echo "   ERROR: " . $e->getMessage() . "\n";
}

echo "\n=== FIN DEL DIAGNÓSTICO ===\n";

