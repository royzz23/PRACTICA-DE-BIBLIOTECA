# Pruebas manuales y evidencias

Importa los SQL, ejecuta `backend/scripts/seed_users.php` y usa la interfaz en `http://localhost:5173`. La preparación crea dos socios ficticios, deja `LIB-001` disponible y crea un préstamo vigente de ejemplo con devolución pendiente usando `LIB-003`.

| ID | Perfil | Acción | Resultado esperado |
|---|---|---|---|
| P01 | Administrador | Busca `LIB-001`. | La copia figura disponible. |
| P02 | Administrador | Registra `LIB-001` a `SOC-001` con fecha futura. | Se crea el préstamo; la copia cambia a `prestado`. |
| P03 | Administrador | Intenta registrar otra vez `LIB-001` a `SOC-002` sin devolverlo. | La API responde `409`; no aparece un segundo préstamo activo. |
| P04 | Administrador | Registra la devolución del préstamo P02. | La copia vuelve a disponible y la fecha de devolución queda registrada. |
| P05 | Administrador | Vuelve a prestar `LIB-001` después de devolverlo. | Se crea un préstamo nuevo; el anterior sigue visible en el historial. |
| P06 | Cliente | Inicia sesión y abre Mis préstamos. | Solo aparecen sus propios préstamos activos y sus vencimientos. |
| P07 | Cliente | Solicita una copia disponible y elige 10 días. | Se crea para su propia cuenta con vencimiento en 10 días y aparecen notificaciones para el cliente y los administradores. |
| P08 | Administrador | Agrega un libro con código, título, autor y dos copias. | El catálogo muestra dos copias con código generado. |
| P09 | Administrador | Elimina un libro que no ha tenido préstamos. | Se borran el libro y sus ejemplares. |
| P10 | Administrador | Intenta eliminar un libro con historial. | Responde `409`; se conservan catálogo e historial. |
| P11 | Cliente | Intenta `POST /api/books` o `GET /api/loans/history`. | PHP rechaza la operación con `403`. |
| P12 | Cualquier perfil autorizado | Envía vencimiento igual o anterior a hoy al endpoint de préstamo. | PHP rechaza la solicitud; no cambia la copia ni crea préstamo. |
| P13 | Cliente | Envía un plazo de 0 o mayor de 60 días. | PHP responde `422`; no cambia la copia ni crea préstamo. |

## Evidencia para la entrega

Adjunta capturas auténticas de: (1) catálogo con `LIB-001` disponible, (2) préstamo de P02 exitoso, (3) rechazo de P03, (4) devolución y disponibilidad restaurada, (5) historial que conserva P02 tras P05, y (6) vista del cliente con sus propios préstamos. No uses capturas simuladas.

Para capturar un rechazo de permisos, inicia sesión como cliente y usa las herramientas de red del navegador o un cliente HTTP contra `POST /api/books`; la respuesta esperada es `403`. Registra la operación y la respuesta en la evidencia.
