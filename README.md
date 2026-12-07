# Sistema de préstamos de biblioteca

Aplicación académica para consultar ejemplares, registrar préstamos, controlar devoluciones y conservar el historial. La especificación funcional que se tomó como base del proyecto disponible contiene los requisitos RF1-RF4 y RNF1-RNF3; revisa el PDF del caso para confirmar si el docente añadió condiciones adicionales.

## Tecnologías

- **Frontend:** React 18 y Vite.
- **Backend:** PHP 8+, API REST y PDO.
- **Datos:** MySQL 8+ con tablas InnoDB.
- **Intercambio:** JSON sobre HTTP; la autenticación local utiliza sesión PHP y cookie HTTP-only.

## Funciones

- Buscar libros y ejemplares por título o código, y consultar disponibilidad.
- Permitir al administrador registrar préstamos con socio, ejemplar y vencimiento; el cliente elige un plazo de 1 a 60 días al solicitar una copia.
- Notificar al cliente y a los administradores cuando se registra una solicitud; las alertas quedan guardadas y se actualizan en la interfaz.
- Registrar devoluciones y actualizar la disponibilidad del ejemplar.
- Consultar préstamos activos, vencimientos e historial.
- Restringir operaciones mediante roles `cliente` y `admin`.
- Registrar los movimientos de préstamo y devolución.

La documentación extensa, diagramas, diccionario de datos, rutas y guía para la sustentación están en [`docs/DOCUMENTACION.md`](docs/DOCUMENTACION.md). El plan de pruebas manual está en [`docs/PRUEBAS.md`](docs/PRUEBAS.md); los resultados reales del ciclo de préstamo y rechazo están en [`docs/EVIDENCIA.md`](docs/EVIDENCIA.md).

## Requisitos previos

- Windows con XAMPP (Apache, PHP 8+ y MySQL 8+) o instalaciones equivalentes.
- Node.js 20.19+ o 22.12+ y npm para ejecutar Vite 8.
- Extensiones PHP `pdo_mysql` y `session` habilitadas.

## Instalación local con Laragon

1. Coloca el proyecto en `C:\laragon\www\Roy_Ordonez_Caso01`.
2. Enciende MySQL en Laragon. Si la base no existe, desde la raíz del proyecto ejecuta `C:\xampp\php\php.exe backend\scripts\install_database.php`. Para una base previa, aplica `database/migration_notificaciones.sql` en phpMyAdmin.
3. Revisa `backend/src/Config/database.php`. Por defecto conecta a `127.0.0.1`, base `biblioteca_roy_ordonez`, usuario `root` y contraseña vacía. Puedes establecer `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` y `DB_PASS` en el entorno para ajustarlo.
4. Abre PowerShell en la carpeta del proyecto y crea los usuarios de demostración:
   ```powershell
   cd C:\laragon\www\Roy_Ordonez_Caso01\backend
   C:\xampp\php\php.exe scripts\seed_users.php
   ```
5. Inicia la API desde `backend`:
   ```powershell
   C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
   ```

6. En otra terminal, inicia el frontend:
   ```powershell
   cd C:\laragon\www\Roy_Ordonez_Caso01\frontend
   npm install
   npm run dev
   ```
7. Abre la dirección que muestre Vite (por defecto `http://localhost:5173`).

La configuración CORS de ejemplo permite ese origen de Vite. Si cambias el puerto o el dominio local, actualiza `Access-Control-Allow-Origin` en `backend/public/index.php` y `VITE_API_URL` en `frontend/.env`.

## Usuarios de demostración

Ejecuta `php scripts/seed_users.php` después de importar ambos archivos SQL:

| Rol | Correo | Contraseña |
|---|---|---|
| Administrador | `admin@demo.test` | `Admin123!` |
| Cliente | `cliente@demo.test` | `Cliente123!` |

Son credenciales de demostración. No las reutilices en un despliegue real. El script crea estas dos cuentas en ambas bases, usa `password_hash()` y deja `LIB-001` disponible más un préstamo de demostración en `LIB-003`.

## Estructura

```text
Prestamos_Biblioteca/
├── backend/
│   ├── public/index.php                 # Enrutador y entrada de la API
│   ├── scripts/seed_users.php            # Usuarios y datos de demostración
│   ├── scripts/backup_restore.php        # Copia y restauración de bases
│   └── src/
│       ├── Config/database.php           # Conexión PDO
│       ├── Controllers/                  # Acciones de autenticación y préstamos
│       ├── Middleware/Auth.php            # Sesión y autorización por rol
│       ├── Repositories/LoanRepository.php # Consultas y transacciones
│       └── Support/                      # Entrada JSON y respuestas JSON
├── database/roy_ordonez_principal.sql    # Base principal y datos ficticios
├── database/roy_ordonez_respaldo.sql     # Base de restauración inicial
├── docs/
│   ├── DOCUMENTACION.md                  # Diseño, diagramas y guía técnica
│   └── PRUEBAS.md                        # Casos manuales y evidencias
└── frontend/
    └── src/                              # Interfaz React y cliente HTTP
```

## Seguridad y alcance

Las consultas se preparan mediante PDO, las contraseñas demo se almacenan con hash, y las reglas de rol se aplican en PHP. Préstamo y devolución modifican varios registros dentro de transacciones SQL; el ejemplar se bloquea durante el préstamo para evitar dos asignaciones concurrentes. Para producción se requiere HTTPS, configuración de cookies seguras, protección CSRF, gestión de secretos y políticas de acceso adecuadas.

## Mantener y restaurar el respaldo

La aplicación usa `biblioteca_roy_ordonez`; `biblioteca_roy_ordonez_respaldo` es la segunda base.

Para copiar los datos principales al respaldo:

```powershell
cd C:\laragon\www\Roy_Ordonez_Caso01\backend
C:\xampp\php\php.exe scripts\backup_restore.php backup
```

Para restaurar desde el respaldo, ejecuta:

```powershell
C:\xampp\php\php.exe scripts\backup_restore.php restore
```

El comando pedirá escribir `RESTAURAR` antes de reemplazar los datos actuales de la base principal. Ambos comandos necesitan que MySQL esté encendido y que hayas importado los dos archivos SQL.


## Perfiles del sistema

- **Administrador** (`admin@demo.test` / `Admin123!`): agrega libros y copias, elimina libros sin historial, consulta todos los préstamos y registra devoluciones.
- **Cliente** (`cliente@demo.test` / `Cliente123!`): busca libros, consulta disponibilidad, solicita una copia disponible y revisa sus propios préstamos. El cliente elige el plazo de devolución entre 1 y 60 días.

El préstamo del cliente se registra directamente como activo. Al solicitarlo, selecciona el plazo (máximo 60 días); cliente y administradores reciben una notificación persistente. Para devolver el ejemplar debe entregarlo a la biblioteca; el administrador confirma la devolución en el sistema.



## Librerías del frontend

- **React Hook Form** registra y valida formularios de inicio de sesión, libros y préstamos.
- **Lucide React** aporta iconos SVG accesibles y consistentes.
- **React Hot Toast** presenta confirmaciones y errores sin interrumpir la navegación.

Las reglas de negocio críticas también se verifican en PHP; la validación visual del formulario no reemplaza al backend.






