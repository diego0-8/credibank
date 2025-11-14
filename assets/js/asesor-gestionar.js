// ========================================
// GESTIÓN DE CLIENTES - ASESOR (DATOS REALES)
// ========================================

let clienteId = null;
let clienteData = null;
let inicioGestion = null; // Registro de inicio de gestión
let sesionIdGestion = null; // ID de sesión para esta gestión

// Inicializar la vista cuando se carga la página
document.addEventListener('DOMContentLoaded', function() {
    console.log('Asesor_gestionar.js: Inicializando vista de gestión');
    
    // Obtener ID del cliente desde la URL
    const urlParams = new URLSearchParams(window.location.search);
    clienteId = urlParams.get('cliente_id');
    
    if (!clienteId) {
        console.error('Asesor_gestionar.js: No se encontró ID del cliente');
        mostrarError('No se encontró el ID del cliente');
        return;
    }
    
    console.log('Asesor_gestionar.js: Cargando datos del cliente:', clienteId);
    
    // Registrar inicio de gestión del cliente
    iniciarGestionCliente();
    
    // Cargar datos del cliente
    cargarDatosCliente();
    
    // Cargar contratos
    cargarContratos();
    
    // Cargar historial
    cargarHistorial();
});

// ========================================
// CARGA DE DATOS REALES
// ========================================

function cargarDatosCliente() {
    console.log('Asesor_gestionar.js: Cargando datos del cliente:', clienteId);
    
    // Hacer petición AJAX para obtener datos reales
    fetch(`index.php?action=obtener_datos_cliente&cliente_id=${clienteId}`)
        .then(response => {
            console.log('Asesor_gestionar.js: Respuesta recibida:', response.status, response.statusText);
            
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            
            return response.json();
        })
        .then(data => {
            console.log('Asesor_gestionar.js: Datos recibidos:', data);
            
            if (data.success) {
                console.log('Asesor_gestionar.js: Datos del cliente obtenidos:', data.cliente);
                const datosCliente = data.cliente;
                
                // Validar que datosCliente existe y tiene las propiedades necesarias
                if (!datosCliente) {
                    throw new Error('Datos del cliente no válidos');
                }
                
                // Actualizar datos personales con validaciones
                document.getElementById('cliente-nombre-completo').textContent = datosCliente.nombre || 'N/A';
                document.getElementById('cliente-cedula').textContent = datosCliente.identificacion || 'N/A';
                document.getElementById('cliente-email').textContent = datosCliente.email || 'N/A';
                document.getElementById('cliente-email').href = datosCliente.email ? `mailto:${datosCliente.email}` : '#';
                
                // Configurar teléfonos con validación
                configurarTelefonos(datosCliente);
                
                clienteData = datosCliente;
                console.log('Asesor_gestionar.js: Datos del cliente cargados exitosamente');
            } else {
                console.error('Asesor_gestionar.js: Error al cargar datos:', data.message);
                mostrarError('Error al cargar datos del cliente: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Asesor_gestionar.js: Error en la petición:', error);
            mostrarError('Error de conexión al cargar datos del cliente: ' + error.message);
        });
}

function cargarContratos() {
    console.log('Asesor_gestionar.js: Cargando contratos del cliente:', clienteId);
    
    // Hacer petición AJAX para obtener contratos reales
    fetch(`index.php?action=obtener_contratos_cliente&cliente_id=${clienteId}`)
        .then(response => {
            console.log('Asesor_gestionar.js: Respuesta de contratos recibida:', response.status, response.statusText);
            
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            
            return response.json();
        })
        .then(data => {
            console.log('Asesor_gestionar.js: Datos recibidos:', data);
            
            if (data.success) {
                // Priorizar facturas, pero mantener compatibilidad con contratos
                let facturasData = [];
                if (data.facturas && Array.isArray(data.facturas)) {
                    facturasData = data.facturas;
                } else if (data.contratos && Array.isArray(data.contratos)) {
                    facturasData = data.contratos;
                }
                
                console.log('Asesor_gestionar.js: Facturas obtenidas:', facturasData);
                mostrarContratos(facturasData);
            } else {
                console.error('Asesor_gestionar.js: Error al cargar facturas:', data.message);
                mostrarErrorContratos('Error al cargar facturas: ' + (data.message || 'Error desconocido'));
            }
        })
        .catch(error => {
            console.error('Asesor_gestionar.js: Error en la petición de facturas:', error);
            mostrarErrorContratos('Error de conexión al cargar facturas: ' + error.message);
        });
}

function mostrarContratos(facturas) {
    const container = document.getElementById('contratos-container');
    const titulo = document.getElementById('contratos-titulo');
    
    // Validar que los elementos existen
    if (!container) {
        console.error('Asesor_gestionar.js: No se encontró el contenedor de facturas');
        return;
    }
    
    if (!titulo) {
        console.error('Asesor_gestionar.js: No se encontró el título de facturas');
        return;
    }
    
    // Asegurar que facturas sea un array válido
    if (!Array.isArray(facturas)) {
        console.warn('Asesor_gestionar.js: facturas no es un array:', facturas);
        facturas = [];
    }
    
    if (facturas.length === 0) {
        titulo.textContent = 'Facturas (0)';
        container.innerHTML = `
            <div class="sin-contratos">
                <i class="fas fa-file-invoice"></i>
                <p>No hay facturas registradas para este comercio</p>
            </div>
        `;
        return;
    }
    
    // Calcular total usando VALOR_FACTURA o VALOR_FACTURA_POR_PAGAR
    const total = facturas.reduce((sum, factura) => {
        const valor = parseFloat(factura.VALOR_FACTURA || factura.VALOR_FACTURA_POR_PAGAR || factura['TOTAL CARTERA'] || 0);
        return sum + valor;
    }, 0);
    titulo.textContent = `Facturas (${facturas.length}) - Total: $${total.toLocaleString()}`;
    
    // Generar HTML de facturas (en una sola columna)
    let html = '';
    facturas.forEach((factura, index) => {
        const diasMora = factura.DIAS_MORA || factura['DIAS EN MORA'] || 0;
        const franja = factura.FRANJA || 'N/A';
        const valorFactura = parseFloat(factura.VALOR_FACTURA || factura.VALOR_FACTURA_POR_PAGAR || factura['TOTAL CARTERA'] || 0);
        const numeroFactura = factura.NUMERO_FACTURA || factura.CONTRATO || 'N/A';
        const estadoFactura = factura.ESTADO_FACTURA || factura.ESTADO || 'vigente';
        
        html += `
            <div class="contrato-item">
                <div class="contrato-header">
                    <h4><i class="fas fa-file-invoice"></i> Factura #${index + 1}</h4>
                </div>
                <div class="contrato-info">
                    <div class="info-row">
                        <span class="info-label"><i class="fas fa-hashtag"></i> Número de Factura:</span>
                        <span class="info-value">${numeroFactura}</span>
                    </div>
                    <div class="info-row">
                        <span class="info-label"><i class="fas fa-coins"></i> Valor:</span>
                        <span class="info-value total-cartera">$${valorFactura.toLocaleString()}</span>
                    </div>
                    <div class="info-row">
                        <span class="info-label"><i class="fas fa-calendar-times"></i> Días en Mora:</span>
                        <span class="dias-mora">${diasMora} días</span>
                    </div>
                    <div class="info-row">
                        <span class="info-label"><i class="fas fa-tag"></i> Franja:</span>
                        <span class="franja">${franja}</span>
                    </div>
                    <div class="info-row">
                        <span class="info-label"><i class="fas fa-check-circle"></i> Estado:</span>
                        <span class="estado-activo">${estadoFactura}</span>
                    </div>
                </div>
            </div>
        `;
    });
    
    container.innerHTML = html;
    
    // Llenar el selector de facturas/contratos en el árbol de tipificación
    llenarSelectorContratos(facturas);
}

function llenarSelectorContratos(facturas) {
    const select = document.getElementById('contrato-gestionar');
    const opcionesTodas = document.getElementById('opciones-todas-facturas');
    
    if (!select) {
        console.error('Asesor_gestionar.js: No se encontró el selector de facturas');
        return;
    }
    
    // Limpiar opciones existentes pero mantener las opciones base
    select.innerHTML = '<option value="">Selecciona una factura (opcional)</option>';
    select.innerHTML += '<option value="ninguna">Ninguna (Cliente no quiso pagar ninguna)</option>';
    
    // Agregar opción "Todas" si hay facturas
    if (facturas && facturas.length > 0) {
        const optionTodas = document.createElement('option');
        optionTodas.value = 'todas';
        optionTodas.textContent = 'Todas las facturas';
        select.appendChild(optionTodas);
        
        // Asegurar que las opciones estén ocultas inicialmente
        if (opcionesTodas) {
            opcionesTodas.style.display = 'none';
        }
        
        // Agregar opciones para cada factura
        facturas.forEach((factura, index) => {
            const numero = factura.NUMERO_FACTURA || factura.CONTRATO || 'N/A';
            const valor = parseFloat(factura.VALOR_FACTURA || factura.VALOR_FACTURA_POR_PAGAR || factura['TOTAL CARTERA'] || 0);
            const diasMora = factura.DIAS_MORA || factura['DIAS EN MORA'] || 0;
            
            const option = document.createElement('option');
            option.value = numero;
            option.textContent = `${numero} - $${valor.toLocaleString()} (${diasMora} días mora)`;
            select.appendChild(option);
        });
        
        // Agregar listener para cuando se selecciona "Todas" (evitar duplicados)
        // Remover listeners previos si existen
        select.removeEventListener('change', manejarCambioSelectorFacturas);
        select.addEventListener('change', manejarCambioSelectorFacturas);
    } else {
        // Ocultar opciones si no hay facturas
        if (opcionesTodas) {
            opcionesTodas.style.display = 'none';
        }
    }
    
    console.log('Asesor_gestionar.js: Selector de facturas llenado con', facturas ? facturas.length : 0, 'facturas');
}

// Función para manejar el cambio en el selector de facturas
function manejarCambioSelectorFacturas() {
    const select = document.getElementById('contrato-gestionar');
    const opcionesTodas = document.getElementById('opciones-todas-facturas');
    
    if (!select || !opcionesTodas) {
        return;
    }
    
    if (select.value === 'todas') {
        // Mostrar opciones de tipificar todas o ninguna
        opcionesTodas.style.display = 'block';
    } else {
        // Ocultar opciones cuando se selecciona una factura individual
        opcionesTodas.style.display = 'none';
        // Limpiar selección de radio buttons
        const radioTodas = document.getElementById('radio-todas');
        const radioNinguna = document.getElementById('radio-ninguna');
        if (radioTodas) radioTodas.checked = false;
        if (radioNinguna) radioNinguna.checked = false;
    }
}

// Función para manejar la selección de tipificar todas o ninguna
function manejarSeleccionFacturas(opcion) {
    const select = document.getElementById('contrato-gestionar');
    
    if (!select || select.value !== 'todas') {
        return;
    }
    
    if (opcion === 'todas') {
        console.log('Asesor_gestionar.js: Se seleccionó tipificar todas las facturas');
        // Mantener la selección de "Todas" en el selector
        select.value = 'todas';
    } else if (opcion === 'ninguna') {
        console.log('Asesor_gestionar.js: Se seleccionó no tipificar ninguna factura');
        // Limpiar selección del selector
        select.value = '';
        // Ocultar opciones
        const opcionesTodas = document.getElementById('opciones-todas-facturas');
        if (opcionesTodas) {
            opcionesTodas.style.display = 'none';
        }
    }
}

function mostrarErrorContratos(mensaje) {
    const container = document.getElementById('contratos-container');
    const titulo = document.getElementById('contratos-titulo');
    
    // Validar que los elementos existen
    if (!container) {
        console.error('Asesor_gestionar.js: No se encontró el contenedor de contratos (error)');
        return;
    }
    
    if (titulo) {
        titulo.textContent = 'Contratos - Error';
    }
    
    container.innerHTML = `
        <div class="error-contratos">
            <i class="fas fa-exclamation-triangle"></i>
            <p>${mensaje}</p>
        </div>
    `;
}

// ========================================
// FUNCIONES DE TELÉFONOS
// ========================================

function configurarTelefonos(datosCliente) {
    console.log('Asesor_gestionar.js: Configurando teléfonos');
    console.log('Asesor_gestionar.js: datosCliente:', datosCliente);
    console.log('Asesor_gestionar.js: datosCliente.telefonos:', datosCliente.telefonos);
    console.log('Asesor_gestionar.js: Tipo de telefonos:', typeof datosCliente.telefonos);
    console.log('Asesor_gestionar.js: Es array:', Array.isArray(datosCliente.telefonos));
    
    const container = document.getElementById('telefonos-cliente');
    
    // Validar que datosCliente existe
    if (!datosCliente) {
        console.error('Asesor_gestionar.js: datosCliente es null o undefined');
        container.innerHTML = '<span>Error: Datos del cliente no disponibles</span>';
        return;
    }
    
    // Validar que telefonos existe
    if (!datosCliente.telefonos) {
        console.warn('Asesor_gestionar.js: datosCliente.telefonos es null o undefined');
        container.innerHTML = '<span>No hay teléfonos registrados</span>';
        return;
    }
    
    // Convertir objeto a array si es necesario
    let telefonosArray = [];
    
    if (Array.isArray(datosCliente.telefonos)) {
        console.log('Asesor_gestionar.js: telefonos ya es un array');
        telefonosArray = datosCliente.telefonos;
    } else if (typeof datosCliente.telefonos === 'object') {
        console.log('Asesor_gestionar.js: telefonos es un objeto, convirtiendo a array');
        // Convertir objeto a array
        telefonosArray = Object.values(datosCliente.telefonos);
    } else {
        console.error('Asesor_gestionar.js: formato de telefonos no válido:', datosCliente.telefonos);
        container.innerHTML = '<span>Error: Formato de teléfonos inválido</span>';
        return;
    }
    
    // Filtrar teléfonos válidos
    const telefonosValidos = telefonosArray.filter(telefono => {
        return telefono && telefono.numero && telefono.numero.trim() !== '' && telefono.numero !== '0';
    });
    
    console.log('Asesor_gestionar.js: Teléfonos válidos encontrados:', telefonosValidos.length);
    
    if (telefonosValidos.length === 0) {
        container.innerHTML = '<span>No hay teléfonos válidos registrados</span>';
        return;
    }
    
    // Crear desplegable de teléfonos con campo de texto
    let html = '<div style="display: flex; gap: 10px; align-items: center;">';
    html += '<select id="telefono-select" style="flex: 1; padding: 8px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px;">';
    html += '<option value="">Seleccione un teléfono</option>';
    
    telefonosValidos.forEach((telefono, index) => {
        console.log(`Asesor_gestionar.js: Procesando teléfono ${index}:`, telefono);
        const tipo = telefono.tipo || `Teléfono ${index + 1}`;
        html += `<option value="${telefono.numero}">${telefono.numero} (${tipo})</option>`;
    });
    
    html += '</select>';
    html += '<input type="text" id="telefono-mostrar" readonly style="flex: 1; padding: 8px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; background: #f8f9fa;" placeholder="Número seleccionado aparecerá aquí">';
    html += '</div>';
    
    container.innerHTML = html;
    
    // Agregar evento al desplegable
    const select = document.getElementById('telefono-select');
    const campoTexto = document.getElementById('telefono-mostrar');
    
    if (select && campoTexto) {
        select.addEventListener('change', function() {
            const telefonoSeleccionado = this.value;
            if (telefonoSeleccionado) {
                console.log('Asesor_gestionar.js: Teléfono seleccionado:', telefonoSeleccionado);
                campoTexto.value = telefonoSeleccionado;
            } else {
                campoTexto.value = '';
            }
        });
    }
    
    console.log('Asesor_gestionar.js: Desplegable de teléfonos configurado exitosamente');
}

// ========================================
// FUNCIONES DE UTILIDAD
// ========================================

function calcularDiasMora(fechaVencimiento) {
    if (!fechaVencimiento) return 0;
    
    const hoy = new Date();
    const vencimiento = new Date(fechaVencimiento);
    const diffTime = hoy - vencimiento;
    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
    
    return Math.max(0, diffDays);
}

function obtenerFranja(diasMora) {
    if (diasMora <= 30) return 'MENOR A 30';
    if (diasMora <= 60) return '30 A 60';
    if (diasMora <= 90) return '60 A 90';
    return 'MAYOR A 90';
}

function formatearFecha(fecha) {
    if (!fecha) return 'N/A';
    
    const date = new Date(fecha);
    return date.toLocaleDateString('es-CO', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    });
}

function cargarHistorial() {
    console.log('Asesor_gestionar.js: Cargando historial del cliente:', clienteId);
    
    // Hacer petición AJAX para obtener historial
    fetch(`index.php?action=obtener_historial_gestiones&cliente_id=${clienteId}`)
        .then(response => {
            console.log('Asesor_gestionar.js: Respuesta de historial recibida:', response.status, response.statusText);
            
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            
            return response.json();
        })
        .then(data => {
            console.log('Asesor_gestionar.js: Datos de historial recibidos:', data);
            
            if (data.success) {
                console.log('Asesor_gestionar.js: Gestiones obtenidas:', data.gestiones);
                mostrarHistorial(data.gestiones);
            } else {
                console.error('Asesor_gestionar.js: Error al cargar historial:', data.message);
                mostrarErrorHistorial('Error al cargar historial: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Asesor_gestionar.js: Error en la petición de historial:', error);
            mostrarErrorHistorial('Error de conexión al cargar historial: ' + error.message);
        });
}

function mostrarHistorial(gestiones) {
    const container = document.getElementById('historial-container');
    
    if (!container) {
        console.error('Asesor_gestionar.js: No se encontró el contenedor de historial');
        return;
    }
    
    if (gestiones.length === 0) {
        container.innerHTML = `
            <div class="historial-vacio">
                <i class="fas fa-info-circle"></i>
                <p>Sin historial: Este cliente no tiene gestiones registradas aún.</p>
            </div>
        `;
        return;
    }
    
    // Generar HTML del historial
    let html = '<div class="historial-lista">';
    
    gestiones.forEach((gestion, index) => {
        const fecha = formatearFecha(gestion.fecha_creacion);
        const canal = gestion.canal_contacto || 'No especificado';
        const nivel2 = obtenerNivel2(gestion); // Solo mostrar nivel 2
        const canalesAuth = obtenerCanalesAutorizados(gestion);
        const asesor = gestion.asesor_nombre || 'Asesor no identificado';
        
        html += `
            <div class="historial-item">
                <div style="margin-bottom: 10px;">
                    <div style="color: #007bff; font-weight: 600;">
                        <i class="fas fa-calendar"></i> ${fecha}
                    </div>
                    <div style="margin-top: 5px;">
                        <span style="background: #6c757d; color: white; padding: 5px 12px; border-radius: 12px; font-size: 12px; font-weight: 500; display: inline-block;">
                            <i class="fas fa-user"></i> Asesor: ${asesor}
                        </span>
                    </div>
                </div>
                <div class="historial-detalle">
                    <div class="detalle-columna">
                        <p><strong>Canal:</strong> ${canal}</p>
                        <p><strong>Tipificación:</strong> ${nivel2}</p>
                        ${gestion.fecha_pago ? `<p><strong>Fecha de Pago:</strong> ${new Date(gestion.fecha_pago).toLocaleDateString('es-CO')}</p>` : ''}
                        ${gestion.valor_pago ? `<p><strong>Valor de Pago:</strong> $${parseFloat(gestion.valor_pago).toLocaleString('es-CO')}</p>` : ''}
                    </div>
                    <div class="detalle-columna">
                        <p><strong>Canales autorizados:</strong> ${canalesAuth}</p>
                        <p><strong>Factura:</strong> ${gestion.contrato_id === 'ninguna' || !gestion.contrato_id ? 'Ninguna (cliente no quiso pagar ninguna)' : gestion.contrato_id}</p>
                    </div>
                </div>
                ${gestion.observaciones ? `
                <div class="historial-observaciones">
                    <p><strong>Observaciones:</strong></p>
                    <p>${gestion.observaciones}</p>
                </div>
                ` : ''}
            </div>
        `;
    });
    
    html += '</div>';
    container.innerHTML = html;
}

// Función para obtener solo el nivel 2 de la tipificación
function obtenerNivel2(gestion) {
    if (!gestion.nivel2_clasificacion) return 'No especificado';
    
    const nivel2Textos = {
        // Nueva estructura (HACER LLAMADA e INTERACCION)
        '1.0': 'YA PAGO',
        '2.0': 'LOCALIZADO SIN ACUERDO',
        '3.0': 'RECORDAR PAGO',
        '3.1': 'RECLAMO / RENUENTE',
        '4.0': 'MENSAJE CON TERCERO',
        '5.0': 'BUZON DE MENSAJE',
        '6.0': 'DESERTO / COLGO / NO ESCUCHA / NO ENTIENDE',
        '6.1': 'NO CONTESTA',
        '7.0': 'AQUI NO VIVE / TRABAJA / EQUIVOCADO',
        '7.1': 'TELEFONO DAÑADO / ERRADO',
        '8.0': 'FALLECIDO / OTROS'
    };
    
    // Valores que pueden tener diferentes significados según el nivel 1
    let nivel2Texto = nivel2Textos[gestion.nivel2_clasificacion];
    
    if (!nivel2Texto) {
        // Manejar casos especiales
        if (gestion.nivel2_clasificacion === '1.1') {
            nivel2Texto = (gestion.nivel1_tipo === 'hacer_llamada' || gestion.nivel1_tipo === 'interaccion') 
                ? 'ACUERDO DE PAGO' 
                : 'CON INTENCIÓN DE PAGO';
        } else if (gestion.nivel2_clasificacion === '1.2') {
            nivel2Texto = (gestion.nivel1_tipo === 'hacer_llamada' || gestion.nivel1_tipo === 'interaccion') 
                ? 'COMPROMISO DE PAGO' 
                : 'SIN INTENCIÓN DE PAGO';
        } else if (gestion.nivel2_clasificacion === '2.1') {
            nivel2Texto = gestion.nivel1_tipo === 'interaccion' 
                ? 'INGRESO A PLATAFORMA / CONSULTA OFERTA' 
                : 'Llamada no contestada';
        } else if (gestion.nivel2_clasificacion === '2.2') {
            nivel2Texto = gestion.nivel1_tipo === 'interaccion' 
                ? 'CONFIRMA QUE SI A MSG OBJETIVO' 
                : 'Mensaje con tercero';
        } else if (gestion.nivel2_clasificacion === '2.3') {
            nivel2Texto = gestion.nivel1_tipo === 'interaccion' 
                ? 'CONFIRMA QUE NO A MSG OBJETIVO' 
                : 'Buzón de voz';
        } else {
            // Mantener compatibilidad con valores antiguos
            const valoresAntiguos = {
                '1.3': 'NO COLABORA',
                '1.4': 'YA PAGÓ',
                '2.4': 'Datos inconsistentes'
            };
            nivel2Texto = valoresAntiguos[gestion.nivel2_clasificacion] || gestion.nivel2_clasificacion;
        }
    }
    
    return nivel2Texto;
}

function obtenerTipificacionCompleta(gestion) {
    if (!gestion.nivel1_tipo) return 'No tipificado';
    
    // Mapear Nivel 1 a texto (nueva estructura)
    const nivel1Textos = {
        'hacer_llamada': 'HACER LLAMADA',
        'interaccion': 'INTERACCION',
        // Mantener compatibilidad con valores antiguos
        '1': 'CONTACTADO',
        '2': 'NO CONTACTADO'
    };
    let resultado = nivel1Textos[gestion.nivel1_tipo] || gestion.nivel1_tipo;
    
    // Mapear Nivel 2 a texto (nueva estructura completa)
    if (gestion.nivel2_clasificacion) {
        const nivel2Texto = obtenerNivel2(gestion);
        resultado += ' > ' + nivel2Texto;
    }
    
    // Mapear Nivel 3 a texto (nueva estructura)
    if (gestion.nivel3_detalle) {
        const nivel3Textos = {
            '1': 'TITULAR / ENCARGADO',
            '2': 'TERCERO VALIDO',
            '3': 'NO CONTACTO',
            '4': 'ILOCALIZADO',
            // Mantener compatibilidad con valores antiguos
            '1.1.1': 'Informa fecha probable de pago',
            '1.1.2': 'Pagos parciales',
            '1.1.3': 'Inconvenientes plataforma de pago',
            '1.1.4': 'Débito automático no realizado',
            '1.1.5': 'Problemas en facturación',
            '1.1.6': 'Espera ingreso de dinero',
            '1.1.7': 'Paga un Tercero',
            '1.1.8': 'Solicitará cambio modalidad de pago',
            '1.1.9': 'No informa fecha probable'
        };
        
        resultado += ' > ' + (nivel3Textos[gestion.nivel3_detalle] || gestion.nivel3_detalle);
    }
    
    return resultado;
}

function obtenerCanalesAutorizados(gestion) {
    const canales = [];
    
    if (gestion.llamada_telefonica === 'si') canales.push('Llamada');
    if (gestion.whatsapp === 'si') canales.push('WhatsApp');
    if (gestion.correo_electronico === 'si') canales.push('Email');
    if (gestion.sms === 'si') canales.push('SMS');
    if (gestion.correo_fisico === 'si') canales.push('Correo Físico');
    if (gestion.mensajeria_aplicacion === 'si') canales.push('Mensajería');
    
    return canales.length > 0 ? canales.join(', ') : 'Ninguno';
}

function mostrarErrorHistorial(mensaje) {
    const container = document.getElementById('historial-container');
    
    if (!container) {
        console.error('Asesor_gestionar.js: No se encontró el contenedor de historial (error)');
        return;
    }
    
    container.innerHTML = `
        <div class="error-historial">
            <i class="fas fa-exclamation-triangle"></i>
            <p>${mensaje}</p>
        </div>
    `;
}

function mostrarError(mensaje) {
    console.error('Asesor_gestionar.js: Error:', mensaje);
    alert('Error: ' + mensaje);
}

// ========================================
// FUNCIONES DE NAVEGACIÓN
// ========================================

function volverTareas() {
    console.log('Asesor_gestionar.js: Volviendo a tareas');
    window.location.href = 'index.php?action=asesor_dashboard';
}

function irDashboard() {
    console.log('Asesor_gestionar.js: Yendo al dashboard');
    window.location.href = 'index.php?action=asesor_dashboard';
}

function guardarGestion() {
    console.log('Asesor_gestionar.js: Guardando gestión');
    
    // Obtener datos del formulario
    const canalContacto = document.getElementById('canal-contacto').value;
    const contratoGestionar = document.getElementById('contrato-gestionar').value;
    const nivel1 = document.getElementById('tipo-contacto-nivel1').value;
    const nivel2 = document.getElementById('tipo-contacto-nivel2').value;
    const nivel3 = document.getElementById('tipo-contacto-nivel3').value;
    const observaciones = document.getElementById('observaciones-texto').value;
    
    // Obtener fecha y valor si corresponde (para ACUERDO DE PAGO o COMPROMISO DE PAGO)
    let fechaPago = null;
    let valorPago = null;
    if (nivel2 === '1.1' || nivel2 === '1.2') {
        const fechaPagoInput = document.getElementById('fecha-pago');
        const valorPagoInput = document.getElementById('valor-pago');
        if (fechaPagoInput && fechaPagoInput.value) {
            fechaPago = fechaPagoInput.value;
        }
        if (valorPagoInput && valorPagoInput.value) {
            // Remover el símbolo $ y los separadores de miles, luego convertir a número
            const valorLimpio = valorPagoInput.value.replace(/[^\d]/g, '');
            valorPago = valorLimpio ? parseFloat(valorLimpio) : null;
        }
    }
    
    // Verificar si se seleccionó "Todas"
    if (contratoGestionar === 'todas') {
        const radioTodas = document.getElementById('radio-todas');
        const radioNinguna = document.getElementById('radio-ninguna');
        
        // Validar que se haya seleccionado una opción
        if (!radioTodas.checked && !radioNinguna.checked) {
            alert('Por favor seleccione si desea tipificar todas las facturas o ninguna');
            return;
        }
        
        // Si seleccionó "Ninguna", no hacer nada
        if (radioNinguna.checked) {
            alert('No se guardará gestión para ninguna factura');
            return;
        }
        
        // Si seleccionó "Tipificar todas", proceder con la lógica de múltiples gestiones
        // Obtener todas las facturas desde el selector (excluyendo "Todas")
        const selectFacturas = document.getElementById('contrato-gestionar');
        const todasFacturas = Array.from(selectFacturas.options)
            .filter(opt => opt.value !== '' && opt.value !== 'todas')
            .map(opt => opt.value); // Obtener solo los números de factura
        
        if (todasFacturas.length === 0) {
            alert('No hay facturas disponibles para gestionar');
            return;
        }
        
        // Guardar gestión para todas las facturas
        guardarGestionMultiplesFacturas(todasFacturas, canalContacto, nivel1, nivel2, nivel3, observaciones);
        return;
    }
    
    // Validar campos obligatorios para factura individual
    if (!nivel1) {
        alert('Por favor seleccione el Tipo de Contacto (Nivel 1)');
        return;
    }
    
    // Si no se selecciona factura, se guardará como "ninguna" (cliente no quiso pagar ninguna)
    // No es obligatorio seleccionar factura
    
    // Obtener canales de comunicación autorizados
    const canales = {
        llamada: document.getElementById('canal-llamada')?.checked || false,
        whatsapp: document.getElementById('canal-whatsapp')?.checked || false,
        email: document.getElementById('canal-email')?.checked || false,
        sms: document.getElementById('canal-sms')?.checked || false,
        correo: document.getElementById('canal-correo')?.checked || false,
        mensajeria: document.getElementById('canal-mensajeria')?.checked || false
    };
    
    // Calcular duración de la gestión
    let duracionSegundos = 0;
    if (inicioGestion) {
        const finGestion = new Date();
        duracionSegundos = Math.floor((finGestion - inicioGestion) / 1000);
        console.log('Duración de la gestión:', duracionSegundos, 'segundos');
    }
    
    // Preparar datos para enviar
    // Si no se selecciona factura o se selecciona "ninguna", guardar como "ninguna"
    const contratoIdFinal = (contratoGestionar && contratoGestionar !== '' && contratoGestionar !== 'ninguna') 
        ? contratoGestionar 
        : 'ninguna';
    
    const datosGestion = {
        canal_contacto: canalContacto || null,
        contrato_id: contratoIdFinal,
        nivel1_tipo: nivel1 || null,
        nivel2_clasificacion: nivel2 || null,
        nivel3_detalle: nivel3 || null,
        observaciones: observaciones || null,
        canales: canales,
        duracion_segundos: duracionSegundos,
        fecha_pago: fechaPago || null,
        valor_pago: valorPago || null
    };
    
    console.log('Datos de gestión a enviar:', datosGestion);
    
    // Validar que nivel1 no esté vacío
    if (!nivel1 || nivel1.trim() === '') {
        alert('Por favor seleccione el Tipo de Contacto (Nivel 1)');
        return;
    }
    
    // Enviar petición AJAX
    enviarGestion(clienteId, datosGestion);
}

// Función para guardar gestión de múltiples facturas
function guardarGestionMultiplesFacturas(facturasIds, canalContacto, nivel1, nivel2, nivel3, observaciones) {
    // Validar campos obligatorios
    if (!nivel1) {
        alert('Por favor seleccione el Tipo de Contacto (Nivel 1)');
        return;
    }
    
    // Obtener canales de comunicación autorizados
    const canales = {
        llamada: document.getElementById('canal-llamada')?.checked || false,
        whatsapp: document.getElementById('canal-whatsapp')?.checked || false,
        email: document.getElementById('canal-email')?.checked || false,
        sms: document.getElementById('canal-sms')?.checked || false,
        correo: document.getElementById('canal-correo')?.checked || false,
        mensajeria: document.getElementById('canal-mensajeria')?.checked || false
    };
    
    // Calcular duración de la gestión
    let duracionSegundos = 0;
    if (inicioGestion) {
        const finGestion = new Date();
        duracionSegundos = Math.floor((finGestion - inicioGestion) / 1000);
        console.log('Duración de la gestión:', duracionSegundos, 'segundos');
    }
    
    // Confirmar con el usuario
    const confirmacion = confirm(`¿Desea tipificar todas las ${facturasIds.length} factura(s) con los mismos datos?`);
    if (!confirmacion) {
        return;
    }
    
    // Mostrar mensaje de progreso
    alert(`Guardando gestión para ${facturasIds.length} factura(s). Por favor espere...`);
    
    // Obtener fecha y valor si corresponde
    let fechaPago = null;
    let valorPago = null;
    if (nivel2 === '1.1' || nivel2 === '1.2') {
        const fechaPagoInput = document.getElementById('fecha-pago');
        const valorPagoInput = document.getElementById('valor-pago');
        if (fechaPagoInput && fechaPagoInput.value) {
            fechaPago = fechaPagoInput.value;
        }
        if (valorPagoInput && valorPagoInput.value) {
            // Remover el símbolo $ y los separadores de miles, luego convertir a número
            const valorLimpio = valorPagoInput.value.replace(/[^\d]/g, '');
            valorPago = valorLimpio ? parseFloat(valorLimpio) : null;
        }
    }
    
    // Preparar datos base
    const datosBase = {
        canal_contacto: canalContacto || null,
        nivel1_tipo: nivel1 || null,
        nivel2_clasificacion: nivel2 || null,
        nivel3_detalle: nivel3 || null,
        observaciones: observaciones || null,
        canales: canales,
        duracion_segundos: duracionSegundos,
        fecha_pago: fechaPago || null,
        valor_pago: valorPago || null
    };
    
    // Enviar una gestión por cada factura
    let gestionesGuardadas = 0;
    let gestionesError = 0;
    const totalGestiones = facturasIds.length;
    
    // Usar Promise.all para enviar todas las gestiones
    const promesas = facturasIds.map(facturaId => {
        const datosGestion = {
            ...datosBase,
            contrato_id: facturaId
        };
        
        return fetch('index.php?action=guardar_gestion', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                cliente_id: clienteId,
                datos: datosGestion
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                gestionesGuardadas++;
                return { success: true, facturaId };
            } else {
                gestionesError++;
                return { success: false, facturaId, error: data.message };
            }
        })
        .catch(error => {
            gestionesError++;
            return { success: false, facturaId, error: error.message };
        });
    });
    
    // Esperar a que todas las promesas se resuelvan
    Promise.all(promesas)
        .then(async resultados => {
            // Finalizar el tiempo de gestión
            await finalizarGestionCliente();
            
            // Mostrar mensaje de resultado
            if (gestionesGuardadas === totalGestiones) {
                alert(`Gestión guardada exitosamente para todas las ${totalGestiones} factura(s)`);
            } else {
                alert(`Se guardaron ${gestionesGuardadas} de ${totalGestiones} gestión(es). ${gestionesError} error(es).`);
            }
            
            // Recargar historial después de guardar
            cargarHistorial();
            
            // Mostrar los nuevos botones después de guardar
            if (window.mostrarBotonesDespuesGuardar) {
                window.mostrarBotonesDespuesGuardar();
            }
        })
        .catch(error => {
            console.error('Error al guardar gestiones múltiples:', error);
            alert('Error al guardar algunas gestiones. Por favor revise el historial.');
        });
}

// Función auxiliar para enviar una gestión individual
function enviarGestion(clienteId, datosGestion) {
    fetch('index.php?action=guardar_gestion', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            cliente_id: clienteId,
            datos: datosGestion
        })
    })
    .then(response => response.json())
    .then(async data => {
        console.log('Respuesta del servidor:', data);
        
        if (data.success) {
            // Finalizar el tiempo de gestión antes de mostrar el alert
            await finalizarGestionCliente();
            
            alert('Gestión guardada exitosamente');
            
            // Recargar historial después de guardar
            cargarHistorial();
            
            // Mostrar los nuevos botones después de guardar
            if (window.mostrarBotonesDespuesGuardar) {
                window.mostrarBotonesDespuesGuardar();
            }
        } else {
            alert('Error al guardar: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error al guardar gestión:', error);
        alert('Error al conectar con el servidor');
    });
}

// ========================================
// FUNCIONES PARA AGREGAR MÁS INFORMACIÓN
// ========================================

// Agregar event listener al botón cuando el DOM esté listo
document.addEventListener('DOMContentLoaded', function() {
    // Botón agregar información
    const btnAgregarInfo = document.querySelector('.btn-agregar-info');
    if (btnAgregarInfo) {
        btnAgregarInfo.addEventListener('click', function() {
            mostrarModalAgregarInfo();
        });
    }
    
    // Árbol de tipificación
    configurarArbolTipificacion();
    
    // Configurar fecha mínima a hoy (solo fechas futuras)
    const fechaPagoInput = document.getElementById('fecha-pago');
    if (fechaPagoInput) {
        const hoy = new Date();
        const fechaMinima = hoy.toISOString().split('T')[0];
        fechaPagoInput.setAttribute('min', fechaMinima);
    }
    
    // Configurar formato de pesos colombianos para el input de valor
    const valorPagoInput = document.getElementById('valor-pago');
    if (valorPagoInput) {
        // Formatear mientras el usuario escribe
        valorPagoInput.addEventListener('input', function(e) {
            let value = e.target.value.replace(/[^\d]/g, ''); // Solo números
            
            if (value) {
                // Formatear con separadores de miles
                value = parseInt(value, 10).toLocaleString('es-CO');
                e.target.value = value;
            } else {
                e.target.value = '';
            }
        });
        
        // Formatear al perder el foco
        valorPagoInput.addEventListener('blur', function(e) {
            let value = e.target.value.replace(/[^\d]/g, '');
            if (value) {
                value = parseInt(value, 10).toLocaleString('es-CO');
                e.target.value = value;
            }
        });
    }
});

// ========================================
// ÁRBOL DE TIPIFICACIÓN
// ========================================

function configurarArbolTipificacion() {
    const nivel1 = document.getElementById('tipo-contacto-nivel1');
    const nivel2 = document.getElementById('tipo-contacto-nivel2');
    const nivel3 = document.getElementById('tipo-contacto-nivel3');
    const nivel2Container = document.getElementById('nivel2-container');
    const nivel3Container = document.getElementById('nivel3-container');
    
    if (nivel1) {
        nivel1.addEventListener('change', function() {
            const valor = this.value;
            
            if (valor) {
                // Mostrar Nivel 2
                if (nivel2Container) nivel2Container.style.display = 'block';
                
                // Limpiar y actualizar Nivel 2
                if (nivel2) {
                    nivel2.innerHTML = '<option value="">Cargando...</option>';
                    actualizarNivel2(valor);
                }
                
                // Ocultar y limpiar Nivel 3
                if (nivel3Container) nivel3Container.style.display = 'none';
                if (nivel3) {
                    nivel3.innerHTML = '<option value="">Primero selecciona el Nivel 2</option>';
                }
            } else {
                // Ocultar ambos niveles
                if (nivel2Container) nivel2Container.style.display = 'none';
                if (nivel3Container) nivel3Container.style.display = 'none';
            }
        });
    }
    
    if (nivel2) {
        // Remover listener anterior si existe para evitar duplicados
        const nuevoListener = function() {
            const valor = this.value;
            const camposFechaValor = document.getElementById('campos-fecha-valor');
            
            // Mostrar/ocultar campos de fecha y valor
            if (valor === '1.1' || valor === '1.2') {
                if (camposFechaValor) camposFechaValor.style.display = 'block';
            } else {
                if (camposFechaValor) camposFechaValor.style.display = 'none';
            }
            
            if (valor) {
                // Mostrar Nivel 3
                if (nivel3Container) nivel3Container.style.display = 'block';
                
                // Limpiar y actualizar Nivel 3
                if (nivel3) {
                    nivel3.innerHTML = '<option value="">Cargando...</option>';
                    actualizarNivel3(valor);
                }
            } else {
                // Ocultar Nivel 3
                if (nivel3Container) nivel3Container.style.display = 'none';
            }
        };
        
        nivel2.addEventListener('change', nuevoListener);
    }
}

function actualizarNivel2(valorNivel1) {
    const nivel2 = document.getElementById('tipo-contacto-nivel2');
    const camposFechaValor = document.getElementById('campos-fecha-valor');
    
    if (!nivel2) return;
    
    // Ocultar campos de fecha y valor inicialmente
    if (camposFechaValor) camposFechaValor.style.display = 'none';
    
    // Limpiar opciones
    nivel2.innerHTML = '<option value="">Selecciona una opción</option>';
    
    if (!valorNivel1) {
        nivel2.innerHTML = '<option value="">Primero selecciona el Nivel 1</option>';
        return;
    }
    
    if (valorNivel1 === 'hacer_llamada') {
        // HACER LLAMADA - Nivel 2
        const opciones = [
            { value: '1.0', text: 'YA PAGO' },
            { value: '1.1', text: 'ACUERDO DE PAGO' },
            { value: '1.2', text: 'COMPROMISO DE PAGO' },
            { value: '2.0', text: 'LOCALIZADO SIN ACUERDO' },
            { value: '3.0', text: 'RECORDAR PAGO' },
            { value: '3.1', text: 'RECLAMO / RENUENTE' },
            { value: '4.0', text: 'MENSAJE CON TERCERO' },
            { value: '5.0', text: 'BUZON DE MENSAJE' },
            { value: '6.0', text: 'DESERTO / COLGO / NO ESCUCHA / NO ENTIENDE' },
            { value: '6.1', text: 'NO CONTESTA' },
            { value: '7.0', text: 'AQUI NO VIVE / TRABAJA / EQUIVOCADO' },
            { value: '7.1', text: 'TELEFONO DAÑADO / ERRADO' }
        ];
        
        opciones.forEach(opcion => {
            const option = document.createElement('option');
            option.value = opcion.value;
            option.textContent = opcion.text;
            nivel2.appendChild(option);
        });
    } else if (valorNivel1 === 'interaccion') {
        // INTERACCION - Nivel 2
        const opciones = [
            { value: '1.0', text: 'YA PAGO' },
            { value: '1.1', text: 'ACUERDO DE PAGO' },
            { value: '1.2', text: 'COMPROMISO DE PAGO' },
            { value: '2.0', text: 'LOCALIZADO SIN ACUERDO' },
            { value: '2.1', text: 'INGRESO A PLATAFORMA / CONSULTA OFERTA' },
            { value: '2.2', text: 'CONFIRMA QUE SI A MSG OBJETIVO' },
            { value: '2.3', text: 'CONFIRMA QUE NO A MSG OBJETIVO' },
            { value: '3.1', text: 'RECLAMO / RENUENTE' },
            { value: '4.0', text: 'MENSAJE CON TERCERO' },
            { value: '7.0', text: 'AQUI NO VIVE / TRABAJA / EQUIVOCADO' },
            { value: '8.0', text: 'FALLECIDO / OTROS' }
        ];
        
        opciones.forEach(opcion => {
            const option = document.createElement('option');
            option.value = opcion.value;
            option.textContent = opcion.text;
            nivel2.appendChild(option);
        });
    }
}

function actualizarNivel3(valorNivel2) {
    const nivel3 = document.getElementById('tipo-contacto-nivel3');
    
    if (!nivel3) return;
    
    // Limpiar opciones
    nivel3.innerHTML = '<option value="">Selecciona una opción</option>';
    
    if (!valorNivel2) {
        nivel3.innerHTML = '<option value="">Primero selecciona el Nivel 2</option>';
        return;
    }
    
    // Opciones según el nivel 2
    const opciones = getOpcionesNivel3(valorNivel2);
    
    opciones.forEach(opcion => {
        const option = document.createElement('option');
        option.value = opcion.value;
        option.textContent = opcion.text;
        nivel3.appendChild(option);
    });
}

function getOpcionesNivel3(valorNivel2) {
    // Mapeo de nivel 2 a nivel 3 según la estructura del árbol de tipificación
    const opciones = {
        // HACER LLAMADA
        '1.0': [ // YA PAGO
            { value: '1', text: 'TITULAR / ENCARGADO' }
        ],
        '1.1': [ // ACUERDO DE PAGO
            { value: '1', text: 'TITULAR / ENCARGADO' }
        ],
        '1.2': [ // COMPROMISO DE PAGO
            { value: '1', text: 'TITULAR / ENCARGADO' }
        ],
        '2.0': [ // LOCALIZADO SIN ACUERDO
            { value: '1', text: 'TITULAR / ENCARGADO' }
        ],
        '3.0': [ // RECORDAR PAGO
            { value: '1', text: 'TITULAR / ENCARGADO' }
        ],
        '3.1': [ // RECLAMO / RENUENTE
            { value: '1', text: 'TITULAR / ENCARGADO' }
        ],
        '4.0': [ // MENSAJE CON TERCERO
            { value: '2', text: 'TERCERO VALIDO' }
        ],
        '5.0': [ // BUZON DE MENSAJE
            { value: '3', text: 'NO CONTACTO' }
        ],
        '6.0': [ // DESERTO / COLGO / NO ESCUCHA / NO ENTIENDE
            { value: '3', text: 'NO CONTACTO' }
        ],
        '6.1': [ // NO CONTESTA
            { value: '3', text: 'NO CONTACTO' }
        ],
        '7.0': [ // AQUI NO VIVE / TRABAJA / EQUIVOCADO
            { value: '4', text: 'ILOCALIZADO' }
        ],
        '7.1': [ // TELEFONO DAÑADO / ERRADO
            { value: '4', text: 'ILOCALIZADO' }
        ],
        
        // INTERACCION - Opciones específicas
        '2.1': [ // INGRESO A PLATAFORMA / CONSULTA OFERTA
            { value: '1', text: 'TITULAR / ENCARGADO' }
        ],
        '2.2': [ // CONFIRMA QUE SI A MSG OBJETIVO
            { value: '1', text: 'TITULAR / ENCARGADO' }
        ],
        '2.3': [ // CONFIRMA QUE NO A MSG OBJETIVO
            { value: '1', text: 'TITULAR / ENCARGADO' }
        ],
        '8.0': [ // FALLECIDO / OTROS
            { value: '2', text: 'TERCERO VALIDO' }
        ]
    };
    
    // Si no encuentra opciones específicas, usar las generales según el patrón
    if (!opciones[valorNivel2]) {
        // Opciones por defecto según el número inicial del nivel 2
        const primerNumero = valorNivel2.split('.')[0];
        
        if (primerNumero === '1' || primerNumero === '2' || primerNumero === '3') {
            // Para 1.x, 2.x, 3.x generalmente es TITULAR/ENCARGADO
            return [{ value: '1', text: 'TITULAR / ENCARGADO' }];
        } else if (primerNumero === '4') {
            // Para 4.x generalmente es TERCERO VALIDO
            return [{ value: '2', text: 'TERCERO VALIDO' }];
        } else if (primerNumero === '8') {
            // Para 8.x (FALLECIDO/OTROS) es TERCERO VALIDO
            return [{ value: '2', text: 'TERCERO VALIDO' }];
        } else {
            // Por defecto
            return [{ value: '1', text: 'TITULAR / ENCARGADO' }];
        }
    }
    
    return opciones[valorNivel2] || [];
}

function mostrarModalAgregarInfo() {
    // Crear el modal
    const modalHTML = `
        <div id="modal-agregar-info" style="display: block; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5);">
            <div style="background-color: #fefefe; margin: 5% auto; padding: 30px; border: 1px solid #888; width: 80%; max-width: 600px; border-radius: 12px; box-shadow: 0 4px 8px rgba(0,0,0,0.2);">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                    <h2 style="margin: 0; color: #333;"><i class="fas fa-plus"></i> Agregar Más Información</h2>
                    <span style="color: #aaa; font-size: 28px; font-weight: bold; cursor: pointer; line-height: 20px;" onclick="cerrarModalAgregarInfo()">&times;</span>
                </div>
                
                <form id="form-agregar-info">
                    <div style="margin-bottom: 15px;">
                        <label style="display: block; margin-bottom: 5px; font-weight: 500; color: #333;">
                            <i class="fas fa-envelope"></i> Correo Electrónico:
                        </label>
                        <input type="email" name="nuevo-email" placeholder="ejemplo@correo.com" style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px; box-sizing: border-box;">
                    </div>
                    
                    <div style="margin-bottom: 20px;">
                        <label style="display: block; margin-bottom: 10px; font-weight: 500; color: #333;">
                            <i class="fas fa-phone"></i> Nuevos Teléfonos:
                        </label>
                        <div id="telefonos-contenedor">
                            <div class="telefono-input-group" style="display: flex; gap: 10px; margin-bottom: 10px; align-items: center;">
                                <input type="text" name="nuevo-telefono[]" placeholder="Número de teléfono (opcional)" style="flex: 1; padding: 10px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px; box-sizing: border-box;">
                                <input type="radio" name="telefono-principal" value="0" checked onchange="actualizarTelefonoPrincipal(this)" style="cursor: pointer;">
                                <label style="margin: 0; cursor: pointer;" onclick="event.preventDefault(); this.previousElementSibling.click();">Principal</label>
                                <button type="button" onclick="eliminarTelefono(this)" style="background: #dc3545; color: white; border: none; padding: 8px 12px; border-radius: 6px; cursor: pointer;" disabled><i class="fas fa-trash"></i></button>
                            </div>
                        </div>
                        <button type="button" onclick="agregarTelefono()" style="background: #28a745; color: white; border: none; padding: 10px 15px; border-radius: 6px; cursor: pointer; font-size: 14px; width: 100%;">
                            <i class="fas fa-plus"></i> Agregar otro teléfono
                        </button>
                    </div>
                    
                    <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 30px;">
                        <button type="button" onclick="cerrarModalAgregarInfo()" style="padding: 10px 20px; border: 1px solid #ddd; border-radius: 6px; background: white; cursor: pointer; font-size: 14px;">
                            Cancelar
                        </button>
                        <button type="submit" style="padding: 10px 20px; border: none; border-radius: 6px; background: #007bff; color: white; cursor: pointer; font-size: 14px;">
                            <i class="fas fa-save"></i> Guardar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    `;
    
    // Insertar el modal en el body
    document.body.insertAdjacentHTML('beforeend', modalHTML);
    
    // Agregar event listener al formulario
    document.getElementById('form-agregar-info').addEventListener('submit', function(e) {
        e.preventDefault();
        guardarNuevaInformacion();
    });
}

function cerrarModalAgregarInfo() {
    const modal = document.getElementById('modal-agregar-info');
    if (modal) {
        modal.remove();
    }
}

function agregarTelefono() {
    const contenedor = document.getElementById('telefonos-contenedor');
    const numTelefonos = contenedor.children.length;
    
    const nuevoTelefono = document.createElement('div');
    nuevoTelefono.className = 'telefono-input-group';
    nuevoTelefono.style.cssText = 'display: flex; gap: 10px; margin-bottom: 10px; align-items: center;';
    nuevoTelefono.innerHTML = `
        <input type="text" name="nuevo-telefono[]" placeholder="Número de teléfono (opcional)" style="flex: 1; padding: 10px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px; box-sizing: border-box;">
        <input type="radio" name="telefono-principal" value="${numTelefonos}" onchange="actualizarTelefonoPrincipal(this)" style="cursor: pointer;">
        <label style="margin: 0; cursor: pointer;" onclick="event.preventDefault(); this.previousElementSibling.click();">Principal</label>
        <button type="button" onclick="eliminarTelefono(this)" style="background: #dc3545; color: white; border: none; padding: 8px 12px; border-radius: 6px; cursor: pointer;"><i class="fas fa-trash"></i></button>
    `;
    
    contenedor.appendChild(nuevoTelefono);
    
    // Habilitar botones de eliminar en todos
    actualizarBotonesEliminar();
}

function actualizarTelefonoPrincipal(radio) {
    // Deseleccionar todos los demás radio buttons
    const todosRadios = document.querySelectorAll('input[name="telefono-principal"]');
    todosRadios.forEach(r => {
        if (r !== radio) {
            r.checked = false;
        }
    });
    console.log('Teléfono principal actualizado:', radio.value);
}

function eliminarTelefono(btn) {
    const contenedor = document.getElementById('telefonos-contenedor');
    const grupo = btn.closest('.telefono-input-group');
    
    // No permitir eliminar si es el último o si hay solo uno
    if (contenedor.children.length <= 1) {
        alert('Debe tener al menos un teléfono');
        return;
    }
    
    if (grupo) {
        grupo.remove();
        
        // Actualizar los valores de los radio buttons para mantener consistencia
        const grupos = contenedor.querySelectorAll('.telefono-input-group');
        grupos.forEach((g, index) => {
            const radio = g.querySelector('input[type="radio"]');
            if (radio) {
                radio.value = index;
            }
        });
        
        // Si solo queda uno, deshabilitar su botón de eliminar
        if (contenedor.children.length === 1) {
            const eliminarBtn = contenedor.querySelector('.telefono-input-group button');
            if (eliminarBtn) {
                eliminarBtn.disabled = true;
            }
        }
    }
}

// Habilitar botón de eliminar en los teléfonos adicionales
function actualizarBotonesEliminar() {
    const contenedor = document.getElementById('telefonos-contenedor');
    if (!contenedor) return;
    
    const grupos = contenedor.querySelectorAll('.telefono-input-group');
    grupos.forEach((grupo, index) => {
        const btnEliminar = grupo.querySelector('button');
        if (btnEliminar) {
            btnEliminar.disabled = grupos.length === 1;
        }
    });
}

function guardarNuevaInformacion() {
    const form = document.getElementById('form-agregar-info');
    const formData = new FormData(form);
    
    // Obtener datos del formulario
    const email = formData.get('nuevo-email');
    const telefonos = formData.getAll('nuevo-telefono[]');
    
    // Construir objeto de datos solo con campos que tienen valor
    const datosToSend = {};
    
    if (email && email.trim() !== '') {
        datosToSend.email = email.trim();
    }
    
    // Procesar teléfonos solo si se ingresaron
    if (telefonos.some(tel => tel && tel.trim() !== '')) {
        const telefonoPrincipalIndex = parseInt(formData.get('telefono-principal') || '0');
        datosToSend.telefonos = [];
        
        telefonos.forEach((tel, index) => {
            if (tel && tel.trim() !== '') {
                datosToSend.telefonos.push({
                    numero: tel.trim(),
                    index: index,
                    esPrincipal: index === telefonoPrincipalIndex
                });
            }
        });
    }
    
    console.log('Teléfonos ingresados:', telefonos);
    console.log('Datos a enviar:', datosToSend);
    
    console.log('Enviando datos a actualizar:', datosToSend);
    
    // Validar que hay datos para actualizar (todos los campos son opcionales)
    const tieneDatos = datosToSend.email || (datosToSend.telefonos && datosToSend.telefonos.length > 0);
    
    if (!tieneDatos) {
        alert('Por favor ingrese al menos un dato para actualizar');
        return;
    }
    
    // Hacer petición AJAX para guardar en la base de datos
    fetch('index.php?action=actualizar_info_cliente', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            cliente_id: clienteId,
            datos: datosToSend
        })
    })
    .then(response => response.json())
    .then(data => {
        console.log('Respuesta del servidor:', data);
        
        if (data.success) {
            alert('Información actualizada exitosamente');
            
            // Cerrar el modal
            cerrarModalAgregarInfo();
            
            // Recargar datos del cliente para reflejar cambios (siempre, porque puede haber actualizado cualquier campo)
            if (datosToSend.email || (datosToSend.telefonos && datosToSend.telefonos.length > 0)) {
                cargarDatosCliente();
            }
            
            // Si se agregaron o modificaron teléfonos, recargar también los contratos (que incluyen el selector)
            if (datosToSend.telefonos && datosToSend.telefonos.length > 0) {
                cargarContratos();
            }
        } else {
            alert('Error al actualizar: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error al actualizar información:', error);
        alert('Error al conectar con el servidor');
    });
}

// ========================================
// FUNCIONES DE TIEMPO DE GESTIÓN
// ========================================

function iniciarGestionCliente() {
    console.log('Asesor_gestionar.js: Iniciando gestión del cliente:', clienteId);
    
    // Registrar hora de inicio
    inicioGestion = new Date();
    
    // Enviar petición al servidor para iniciar el tiempo de gestión
    fetch('index.php?action=iniciar_gestion_tiempo', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            cliente_id: clienteId
        })
    })
    .then(response => response.json())
    .then(data => {
        console.log('Respuesta inicio gestión:', data);
        if (data.success) {
            sesionIdGestion = data.sesion_id;
            console.log('Asesor_gestionar.js: Gestión iniciada - Sesión ID:', sesionIdGestion);
        }
    })
    .catch(error => {
        console.error('Error al iniciar gestión:', error);
    });
}

function finalizarGestionCliente() {
    if (!inicioGestion || !sesionIdGestion) {
        console.warn('Asesor_gestionar.js: No hay registro de inicio de gestión');
        return Promise.resolve();
    }
    
    console.log('Asesor_gestionar.js: Finalizando gestión del cliente');
    
    const finGestion = new Date();
    
    // Enviar petición al servidor para finalizar el tiempo de gestión
    return fetch('index.php?action=finalizar_gestion_tiempo', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            sesion_id: sesionIdGestion,
            hora_inicio: inicioGestion.toISOString(),
            hora_fin: finGestion.toISOString()
        })
    })
    .then(response => response.json())
    .then(data => {
        console.log('Respuesta finalización gestión:', data);
        if (data.success) {
            console.log('Asesor_gestionar.js: Gestión finalizada - Tiempo:', data.tiempo_gestion, 'segundos');
        }
    })
    .catch(error => {
        console.error('Error al finalizar gestión:', error);
    });
}
