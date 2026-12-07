# Documentación técnica y funcional

## 1. Propósito y alcance

El sistema administra el préstamo de ejemplares físicos de una biblioteca. Mantiene catálogo, clientes, usuarios autenticados, estado de cada copia, préstamos y movimientos. El administrador administra operaciones; el cliente consulta sus propios préstamos activos.

Esta entrega toma como referencia los requisitos descritos en el proyecto base disponible. Antes de entregar, coteja esta lista con el PDF original del curso para detectar reglas adicionales del docente.

### Fuera del alcance actual

No incluye multas, reservas, renovaciones, notificaciones ni exportación de reportes. No se deben presentar como funciones implementadas.

## 2. Requisitos funcionales

| ID | Requisito | Implementación principal |
|---|---|---|
| RF1 | Buscar por título o código y consultar el estado de los ejemplares. | `GET /api/copies?q=...`; `LoanRepository::searchCopies`. |
| RF2 | El administrador registra socio, ejemplar y vencimiento; el cliente solicita una copia disponible y elige un plazo de 1 a 60 días. | `POST /api/loans`; `LoanRepository::createLoan`. |
| RF3 | Registrar devolución y volver a poner el ejemplar disponible. | `POST /api/loans/{id}/return`; `LoanRepository::returnLoan`. |
| RF4 | Consultar préstamos activos y vencimientos; el cliente solo consulta los propios. | `GET /api/loans/active`; filtro de cliente en controlador/repositorio. |
| RF5 | Consultar historial conservado de préstamos y devoluciones. | `GET /api/loans/history`; rol administrador. |
| RF6 | Iniciar y cerrar sesión con roles diferenciados. | `POST /api/login`, `POST /api/logout`, `GET /api/me`. |

## 3. Requisitos no funcionales y reglas

- **RNF1 - Integridad:** préstamo y devolución son transacciones. Si cualquier paso falla, se revierte la operación completa.
- **RNF2 - Autorización y validación:** se validan datos y permisos del lado servidor. Ocultar botones en React no sustituye la comprobación PHP.
- **RNF3 - Persistencia:** MySQL/InnoDB mantiene claves foráneas y datos ficticios para demostración.
- Un ejemplar solo puede estar asociado a un préstamo activo. El código bloquea su fila con `SELECT ... FOR UPDATE` antes de crearlo.
- La fecha de vencimiento debe ser posterior a la fecha de entrega.
- Una devolución cambia el préstamo a `devuelto`, conserva sus fechas y añade un movimiento.
- Un cliente solo recibe sus préstamos activos, determinado por su sesión; no se acepta un identificador de cliente desde el navegador para esa consulta.
- Las contraseñas se verifican con `password_verify()` y el script demo usa `password_hash()`.

## 4. Actores y permisos

| Acción | Sin sesión | Cliente | Administrador |
|---|---:|---:|---:|
| Iniciar/cerrar sesión | Sí | Sí | Sí |
| Buscar ejemplares | No | Sí | Sí |
| Consultar préstamos activos | No | Solo los suyos | Todos |
| Registrar préstamo | No | No | Sí |
| Registrar devolución | No | No | Sí |
| Consultar clientes e historial | No | No | Sí |

## 5. Casos de uso

```mermaid
flowchart LR
    cliente[Cliente]
    biblio[Administrador]
    sistema((Sistema de préstamos))
    cliente -->|Inicia sesión| sistema
    cliente -->|Busca título y disponibilidad| sistema
    cliente -->|Consulta sus préstamos activos| sistema
    biblio -->|Inicia sesión| sistema
    biblio -->|Busca ejemplares| sistema
    biblio -->|Registra préstamo| sistema
    biblio -->|Registra devolución| sistema
    biblio -->|Consulta historial y clientes| sistema
```

## 6. Arquitectura

```mermaid
flowchart TB
    navegador[ navegador web ] -->|React / HTTP JSON| vite[Frontend React + Vite]
    vite -->|fetch + cookie de sesión| api[API REST PHP]
    api --> router[public/index.php<br/>enrutamiento]
    router --> auth[Auth.php<br/>sesión y rol]
    router --> controller[Controllers<br/>validación y respuesta]
    controller --> repository[LoanRepository<br/>consultas y transacciones]
    repository -->|PDO preparado| mysql[(MySQL / InnoDB)]
```

### Responsabilidad por capa

- `frontend/src/App.jsx`: vistas, formularios y estado de pantalla.
- `frontend/src/api.js`: solicitudes HTTP, cookies y manejo de errores.
- `backend/public/index.php`: sesión, CORS de desarrollo, carga de clases y rutas.
- `backend/src/Controllers`: valida entradas, exige roles y devuelve respuestas HTTP.
- `backend/src/Middleware/Auth.php`: obtiene el usuario autenticado y comprueba permisos.
- `backend/src/Repositories/LoanRepository.php`: consultas SQL y reglas de persistencia transaccional.
- `backend/src/Config/database.php`: conexión PDO y credenciales por variables de entorno.
- `backend/src/Support`: lectura de JSON y respuestas JSON uniformes.

## 7. Modelo entidad-relación

```mermaid
erDiagram
    SOCIOS ||--o{ USUARIOS : autentica
    SOCIOS ||--o{ PRESTAMOS : recibe
    LIBROS ||--|{ EJEMPLARES : contiene
    EJEMPLARES ||--o{ PRESTAMOS : se_asigna
    USUARIOS ||--o{ PRESTAMOS : registra
    PRESTAMOS ||--o{ MOVIMIENTOS : genera
    USUARIOS ||--o{ MOVIMIENTOS : realiza

    SOCIOS {
      bigint id PK
      varchar codigo UK
      varchar nombres
      varchar apellidos
      varchar correo UK
      boolean activo
    }
    USUARIOS {
      bigint id PK
      bigint socio_id FK
      varchar nombre
      varchar correo UK
      varchar password_hash
      enum rol
      boolean activo
    }
    LIBROS {
      bigint id PK
      varchar codigo UK
      varchar titulo
      varchar autor
      varchar editorial
      smallint anio
    }
    EJEMPLARES {
      bigint id PK
      bigint libro_id FK
      varchar codigo UK
      enum estado
    }
    PRESTAMOS {
      bigint id PK
      bigint socio_id FK
      bigint ejemplar_id FK
      date fecha_entrega
      date fecha_vencimiento
      date fecha_devolucion
      enum estado
      bigint registrado_por FK
    }
    MOVIMIENTOS {
      bigint id PK
      bigint prestamo_id FK
      bigint usuario_id FK
      enum tipo
      varchar detalle
      timestamp fecha
    }
```

### Diccionario resumido

| Tabla | Propósito | Relaciones importantes |
|---|---|---|
| `socios` | Personas habilitadas para recibir libros. | Referenciada por `usuarios` y `prestamos`. |
| `usuarios` | Cuentas de acceso, hash y rol. Un cliente puede tener cuenta asociada. | `socio_id` nullable; referencia quién registra operaciones. |
| `libros` | Datos bibliográficos del título. | Un libro puede tener varios ejemplares. |
| `ejemplares` | Copias físicas y su disponibilidad. | Cada copia pertenece a un libro. |
| `prestamos` | Entrega, vencimiento, devolución y estado. | Relaciona cliente, ejemplar y administrador que lo registró. |
| `movimientos` | Auditoría de préstamo y devolución. | Cada evento apunta a préstamo y usuario. |

La unicidad del préstamo activo se impone mediante la transacción y el estado del ejemplar en la implementación PHP. El esquema no define una restricción única condicional por `estado`; no se debe eliminar el bloqueo y la validación de la aplicación.

## 8. Diagramas de actividad

### Registrar préstamo

```mermaid
sequenceDiagram
    actor B as Administrador
    participant UI as React
    participant API as PHP API
    participant DB as MySQL
    B->>UI: Selecciona cliente, ejemplar y vencimiento
    UI->>API: POST /api/loans
    API->>API: Comprueba sesión, rol y formato
    API->>DB: BEGIN + bloquear ejemplar FOR UPDATE
    DB-->>API: Estado actual de la copia
    API->>API: Comprueba disponibilidad y fecha futura
    API->>DB: INSERT préstamo + UPDATE ejemplar + INSERT movimiento
    API->>DB: COMMIT
    API-->>UI: 201 préstamo registrado
    UI-->>B: Actualiza catálogo y préstamos
```

Si la copia ya está prestada o la fecha no es válida, el backend revierte la transacción y responde con error; no deja cambios parciales.

### Registrar devolución

```mermaid
sequenceDiagram
    actor B as Administrador
    participant UI as React
    participant API as PHP API
    participant DB as MySQL
    B->>UI: Pulsa Registrar devolución
    UI->>API: POST /api/loans/{id}/return
    API->>API: Comprueba sesión y rol administrador
    API->>DB: BEGIN + bloquear préstamo FOR UPDATE
    DB-->>API: Estado y ejemplar del préstamo
    API->>API: Comprueba que siga activo
    API->>DB: Marcar devuelto + liberar ejemplar + insertar movimiento
    API->>DB: COMMIT
    API-->>UI: Confirmación
    UI-->>B: Refresca préstamos activos e historial
```

## 9. Contrato de API

Todas las respuestas usan JSON. Las rutas requieren sesión salvo inicio de sesión.

| Método | Ruta | Rol | Entrada | Respuesta esperada |
|---|---|---|---|---|
| POST | `/api/login` | Público | `{ "correo": "...", "password": "..." }` | `200` y usuario sin hash; `401` credenciales incorrectas. |
| POST | `/api/logout` | Sesión | `{}` | `200` sesión cerrada. |
| GET | `/api/me` | Público | — | `200` usuario actual o `null`. |
| GET | `/api/copies?q=texto` | Sesión | término opcional | `200` lista de ejemplares. |
| GET | `/api/members` | Administrador | — | `200` socios activos. |
| GET | `/api/loans/active` | Sesión | — | `200` cliente: los propios; administrador: todos. |
| GET | `/api/loans/history` | Administrador | — | `200` historial. |
| POST | `/api/loans` | Cliente | `{ "ejemplar_id": 1, "dias": 14 }` | `201`; identidad tomada de la sesión, vencimiento calculado por el servidor y notificaciones para cliente y administradores. |
| GET | `/api/notifications` | Sesión | — | `200`; avisos propios y contador de pendientes. |
| POST | `/api/notifications/read` | Sesión | `{}` | `200`; marca como leídas las notificaciones propias. |
| POST | `/api/loans` | Administrador | `socio_id`, `ejemplar_id`, `fecha_vencimiento` | `201`; `409` regla de negocio; `422` entrada inválida. |
| POST | `/api/books` | Administrador | `codigo`, `titulo`, `autor`, `copias` | `201`; libro y copias creados. |
| DELETE | `/api/books/{id}` | Administrador | — | `200`; `409` si hay historial. |
| POST | `/api/loans/{id}/return` | Administrador | `{}` | `200`; `409` si no existe o ya fue devuelto. |

Códigos comunes: `401` sesión requerida, `403` rol no permitido, `404` ruta inexistente, `409` conflicto de negocio, `422` validación, `500` error inesperado. No se devuelve el detalle SQL al cliente.

## 10. Flujo principal

1. Usuario se autentica; PHP regenera el identificador de sesión.
2. React obtiene el usuario de `/me` y carga catálogo y préstamos disponibles para su rol.
3. Administrador busca una copia, selecciona cliente y fecha futura.
4. PHP verifica campos y permisos; MySQL procesa préstamo, ejemplar y auditoría en una sola transacción.
5. Al recibir la copia, el administrador registra devolución; se conserva el préstamo y se libera el ejemplar dentro de otra transacción.
6. El cliente puede consultar sus préstamos vigentes; el servidor determina su identidad desde la sesión.

## 11. Validaciones y errores

- Correo validado en el login; credenciales inválidas devuelven mensaje genérico.
- IDs de cliente y ejemplar deben ser enteros válidos.
- La fecha debe ajustarse al formato `Y-m-d` y ser posterior a hoy.
- El cliente debe existir y estar activo.
- La copia debe existir y estar disponible.
- La devolución solo se aplica una vez a un préstamo activo.
- La autorización se comprueba en cada controlador del backend.
- `PDO::ERRMODE_EXCEPTION` y transacciones permiten revertir errores de base de datos.

## 12. Guía de sustentación

1. Explica el problema: conocer qué copia está disponible y conservar el historial.
2. Presenta los actores y diferencia los permisos de cliente y administrador.
3. Recorre el diagrama ER: libro tiene copias; préstamo conecta cliente, ejemplar y quien lo registró; movimientos guardan auditoría.
4. Demuestra búsqueda, préstamo, intento duplicado, devolución, historial y consulta como cliente.
5. Explica `beginTransaction`, `SELECT ... FOR UPDATE`, `commit` y `rollBack` para justificar que dos solicitudes no asignen la misma copia.
6. Muestra la verificación de rol en el servidor y las consultas preparadas PDO.
7. Indica límites: sin multas, reservas ni despliegue productivo.

## 13. Evidencias

Usa los casos de [`PRUEBAS.md`](PRUEBAS.md). Las capturas deben obtenerse al ejecutar el sistema real; no simules resultados. Guarda las imágenes junto con la entrega solo después de ejecutar los casos localmente.

## 14. Bases de datos de Roy Ordoñez

- Archivo `database/roy_ordonez_principal.sql`: crea `biblioteca_roy_ordonez`, que usa la aplicación.
- Archivo `database/roy_ordonez_respaldo.sql`: crea `biblioteca_roy_ordonez_respaldo`, con el mismo diseño y datos de demostración iniciales.
- La conexión PHP apunta por defecto a `biblioteca_roy_ordonez`. Para una recuperación temporal, cambia `DB_NAME` a `biblioteca_roy_ordonez_respaldo`.
- La base secundaria queda independiente; no replica automáticamente cambios. Para respaldarla con datos recientes, exporta la principal en phpMyAdmin e importa el archivo en la secundaria. Para recuperar, importa el respaldo en la principal. No sobrescribas una base con información que quieras conservar.

Los nombres de archivo usan `roy_ordonez` sin tilde para facilitar su uso en Windows y MySQL; la documentación muestra el nombre con tilde.

## 14. Perfiles ampliados

### Administrador

Puede agregar libros con código, título, autor y cantidad de copias. El sistema genera códigos de ejemplar a partir del código del libro. Puede eliminar libros únicamente si nunca tuvieron préstamos asociados; la regla protege la integridad del historial. Consulta todos los préstamos activos y cerrados y registra la devolución física del libro.

### Cliente

Puede iniciar sesión, explorar y buscar el catálogo, ver cuántas copias están disponibles, solicitar una copia disponible y consultar sus préstamos activos. La API obtiene su `socio_id` de la sesión y recibe el plazo elegido (1 a 60 días); calcula la fecha de vencimiento y notifica al cliente y a los administradores.

### Rutas adicionales

- `POST /api/books` (admin): `{ "codigo": "ROY-100", "titulo": "Título", "autor": "Autor", "copias": 2 }`.
- `DELETE /api/books/{id}` (admin): elimina libro y copias si no hay préstamos históricos; en caso contrario responde `409`.
- `POST /api/loans` (cliente): `{ "ejemplar_id": 1, "dias": 14 }`; el préstamo se registra para la cuenta autenticada y el servidor calcula la fecha de vencimiento.

La importación de los SQL incluye una migración de roles para bases previas: convierte `bibliotecario` a `admin` y `socio` a `cliente` antes de dejar únicamente los dos roles nuevos.





## 15. Librerías React incorporadas

- `react-hook-form` administra valores, estados y validación del login, alta de libro y alta de préstamo; la documentación oficial presenta su integración con formularios HTML estándar ([Get Started](https://react-hook-form.com/get-started)).
- `lucide-react` ofrece iconos como componentes React SVG con importación individual ([Guía oficial](https://lucide.dev/guide/react/getting-started)).
- `react-hot-toast` muestra respuestas de éxito y error como notificaciones no bloqueantes ([Documentación](https://react-hot-toast.com/docs)).

La aplicación prepara datos de práctica al ejecutar `seed_users.php`: dos socios, `LIB-001` disponible, y un préstamo activo de ejemplo para `LIB-003` con devolución pendiente. El historial se conserva cuando se registra una devolución.


## 16. Respaldo y restauración entre las dos bases

El SQL inicial crea dos bases con la misma estructura. `biblioteca_roy_ordonez` es la principal y `biblioteca_roy_ordonez_respaldo` es el destino de la copia.

Desde PowerShell, con MySQL encendido:

```powershell
cd C:\xampp\htdocs\prestamos-biblioteca\backend
C:\xampp\php\php.exe scripts\backup_restore.php backup
```

El comando vacía las tablas del respaldo en orden seguro y copia los datos de la base principal, incluyendo socios, usuarios, libros, ejemplares, préstamos y movimientos. Para recuperar la aplicación desde el respaldo:

```powershell
C:\xampp\php\php.exe scripts\backup_restore.php restore
```

La restauración pide escribir `RESTAURAR` antes de reemplazar los datos principales. Si se cancela, no modifica ninguna base. Ambos comandos usan PDO y las variables `DB_HOST`, `DB_PORT`, `DB_USER` y `DB_PASS`; la conexión principal de la app también acepta `DB_NAME`.
