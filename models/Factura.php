<?php
require_once 'config.php';

class Factura {
    private $conn;
    private $table_name = 'factura';

    public function __construct() {
        $this->conn = getDBConnection();
    }

    /**
     * Crear una nueva factura
     */
    public function crear($datos) {
        try {
            $query = "INSERT INTO {$this->table_name} (
                numero_factura, comercio_id, dias_mora_factura, franja, valor_factura, estado
            ) VALUES (?, ?, ?, ?, ?, ?)";

            $stmt = $this->conn->prepare($query);
            $resultado = $stmt->execute([
                $datos['numero_factura'],
                $datos['comercio_id'],
                $datos['dias_mora_factura'] ?? 0,
                $datos['franja'],
                $datos['valor_factura'] ?? 0.00,
                $datos['estado'] ?? 'vigente'
            ]);

            if ($resultado) {
                return $this->conn->lastInsertId();
            }
            return false;
        } catch (PDOException $e) {
            error_log("Error al crear factura: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener factura por número
     */
    public function obtenerPorNumero($numero_factura) {
        try {
            $query = "SELECT f.*, c.nit_cxc, c.nombre_comercio, c.cel, c.email 
                     FROM {$this->table_name} f
                     INNER JOIN comercio c ON f.comercio_id = c.id
                     WHERE f.numero_factura = ?";
            $stmt = $this->conn->prepare($query);
            $stmt->execute([$numero_factura]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener factura por número: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener factura por ID
     */
    public function obtenerPorId($id) {
        try {
            $query = "SELECT f.*, c.nit_cxc, c.nombre_comercio, c.cel, c.email 
                     FROM {$this->table_name} f
                     INNER JOIN comercio c ON f.comercio_id = c.id
                     WHERE f.id = ?";
            $stmt = $this->conn->prepare($query);
            $stmt->execute([$id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener factura por ID: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener todas las facturas
     */
    public function obtenerTodos($estado = null, $limite = null, $offset = 0) {
        try {
            $query = "SELECT f.*, c.nit_cxc, c.nombre_comercio 
                     FROM {$this->table_name} f
                     INNER JOIN comercio c ON f.comercio_id = c.id";
            $params = [];

            if ($estado) {
                $query .= " WHERE f.estado = ?";
                $params[] = $estado;
            }

            $query .= " ORDER BY f.fecha_creacion DESC";

            if ($limite) {
                $query .= " LIMIT ?";
                $params[] = $limite;
                
                if ($offset > 0) {
                    $query .= " OFFSET ?";
                    $params[] = $offset;
                }
            }

            $stmt = $this->conn->prepare($query);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener todas las facturas: " . $e->getMessage());
            return [];
        }
    }
    public function obtenerPorComercio($comercio_id, $estado = null, $limite = null, $offset = 0) {
        try {
            $query = "SELECT f.*, c.nit_cxc, c.nombre_comercio 
                     FROM {$this->table_name} f
                     INNER JOIN comercio c ON f.comercio_id = c.id
                     WHERE f.comercio_id = ?";
            $params = [$comercio_id];

            if ($estado) {
                $query .= " AND f.estado = ?";
                $params[] = $estado;
            }

            $query .= " ORDER BY f.dias_mora_factura DESC";

            if ($limite) {
                $query .= " LIMIT ? OFFSET ?";
                $params[] = $limite;
                $params[] = $offset;
            }

            $stmt = $this->conn->prepare($query);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener facturas por comercio: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener todas las facturas con filtros
     */
    public function obtenerTodas($filtros = [], $limite = null, $offset = 0) {
        try {
            $query = "SELECT f.*, c.nit_cxc, c.nombre_comercio, c.cel, c.email 
                     FROM {$this->table_name} f
                     INNER JOIN comercio c ON f.comercio_id = c.id";
            $params = [];
            $condiciones = [];

            // Aplicar filtros
            if (!empty($filtros['estado'])) {
                $condiciones[] = "f.estado = ?";
                $params[] = $filtros['estado'];
            }

            if (!empty($filtros['franja'])) {
                $condiciones[] = "f.franja = ?";
                $params[] = $filtros['franja'];
            }

            if (!empty($filtros['dias_mora_min'])) {
                $condiciones[] = "f.dias_mora_factura >= ?";
                $params[] = $filtros['dias_mora_min'];
            }

            if (!empty($filtros['dias_mora_max'])) {
                $condiciones[] = "f.dias_mora_factura <= ?";
                $params[] = $filtros['dias_mora_max'];
            }

            if (!empty($filtros['comercio_id'])) {
                $condiciones[] = "f.comercio_id = ?";
                $params[] = $filtros['comercio_id'];
            }

            if (!empty($filtros['buscar'])) {
                $condiciones[] = "(f.numero_factura LIKE ? OR c.nombre_comercio LIKE ? OR c.nit_cxc LIKE ?)";
                $buscar = "%{$filtros['buscar']}%";
                $params[] = $buscar;
                $params[] = $buscar;
                $params[] = $buscar;
            }

            if (!empty($condiciones)) {
                $query .= " WHERE " . implode(' AND ', $condiciones);
            }

            $query .= " ORDER BY f.dias_mora_factura DESC";

            if ($limite) {
                $query .= " LIMIT ? OFFSET ?";
                $params[] = $limite;
                $params[] = $offset;
            }

            $stmt = $this->conn->prepare($query);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener facturas: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Actualizar factura
     */
    public function actualizar($id, $datos) {
        try {
            $campos = [];
            $params = [];

            foreach ($datos as $campo => $valor) {
                if (in_array($campo, ['dias_mora_factura', 'franja', 'valor_factura', 'estado'])) {
                    $campos[] = "{$campo} = ?";
                    $params[] = $valor;
                }
            }

            if (empty($campos)) {
                return false;
            }

            $params[] = $id;
            $query = "UPDATE {$this->table_name} SET " . implode(', ', $campos) . " WHERE id = ?";

            $stmt = $this->conn->prepare($query);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log("Error al actualizar factura: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Cambiar estado de factura
     */
    public function cambiarEstado($id, $nuevo_estado) {
        try {
            $query = "UPDATE {$this->table_name} SET estado = ? WHERE id = ?";
            $stmt = $this->conn->prepare($query);
            return $stmt->execute([$nuevo_estado, $id]);
        } catch (PDOException $e) {
            error_log("Error al cambiar estado de factura: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Eliminar factura (soft delete)
     */
    public function eliminar($id) {
        try {
            $query = "UPDATE {$this->table_name} SET estado = 'cancelada' WHERE id = ?";
            $stmt = $this->conn->prepare($query);
            return $stmt->execute([$id]);
        } catch (PDOException $e) {
            error_log("Error al eliminar factura: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener estadísticas de facturas
     */
    public function obtenerEstadisticas($comercio_id = null) {
        try {
            $query = "SELECT 
                        COUNT(*) as total_facturas,
                        SUM(CASE WHEN estado = 'vigente' THEN 1 ELSE 0 END) as facturas_vigentes,
                        SUM(CASE WHEN estado = 'vencida' THEN 1 ELSE 0 END) as facturas_vencidas,
                        SUM(CASE WHEN estado = 'pagada' THEN 1 ELSE 0 END) as facturas_pagadas,
                        SUM(CASE WHEN estado = 'cancelada' THEN 1 ELSE 0 END) as facturas_canceladas,
                        SUM(valor_factura) as valor_total_facturas,
                        SUM(CASE WHEN dias_mora_factura > 0 THEN valor_factura ELSE 0 END) as valor_en_mora,
                        AVG(dias_mora_factura) as promedio_dias_mora,
                        MAX(dias_mora_factura) as max_dias_mora,
                        MIN(dias_mora_factura) as min_dias_mora
                     FROM {$this->table_name}";
            
            $params = [];
            if ($comercio_id) {
                $query .= " WHERE comercio_id = ?";
                $params[] = $comercio_id;
            }
            
            $stmt = $this->conn->prepare($query);
            $stmt->execute($params);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener estadísticas de facturas: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener facturas por franja de mora
     */
    public function obtenerPorFranja($franja, $limite = null) {
        try {
            $query = "SELECT f.*, c.nit_cxc, c.nombre_comercio 
                     FROM {$this->table_name} f
                     INNER JOIN comercio c ON f.comercio_id = c.id
                     WHERE f.franja = ? AND f.estado != 'pagada' AND f.estado != 'cancelada'
                     ORDER BY f.valor_factura DESC";
            
            if ($limite) {
                $query .= " LIMIT ?";
            }
            
            $stmt = $this->conn->prepare($query);
            
            if ($limite) {
                $stmt->execute([$franja, $limite]);
            } else {
                $stmt->execute([$franja]);
            }
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener facturas por franja: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener facturas con mayor mora
     */
    public function obtenerMayorMora($limite = 10) {
        try {
            $query = "SELECT f.*, c.nit_cxc, c.nombre_comercio 
                     FROM {$this->table_name} f
                     INNER JOIN comercio c ON f.comercio_id = c.id
                     WHERE f.dias_mora_factura > 0 AND f.estado != 'pagada' AND f.estado != 'cancelada'
                     ORDER BY f.dias_mora_factura DESC, f.valor_factura DESC
                     LIMIT ?";
            
            $stmt = $this->conn->prepare($query);
            $stmt->execute([$limite]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener facturas con mayor mora: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Actualizar estado de facturas basado en días de mora
     */
    public function actualizarEstadosPorMora() {
        try {
            $query = "UPDATE {$this->table_name} 
                     SET estado = CASE 
                         WHEN dias_mora_factura < 0 THEN 'vigente'
                         WHEN dias_mora_factura = 0 THEN 'vigente'
                         WHEN dias_mora_factura > 0 THEN 'vencida'
                         ELSE estado
                     END,
                     fecha_actualizacion = CURRENT_TIMESTAMP
                     WHERE estado != 'pagada' AND estado != 'cancelada'";
            
            $stmt = $this->conn->prepare($query);
            return $stmt->execute();
        } catch (PDOException $e) {
            error_log("Error al actualizar estados por mora: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Validar datos de la factura
     */
    public function validarDatos($datos) {
        $errores = [];

        if (empty($datos['numero_factura'])) {
            $errores[] = 'El número de factura es obligatorio';
        } elseif (strlen($datos['numero_factura']) < 5) {
            $errores[] = 'El número de factura debe tener al menos 5 caracteres';
        }

        if (empty($datos['comercio_id'])) {
            $errores[] = 'El comercio es obligatorio';
        }

        if (!isset($datos['dias_mora_factura']) || !is_numeric($datos['dias_mora_factura'])) {
            $errores[] = 'Los días de mora deben ser un número válido';
        }

        if (empty($datos['franja'])) {
            $errores[] = 'La franja es obligatoria';
        }

        if (!isset($datos['valor_factura']) || !is_numeric($datos['valor_factura']) || $datos['valor_factura'] < 0) {
            $errores[] = 'El valor de la factura debe ser un número positivo';
        }

        return $errores;
    }

    /**
     * Verificar si existe una factura con el mismo número
     */
    public function existeNumero($numero_factura, $excluir_id = null) {
        try {
            $query = "SELECT COUNT(*) FROM {$this->table_name} WHERE numero_factura = ?";
            $params = [$numero_factura];

            if ($excluir_id) {
                $query .= " AND id != ?";
                $params[] = $excluir_id;
            }

            $stmt = $this->conn->prepare($query);
            $stmt->execute($params);
            return $stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            error_log("Error al verificar número de factura existente: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Procesar datos desde CSV
     */
    public function procesarDesdeCSV($datos_csv) {
        try {
            $this->conn->beginTransaction();
            $facturas_creadas = 0;
            $errores = [];

            foreach ($datos_csv as $fila) {
                // Buscar o crear comercio
                $comercio_model = new Comercio();
                $comercio = $comercio_model->obtenerPorNit($fila['nit_cxc']);
                
                if (!$comercio) {
                    $comercio_id = $comercio_model->crear([
                        'nit_cxc' => $fila['nit_cxc'],
                        'nombre_comercio' => $fila['nombre_comercio'],
                        'cel' => $fila['cel'],
                        'email' => $fila['email']
                    ]);
                    
                    if (!$comercio_id) {
                        $errores[] = "Error al crear comercio: {$fila['nit_cxc']}";
                        continue;
                    }
                } else {
                    $comercio_id = $comercio['id'];
                }

                // Crear factura
                $factura_id = $this->crear([
                    'numero_factura' => $fila['numero_factura'],
                    'comercio_id' => $comercio_id,
                    'dias_mora_factura' => $fila['dias_mora_factura'],
                    'franja' => $fila['franja'],
                    'valor_factura' => $fila['valor_factura']
                ]);

                if ($factura_id) {
                    $facturas_creadas++;
                } else {
                    $errores[] = "Error al crear factura: {$fila['numero_factura']}";
                }
            }

            $this->conn->commit();
            return [
                'success' => true,
                'facturas_creadas' => $facturas_creadas,
                'errores' => $errores
            ];

        } catch (Exception $e) {
            $this->conn->rollBack();
            error_log("Error al procesar CSV: " . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
}
