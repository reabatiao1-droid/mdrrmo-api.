<?php
declare(strict_types=1);

/**
 * MDRRMO Response Emergency System
 * PostgreSQL connection helper.
 *
 * Requires DATABASE_URL (or PGHOST/PGDATABASE/PGUSER/PGPASSWORD) in Render env.
 */

if (!function_exists('getDatabaseConnection')) {
    function getDatabaseConnection(): PDO
    {
        static $pdo = null;

        if ($pdo instanceof PDO) {
            return $pdo;
        }

        $databaseUrl = getenv('DATABASE_URL')
            ?: ($_ENV['DATABASE_URL'] ?? ($_SERVER['DATABASE_URL'] ?? ''));

        if ($databaseUrl) {
            $db = parse_url((string) $databaseUrl);

            if (
                $db === false ||
                empty($db['host']) ||
                empty($db['user']) ||
                !isset($db['pass']) ||
                empty($db['path']) ||
                $db['path'] === '/'
            ) {
                error_log('MDRRMO: Invalid DATABASE_URL.');
                throw new RuntimeException('Database configuration is invalid.');
            }

            $host = $db['host'];
            $port = (int) ($db['port'] ?? 5432);
            $username = rawurldecode($db['user']);
            $password = rawurldecode($db['pass']);
            $database = rawurldecode(ltrim($db['path'], '/'));

            $query = [];
            parse_str($db['query'] ?? '', $query);
            $explicitSsl = $query['sslmode'] ?? (getenv('PGSSLMODE') ?: null);
        } else {
            $host = getenv('PGHOST') ?: ($_ENV['PGHOST'] ?? ($_SERVER['PGHOST'] ?? ''));
            $port = (int) (getenv('PGPORT') ?: ($_ENV['PGPORT'] ?? 5432));
            $username = getenv('PGUSER') ?: ($_ENV['PGUSER'] ?? '');
            $password = getenv('PGPASSWORD') ?: ($_ENV['PGPASSWORD'] ?? '');
            $database = getenv('PGDATABASE') ?: ($_ENV['PGDATABASE'] ?? '');
            $explicitSsl = getenv('PGSSLMODE') ?: null;

            if ($host === '' || $username === '' || $database === '') {
                error_log('MDRRMO: DATABASE_URL is not configured.');
                throw new RuntimeException('Database configuration is unavailable (DATABASE_URL missing).');
            }
        }

        $sslCandidates = $explicitSsl ? [$explicitSsl] : ['require', 'prefer', 'disable'];
        $lastException = null;

        foreach ($sslCandidates as $sslmode) {
            $dsn = sprintf(
                'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
                $host,
                $port,
                $database,
                $sslmode
            );

            try {
                $pdo = new PDO($dsn, $username, $password, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_TIMEOUT => 10,
                ]);

                return $pdo;
            } catch (PDOException $e) {
                $lastException = $e;
                if ($explicitSsl || stripos($e->getMessage(), 'SSL') === false) {
                    break;
                }
            }
        }

        $safeMsg = $lastException ? $lastException->getMessage() : 'unknown';
        error_log('MDRRMO PostgreSQL connection failed: ' . $safeMsg);
        throw new RuntimeException('Database connection failed: ' . $safeMsg, 0, $lastException);
    }
}
