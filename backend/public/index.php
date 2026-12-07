<?php
declare(strict_types=1);

/**
 * Punto de entrada de la API REST.
 * Para desarrollo local se permite el origen de Vite; ajustar en producción.
 */
// Usa primero la carpeta temporal del PHP en ejecución; el proyecto puede estar en una unidad no escribible.
$sessionCandidates = [
    rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'roy_ordonez_sessions',
    __DIR__ . '/../storage/sessions',
];
$sessionPath = null;
foreach ($sessionCandidates as $candidate) {
    if (!is_dir($candidate) && !@mkdir($candidate, 0700, true) && !is_dir($candidate)) continue;
    if (is_writable($candidate)) { $sessionPath = $candidate; break; }
}
if ($sessionPath === null) {
    error_log('No se encontró una carpeta escribible para las sesiones PHP.');
    http_response_code(500);
    exit('No se pudo preparar el almacenamiento de sesión.');
}
session_save_path($sessionPath);
session_name('roy_ordonez_session');
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'domain' => '',
    'secure' => false, 'httponly' => true, 'samesite' => 'Lax'
]);
session_start();

$allowedOrigins = ['http://localhost:5173', 'http://localhost:5174'];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowedOrigins, true)) header('Access-Control-Allow-Origin: ' . $origin);
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../src/Support/Response.php';
require_once __DIR__ . '/../src/Support/Request.php';
require_once __DIR__ . '/../src/Config/database.php';
require_once __DIR__ . '/../src/Middleware/Auth.php';
require_once __DIR__ . '/../src/Repositories/LoanRepository.php';
require_once __DIR__ . '/../src/Controllers/AuthController.php';
require_once __DIR__ . '/../src/Controllers/LoanController.php';

try {
    $db = Database::connect();
    $auth = new AuthController($db);
    $loans = new LoanController(new LoanRepository($db));
    $method = Request::method();
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $path = preg_replace('#^/api#', '', $path);

    if ($method === 'POST' && $path === '/login') $auth->login(Request::body());
    if ($method === 'POST' && $path === '/logout') $auth->logout();
    if ($method === 'GET' && $path === '/me') Response::json(['user' => Auth::user()]);
    if ($method === 'GET' && $path === '/copies') $loans->search();
    if ($method === 'GET' && $path === '/members') $loans->members();
    if ($method === 'POST' && $path === '/books') $loans->createBook(Request::body());
    if ($method === 'DELETE' && preg_match('#^/books/(\d+)$#', $path, $m)) $loans->deleteBook((int)$m[1]);
    if ($method === 'GET' && $path === '/loans/active') $loans->active();
    if ($method === 'GET' && $path === '/loans/history') $loans->history();
    if ($method === 'GET' && $path === '/notifications') $loans->notifications();
    if ($method === 'POST' && $path === '/notifications/read') $loans->markNotificationsRead();
    if ($method === 'POST' && $path === '/loans') $loans->create(Request::body());
    if ($method === 'POST' && preg_match('#^/loans/(\d+)/return$#', $path, $m)) $loans->return((int)$m[1]);

    Response::json(['error' => 'Ruta no encontrada.'], 404);
} catch (Throwable $e) {
    error_log((string)$e);
    Response::json(['error' => 'Error interno del servidor. Revise el registro de PHP.'], 500);
}




