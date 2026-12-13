<?php

declare(strict_types=1);

namespace CMS\Application\Besucher;

use mysqli;
use Throwable;

class BesucherTracker
{
    private mysqli $db;

    public function __construct(mysqli $db)
    {
        $this->db = $db;
    }

    /**
     * Besucher erfassen
     */
    public function track(): bool
    {
        try {
            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';

            $ipAddress = $this->getIpAddress();

            $browser = $this->detectBrowser($userAgent);

            $betriebssystem = $this->detectOperatingSystem($userAgent);

            $seite = $_SERVER['REQUEST_URI'] ?? null;

            $referer = $_SERVER['HTTP_REFERER'] ?? null;

            $bot = $this->detectBot($userAgent);

            $besuchertyp = $bot['is_bot']
                ? 'bot'
                : ($browser !== 'Unbekannt'
                    ? 'mensch'
                    : 'unbekannt');

            $isBot = $bot['is_bot'] ? 1 : 0;

            $botName = $bot['name'];

            $sql = "
                INSERT INTO besucher (
                    ip_address,
                    browser,
                    betriebssystem,
                    user_agent,
                    seite,
                    referer,
                    besuchertyp,
                    is_bot,
                    bot_name
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ";

            $stmt = $this->db->prepare($sql);

            if (!$stmt) {
                return false;
            }

            $stmt->bind_param(
                'sssssssis',
                $ipAddress,
                $browser,
                $betriebssystem,
                $userAgent,
                $seite,
                $referer,
                $besuchertyp,
                $isBot,
                $botName
            );

            $result = $stmt->execute();

            $stmt->close();

            return $result;

        } catch (Throwable $e) {

            error_log(
                'BesucherTracker: ' . $e->getMessage()
            );

            return false;
        }
    }

    /**
     * IP-Adresse ermitteln
     */
    private function getIpAddress(): ?string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;

        if ($ip && filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }

        return null;
    }

    /**
     * Browser erkennen
     */
    private function detectBrowser(string $ua): string
    {
        if ($ua === '') {
            return 'Unbekannt';
        }

        if (stripos($ua, 'Edg/') !== false) {
            return 'Edge';
        }

        if (stripos($ua, 'OPR/') !== false) {
            return 'Opera';
        }

        if (stripos($ua, 'Firefox/') !== false) {
            return 'Firefox';
        }

        if (stripos($ua, 'Chrome/') !== false) {
            return 'Chrome';
        }

        if (stripos($ua, 'Safari/') !== false) {
            return 'Safari';
        }

        if (stripos($ua, 'MSIE') !== false ||
            stripos($ua, 'Trident/') !== false) {
            return 'Internet Explorer';
        }

        return 'Unbekannt';
    }

    /**
     * Betriebssystem erkennen
     */
    private function detectOperatingSystem(string $ua): string
    {
        if ($ua === '') {
            return 'Unbekannt';
        }

        if (stripos($ua, 'Windows') !== false) {
            return 'Windows';
        }

        if (stripos($ua, 'Android') !== false) {
            return 'Android';
        }

        if (stripos($ua, 'iPhone') !== false ||
            stripos($ua, 'iPad') !== false) {
            return 'iOS';
        }

        if (stripos($ua, 'Mac OS X') !== false ||
            stripos($ua, 'Macintosh') !== false) {
            return 'macOS';
        }

        if (stripos($ua, 'Linux') !== false) {
            return 'Linux';
        }

        return 'Unbekanntes Betriebssystem';
    }

    /**
     * Bekannte Bots erkennen
     */
    private function detectBot(string $ua): array
    {
        $bots = [
            'Googlebot' => 'Googlebot',
            'Bingbot' => 'Bingbot',
            'Slurp' => 'Yahoo Slurp',
            'DuckDuckBot' => 'DuckDuckBot',
            'Baiduspider' => 'Baiduspider',
            'YandexBot' => 'YandexBot',
            'facebookexternalhit' => 'Facebook',
            'Twitterbot' => 'Twitterbot',
            'LinkedInBot' => 'LinkedInBot',
            'GPTBot' => 'GPTBot',
            'ChatGPT-User' => 'ChatGPT',
            'ClaudeBot' => 'ClaudeBot',
            'Bytespider' => 'Bytespider',
            'AhrefsBot' => 'AhrefsBot',
            'SemrushBot' => 'SemrushBot',
            'MJ12bot' => 'Majestic',
            'PetalBot' => 'PetalBot',
            'crawler' => 'Crawler',
            'spider' => 'Spider',
            'bot' => 'Bot',
        ];

        foreach ($bots as $pattern => $name) {

            if (stripos($ua, $pattern) !== false) {
                return [
                    'is_bot' => true,
                    'name' => $name
                ];
            }
        }

        return [
            'is_bot' => false,
            'name' => null
        ];
    }
}
