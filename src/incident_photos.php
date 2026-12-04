<?php
declare(strict_types=1);

/**
 * Shared PostgreSQL photo storage and URL helpers for Malitbog MDRRMO incident images.
 */
if (!function_exists('ensureIncidentPhotosTable')) {
    function ensureIncidentPhotosTable(PDO $pdo): void
    {
        $pdo->exec('
            CREATE TABLE IF NOT EXISTS public.incident_photos (
                incident_id INTEGER PRIMARY KEY REFERENCES public.emergency_incidents(incident_id) ON DELETE CASCADE,
                mime_type VARCHAR(64) NOT NULL,
                file_name VARCHAR(255) NULL,
                size_bytes INTEGER NOT NULL,
                image_data BYTEA NOT NULL,
                uploaded_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ');
    }
}

if (!function_exists('incidentPhotosTableExists')) {
    function incidentPhotosTableExists(PDO $pdo): bool
    {
        $res = $pdo->query("SELECT to_regclass('public.incident_photos') IS NOT NULL");
        return $res !== false && (bool) $res->fetchColumn();
    }
}

if (!function_exists('buildPublicBaseUrl')) {
    function buildPublicBaseUrl(): string
    {
        $proto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';
        if ($proto !== '') {
            $proto = strtolower(trim(explode(',', (string) $proto)[0]));
        } else {
            $proto = 'https';
        }

        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') {
            return 'https://mdrrmo-api-2-9hez.onrender.com';
        }

        return $proto . '://' . $host;
    }
}
