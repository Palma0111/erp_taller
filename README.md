# ERP Taller Mecánico

Sistema web de código abierto para la gestión de talleres automotrices. El eje de datos es **Cliente → Vehículo → Orden de Trabajo**.

El repositorio contiene dos proyectos independientes:

| Carpeta     | Contenido                                     |
|-------------|-----------------------------------------------|
| `backend/`  | API REST con Laravel 13 y Sanctum             |
| `frontend/` | Aplicación Vue 3 + Vite + TypeScript          |

## Requisitos

- PHP 8.3 o superior, con las extensiones `pdo_mysql`, `mbstring`, `openssl`, `fileinfo` y `curl`
- Composer 2
- MySQL 8 o MariaDB 10.6+
- Node.js 22.18+ o 24.12+ y npm

## Base de datos

Crea la base de la aplicación y la de pruebas:

```sql
CREATE DATABASE erp_taller CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE erp_taller_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Las pruebas usan `erp_taller_test` (definido en `backend/phpunit.xml`) y la vacían en cada ejecución. No apuntes las pruebas a la base de trabajo.

## Backend

```bash
cd backend
composer install
cp .env.example .env        # ajusta DB_USERNAME y DB_PASSWORD
php artisan key:generate
php artisan migrate
php artisan serve           # http://localhost:8000
```

Comprobaciones rápidas:

- `http://localhost:8000` muestra la página de bienvenida.
- `GET http://localhost:8000/api/user` sin token responde `401` en JSON.

Pruebas:

```bash
php artisan test
```

## Frontend

```bash
cd frontend
npm install
cp .env.example .env        # VITE_API_BASE_URL apunta a la API
npm run dev                 # http://localhost:5173
```

Compilación de producción (incluye la verificación de tipos):

```bash
npm run build
```

### Variables de entorno

| Variable            | Ejemplo                        | Uso                     |
|---------------------|--------------------------------|-------------------------|
| `VITE_API_BASE_URL` | `http://localhost:8000/api`    | URL base de la API      |

## Flujo de trabajo

- `main`: producción. Solo recibe PRs desde `develop` al cerrar un sprint.
- `develop`: integración diaria.
- `feature/<issue>-<nombre-corto>`: una rama por Issue, con PR hacia `develop`.

Los commits siguen [Conventional Commits](https://www.conventionalcommits.org/es/) con descripción en español. Los archivos `.env` nunca se suben al repositorio.
