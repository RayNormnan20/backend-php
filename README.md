# Backend PHP - Gestión Empresarial

Este es el backend migrado a PHP para el sistema de Gestión Empresarial.

## Requisitos

- PHP 8.0 o superior
- MySQL
- Composer

## Instalación

1.  **Instalar dependencias:**
    Ejecuta el siguiente comando en la carpeta `backend-php`:
    ```bash
    composer install
    ```

2.  **Configurar Base de Datos:**
    - Asegúrate de tener una base de datos creada (ej. `gestion_empresarial`).
    - Importa el archivo `database.sql` en tu base de datos.
    - Configura el archivo `.env` con tus credenciales.

## Ejecución

Para iniciar el servidor de desarrollo local, ejecuta el siguiente comando dentro de la carpeta `backend-php`:

```bash
php -S localhost:8000 -t public
```

El backend estará disponible en: `http://localhost:8000`

## Estructura del Proyecto

- `src/`: Código fuente (Controladores, Modelos, Core)
- `public/`: Punto de entrada (index.php) y archivos estáticos
- `database.sql`: Script de migración de base de datos
- `.env`: Variables de entorno

## Endpoints

Los endpoints mantienen la misma estructura que en Node.js, por ejemplo:
- `GET /api/products`
- `POST /api/auth/login`
