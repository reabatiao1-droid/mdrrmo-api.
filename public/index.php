<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/db_connection.php';

applyApiHeaders('GET, OPTIONS');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

echo json_encode([
    'success' => true,
    'message' => 'Malitbog MDRRMO API is running.',
]);
