<?php

declare(strict_types=1);

namespace CMS\Application\Handler\Log;

use mysqli;
use RuntimeException;

final class LogGetHandler
{
    private mysqli $db;

    public function __construct(mysqli $db)
    {
        $this->db = $db;
    }

    /**
     * Ruft Protokolldaten ab und bereitet sie für Twig auf.
     */
    public function handle(array $config = []): array
    {
        $table = $config['table'] ?? 'login_log';
        $limit = (int) ($config['limit'] ?? 50);
        $limit = max(1, min($limit, 500));

        $allowedTables = [
            'login_log',
            'besucher',
            'event_log',
            'navigation_log'
        ];

        if (!in_array($table, $allowedTables, true)) {
            throw new RuntimeException(
                'Ungültige Protokoll-Datenquelle: ' . $table
            );
        }

        $sql = "SELECT * FROM `{$table}` ORDER BY created_at DESC LIMIT ?";

        $stmt = $this->db->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException($this->db->error);
        }

        $stmt->bind_param('i', $limit);
        $stmt->execute();

        $result = $stmt->get_result();
        $logs = $result->fetch_all(MYSQLI_ASSOC);

        $stmt->close();

        return [
            'logs' => $logs,
            'log_table' => $table,
            'log_count' => count($logs),
            'log_limit' => $limit
        ];
    }
}
