<?php require_once 'config.php'; ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso - Credibanco</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #ffffff;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: flex-start;
            padding: 2rem 1rem;
            position: relative;
            overflow-x: hidden;
        }

        /* Patrón de fondo con líneas abstractas interconectadas */
        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: 
                /* Líneas diagonales teal */
                linear-gradient(45deg, transparent 48%, rgba(20, 184, 166, 0.15) 49%, rgba(20, 184, 166, 0.15) 51%, transparent 52%),
                linear-gradient(-45deg, transparent 48%, rgba(20, 184, 166, 0.12) 49%, rgba(20, 184, 166, 0.12) 51%, transparent 52%),
                /* Líneas horizontales y verticales */
                linear-gradient(0deg, transparent 48%, rgba(203, 213, 225, 0.1) 49%, rgba(203, 213, 225, 0.1) 51%, transparent 52%),
                linear-gradient(90deg, transparent 48%, rgba(203, 213, 225, 0.1) 49%, rgba(203, 213, 225, 0.1) 51%, transparent 52%),
                /* Puntos conectados teal */
                radial-gradient(circle at 15% 25%, rgba(20, 184, 166, 0.25) 3px, transparent 3px),
                radial-gradient(circle at 85% 75%, rgba(20, 184, 166, 0.25) 3px, transparent 3px),
                radial-gradient(circle at 25% 70%, rgba(20, 184, 166, 0.2) 2.5px, transparent 2.5px),
                radial-gradient(circle at 75% 30%, rgba(20, 184, 166, 0.2) 2.5px, transparent 2.5px),
                /* Puntos amarillos */
                radial-gradient(circle at 40% 15%, rgba(250, 204, 21, 0.2) 3px, transparent 3px),
                radial-gradient(circle at 60% 85%, rgba(250, 204, 21, 0.2) 3px, transparent 3px),
                radial-gradient(circle at 10% 60%, rgba(250, 204, 21, 0.15) 2px, transparent 2px),
                radial-gradient(circle at 90% 40%, rgba(250, 204, 21, 0.15) 2px, transparent 2px),
                /* Puntos grises */
                radial-gradient(circle at 50% 50%, rgba(203, 213, 225, 0.15) 2px, transparent 2px),
                radial-gradient(circle at 30% 45%, rgba(203, 213, 225, 0.12) 1.5px, transparent 1.5px),
                radial-gradient(circle at 70% 55%, rgba(203, 213, 225, 0.12) 1.5px, transparent 1.5px);
            background-size: 
                120px 120px,
                120px 120px,
                80px 80px,
                80px 80px,
                200px 200px,
                200px 200px,
                180px 180px,
                180px 180px,
                150px 150px,
                150px 150px,
                160px 160px,
                160px 160px,
                100px 100px,
                100px 100px,
                100px 100px;
            background-position: 
                0 0,
                0 0,
                0 0,
                0 0,
                0 0,
                0 0,
                0 0,
                0 0,
                0 0,
                0 0,
                0 0,
                0 0,
                0 0,
                0 0,
                0 0;
            z-index: 0;
            pointer-events: none;
        }

        /* SVG para líneas interconectadas más precisas */
        body::after {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: 
                url("data:image/svg+xml,%3Csvg width='400' height='400' xmlns='http://www.w3.org/2000/svg'%3E%3Cdefs%3E%3C/defs%3E%3Cpath d='M 50 100 L 150 50 L 250 100 L 350 50' stroke='%2314b8a6' stroke-width='1.5' fill='none' opacity='0.15'/%3E%3Cpath d='M 50 200 L 150 150 L 250 200 L 350 150' stroke='%2314b8a6' stroke-width='1.5' fill='none' opacity='0.12'/%3E%3Cpath d='M 100 50 L 200 100 L 300 50 L 350 100' stroke='%23facc15' stroke-width='1.5' fill='none' opacity='0.12'/%3E%3Cpath d='M 100 250 L 200 300 L 300 250 L 350 300' stroke='%23facc15' stroke-width='1.5' fill='none' opacity='0.1'/%3E%3Cpath d='M 50 300 L 150 250 L 250 300 L 350 250' stroke='%23cbd5e1' stroke-width='1' fill='none' opacity='0.1'/%3E%3Ccircle cx='50' cy='100' r='3' fill='%2314b8a6' opacity='0.2'/%3E%3Ccircle cx='150' cy='50' r='3' fill='%2314b8a6' opacity='0.2'/%3E%3Ccircle cx='250' cy='100' r='3' fill='%2314b8a6' opacity='0.2'/%3E%3Ccircle cx='350' cy='50' r='3' fill='%2314b8a6' opacity='0.2'/%3E%3Ccircle cx='200' cy='100' r='2.5' fill='%23facc15' opacity='0.15'/%3E%3Ccircle cx='300' cy='50' r='2.5' fill='%23facc15' opacity='0.15'/%3E%3Ccircle cx='100' cy='250' r='2' fill='%23cbd5e1' opacity='0.12'/%3E%3Ccircle cx='250' cy='300' r='2' fill='%23cbd5e1' opacity='0.12'/%3E%3C/svg%3E");
            background-size: 400px 400px;
            background-repeat: repeat;
            background-position: 0 0;
            z-index: 0;
            pointer-events: none;
            opacity: 0.6;
        }

        /* Logo centrado en la parte superior */
        .logo-container {
            text-align: center;
            margin-bottom: 2rem;
            position: relative;
            z-index: 2;
        }

        .logo-container img {
            max-width: 531px;
            height: auto;
            display: inline-block;
            margin-bottom: -34px;
        }

        /* Contenedor del formulario */
        .login-wrapper {
            width: 100%;
            max-width: 420px;
            position: relative;
            z-index: 2;
            animation: fadeInUp 0.6s ease-out;
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .login-card {
            background: #ffffff;
            border-radius: 16px;
            padding: 2.5rem;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            border: 1px solid rgba(0, 0, 0, 0.05);
            position: relative;
            z-index: 2;
        }

        .login-header {
            margin-bottom: 2rem;
        }

        .login-header h1 {
            color: #000000;
            font-size: 1.75rem;
            font-weight: 700;
            text-align: left;
            margin: 0;
        }

        /* Mensajes de error */
        .alert {
            padding: 0.875rem 1rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.9rem;
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .alert i {
            font-size: 1rem;
        }

        /* Formulario */
        .login-form {
            width: 100%;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group input {
            width: 100%;
            padding: 0.875rem 1rem;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            font-size: 1rem;
            font-family: 'Inter', sans-serif;
            background: #ffffff;
            color: #1a202c;
            transition: all 0.2s ease;
        }

        .form-group input:focus {
            outline: none;
            border-color: #14b8a6;
            box-shadow: 0 0 0 3px rgba(20, 184, 166, 0.1);
        }

        .form-group input::placeholder {
            color: #94a3b8;
            font-weight: 400;
        }

        /* Botón de login */
        .login-button {
            width: 100%;
            padding: 0.875rem 1.5rem;
            background: #14b8a6;
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-size: 1rem;
            font-weight: 600;
            font-family: 'Inter', sans-serif;
            cursor: pointer;
            transition: all 0.2s ease;
            margin-top: 0.5rem;
        }

        .login-button:hover {
            background: #0d9488;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(20, 184, 166, 0.3);
        }

        .login-button:active {
            transform: translateY(0);
        }

        /* Footer con enlaces */
        .login-footer {
            margin-top: 2rem;
            padding-top: 1.5rem;
            border-top: 1px solid #e2e8f0;
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
            text-align: center;
        }

        .login-footer a {
            color: #64748b;
            text-decoration: none;
            font-size: 0.9rem;
            transition: color 0.2s ease;
        }

        .login-footer a:hover {
            color: #14b8a6;
        }

        /* Responsive */
        @media (max-width: 768px) {
            body {
                padding: 1.5rem 1rem;
            }

            .logo-container img {
                max-width: 220px;
            }

            .login-card {
                padding: 2rem 1.5rem;
            }

            .login-header h1 {
                font-size: 1.5rem;
            }
        }

        @media (max-width: 480px) {
            .logo-container img {
                max-width: 180px;
            }

            .login-card {
                padding: 1.75rem 1.25rem;
            }
        }
    </style>
</head>
<body>
    <!-- Logo centrado -->
    <div class="logo-container">
        <img src="img/credibanco1.png" alt="Credibanco Logo">
    </div>

    <!-- Contenedor del formulario -->
    <div class="login-wrapper">
        <div class="login-card">
            <div class="login-header">
                <h1>Iniciar Sesión</h1>
            </div>

            <?php if (isset($error)): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle"></i>
                    <span><?php echo htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="index.php?action=login" class="login-form">
                <div class="form-group">
                    <input 
                        type="text" 
                        id="usuario" 
                        name="usuario" 
                        placeholder="Usuario" 
                        required 
                        value="<?php echo htmlspecialchars($_POST['usuario'] ?? ''); ?>"
                        autocomplete="username"
                    >
                </div>

                <div class="form-group">
                    <input 
                        type="password" 
                        id="contrasena" 
                        name="contrasena" 
                        placeholder="Contraseña" 
                        required
                        autocomplete="current-password"
                    >
                </div>

                <button type="submit" class="login-button">
                    Ingresar
                </button>
            </form>

            <div class="login-footer">
                <a href="#" onclick="alert('Funcionalidad de recuperación de contraseña próximamente'); return false;">
                    ¿Olvidó su contraseña?
                </a>
                <a href="#" onclick="alert('Funcionalidad de creación de cuenta próximamente'); return false;">
                    Crear cuenta
                </a>
            </div>
        </div>
    </div>
</body>
</html>
