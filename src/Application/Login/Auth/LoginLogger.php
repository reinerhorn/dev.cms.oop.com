<?php
declare(strict_types=1);

namespace CMS\Application\Login\Auth;

use CMS\Core\CMSApp;
use Throwable;

final class LoginLogger
{
    /**
     * Login-, Logout- und Sicherheitsereignisse protokollieren.
     *
     * Passwörter und Passwort-Hashes werden grundsätzlich
     * nicht entgegengenommen oder gespeichert.
     */
    public function record(
        ?string $userId,
        ?string $email,
        string $eventType,
        ?string $reason = null
    ): void {
        try {
            $db = CMSApp::getDb();

            $id = $this->generateUuid();

            $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;

            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;

            if ($ipAddress !== null) {
                $ipAddress = substr($ipAddress, 0, 45);
            }

            if ($userAgent !== null) {
                $userAgent = substr($userAgent, 0, 512);
            }

            $stmt = $db->prepare("
                INSERT INTO login_log (
                    id,
                    user_id,
                    email,
                    event_type,
                    reason,
                    ip_address,
                    user_agent
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->bind_param(
                'sssssss',
                $id,
                $userId,
                $email,
                $eventType,
                $reason,
                $ipAddress,
                $userAgent
            );

            $stmt->execute();
            $stmt->close();

        } catch (Throwable $e) {
            // Ein Fehler bei der Protokollierung darf
            // den eigentlichen Login nicht verhindern.
            error_log(
                'LOGIN LOGGER ERROR: ' . $e->getMessage()
            );
        }
    }

    /**
     * UUID v4 erzeugen.
     */
    private function generateUuid(): string
    {
        $data = random_bytes(16);

        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

        return vsprintf(
            '%s%s-%s-%s-%s-%s%s%s',
            str_split(bin2hex($data), 4)
        );
    }
}
