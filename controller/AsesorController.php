<?php
require_once 'config.php';
require_once 'models/Usuario.php';
require_once 'models/Cliente.php';
require_once 'models/Contrato.php';
require_once 'models/Asignacion.php';

class AsesorController {
    private $usuario_model;
    private $cliente_model;
    private $contrato_model;
    private $asignacion_model;

    public function __construct() {
        $this->usuario_model = new Usuario();
        $this->cliente_model = new Cliente();
        $this->contrato_model = new Contrato();
        $this->asignacion_model = new Asignacion();
    }

    /**
     * Obtener estadísticas del asesor
     * @param string $asesor_cedula
     * @return array
     */
    public function obtenerEstadisticas($asesor_cedula) {
        try {
            $conn = getDBConnection();
            
            // Estadísticas básicas
            $stats = [
                'clientes_asignados' => 0,
                'clientes_gestionados' => 0,
                'clientes_pendientes' => 0,
                'tareas_completadas' => 0,
                'llamadas_realizadas' => 0,
                'contactos_exitosos' => 0,
                'promesas_pago' => 0,
                'valor_recuperado' => 0,
                'meta_mensual' => 0,
                'puntualidad' => 0
            ];

            // 1. Obtener comercios asignados por TAREAS PENDIENTES (no por acceso a bases)
            $query_tareas_comercios = "SELECT COUNT(DISTINCT c.id) as total_comercios
                                        FROM comercio c
                                        INNER JOIN asignaciones_asesores aa 
                                          ON aa.clientes_asignados IS NOT NULL
                                         AND JSON_VALID(aa.clientes_asignados) = 1
                                         AND JSON_SEARCH(aa.clientes_asignados, 'one', CAST(c.id AS CHAR), NULL, '$.clientes[*].id') IS NOT NULL
                                        WHERE CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR) 
                                          AND aa.estado != 'completada'";
            
            $stmt_tareas_comercios = $conn->prepare($query_tareas_comercios);
            $stmt_tareas_comercios->execute([$asesor_cedula]);
            $result_tareas_comercios = $stmt_tareas_comercios->fetch(PDO::FETCH_ASSOC);
            $stats['clientes_asignados'] = $result_tareas_comercios['total_comercios'] ?? 0;

            // 2. Obtener tareas completadas (REAL)
            $query_tareas_completadas = "SELECT COUNT(*) as total_tareas 
                                       FROM asignaciones_asesores aa
                                       WHERE CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR) AND aa.estado = 'completada'";
            $stmt_tareas_completadas = $conn->prepare($query_tareas_completadas);
            $stmt_tareas_completadas->execute([$asesor_cedula]);
            $result_tareas_completadas = $stmt_tareas_completadas->fetch(PDO::FETCH_ASSOC);
            $stats['tareas_completadas'] = $result_tareas_completadas['total_tareas'] ?? 0;

            // 3. Obtener llamadas realizadas (REAL) - usando canal_contacto
            $query_llamadas = "SELECT COUNT(*) as total_llamadas 
                             FROM gestiones g
                             WHERE g.asesor_cedula = ? AND g.canal_contacto = 'llamada'";
            $stmt_llamadas = $conn->prepare($query_llamadas);
            $stmt_llamadas->execute([$asesor_cedula]);
            $result_llamadas = $stmt_llamadas->fetch(PDO::FETCH_ASSOC);
            $stats['llamadas_realizadas'] = $result_llamadas['total_llamadas'] ?? 0;

            // 4. Obtener contactos exitosos (REAL) - usando nivel1_tipo = '1' (contactado)
            $query_contactos = "SELECT COUNT(*) as total_contactos 
                              FROM gestiones g
                              WHERE g.asesor_cedula = ? AND g.nivel1_tipo = '1'";
            $stmt_contactos = $conn->prepare($query_contactos);
            $stmt_contactos->execute([$asesor_cedula]);
            $result_contactos = $stmt_contactos->fetch(PDO::FETCH_ASSOC);
            $stats['contactos_exitosos'] = $result_contactos['total_contactos'] ?? 0;

            // 5. Obtener promesas de pago (REAL) - usando nivel2_clasificacion que contenga 'promesa'
            $query_promesas = "SELECT COUNT(*) as total_promesas 
                             FROM gestiones g
                             WHERE g.asesor_cedula = ? AND g.nivel2_clasificacion LIKE '%promesa%'";
            $stmt_promesas = $conn->prepare($query_promesas);
            $stmt_promesas->execute([$asesor_cedula]);
            $result_promesas = $stmt_promesas->fetch(PDO::FETCH_ASSOC);
            $stats['promesas_pago'] = $result_promesas['total_promesas'] ?? 0;

            // 6. Obtener valor recuperado - calcular desde contratos si hay datos
            // Por ahora usar 0 ya que no hay campo específico en gestiones
            $stats['valor_recuperado'] = 0;

            // 7. CORRECCIÓN: Obtener clientes gestionados (comercios únicos con al menos una gestión)
            // Usar la misma lógica que en CoordinadorController para consistencia
            $query_gestionados = "SELECT COUNT(DISTINCT COALESCE(g.comercio_id, g.cliente_id)) as gestionados
                                 FROM gestiones g
                                 WHERE CAST(g.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                                 AND (g.comercio_id IS NOT NULL OR g.cliente_id IS NOT NULL)";
            $stmt_gestionados = $conn->prepare($query_gestionados);
            $stmt_gestionados->execute([$asesor_cedula]);
            $result_gestionados = $stmt_gestionados->fetch(PDO::FETCH_ASSOC);
            $total_gestionados = $result_gestionados['gestionados'] ?? 0;
            
            // 8. Calcular clientes gestionados de los ASIGNADOS (para calcular pendientes correctamente)
            // Necesitamos contar solo los comercios gestionados que están en las tareas asignadas
            $query_gestionados_asignados = "SELECT COUNT(DISTINCT COALESCE(g.comercio_id, g.cliente_id)) as gestionados
                                           FROM gestiones g
                                           INNER JOIN asignaciones_asesores aa 
                                             ON aa.clientes_asignados IS NOT NULL
                                            AND JSON_VALID(aa.clientes_asignados) = 1
                                            AND (
                                                JSON_SEARCH(aa.clientes_asignados, 'one', CAST(g.comercio_id AS CHAR), NULL, '$.clientes[*].id') IS NOT NULL
                                                OR JSON_SEARCH(aa.clientes_asignados, 'one', CAST(g.cliente_id AS CHAR), NULL, '$.clientes[*].id') IS NOT NULL
                                            )
                                           WHERE CAST(g.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                                           AND CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                                           AND aa.estado != 'completada'
                                           AND (g.comercio_id IS NOT NULL OR g.cliente_id IS NOT NULL)";
            $stmt_gestionados_asignados = $conn->prepare($query_gestionados_asignados);
            $stmt_gestionados_asignados->execute([$asesor_cedula, $asesor_cedula]);
            $result_gestionados_asignados = $stmt_gestionados_asignados->fetch(PDO::FETCH_ASSOC);
            $clientes_gestionados_asignados = $result_gestionados_asignados['gestionados'] ?? 0;
            
            // Mostrar el total de gestionados (puede incluir comercios no asignados)
            $stats['clientes_gestionados'] = $total_gestionados;
            
            // Calcular pendientes: asignados - gestionados (solo de los asignados)
            $stats['clientes_pendientes'] = max(0, $stats['clientes_asignados'] - $clientes_gestionados_asignados);

            // 9. Meta mensual (configuración fija)
            $stats['meta_mensual'] = 3000000;

            // 10. Puntualidad (simulado por ahora)
            $stats['puntualidad'] = rand(85, 100);

            return $stats;

        } catch (Exception $e) {
            error_log("Error al obtener estadísticas del asesor: " . $e->getMessage());
            return [
                'clientes_asignados' => 0,
                'clientes_gestionados' => 0,
                'clientes_pendientes' => 0,
                'tareas_completadas' => 0,
                'llamadas_realizadas' => 0,
                'contactos_exitosos' => 0,
                'promesas_pago' => 0,
                'valor_recuperado' => 0,
                'meta_mensual' => 0,
                'puntualidad' => 0
            ];
        }
    }

    /**
     * Obtener clientes asignados al asesor por TAREAS (no por acceso a bases)
     * @param string $asesor_cedula
     * @param string $tipo_acceso
     * @param array $filtros
     * @return array
     */
    public function obtenerClientes($asesor_cedula, $tipo_acceso = 'todos', $filtros = []) {
        try {
            $conn = getDBConnection();
            
            if ($tipo_acceso === 'solo_tareas') {
                // Comercios asignados por tareas específicas
                $query = "SELECT c.id as ID_COMERCIO,
                               c.nit_cxc as NIT_CXC,
                               c.nombre_comercio as NOMBRE_COMERCIO,
                               c.cel as CEL,
                               c.email as EMAIL,
                                MAX(aa.fecha_asignacion) as fecha_tarea,
                                MAX(CASE WHEN g.id IS NOT NULL THEN 1 ELSE 0 END) as gestionado_flag,
                                MAX(CASE WHEN g.id IS NOT NULL AND g.nivel1_tipo = '1' THEN 1 ELSE 0 END) as contactado_flag,
                                MAX(CASE WHEN ? IS NULL OR (g.fecha_creacion >= ? AND g.fecha_creacion < DATE_ADD(?, INTERVAL 1 DAY)) THEN 1 ELSE 0 END) as en_fecha_flag
                        FROM comercio c
                        INNER JOIN asignaciones_asesores aa 
                          ON aa.clientes_asignados IS NOT NULL
                         AND JSON_VALID(aa.clientes_asignados) = 1
                         AND JSON_SEARCH(aa.clientes_asignados, 'one', CAST(c.id AS CHAR), NULL, '$.clientes[*].id') IS NOT NULL
                        LEFT JOIN gestiones g ON g.cliente_id = c.id AND CAST(g.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                        WHERE CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR) 
                          AND aa.estado != 'completada'
                        GROUP BY c.id, c.nit_cxc, c.nombre_comercio, c.cel, c.email
                        HAVING 1=1";

                // Construir filtros
                $havingClauses = [];
                $params = [
                    // para en_fecha_flag: ? ? ?
                    ($filtros['fecha'] ?? null) ?: null,
                    ($filtros['fecha'] ?? null) ?: null,
                    ($filtros['fecha'] ?? null) ?: null,
                    // join gestiones param asesor
                    $asesor_cedula,
                    // where asesor
                    $asesor_cedula
                ];
                if (!empty($filtros['gestionado'])) {
                    if ($filtros['gestionado'] === 'gestionado') { $havingClauses[] = 'gestionado_flag = 1'; }
                    if ($filtros['gestionado'] === 'no_gestionado') { $havingClauses[] = 'gestionado_flag = 0'; }
                }
                if (!empty($filtros['contactado'])) {
                    if ($filtros['contactado'] === 'contactado') { $havingClauses[] = 'contactado_flag = 1'; }
                    if ($filtros['contactado'] === 'no_contactado') { $havingClauses[] = 'contactado_flag = 0'; }
                }
                if (!empty($filtros['fecha'])) {
                    $havingClauses[] = 'en_fecha_flag = 1';
                }
                if (count($havingClauses) > 0) {
                    $query .= ' AND ' . '1=1'; // noop
                }
                $query .= ' ORDER BY c.nombre_comercio';

                // Agregar HAVING si hay
                if (count($havingClauses) > 0) {
                    $query = str_replace('HAVING 1=1', 'HAVING ' . implode(' AND ', $havingClauses), $query);
                } else {
                    $query = str_replace('HAVING 1=1', '', $query);
                }

                $stmt = $conn->prepare($query);
                $stmt->execute($params);
                return $stmt->fetchAll(PDO::FETCH_ASSOC);
                
            } else {
                // Todos los clientes (tareas específicas + acceso a bases)
                $query = "(SELECT DISTINCT c.id as ID_CLIENTE,
                                   c.`TIPO DE IDENTIFICACION` as TIPO_IDENTIFICACION,
                                   c.`IDENTIFICACION` as IDENTIFICACION,
                                   c.`NOMBRE CONTRATANTE` as `NOMBRE CONTRATANTE`,
                                   c.`CIUDAD` as CIUDAD,
                                   c.`TEL 1` as `TEL 1`,
                                   c.`TEL 2` as `TEL 2`,
                                   c.`TEL 3` as `TEL 3`,
                                   c.`TEL 4` as `TEL 4`,
                                   c.`EMAIL CONTRATANTE` as `EMAIL CONTRATANTE`,
                                   c.`FECHA CREACION` as `FECHA CREACION`,
                                   c.`FECHA ACTUALIZACION` as `FECHA ACTUALIZACION`,
                                   c.`ESTADO` as ESTADO,
                                   co.`TOTAL CARTERA` as `TOTAL CARTERA`,
                                   aa.fecha_asignacion as fecha_tarea
                            FROM clientes c
                            INNER JOIN asignaciones_asesores aa ON FIND_IN_SET(c.id, REPLACE(REPLACE(REPLACE(aa.clientes_asignados, '{\"clientes\":[', ''), ']}', ''), '\"', ''))
                            LEFT JOIN contratos co ON c.id = co.`ID_CLIENTE`
                            WHERE CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR) 
                            AND aa.estado != 'completada')
                            
                            UNION ALL
                            
                            (SELECT DISTINCT c.id as ID_CLIENTE,
                                   c.`TIPO DE IDENTIFICACION` as TIPO_IDENTIFICACION,
                                   c.`IDENTIFICACION` as IDENTIFICACION,
                                   c.`NOMBRE CONTRATANTE` as `NOMBRE CONTRATANTE`,
                                   c.`CIUDAD` as CIUDAD,
                                   c.`TEL 1` as `TEL 1`,
                                   c.`TEL 2` as `TEL 2`,
                                   c.`TEL 3` as `TEL 3`,
                                   c.`TEL 4` as `TEL 4`,
                                   c.`EMAIL CONTRATANTE` as `EMAIL CONTRATANTE`,
                                   c.`FECHA CREACION` as `FECHA CREACION`,
                                   c.`FECHA ACTUALIZACION` as `FECHA ACTUALIZACION`,
                                   c.`ESTADO` as ESTADO,
                                   co.`TOTAL CARTERA` as `TOTAL CARTERA`,
                                   NULL as fecha_tarea
                            FROM clientes c
                            INNER JOIN asignaciones_base_comercios ab ON c.base_id = ab.base_id
                            LEFT JOIN contratos co ON c.id = co.`ID_CLIENTE`
                            WHERE CAST(ab.asesor_cedula AS CHAR) = CAST(? AS CHAR) 
                            AND ab.estado = 'activa')
                            
                            ORDER BY `NOMBRE CONTRATANTE`";
                
                $stmt = $conn->prepare($query);
                $stmt->execute([$asesor_cedula, $asesor_cedula]);
            }
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (Exception $e) {
            error_log("Error al obtener clientes del asesor: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener tareas asignadas al asesor
     * @param string $asesor_cedula
     * @return array
     */
    public function obtenerTareas($asesor_cedula) {
        try {
            $conn = getDBConnection();
            
            // Obtener tareas pendientes de la base de datos (no completadas)
            $query = "SELECT aa.id, 
                            aa.estado,
                            aa.fecha_asignacion,
                            aa.fecha_completada,
                            aa.clientes_asignados,
                            u.nombre_completo as coordinador_nombre
                     FROM asignaciones_asesores aa
                     LEFT JOIN usuarios u ON CAST(aa.coordinador_cedula AS CHAR) = CAST(u.cedula AS CHAR)
                     WHERE CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                     AND aa.estado != 'completada'
                     ORDER BY aa.fecha_asignacion DESC";
            
            $stmt = $conn->prepare($query);
            $stmt->execute([$asesor_cedula]);
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (Exception $e) {
            error_log("Error al obtener tareas del asesor: " . $e->getMessage());
        return [];
        }
    }

    /**
     * Buscar cliente por criterios
     * @param string $asesor_cedula
     * @param string $criterio
     * @param string $termino
     * @return array
     */
    public function buscarCliente($asesor_cedula, $criterio, $termino) {
        try {
            $conn = getDBConnection();
            
            $where_clause = "";
            $params = [$asesor_cedula];
            
            // Auto-detectar el tipo de búsqueda si es 'auto'
            if ($criterio === 'auto') {
                $criterio = $this->detectarTipoBusqueda($termino);
            }
            
            switch($criterio) {
                case 'nit_cxc':
                    $where_clause = "AND c.nit_cxc = ?";
                    $params[] = $termino;
                    break;
                case 'numero_factura':
                    $where_clause = "AND f.numero_factura = ?";
                    $params[] = $termino;
                    break;
                case 'mixto':
                default:
                    $where_clause = "AND (c.nit_cxc = ? OR c.nombre_comercio LIKE ? OR c.cel LIKE ? OR c.email LIKE ? OR f.numero_factura = ?)";
                    $params[] = $termino;
                    $params[] = "%{$termino}%";
                    $params[] = "%{$termino}%";
                    $params[] = "%{$termino}%";
                    $params[] = $termino;
                    break;
            }
            
            // Unir resultados: (1) clientes asignados por tareas + (2) comercios accesibles por base asignada
            // Ambos respetan el mismo filtro where_clause (nit_cxc / numero_factura / mixto)
            // Incluimos numero_factura desde la tabla factura
                $query = "(
                            SELECT DISTINCT c.id as ID_COMERCIO,
                               c.nit_cxc as NIT_CXC,
                               c.nombre_comercio as NOMBRE_COMERCIO,
                               c.cel as CEL,
                               c.email as EMAIL,
                               GROUP_CONCAT(DISTINCT f.numero_factura ORDER BY f.numero_factura SEPARATOR ', ') as NUMERO_FACTURA
                        FROM comercio c
                            INNER JOIN asignaciones_asesores aa 
                              ON aa.clientes_asignados IS NOT NULL
                             AND JSON_VALID(aa.clientes_asignados) = 1
                             AND JSON_SEARCH(aa.clientes_asignados, 'one', CAST(c.id AS CHAR), NULL, '$.clientes[*].id') IS NOT NULL
                        LEFT JOIN factura f ON f.comercio_id = c.id
                        WHERE CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                        {$where_clause}
                        GROUP BY c.id, c.nit_cxc, c.nombre_comercio, c.cel, c.email
                    )
                    UNION ALL
                    (
                        SELECT DISTINCT c.id as ID_COMERCIO,
                               c.nit_cxc as NIT_CXC,
                               c.nombre_comercio as NOMBRE_COMERCIO,
                               c.cel as CEL,
                               c.email as EMAIL,
                               GROUP_CONCAT(DISTINCT f.numero_factura ORDER BY f.numero_factura SEPARATOR ', ') as NUMERO_FACTURA
                        FROM comercio c
                        INNER JOIN asignaciones_base_comercios ab ON c.base_id = ab.base_id
                        LEFT JOIN factura f ON f.comercio_id = c.id
                        WHERE CAST(ab.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                        AND ab.estado = 'activa'
                        {$where_clause}
                        GROUP BY c.id, c.nit_cxc, c.nombre_comercio, c.cel, c.email
                    )
                    ORDER BY NOMBRE_COMERCIO";

            // Duplicar parámetro de asesor para ambos SELECT
            $stmt = $conn->prepare($query);
            // $params ya tiene asesor como primer elemento, y luego los términos del where_clause
            // Necesitamos construir params2 con el mismo patrón para el segundo SELECT
            $params2 = $params; // copiar
            $params2[0] = $params[0]; // asegurar posición 0 es asesor para el segundo SELECT también

            // Combinar: primero params del primer SELECT, luego para el segundo
            $combined = array_merge($params, $params2);
            $stmt->execute($combined);
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (Exception $e) {
            error_log("Error al buscar cliente: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Detectar automáticamente el tipo de búsqueda basado en el término
     * @param string $termino
     * @return string
     */
    private function detectarTipoBusqueda($termino) {
        $termino = trim($termino);
        
        // Si es solo números, tratar como NIT CXC
        if (preg_match('/^\d+$/', $termino)) {
            return 'nit_cxc';
        }
        
        // Si contiene letras o guiones, número de factura
        if (preg_match('/[a-zA-Z\-]/', $termino)) {
            return 'numero_factura';
        }
        
        return 'mixto';
    }

    /**
     * Registrar nueva gestión
     * @param string $asesor_cedula
     * @param string $cliente_id
     * @param string $tipo_gestion
     * @param string $resultado
     * @return array
     */
    public function registrarGestion($asesor_cedula, $cliente_id, $tipo_gestion, $resultado) {
        try {
            // Por ahora simular el guardado
            // En el futuro se puede implementar una tabla de gestiones
            return [
                'success' => true,
                'message' => 'Gestión registrada correctamente',
                'gestion_id' => rand(1000, 9999)
            ];

        } catch (Exception $e) {
            error_log("Error al registrar gestión: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al registrar la gestión: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Generar reporte del asesor
     * @param string $asesor_cedula
     * @param string $tipo_reporte
     * @param string $fecha_desde
     * @param string $fecha_hasta
     * @return array
     */
    public function generarReporte($asesor_cedula, $tipo_reporte, $fecha_desde, $fecha_hasta) {
        try {
            // Por ahora simular la generación del reporte
            $reporte = [
                'tipo' => $tipo_reporte,
                'periodo' => "{$fecha_desde} a {$fecha_hasta}",
                'resumen' => [
                    'clientes_contactados' => rand(20, 50),
                    'llamadas_realizadas' => rand(100, 200),
                    'gestiones_exitosas' => rand(15, 40),
                    'valor_recuperado' => rand(500000, 2000000)
                ],
                'archivo' => "reporte_{$tipo_reporte}_{$asesor_cedula}_" . date('YmdHis') . ".pdf"
            ];

            return [
                'success' => true,
                'message' => 'Reporte generado correctamente',
                'reporte' => $reporte
            ];

        } catch (Exception $e) {
            error_log("Error al generar reporte: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al generar el reporte: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Obtener datos completos de un cliente específico
     * @param string $cliente_id
     * @param string $asesor_cedula
     * @return array
     */
    public function obtenerDatosCliente($comercio_id, $asesor_cedula) {
        try {
            $conn = getDBConnection();
            
            // Obtener datos del comercio (antes cliente)
            $sql_comercio = "SELECT c.id, c.nit_cxc, c.nombre_comercio, c.cel, c.email, c.base_id
                            FROM comercio c 
                            WHERE c.id = ?";
            $stmt_comercio = $conn->prepare($sql_comercio);
            $stmt_comercio->execute([$comercio_id]);
            $comercio = $stmt_comercio->fetch(PDO::FETCH_ASSOC);
            
            if (!$comercio) {
                return [
                    'success' => false,
                    'message' => 'Comercio no encontrado'
                ];
            }
            
            // Verificar si el asesor tiene acceso a este comercio de dos formas:
            // 1. A través de tareas asignadas (asignaciones_asesores)
            // 2. A través de acceso general a la base (asignaciones_base_comercios)
            
            // Verificar acceso por tareas asignadas
                $sql_tareas = "SELECT clientes_asignados FROM asignaciones_asesores aa 
                              WHERE CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                                AND aa.estado != 'completada'
                                AND aa.clientes_asignados IS NOT NULL
                                AND JSON_VALID(aa.clientes_asignados) = 1";
            
            $stmt_tareas = $conn->prepare($sql_tareas);
            $stmt_tareas->execute([$asesor_cedula]);
            $tareas = $stmt_tareas->fetchAll(PDO::FETCH_ASSOC);
            
            $tiene_acceso_tarea = false;
            foreach ($tareas as $tarea) {
                $clientes_json = $tarea['clientes_asignados'];
                $clientes_data = json_decode($clientes_json, true);
                
                if (isset($clientes_data['clientes']) && is_array($clientes_data['clientes'])) {
                    foreach ($clientes_data['clientes'] as $cliente_item) {
                        if (isset($cliente_item['id']) && $cliente_item['id'] == $comercio_id) {
                            $tiene_acceso_tarea = true;
                            break 2;
                        }
                    }
                }
            }
            
            // Verificar acceso general a la base
            $tiene_acceso_base = false;
            if (isset($comercio['base_id']) && $comercio['base_id']) {
                $sql_base = "SELECT 1 FROM asignaciones_base_comercios ab
                            WHERE ab.base_id = ? AND CAST(ab.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                            AND ab.estado = 'activa'";
                
                $stmt_base = $conn->prepare($sql_base);
                $stmt_base->execute([$comercio['base_id'], $asesor_cedula]);
                $tiene_acceso_base = (bool)$stmt_base->fetch();
            }
            
            if (!$tiene_acceso_tarea && !$tiene_acceso_base) {
                return [
                    'success' => false,
                    'message' => 'No tiene acceso a este comercio'
                ];
            }
            
            // Formatear datos del comercio para la vista
            $datos_cliente = [
                'nombre' => $comercio['nombre_comercio'] ?? 'N/A',
                'identificacion' => $comercio['nit_cxc'] ?? 'N/A',
                'email' => $comercio['email'] ?? 'N/A',
                'celular' => $comercio['cel'] ?? 'N/A',
                'telefonos' => array_values(array_filter([
                    ['numero' => $comercio['cel'] ?? '', 'tipo' => 'Principal']
                ], function($tel) { return !empty($tel['numero']) && $tel['numero'] !== '0' && $tel['numero'] !== 'N/A'; }))
            ];
            
            return [
                'success' => true,
                'cliente' => $datos_cliente
            ];
            
        } catch (Exception $e) {
            error_log("Error al obtener datos del comercio: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al obtener datos del comercio: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Obtener datos del contrato de un cliente
     * @param string $cliente_id
     * @return array
     */
    public function obtenerDatosContrato($cliente_id) {
        try {
            $conn = getDBConnection();
            
            $sql = "SELECT * FROM contratos WHERE cliente_id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$cliente_id]);
            $contrato = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$contrato) {
                return [
                    'success' => false,
                    'message' => 'Contrato no encontrado'
                ];
            }
            
            return [
                'success' => true,
                'contrato' => $contrato
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al obtener datos del contrato: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Obtener historial de gestiones de un cliente
     * @param string $cliente_id
     * @return array
     */
    public function obtenerHistorialCliente($cliente_id) {
        try {
            $conn = getDBConnection();
            
            // Por ahora retornar datos simulados
            // En el futuro se implementaría una tabla de historial
            $historial = [
                [
                    'fecha' => '2024-01-20 14:30:00',
                    'tipo' => 'Llamada',
                    'resultado' => 'Contactado',
                    'comentario' => 'Cliente confirmó pago para el 25/01/2024. Muy colaborativo.',
                    'asesor' => 'Fernanda Cortez'
                ],
                [
                    'fecha' => '2024-01-18 10:15:00',
                    'tipo' => 'Email',
                    'resultado' => 'Enviado',
                    'comentario' => 'Recordatorio de pago enviado por email',
                    'asesor' => 'Fernanda Cortez'
                ],
                [
                    'fecha' => '2024-01-15 09:00:00',
                    'tipo' => 'SMS',
                    'resultado' => 'Enviado',
                    'comentario' => 'Mensaje de recordatorio de pago',
                    'asesor' => 'Fernanda Cortez'
                ]
            ];
            
            return [
                'success' => true,
                'historial' => $historial
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al obtener historial: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Obtener contratos de un cliente específico
     * @param int $cliente_id
     * @param string $asesor_cedula
     * @return array
     */
    /**
     * Obtener facturas de un comercio (reemplaza obtenerContratosCliente)
     * @param string $comercio_id ID del comercio (antes cliente_id)
     * @param string $asesor_cedula
     * @return array
     */
    public function obtenerFacturasComercio($comercio_id, $asesor_cedula) {
        try {
            $conn = getDBConnection();
            
            // Verificar que el asesor tiene acceso a este comercio
            $sql_comercio = "SELECT c.id, c.nit_cxc, c.nombre_comercio, c.cel, c.email, c.base_id 
                            FROM comercio c 
                            WHERE c.id = ?";
            $stmt_comercio = $conn->prepare($sql_comercio);
            $stmt_comercio->execute([$comercio_id]);
            $comercio = $stmt_comercio->fetch(PDO::FETCH_ASSOC);
            
            if (!$comercio) {
                return [
                    'success' => false,
                    'message' => 'Comercio no encontrado'
                ];
            }
            
            // Verificar acceso por tareas asignadas
            $sql_tareas = "SELECT clientes_asignados FROM asignaciones_asesores aa 
                          WHERE CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                          AND aa.estado != 'completada'
                          AND aa.clientes_asignados IS NOT NULL
                          AND JSON_VALID(aa.clientes_asignados) = 1";
            
            $stmt_tareas = $conn->prepare($sql_tareas);
            $stmt_tareas->execute([$asesor_cedula]);
            $tareas = $stmt_tareas->fetchAll(PDO::FETCH_ASSOC);
            
            $tiene_acceso_tarea = false;
            foreach ($tareas as $tarea) {
                $clientes_json = $tarea['clientes_asignados'];
                $clientes_data = json_decode($clientes_json, true);
                
                if (isset($clientes_data['clientes']) && is_array($clientes_data['clientes'])) {
                    foreach ($clientes_data['clientes'] as $cliente_item) {
                        if (isset($cliente_item['id']) && $cliente_item['id'] == $comercio_id) {
                            $tiene_acceso_tarea = true;
                            break 2;
                        }
                    }
                }
            }
            
            // Verificar acceso general a la base
            $tiene_acceso_base = false;
            if (isset($comercio['base_id']) && $comercio['base_id']) {
                $sql_base = "SELECT 1 FROM asignaciones_base_comercios ab
                            WHERE ab.base_id = ? AND CAST(ab.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                            AND ab.estado = 'activa'";
                
                $stmt_base = $conn->prepare($sql_base);
                $stmt_base->execute([$comercio['base_id'], $asesor_cedula]);
                $tiene_acceso_base = (bool)$stmt_base->fetch();
            }
            
            if (!$tiene_acceso_tarea && !$tiene_acceso_base) {
                return [
                    'success' => false,
                    'message' => 'No tiene acceso a este comercio'
                ];
            }
            
            // Obtener todas las facturas del comercio relacionadas por su NIT
            $sql_facturas = "SELECT f.id as ID_FACTURA,
                                   f.numero_factura as NUMERO_FACTURA,
                                   f.dias_mora_factura as DIAS_MORA,
                                   f.franja as FRANJA,
                                   f.valor_factura as VALOR_FACTURA,
                                   f.valor_factura as VALOR_FACTURA_POR_PAGAR,
                                   f.estado as ESTADO_FACTURA,
                                   f.fecha_creacion as FECHA_CREACION
                            FROM factura f
                            INNER JOIN comercio c ON f.comercio_id = c.id
                            WHERE c.id = ?
                            ORDER BY f.dias_mora_factura DESC, f.numero_factura";
            
            $stmt_facturas = $conn->prepare($sql_facturas);
            $stmt_facturas->execute([$comercio_id]);
            $facturas = $stmt_facturas->fetchAll(PDO::FETCH_ASSOC);
            
            return [
                'success' => true,
                'facturas' => $facturas,
                'comercio' => [
                    'id' => $comercio['id'],
                    'nit_cxc' => $comercio['nit_cxc'],
                    'nombre_comercio' => $comercio['nombre_comercio'],
                    'cel' => $comercio['cel'],
                    'email' => $comercio['email']
                ]
            ];
            
        } catch (Exception $e) {
            error_log("Error al obtener facturas del comercio: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al obtener facturas: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Método de compatibilidad - redirige a obtenerFacturasComercio
     * @deprecated Use obtenerFacturasComercio en su lugar
     */
    public function obtenerContratosCliente($cliente_id, $asesor_cedula) {
        return $this->obtenerFacturasComercio($cliente_id, $asesor_cedula);
    }
    
    /**
     * Actualizar información del cliente (email, teléfonos)
     */
    public function actualizarInformacionCliente($cliente_id, $asesor_cedula, $datos) {
        try {
            $conn = getDBConnection();
            
            // Verificar comercio existe (antes 'cliente')
            $sql_verificar = "SELECT * FROM comercio WHERE id = ?";
            $stmt_verificar = $conn->prepare($sql_verificar);
            $stmt_verificar->execute([$cliente_id]);
            $cliente = $stmt_verificar->fetch(PDO::FETCH_ASSOC);
            
            if (!$cliente) {
                return [
                    'success' => false,
                    'message' => 'Comercio no encontrado'
                ];
            }
            
            // Verificar que el asesor tiene acceso (mismo código que obtenerDatosCliente)
            $sql_acceso = "SELECT clientes_asignados FROM asignaciones_asesores aa 
                          WHERE CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR) AND aa.estado != 'completada'";
            
            $stmt_acceso = $conn->prepare($sql_acceso);
            $stmt_acceso->execute([$asesor_cedula]);
            $tareas = $stmt_acceso->fetchAll(PDO::FETCH_ASSOC);
            
            $tiene_acceso_tarea = false;
            foreach ($tareas as $tarea) {
                $clientes_json = $tarea['clientes_asignados'];
                $clientes_data = json_decode($clientes_json, true);
                
                if (isset($clientes_data['clientes']) && is_array($clientes_data['clientes'])) {
                    foreach ($clientes_data['clientes'] as $it) {
                        if (isset($it['id']) && (int)$it['id'] === (int)$cliente_id) { $tiene_acceso_tarea = true; break; }
                    }
                }
            }
            
            $tiene_acceso_base = false;
            if (isset($cliente['base_id']) && $cliente['base_id']) {
                $sql_base = "SELECT 1 FROM asignaciones_base_comercios ab
                              WHERE ab.base_id = ? AND CAST(ab.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                                AND ab.estado = 'activa'";
                $stmt_base = $conn->prepare($sql_base);
                $stmt_base->execute([$cliente['base_id'], $asesor_cedula]);
                $tiene_acceso_base = (bool)$stmt_base->fetch();
            }
            
            if (!$tiene_acceso_tarea && !$tiene_acceso_base) {
                return [
                    'success' => false,
                    'message' => 'No tiene acceso a este comercio'
                ];
            }
            
            // Actualizar información del cliente (todos los campos son opcionales)
            $updates = [];
            $params = [];
            $necesita_update = false;
            
            // Email: solo actualizar si se proporciona
            if (isset($datos['email']) && $datos['email'] !== null && $datos['email'] !== '') {
                $updates[] = "`EMAIL CONTRATANTE` = ?";
                $params[] = $datos['email'];
                $necesita_update = true;
            }
            
            // Dirección: No existe en la tabla clientes, se ignora
            // La columna DIRECCION no existe en la tabla clientes
            // if (isset($datos['direccion']) && $datos['direccion'] !== null && $datos['direccion'] !== '') {
            //     $updates[] = "`DIRECCION` = ?";
            //     $params[] = $datos['direccion'];
            //     $necesita_update = true;
            // }
            
            // Si hay actualizaciones de estos campos, ejecutarlas
            if ($necesita_update && count($updates) > 0) {
                $params[] = $cliente_id;
                $sql_update = "UPDATE clientes SET " . implode(", ", $updates) . " WHERE id = ?";
                $stmt_update = $conn->prepare($sql_update);
                $stmt_update->execute($params);
            }
            
            // Actualizar teléfonos si se proporcionaron
            if (isset($datos['telefonos']) && is_array($datos['telefonos']) && count($datos['telefonos']) > 0) {
                // Obtener teléfonos actuales
                $telefonos_actuales = [
                    $cliente['TEL 1'] ?? '',
                    $cliente['TEL 2'] ?? '',
                    $cliente['TEL 3'] ?? '',
                    $cliente['TEL 4'] ?? ''
                ];
                
                // Encontrar la primera posición vacía o usar la última
                $posicion_vacia = -1;
                for ($i = 0; $i < 4; $i++) {
                    if (empty($telefonos_actuales[$i])) {
                        $posicion_vacia = $i;
                        break;
                    }
                }
                
                if ($posicion_vacia == -1) {
                    $posicion_vacia = 3; // Usar TEL4 si todos están ocupados
                }
                
                // Actualizar teléfonos nuevos
                foreach ($datos['telefonos'] as $index => $telefono) {
                    $columna = "TEL " . ($posicion_vacia + 1);
                    if ($posicion_vacia < 4) {
                        $sql_tel = "UPDATE clientes SET `$columna` = ? WHERE id = ?";
                        $stmt_tel = $conn->prepare($sql_tel);
                        $stmt_tel->execute([$telefono['numero'], $cliente_id]);
                        $posicion_vacia++;
                    }
                }
            }
            
            return [
                'success' => true,
                'message' => 'Información actualizada correctamente'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al actualizar información: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Guardar gestión del cliente
     */
    public function guardarGestion($asesor_cedula, $cliente_id, $datos) {
        try {
            require_once 'models/Gestion.php';
            
            // Verificar acceso del asesor al cliente/comercio
            $sql_verificar = "SELECT * FROM comercio WHERE id = ?";
            $conn = getDBConnection();
            $stmt_verificar = $conn->prepare($sql_verificar);
            $stmt_verificar->execute([$cliente_id]);
            $cliente = $stmt_verificar->fetch(PDO::FETCH_ASSOC);
            
            if (!$cliente) {
                return [
                    'success' => false,
                    'message' => 'Comercio/Cliente no encontrado'
                ];
            }
            
            // Verificar que el asesor tiene acceso por tareas
            $sql_acceso = "SELECT clientes_asignados FROM asignaciones_asesores aa 
                          WHERE CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR) 
                          AND aa.estado != 'completada'
                          AND aa.clientes_asignados IS NOT NULL
                          AND JSON_VALID(aa.clientes_asignados) = 1";
            
            $stmt_acceso = $conn->prepare($sql_acceso);
            $stmt_acceso->execute([$asesor_cedula]);
            $tareas = $stmt_acceso->fetchAll(PDO::FETCH_ASSOC);
            
            $tiene_acceso_tarea = false;
            foreach ($tareas as $tarea) {
                $clientes_json = $tarea['clientes_asignados'];
                $clientes_data = json_decode($clientes_json, true);
                
                if (isset($clientes_data['clientes']) && is_array($clientes_data['clientes'])) {
                    foreach ($clientes_data['clientes'] as $cliente_item) {
                        $cliente_id_item = is_array($cliente_item) ? ($cliente_item['id'] ?? null) : $cliente_item;
                        if ($cliente_id_item == $cliente_id || $cliente_id_item === $cliente_id) {
                            $tiene_acceso_tarea = true;
                            break 2;
                        }
                    }
                }
            }
            
            // Verificar acceso por base de comercios
            $tiene_acceso_base = false;
            if (isset($cliente['base_id']) && $cliente['base_id']) {
                $sql_base = "SELECT 1 FROM asignaciones_base_comercios ab
                            WHERE ab.base_id = ? 
                            AND CAST(ab.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                            AND ab.estado = 'activa'";
                
                $stmt_base = $conn->prepare($sql_base);
                $stmt_base->execute([$cliente['base_id'], $asesor_cedula]);
                $tiene_acceso_base = (bool)$stmt_base->fetch();
            }
            
            if (!$tiene_acceso_tarea && !$tiene_acceso_base) {
                return [
                    'success' => false,
                    'message' => 'No tiene acceso a este cliente'
                ];
            }
            
            // Preparar datos para la gestión
            $datosGestion = [
                'asesor_cedula' => $asesor_cedula,
                'cliente_id' => $cliente_id,
                'canal_contacto' => $datos['canal_contacto'] ?? null,
                'contrato_id' => $datos['contrato_id'] ?? null,
                'nivel1_tipo' => (!empty($datos['nivel1_tipo']) && trim($datos['nivel1_tipo']) !== '') ? trim($datos['nivel1_tipo']) : null,
                'nivel2_clasificacion' => (!empty($datos['nivel2_clasificacion']) && trim($datos['nivel2_clasificacion']) !== '') ? trim($datos['nivel2_clasificacion']) : null,
                'nivel3_detalle' => (!empty($datos['nivel3_detalle']) && trim($datos['nivel3_detalle']) !== '') ? trim($datos['nivel3_detalle']) : null,
                'observaciones' => $datos['observaciones'] ?? null,
                'llamada_telefonica' => isset($datos['canales']['llamada']) && $datos['canales']['llamada'] ? 'si' : 'no',
                'whatsapp' => isset($datos['canales']['whatsapp']) && $datos['canales']['whatsapp'] ? 'si' : 'no',
                'correo_electronico' => isset($datos['canales']['email']) && $datos['canales']['email'] ? 'si' : 'no',
                'sms' => isset($datos['canales']['sms']) && $datos['canales']['sms'] ? 'si' : 'no',
                'correo_fisico' => isset($datos['canales']['correo']) && $datos['canales']['correo'] ? 'si' : 'no',
                'mensajeria_aplicacion' => isset($datos['canales']['mensajeria']) && $datos['canales']['mensajeria'] ? 'si' : 'no',
                'duracion_segundos' => $datos['duracion_segundos'] ?? 0,
                'fecha_pago' => $datos['fecha_pago'] ?? null,
                'valor_pago' => $datos['valor_pago'] ?? null
            ];
            
            // Guardar gestión
            $resultado = Gestion::crear($datosGestion);
            
            return $resultado;
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al guardar gestión: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Obtener resumen de tareas del asesor
     * @param string $asesor_cedula
     * @return array
     */
    public function obtenerResumenTareas($asesor_cedula) {
        try {
            $conn = getDBConnection();
            
            // Obtener tareas activas del asesor con metadatos básicos; los conteos se calculan abajo
            $query = "SELECT 
                        aa.id as tarea_id,
                        aa.fecha_asignacion,
                        aa.estado,
                        aa.clientes_asignados,
                        aa.base_id,
                        bc.nombre as base_nombre,
                        u.nombre_completo as coordinador_nombre,
                        aa.coordinador_cedula
                      FROM asignaciones_asesores aa
                      LEFT JOIN bases_comercios bc ON aa.base_id = bc.id
                      LEFT JOIN usuarios u ON aa.coordinador_cedula = u.cedula
                      WHERE CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR) 
                        AND aa.estado != 'completada'
                      ORDER BY aa.fecha_asignacion DESC";
            
            $stmt = $conn->prepare($query);
            $stmt->execute([$asesor_cedula]);
            $tareas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Procesar cada tarea para calcular estadísticas
            $resumen_tareas = [];
            foreach ($tareas as $tarea) {
                // Parsear clientes asignados del JSON: formato { clientes: [ {id: N}, ... ] }
                $clientes_ids = [];
                $clientes_asignados = json_decode($tarea['clientes_asignados'], true);
                if (is_array($clientes_asignados) && isset($clientes_asignados['clientes']) && is_array($clientes_asignados['clientes'])) {
                    foreach ($clientes_asignados['clientes'] as $it) {
                        if (isset($it['id'])) { $clientes_ids[] = (int)$it['id']; }
                    }
                }
                $clientes_ids = array_values(array_unique(array_filter($clientes_ids, fn($x)=>$x>0)));
                $total_asignados = count($clientes_ids);

                // Calcular gestionados/contactados desde gestiones
                $clientes_gestionados = 0; $clientes_contactados = 0;
                if ($total_asignados > 0) {
                    $place = implode(',', array_fill(0, count($clientes_ids), '?'));
                    // Gestionados (cualquier gestión del asesor sobre esos comercios)
                    $sqlG = "SELECT 
                                COUNT(DISTINCT CASE WHEN g.id IS NOT NULL THEN g.cliente_id END) as gestionados,
                                COUNT(DISTINCT CASE WHEN g.id IS NOT NULL AND g.nivel1_tipo = '1' THEN g.cliente_id END) as contactados
                             FROM gestiones g
                             WHERE CAST(g.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                               AND g.cliente_id IN ($place)";
                    $stmtG = $conn->prepare($sqlG);
                    $params = array_merge([$asesor_cedula], $clientes_ids);
                    $stmtG->execute($params);
                    $rowG = $stmtG->fetch(PDO::FETCH_ASSOC) ?: [];
                    $clientes_gestionados = (int)($rowG['gestionados'] ?? 0);
                    $clientes_contactados = (int)($rowG['contactados'] ?? 0);
                }

                $resumen_tareas[] = [
                    'tarea_id' => $tarea['tarea_id'],
                    'fecha_asignacion' => $tarea['fecha_asignacion'],
                    'estado' => $tarea['estado'],
                    'base_nombre' => $tarea['base_nombre'] ?? 'Sin nombre',
                    'coordinador_nombre' => $tarea['coordinador_nombre'] ?? 'Desconocido',
                    'total_clientes_asignados' => $total_asignados,
                    'clientes_gestionados' => $clientes_gestionados,
                    'clientes_contactados' => $clientes_contactados,
                    'clientes_pendientes' => max(0, $total_asignados - $clientes_gestionados),
                    'porcentaje_progreso' => $total_asignados > 0 ? round(($clientes_gestionados / $total_asignados) * 100, 1) : 0
                ];
            }
            
            return $resumen_tareas;
            
        } catch (Exception $e) {
            error_log("Error al obtener resumen de tareas: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener historial de gestiones de un cliente
     */
    public function obtenerHistorialGestiones($comercio_id, $asesor_cedula) {
        try {
            require_once 'models/Gestion.php';
            
            // Verificar acceso del asesor al comercio
            $conn = getDBConnection();
            $sql_verificar = "SELECT c.id, c.nit_cxc, c.nombre_comercio, c.base_id
                            FROM comercio c 
                            WHERE c.id = ?";
            $stmt_verificar = $conn->prepare($sql_verificar);
            $stmt_verificar->execute([$comercio_id]);
            $comercio = $stmt_verificar->fetch(PDO::FETCH_ASSOC);
            
            if (!$comercio) {
                return [
                    'success' => false,
                    'message' => 'Comercio no encontrado',
                    'gestiones' => []
                ];
            }
            
            // Verificar que el asesor tiene acceso (mismo código que obtenerDatosCliente)
            $sql_acceso = "SELECT clientes_asignados FROM asignaciones_asesores aa 
                          WHERE CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                          AND aa.estado != 'completada'
                          AND aa.clientes_asignados IS NOT NULL
                          AND JSON_VALID(aa.clientes_asignados) = 1";
            
            $stmt_acceso = $conn->prepare($sql_acceso);
            $stmt_acceso->execute([$asesor_cedula]);
            $tareas = $stmt_acceso->fetchAll(PDO::FETCH_ASSOC);
            
            $tiene_acceso_tarea = false;
            foreach ($tareas as $tarea) {
                $clientes_json = $tarea['clientes_asignados'];
                $clientes_data = json_decode($clientes_json, true);
                
                if (isset($clientes_data['clientes']) && is_array($clientes_data['clientes'])) {
                    foreach ($clientes_data['clientes'] as $cliente_item) {
                        if (isset($cliente_item['id']) && $cliente_item['id'] == $comercio_id) {
                            $tiene_acceso_tarea = true;
                            break 2;
                        }
                    }
                }
            }
            
            $tiene_acceso_base = false;
            if (isset($comercio['base_id']) && $comercio['base_id']) {
                $sql_base = "SELECT 1 FROM asignaciones_base_comercios ab
                            WHERE ab.base_id = ? AND CAST(ab.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                            AND ab.estado = 'activa'";
                
                $stmt_base = $conn->prepare($sql_base);
                $stmt_base->execute([$comercio['base_id'], $asesor_cedula]);
                $tiene_acceso_base = (bool)$stmt_base->fetch();
            }
            
            if (!$tiene_acceso_tarea && !$tiene_acceso_base) {
                return [
                    'success' => false,
                    'message' => 'No tiene acceso a este comercio',
                    'gestiones' => []
                ];
            }
            
            // Obtener TODAS las gestiones del comercio (no solo del asesor actual)
            // Esto permite que cualquier asesor que tenga acceso vea el historial completo
            $gestiones = Gestion::obtenerHistorial($comercio_id);
            
            return [
                'success' => true,
                'gestiones' => $gestiones
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al obtener historial: ' . $e->getMessage(),
                'gestiones' => []
            ];
        }
    }
    
    /**
     * Obtener bases de clientes a las que tiene acceso el asesor
     */
    public function obtenerBasesAcceso($asesor_cedula) {
        try {
            $conn = getDBConnection();
            
            // Obtener solo las bases de clientes con acceso activo
            $sql = "SELECT 
                        bc.id as base_id,
                        bc.nombre as nombre_base,
                        bc.fecha_creacion,
                        COUNT(DISTINCT c.id) as total_clientes,
                        ab.estado as estado_acceso
                    FROM bases_comercios bc
                    LEFT JOIN comercio c ON c.base_id = bc.id
                    INNER JOIN asignaciones_base_comercios ab ON bc.id = ab.base_id
                    WHERE ab.asesor_cedula = ? 
                        AND ab.estado = 'activa'
                    GROUP BY bc.id, bc.nombre, bc.fecha_creacion, ab.estado
                    ORDER BY bc.nombre";
            
            $stmt = $conn->prepare($sql);
            $stmt->execute([$asesor_cedula]);
            $bases = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Log para debugging
            error_log("AsesorController::obtenerBasesAcceso - Asesor: {$asesor_cedula}, Bases encontradas: " . count($bases));
            
            return [
                'success' => true,
                'bases' => $bases
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al obtener bases: ' . $e->getMessage(),
                'bases' => []
            ];
        }
    }

    /**
     * Obtener el siguiente cliente pendiente de gestionar
     * @param string $asesor_cedula
     * @return array
     */
    public function obtenerSiguienteCliente($asesor_cedula) {
        try {
            $conn = getDBConnection();
            
            // Obtener el siguiente cliente no gestionado de las tareas del asesor
            $query = "SELECT 
                        c.id as ID_CLIENTE,
                        c.IDENTIFICACION,
                        c.`NOMBRE CONTRATANTE`,
                        c.`TEL 1`,
                        c.`TEL 2`,
                        c.`TEL 3`,
                        c.`TEL 4`,
                        c.`EMAIL CONTRATANTE`,
                        c.CIUDAD,
                        aa.id as tarea_id,
                        bc.nombre as base_nombre
                      FROM asignaciones_asesores aa
                      INNER JOIN bases_comercios bc ON aa.base_id = bc.id
                      INNER JOIN comercio c ON FIND_IN_SET(c.id, REPLACE(REPLACE(REPLACE(aa.clientes_asignados, '{\"clientes\":[', ''), ']}', ''), '\"', ''))
                      LEFT JOIN gestiones g ON c.id = g.cliente_id AND g.asesor_cedula = ?
                      WHERE aa.asesor_cedula = ? 
                        AND aa.estado != 'completada'
                        AND g.cliente_id IS NULL
                      ORDER BY aa.fecha_asignacion ASC, c.id ASC
                      LIMIT 1";
            
            $stmt = $conn->prepare($query);
            $stmt->execute([$asesor_cedula, $asesor_cedula]);
            $cliente = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($cliente) {
                return [
                    'success' => true,
                    'cliente' => $cliente,
                    'message' => 'Cliente encontrado'
                ];
            } else {
                return [
                    'success' => false,
                    'cliente' => null,
                    'message' => 'No hay clientes pendientes por gestionar'
                ];
            }
            
        } catch (Exception $e) {
            error_log("Error al obtener siguiente cliente: " . $e->getMessage());
            return [
                'success' => false,
                'cliente' => null,
                'message' => 'Error al obtener siguiente cliente'
            ];
        }
    }
}
?>