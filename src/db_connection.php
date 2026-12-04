<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

/**
 * Compatibility entry point & shared API helpers.
 */
if (!function_exists('db_connect')) {
    function db_connect(): PDO
    {
        return getDatabaseConnection();
    }
}

if (!function_exists('ensureIncidentsSchema')) {
    function ensureIncidentsSchema(PDO $pdo): void
    {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS incidents (
                id SERIAL PRIMARY KEY,
                emergency_type VARCHAR(64) NOT NULL,
                description TEXT NOT NULL,
                persons_affected INTEGER NOT NULL DEFAULT 1,
                latitude DOUBLE PRECISION NOT NULL,
                longitude DOUBLE PRECISION NOT NULL,
                gps_accuracy DOUBLE PRECISION NULL,
                photo_path TEXT NULL,
                status VARCHAR(32) NOT NULL DEFAULT 'reported',
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
            )
        ");
    }
}

if (!function_exists('applyApiHeaders')) {
    function applyApiHeaders(string $allowedMethods = 'GET, POST, OPTIONS'): void
    {
        $allowedOrigin = getenv('ALLOWED_ORIGIN') ?: '*';
        header('Content-Type: application/json; charset=utf-8');
        header('Access-Control-Allow-Origin: ' . $allowedOrigin);
        header('Access-Control-Allow-Methods: ' . $allowedMethods);
        header('Access-Control-Allow-Headers: Content-Type, Authorization');
        header('Access-Control-Max-Age: 86400');
    }
}
