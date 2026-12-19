<?php

declare(strict_types=1);

namespace CMS\Application\Handler\Log;

use mysqli;
use RuntimeException;

final class LogGetHandler
{
    private const PERIODS = [
        '10d'  => '10 Tage',
        '30d'  => '30 Tage',
        '3m'   => '3 Monate',
        '6m'   => '6 Monate',
        '1y'   => '1 Jahr',
        'all'  => 'Alle',
    ];

    public static function loadContentByLanguage(
        mysqli $db,
        ?string $uuid,
        string $language
    ): array {

        $period = $_GET['log_period'] ?? '10d';

        if (!isset(self::PERIODS[$period])) {
            $period = '10d';
        }

        $type = $_GET['log_type'] ?? 'all';

        if (!in_array($type, ['all', 'mensch', 'bot', 'unbekannt'], true)) {
            $type = 'all';
        }

        $page = 1;
        $offset = 0;

        $startDate = null;

        switch ($period) {
            case '10d':
                $startDate = date('Y-m-d 00:00:00', strtotime('-9 days'));
                break;

            case '30d':
                $startDate = date('Y-m-d 00:00:00', strtotime('-29 days'));
                break;

            case '3m':
                $startDate = date('Y-m-d 00:00:00', strtotime('-3 months'));
                break;

            case '6m':
                $startDate = date('Y-m-d 00:00:00', strtotime('-6 months'));
                break;

            case '1y':
                $startDate = date('Y-m-d 00:00:00', strtotime('-1 year'));
                break;
        }

        $where = [];
        $params = [];
        $types = '';

        if ($startDate !== null) {
            $where[] = 'besucherdatum >= ?';
            $params[] = $startDate;
            $types .= 's';
        }

        if ($type !== 'all') {
            $where[] = 'besuchertyp = ?';
            $params[] = $type;
            $types .= 's';
        }

        $whereSql = $where
            ? 'WHERE ' . implode(' AND ', $where)
            : '';

        // Gesamtstatistik des gewählten Zeitraums.

        $statsWhere = $startDate !== null
            ? 'WHERE besucherdatum >= ?'
            : '';

        $statsSql = "
            SELECT
                COUNT(*) AS total,
                SUM(besuchertyp = 'mensch') AS humans,
                SUM(besuchertyp = 'bot') AS bots,
                SUM(besuchertyp = 'unbekannt') AS unknowns
            FROM besucher
            $statsWhere
        ";

        $statsStmt = $db->prepare($statsSql);

        if (!$statsStmt) {
            throw new RuntimeException($db->error);
        }

        if ($startDate !== null) {
            $statsStmt->bind_param('s', $startDate);
        }

        if (!$statsStmt->execute()) {
            throw new RuntimeException($statsStmt->error);
        }

        $stats = $statsStmt->get_result()->fetch_assoc();
        $statsStmt->close();

        $stats = array_map(
            static fn($value): int => (int) ($value ?? 0),
            $stats
        );

        // Besucherentwicklung: täglich oder monatlich.

        $groupFormat = in_array($period, ['10d', '30d'], true)
            ? '%Y-%m-%d'
            : '%Y-%m';

        $chartSql = "
            SELECT
                DATE_FORMAT(besucherdatum, '$groupFormat') AS period,
                SUM(besuchertyp = 'mensch') AS humans,
                SUM(besuchertyp = 'bot') AS bots,
                SUM(besuchertyp = 'unbekannt') AS unknowns
            FROM besucher
            $statsWhere
            GROUP BY period
            ORDER BY period ASC
        ";

        $chartStmt = $db->prepare($chartSql);

        if (!$chartStmt) {
            throw new RuntimeException($db->error);
        }

        if ($startDate !== null) {
            $chartStmt->bind_param('s', $startDate);
        }

        if (!$chartStmt->execute()) {
            throw new RuntimeException($chartStmt->error);
        }

        $chart = $chartStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $chartStmt->close();

        $maxChartValue = 1;

        foreach ($chart as &$row) {
            $row['humans'] = (int) $row['humans'];
            $row['bots'] = (int) $row['bots'];
            $row['unknowns'] = (int) $row['unknowns'];

            $row['total'] =
                $row['humans'] +
                $row['bots'] +
                $row['unknowns'];

            $maxChartValue = max($maxChartValue, $row['total']);

            $row['label'] = $period === '10d' || $period === '30d'
                ? date('d.m.', strtotime($row['period']))
                : date('m/Y', strtotime($row['period'] . '-01'));
        }

        unset($row);

        // Anzahl der gefilterten Protokolleinträge.

        $countSql = "
            SELECT COUNT(*) AS total
            FROM besucher
            $whereSql
        ";

        $countStmt = $db->prepare($countSql);

        if (!$countStmt) {
            throw new RuntimeException($db->error);
        }

        if ($params) {
            $countStmt->bind_param($types, ...$params);
        }

        if (!$countStmt->execute()) {
            throw new RuntimeException($countStmt->error);
        }

        $filteredCount = (int) $countStmt
            ->get_result()
            ->fetch_assoc()['total'];

        $countStmt->close();

        // Alle gefilterten Besucher gemeinsam anzeigen.
        $limit = max(1, $filteredCount);
        $pages = 1;

        // Protokolleinträge.

        $logsSql = "
            SELECT
                id,
                ip_address,
                besucherdatum,
                browser,
                betriebssystem,
                seite,
                besuchertyp,
                bot_name
            FROM besucher
            $whereSql
            ORDER BY besucherdatum DESC
            LIMIT ? OFFSET ?
        ";

        $logsStmt = $db->prepare($logsSql);

        if (!$logsStmt) {
            throw new RuntimeException($db->error);
        }

        $logTypes = $types . 'ii';
        $logParams = array_merge($params, [$limit, $offset]);

        $logsStmt->bind_param($logTypes, ...$logParams);

        if (!$logsStmt->execute()) {
            throw new RuntimeException($logsStmt->error);
        }

        $logs = $logsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $logsStmt->close();

        // Links für Zeitraum und Seitennavigation.

        $buildUrl = static function (
            array $changes
        ): string {

            $query = $_GET;

            foreach ($changes as $key => $value) {
                if ($value === null) {
                    unset($query[$key]);
                } else {
                    $query[$key] = $value;
                }
            }

            $path = parse_url(
                $_SERVER['REQUEST_URI'] ?? '/',
                PHP_URL_PATH
            ) ?: '/';

            return $path . '?' . http_build_query($query);
        };

        $periodLinks = [];

        foreach (self::PERIODS as $key => $label) {
            $periodLinks[] = [
                'key' => $key,
                'label' => $label,
                'active' => $period === $key,
                'url' => $buildUrl([
                    'log_period' => $key,
                    'log_page' => 1
                ])
            ];
        }

        $typeLinks = [];

        foreach (['all', 'mensch', 'bot', 'unbekannt'] as $key) {
            $typeLinks[] = [
                'key' => $key,
                'label' => match ($key) {
                    'all' => 'Alle',
                    'mensch' => 'Menschen',
                    'bot' => 'Bots',
                    default => 'Unbekannt'
                },
                'active' => $type === $key,
                'url' => $buildUrl([
                    'log_type' => $key,
                    'log_page' => 1
                ])
            ];
        }


        // --------------------------------------------------
        // LOGIN-PROTOKOLL
        // --------------------------------------------------

        $loginType = $_GET['login_type'] ?? 'all';

        $allowedLoginTypes = [
            'all', 'success', 'failed', 'logout', 'security'
        ];

        if (!in_array($loginType, $allowedLoginTypes, true)) {
            $loginType = 'all';
        }

        $loginPage = max(1, (int) ($_GET['login_page'] ?? 1));
        $loginLimit = 10;

        $loginWhere = [];
        $loginParams = [];
        $loginBindTypes = '';

        if ($startDate !== null) {
            $loginWhere[] = 'created_at >= ?';
            $loginParams[] = $startDate;
            $loginBindTypes .= 's';
        }

        if ($loginType !== 'all') {
            $loginWhere[] = 'event_type = ?';
            $loginParams[] = $loginType;
            $loginBindTypes .= 's';
        }

        $loginWhereSql = $loginWhere
            ? 'WHERE ' . implode(' AND ', $loginWhere)
            : '';

        // Gesamtstatistik

        $loginStatsSql = "
            SELECT
                COUNT(*) AS total,
                SUM(event_type = 'success') AS successes,
                SUM(event_type = 'failed') AS failures,
                SUM(event_type = 'logout') AS logouts,
                SUM(event_type = 'security') AS security_events
            FROM login_log
            " . ($startDate !== null ? 'WHERE created_at >= ?' : '');

        $loginStatsStmt = $db->prepare($loginStatsSql);

        if (!$loginStatsStmt) {
            throw new RuntimeException($db->error);
        }

        if ($startDate !== null) {
            $loginStatsStmt->bind_param('s', $startDate);
        }

        if (!$loginStatsStmt->execute()) {
            throw new RuntimeException($loginStatsStmt->error);
        }

        $loginStats = $loginStatsStmt->get_result()->fetch_assoc();
        $loginStatsStmt->close();

        $loginStats = array_map(
            static fn($value): int => (int) ($value ?? 0),
            $loginStats
        );

        // --------------------------------------------------
        // LOGIN-DIAGRAMM
        // --------------------------------------------------

        $loginDateFormat = in_array($period, ['10d', '30d'], true)
            ? '%Y-%m-%d'
            : '%Y-%m';

        $loginChartWhere = $startDate !== null
            ? 'WHERE created_at >= ?'
            : '';

        $loginChartSql = "
            SELECT
                DATE_FORMAT(created_at, '$loginDateFormat') AS period_key,
                SUM(event_type = 'success') AS successes,
                SUM(event_type = 'failed') AS failures,
                SUM(event_type = 'logout') AS logouts,
                SUM(event_type = 'security') AS security_events,
                COUNT(*) AS total
            FROM login_log
            $loginChartWhere
            GROUP BY period_key
            ORDER BY period_key ASC
        ";

        $loginChartStmt = $db->prepare($loginChartSql);

        if (!$loginChartStmt) {
            throw new RuntimeException($db->error);
        }

        if ($startDate !== null) {
            $loginChartStmt->bind_param('s', $startDate);
        }

        if (!$loginChartStmt->execute()) {
            throw new RuntimeException($loginChartStmt->error);
        }

        $loginChartRows = $loginChartStmt
            ->get_result()
            ->fetch_all(MYSQLI_ASSOC);

        $loginChartStmt->close();

        $loginChart = [];
        $loginChartMax = 1;

        foreach ($loginChartRows as $row) {

            $date = strtotime(
                $row['period_key'] .
                (strlen($row['period_key']) === 7 ? '-01' : '')
            );

            $total = (int) $row['total'];

            $loginChart[] = [
                'label' => in_array($period, ['10d', '30d'], true)
                    ? date('d.m.', $date)
                    : date('m/Y', $date),

                'successes' => (int) $row['successes'],
                'failures' => (int) $row['failures'],
                'logouts' => (int) $row['logouts'],
                'security_events' => (int) $row['security_events'],
                'total' => $total
            ];

            $loginChartMax = max($loginChartMax, $total);
        }


        // Anzahl gefilterter Ereignisse

        $loginCountStmt = $db->prepare("
            SELECT COUNT(*) AS total
            FROM login_log
            $loginWhereSql
        ");

        if (!$loginCountStmt) {
            throw new RuntimeException($db->error);
        }

        if ($loginParams) {
            $loginCountStmt->bind_param(
                $loginBindTypes,
                ...$loginParams
            );
        }

        if (!$loginCountStmt->execute()) {
            throw new RuntimeException($loginCountStmt->error);
        }

        $loginFilteredCount = (int) $loginCountStmt
            ->get_result()
            ->fetch_assoc()['total'];

        $loginCountStmt->close();

        $loginPages = max(
            1,
            (int) ceil($loginFilteredCount / $loginLimit)
        );

        $loginPage = min($loginPage, $loginPages);
        $loginOffset = ($loginPage - 1) * $loginLimit;

        // Login-Einträge

        $loginStmt = $db->prepare("
            SELECT
                id,
                user_id,
                email,
                event_type,
                reason,
                ip_address,
                user_agent,
                created_at
            FROM login_log
            $loginWhereSql
            ORDER BY created_at DESC
            LIMIT ? OFFSET ?
        ");

        if (!$loginStmt) {
            throw new RuntimeException($db->error);
        }

        $loginQueryTypes = $loginBindTypes . 'ii';

        $loginQueryParams = array_merge(
            $loginParams,
            [$loginLimit, $loginOffset]
        );

        $loginStmt->bind_param(
            $loginQueryTypes,
            ...$loginQueryParams
        );

        if (!$loginStmt->execute()) {
            throw new RuntimeException($loginStmt->error);
        }

        $loginLogs = $loginStmt
            ->get_result()
            ->fetch_all(MYSQLI_ASSOC);

        $loginStmt->close();

        // Ereignisfilter

        $loginTypeLinks = [];

        foreach ($allowedLoginTypes as $key) {
            $loginTypeLinks[] = [
                'key' => $key,
                'label' => match ($key) {
                    'all' => 'Alle',
                    'success' => 'Erfolgreiche Logins',
                    'failed' => 'Fehlgeschlagene Logins',
                    'logout' => 'Logouts',
                    'security' => 'Sicherheitsereignisse',
                },
                'active' => $loginType === $key,
                'url' => $buildUrl([
                    'login_type' => $key,
                    'login_page' => 1
                ])
            ];
        }

        return [
            'login_chart' => $loginChart,
            'login_chart_max' => $loginChartMax,

            'login_stats' => $loginStats,
            'login_logs' => $loginLogs,
            'login_type' => $loginType,
            'login_type_links' => $loginTypeLinks,
            'login_filtered_count' => $loginFilteredCount,
            'login_page' => $loginPage,
            'login_pages' => $loginPages,
            'login_previous_url' => $loginPage > 1
                ? $buildUrl(['login_page' => $loginPage - 1])
                : null,
            'login_next_url' => $loginPage < $loginPages
                ? $buildUrl(['login_page' => $loginPage + 1])
                : null,

            'logs' => $logs,
            'log_count' => $stats['total'],
            'log_table' => 'besucher',

            'stats' => $stats,
            'chart' => $chart,
            'chart_max' => $maxChartValue,

            'period' => $period,
            'period_links' => $periodLinks,
            'type' => $type,
            'type_links' => $typeLinks,

            'page' => $page,
            'pages' => $pages,
            'filtered_count' => $filteredCount,

            'previous_url' => $page > 1
                ? $buildUrl(['log_page' => $page - 1])
                : null,

            'next_url' => $page < $pages
                ? $buildUrl(['log_page' => $page + 1])
                : null,
        ];
    }
}
