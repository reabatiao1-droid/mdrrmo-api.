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

if (!function_exists('ensureEmergencyIncidentsTable')) {
    function ensureEmergencyIncidentsTable(PDO $pdo): void
    {
        $exists = (bool) $pdo
            ->query("SELECT to_regclass('public.emergency_incidents') IS NOT NULL")
            ->fetchColumn();

        if (!$exists) {
            try {
                $pdo->exec('CREATE EXTENSION IF NOT EXISTS postgis');
            } catch (Throwable $_) {
                // PostGIS may not be enabled/permitted on managed instances; fall back cleanly.
            }

            $hasPostgis = (bool) $pdo
                ->query("SELECT EXISTS (SELECT 1 FROM pg_extension WHERE extname = 'postgis')")
                ->fetchColumn();

            $geomDef = $hasPostgis ? ",\n                geom geometry(Point, 4326) NULL" : '';

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS public.emergency_incidents (
                    incident_id SERIAL PRIMARY KEY,
                    emergency_type VARCHAR(64) NOT NULL,
                    latitude DOUBLE PRECISION NOT NULL,
                    longitude DOUBLE PRECISION NOT NULL,
                    gps_accuracy DOUBLE PRECISION NULL{$geomDef},
                    description TEXT NOT NULL,
                    persons_affected INTEGER NOT NULL DEFAULT 1,
                    status VARCHAR(32) NOT NULL DEFAULT 'reported',
                    reported_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
                )
            ");
        }

        if (function_exists('ensureIncidentPhotosTable')) {
            ensureIncidentPhotosTable($pdo);
        }
    }
}

if (!function_exists('emergencyIncidentsHasGeomColumn')) {
    function emergencyIncidentsHasGeomColumn(PDO $pdo): bool
    {
        $stmt = $pdo->query("
            SELECT EXISTS (
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'emergency_incidents'
                  AND column_name = 'geom'
            )
        ");

        return $stmt !== false && (bool) $stmt->fetchColumn();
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
