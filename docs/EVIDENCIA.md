# Evidencia de pruebas de aceptación

Entorno: API local aislada en localhost:8001/api, conectada a biblioteca_roy_ordonez_respaldo. La base principal no se modificó en esta secuencia.

| Caso | Operación | Resultado observado |
|---|---|---|
| Préstamo exitoso | Administrador registra LIB-001 para SOC-001 con vencimiento 2026-12-20. | HTTP 201; préstamo #2. |
| Rechazo duplicado | Se intenta prestar LIB-001 a SOC-002 mientras el primer préstamo sigue activo. | HTTP 409; el sistema impide duplicar el préstamo activo. |
| Devolución | Administrador devuelve el préstamo #2. | HTTP 200; la copia vuelve a estar disponible. |
| Représtamo | Se vuelve a prestar LIB-001 tras la devolución. | HTTP 201; préstamo #3, manteniendo visible el anterior. |
| Agregar y borrar libro | Admin agrega un libro temporal sin historial y lo elimina. | HTTP 201 al agregar; HTTP 200 al eliminar. |
| Control de permisos | Cliente intenta agregar un libro. | HTTP 403; acceso administrativo denegado. |
| Préstamo de cliente | Cliente solicita LIB-001 enviando un socio_id distinto. | HTTP 201; el backend usa el socio de la sesión. |
| Estado final | Admin registra la devolución del cliente. | LIB-001 queda disponible. |

El script de pruebas usó la base de respaldo para no tocar el préstamo activo que ya existía en la base principal.

## Solicitud con plazo y notificaciones (Laragon)

Verificación realizada contra la API local en `127.0.0.1:8000` con las cuentas demo. El cliente solicitó `LIB-001` por 10 días; el registro quedó asociado a su sesión y el servidor calculó el vencimiento.

| Comprobación | Resultado observado |
|---|---|
| Solicitud del cliente | HTTP `201`, préstamo `#2`, vencimiento `2026-12-17`. |
| Notificación del cliente | `Solicitud registrada`. |
| Notificación de administración | `Nueva solicitud de préstamo`. |
| Solicitud duplicada de la misma copia | HTTP `409`; no se crea otro préstamo activo. |
| Devolución administrativa para restaurar los datos demo | HTTP `200`; `LIB-001` volvió a `disponible`. |

Estos resultados son respuestas observadas de la API; no se adjunta una captura de pantalla del navegador en esta entrega.