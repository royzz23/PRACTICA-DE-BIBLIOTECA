<?php
declare(strict_types=1);

final class Auth
{
    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function requireLogin(): array
    {
        $user = self::user();
        if (!$user) {
            Response::json(['error' => 'Debe iniciar sesión.'], 401);
        }
        return $user;
    }

    public static function requireRole(string ...$roles): array
    {
        $user = self::requireLogin();
        if (!in_array($user['rol'], $roles, true)) {
            Response::json(['error' => 'No tiene permisos para realizar esta operación.'], 403);
        }
        return $user;
    }
}
