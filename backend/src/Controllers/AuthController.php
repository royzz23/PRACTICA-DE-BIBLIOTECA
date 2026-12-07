<?php
declare(strict_types=1);

final class AuthController
{
    public function __construct(private PDO $db) {}

    public function login(array $data): never
    {
        $email = filter_var(trim((string)($data['correo'] ?? '')), FILTER_VALIDATE_EMAIL);
        $password = (string)($data['password'] ?? '');
        if (!$email || $password === '') Response::json(['error' => 'Ingrese un correo y contraseña válidos.'], 422);

        $stmt = $this->db->prepare("SELECT u.id,u.nombre,u.correo,u.password_hash,u.rol,u.socio_id
            FROM usuarios u WHERE u.correo=:correo AND u.activo=1");
        $stmt->execute(['correo' => $email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            Response::json(['error' => 'Credenciales incorrectas.'], 401);
        }

        session_regenerate_id(true);
        unset($user['password_hash']);
        $_SESSION['user'] = $user;
        Response::json(['user' => $user]);
    }

    public function logout(): never
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        Response::json(['message' => 'Sesión cerrada.']);
    }
}
