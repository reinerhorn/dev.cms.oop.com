<?php
declare(strict_types=1);

namespace CMS\Core\Controller\Layout;

use CMS\Core\CMSApp;

class HeaderController
{
    /**
     * Header:
     * - Kontextabhängig
     * - Übersetzung über header.translation_key
     * - Übersetzter Text kommt ausschließlich aus translation.label
     */
    public static function getHeaderData(
        string $language,
        string $context
    ): array {

        $db = CMSApp::getDb();

        // -------------------------------------------------
        // 1) Header des angeforderten Kontextes laden
        // -------------------------------------------------

        $stmt = $db->prepare("
            SELECT
                h.id,
                h.css,
                t.label AS headline
            FROM header h
            LEFT JOIN translation t
                ON t.fk_translation_holder = h.translation_key
               AND t.fk_language_id = ?
            WHERE h.context_id = ?
              AND h.enabled = 1
              AND h.position = 'main'
            ORDER BY h.sort_order ASC
            LIMIT 1
        ");

        if (!$stmt) {
            return self::fallbackHeader();
        }

        $stmt->bind_param('ss', $language, $context);
        $stmt->execute();

        $header = $stmt->get_result()->fetch_assoc();

        $stmt->close();


        // -------------------------------------------------
        // 2) Fallback auf frontend
        // -------------------------------------------------

        if (!$header && $context !== 'frontend') {

            $stmt = $db->prepare("
                SELECT
                    h.id,
                    h.css,
                    t.label AS headline
                FROM header h
                LEFT JOIN translation t
                    ON t.fk_translation_holder = h.translation_key
                   AND t.fk_language_id = ?
                WHERE h.context_id = 'frontend'
                  AND h.enabled = 1
                  AND h.position = 'main'
                ORDER BY h.sort_order ASC
                LIMIT 1
            ");

            if (!$stmt) {
                return self::fallbackHeader();
            }

            $stmt->bind_param('s', $language);
            $stmt->execute();

            $header = $stmt->get_result()->fetch_assoc();

            $stmt->close();
        }


        // -------------------------------------------------
        // 3) Kein Header gefunden
        // -------------------------------------------------

        if (!$header) {
            return self::fallbackHeader();
        }


        // -------------------------------------------------
        // 4) Header-Bilder laden
        // -------------------------------------------------

        $images = [];

        $imgStmt = $db->prepare("
            SELECT
                image_url,
                link_url,
                alt_text
            FROM header_images
            WHERE header_id = ?
            ORDER BY sort_order ASC
        ");

        if ($imgStmt) {

            $imgStmt->bind_param('s', $header['id']);
            $imgStmt->execute();

            $result = $imgStmt->get_result();

            while ($img = $result->fetch_assoc()) {
                $images[] = $img;
            }

            $imgStmt->close();
        }


        // -------------------------------------------------
        // 5) Standard-Logo, falls keine Bilder vorhanden
        // -------------------------------------------------

        if (empty($images)) {

            $images[] = [
                'image_url' => '/assets/images/hd-logo.webp',
                'link_url'  => '/',
                'alt_text'  => 'Logo',
            ];
        }


        // -------------------------------------------------
        // 6) Header-Daten zurückgeben
        // -------------------------------------------------

        return [
            'id'       => $header['id'],
            'css'      => $header['css'] ?: 'header',
            'headline' => $header['headline'] ?? null,
            'images'   => $images,
        ];
    }


    /**
     * Hard-Fallback
     */
    private static function fallbackHeader(): array
    {
        return [
            'id'       => null,
            'css'      => 'header',
            'headline' => null,
            'images'   => [
                [
                    'image_url' => '/assets/images/hd-logo.webp',
                    'link_url'  => '/',
                    'alt_text'  => 'Logo',
                ],
            ],
        ];
    }
}