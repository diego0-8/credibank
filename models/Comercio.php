<?php
require_once 'config.php';

class Comercio {
    private $conn;
    private $table_name = 'comercio';

    public function __construct() {
        $this->conn = getDBConnection();
    }

    /**
     * Crear un nuevo comercio
     */
    public function crear($datos) {
        try {
            // Verificar si base_id está presente
            $tiene_base_id = isset($datos['base_id']) && !empty($datos['base_id']);
            
            if ($tiene_base_id) {
                $query = "INSERT INTO {$this->table_name} (
                    nit_cxc, nombre_comercio, cel, email, estado, base_id
                ) VALUES (?, ?, ?, ?, ?, ?)";

                $stmt = $this->conn->prepare($query);
                $resultado = $stmt->execute([
                    $datos['nit_cxc'],
                    $datos['nombre_comercio'],
                    $datos['cel'] ?? null,
                    $datos['email'] ?? null,
                    $datos['estado'] ?? 'activo',
                    $datos['base_id']
                ]);
            } else {
                $query = "INSERT INTO {$this->table_name} (
                    nit_cxc, nombre_comercio, cel, email, estado
                ) VALUES (?, ?, ?, ?, ?)";

                $stmt = $this->conn->prepare($query);
                $resultado = $stmt->execute([
                    $datos['nit_cxc'],
                    $datos['nombre_comercio'],
                    $datos['cel'] ?? null,
                    $datos['email'] ?? null,
                    $datos['estado'] ?? 'activo'
                ]);
            }

            if ($resultado) {
                return $this->conn->lastInsertId();
            }
            return false;
        } catch (PDOException $e) {
            error_log("Error al crear comercio: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener comercio por NIT
     */
    public function obtenerPorNit($nit_cxc) {
        try {
            $query = "SELECT * FROM {$this->table_name} WHERE nit_cxc = ?";
            $stmt = $this->conn->prepare($query);
            $stmt->execute([$nit_cxc]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener comercio por NIT: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener comercio por ID
     */
    public function obtenerPorId($id) {
        try {
            $query = "SELECT * FROM {$this->table_name} WHERE id = ?";
            $stmt = $this->conn->prepare($query);
            $stmt->execute([$id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener comercio por ID: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener todos los comercios
     */
    public function obtenerTodos($estado = null, $limite = null, $offset = 0) {
        try {
            $query = "SELECT * FROM {$this->table_name}";
            $params = [];

            if ($estado) {
                $query .= " WHERE estado = ?";
                $params[] = $estado;
            }

            $query .= " ORDER BY nombre_comercio ASC";

            if ($limite) {
                $query .= " LIMIT ? OFFSET ?";
                $params[] = $limite;
                $params[] = $offset;
            }

            $stmt = $this->conn->prepare($query);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener comercios: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Actualizar comercio
     */
    public function actualizar($id, $datos) {
        try {
            $campos = [];
            $params = [];

            foreach ($datos as $campo => $valor) {
                if (in_array($campo, ['nit_cxc', 'nombre_comercio', 'cel', 'email', 'estado'])) {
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
            error_log("Error al actualizar comercio: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Eliminar comercio (soft delete)
     */
    public function eliminar($id) {
        try {
            $query = "UPDATE {$this->table_name} SET estado = 'inactivo' WHERE id = ?";
            $stmt = $this->conn->prepare($query);
            return $stmt->execute([$id]);
        } catch (PDOException $e) {
            error_log("Error al eliminar comercio: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Buscar comercios por nombre
     */
    public function buscarPorNombre($termino) {
        try {
            $query = "SELECT * FROM {$this->table_name} 
                     WHERE nombre_comercio LIKE ? AND estado = 'activo'
                     ORDER BY nombre_comercio ASC";
            $stmt = $this->conn->prepare($query);
            $stmt->execute(["%{$termino}%"]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al buscar comercios: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener estadísticas de comercios
     */
    public function obtenerEstadisticas() {
        try {
            $query = "SELECT 
                        COUNT(*) as total_comercios,
                        SUM(CASE WHEN estado = 'activo' THEN 1 ELSE 0 END) as comercios_activos,
                        SUM(CASE WHEN estado = 'inactivo' THEN 1 ELSE 0 END) as comercios_inactivos,
                        COUNT(DISTINCT email) as comercios_con_email,
                        COUNT(DISTINCT cel) as comercios_con_cel
                     FROM {$this->table_name}";
            
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener estadísticas de comercios: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener comercios con resumen de facturas
     */
    public function obtenerConResumenFacturas($limite = null) {
        try {
            $query = "SELECT * FROM v_comercios_resumen";
            
            if ($limite) {
                $query .= " LIMIT ?";
            }
            
            $query .= " ORDER BY valor_total_facturas DESC";
            
            $stmt = $this->conn->prepare($query);
            
            if ($limite) {
                $stmt->execute([$limite]);
            } else {
                $stmt->execute();
            }
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener comercios con resumen: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Validar datos del comercio
     */
    public function validarDatos($datos) {
        $errores = [];

        if (empty($datos['nit_cxc'])) {
            $errores[] = 'El NIT CXC es obligatorio';
        } elseif (!preg_match('/^[0-9]{9,15}$/', $datos['nit_cxc'])) {
            $errores[] = 'El NIT CXC debe contener entre 9 y 15 dígitos';
        }

        if (empty($datos['nombre_comercio'])) {
            $errores[] = 'El nombre del comercio es obligatorio';
        } elseif (strlen($datos['nombre_comercio']) < 3) {
            $errores[] = 'El nombre del comercio debe tener al menos 3 caracteres';
        }

        if (!empty($datos['email']) && !filter_var($datos['email'], FILTER_VALIDATE_EMAIL)) {
            $errores[] = 'El formato del email no es válido';
        }

        if (!empty($datos['cel']) && !preg_match('/^[0-9]{10}$/', $datos['cel'])) {
            $errores[] = 'El celular debe tener exactamente 10 dígitos';
        }

        return $errores;
    }

    /**
     * Verificar si existe un comercio con el mismo NIT
     */
    public function existeNit($nit_cxc, $excluir_id = null) {
        try {
            $query = "SELECT COUNT(*) FROM {$this->table_name} WHERE nit_cxc = ?";
            $params = [$nit_cxc];

            if ($excluir_id) {
                $query .= " AND id != ?";
                $params[] = $excluir_id;
            }

            $stmt = $this->conn->prepare($query);
            $stmt->execute($params);
            return $stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            error_log("Error al verificar NIT existente: " . $e->getMessage());
            return false;
        }
    }
}
