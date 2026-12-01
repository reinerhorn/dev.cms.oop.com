<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Generator;

use mysqli;
use RuntimeException;
use Throwable;

final class NavigationGenerator
{
    private mysqli $db;

    public function __construct(mysqli $db)
    {
        $this->db = $db;
    }

    /**
     * Erstellt einen Navigationseintrag für eine bereits
     * vorhandene Page.
     *
     * navigation_parent_id:
     *
     *   ''       => main
     *   UUID     => sub
     *
     * Dadurch sind beliebig tiefe Navigationen möglich:
     *
     * Main
     * └── Sub
     *     └── Sub
     *         └── Sub
     *
     * @param array<string,mixed> $config
     *
     * @return array<string,mixed>
     */
    public function generate(array $config): array
    {
        $pageUuid = $this->stringValue(
            $config['page_uuid'] ?? ''
        );

        $pageSlug = $this->stringValue(
            $config['page_slug']
                ?? $config['slug']
                ?? ''
        );

        $parentProvided =
            array_key_exists('navigation_parent_id', $config)
            || array_key_exists('parent_id', $config);

        $parentId = $this->stringValue(
            $config['navigation_parent_id']
                ?? $config['parent_id']
                ?? ''
        );

        $navigationNewContainer =
            $this->stringValue(
                $config['navigation_new_container']
                    ?? ''
            );

        $navigationSlug = $this->stringValue(
            $config['navigation_slug'] ?? ''
        );

        $translationPlaceholder = $this->stringValue(
            $config['navigation_translation_placeholder'] ?? ''
        );

        $sortOrder = null;

        $enabled = $this->boolValue(
            $config['navigation_enabled'] ?? true
        );

        $align = $this->stringValue(
            $config['navigation_align'] ?? ''
        );

        error_log(
            'NAVIGATION ALIGN: ['
                . $align
                . ']'
        );

        $contextId = $this->stringValue(
            $config['context'] ?? ''
        );

        $permissionId = $this->stringValue(
            $config['required_permission_id']
                ?? ''
        );

        $authVisibility = $this->stringValue(
            $config['navigation_auth_visibility']
                ?? 'public'
        );

        /*
         * ---------------------------------------------------------
         * Validierung
         * ---------------------------------------------------------
         */

        if ($pageUuid === '') {
            throw new RuntimeException(
                'NavigationGenerator: Keine page_uuid angegeben.'
            );
        }

        if ($contextId === '') {
            throw new RuntimeException(
                'NavigationGenerator: Keine context_id angegeben.'
            );
        }

        if (!in_array(
            $align,
            ['left', 'right'],
            true
        )) {
            throw new RuntimeException(
                'NavigationGenerator: Ungültige Navigation-Ausrichtung.'
            );
        }

        if (!in_array(
            $authVisibility,
            ['public', 'guest', 'logged_in'],
            true
        )) {
            throw new RuntimeException(
                'NavigationGenerator: Ungültige auth_visibility.'
            );
        }

        /*
         * ---------------------------------------------------------
         * Page laden
         * ---------------------------------------------------------
         *
         * Wir vertrauen nicht blind auf page_slug oder
         * translation_key aus dem POST.
         */

        $page = $this->loadPage(
            $pageUuid
        );

        $pageSlug = $page['slug'];

        $translationKey =
            $page['translation_key'];

        error_log(
            'NAVIGATION GENERATOR INPUT: '
            . json_encode(
                [
                    'page_uuid' => $pageUuid,
                    'parent_id' => $parentId,
                    'context' => $contextId,
                    'navigation_new_container' => $navigationNewContainer,
                ],
                JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
            )
        );

        /*
         * ---------------------------------------------------------
         * Parent prüfen
         * ---------------------------------------------------------
         */

        if (
            $parentId !== ''
            && $navigationNewContainer === ''
        ) {
            $this->assertParentExists(
                $parentId,
                $contextId
            );
        }

        /*
         * ---------------------------------------------------------
         * Neuer Container
         * ---------------------------------------------------------
         */

        $this->db->begin_transaction();

        try {
            /*
             * ---------------------------------------------------------
             * Vorhandene Seitennavigation laden und Prüfen
             * ---------------------------------------------------------
             */
            $existingNavigation = null;

            if ($navigationSlug === '') {
                $navigationSlug = $pageSlug;
            }

            /*
             * ---------------------------------------------------------
             * Container wiederverwenden oder neu anlegen
             * ---------------------------------------------------------
             */

            if ($navigationNewContainer !== '') {
                $containerUuid = $this->loadContainerUuid(
                    $navigationNewContainer,
                    $contextId
                );

                if ($containerUuid === null) {
                    $containerUuid = $this->uuidV4();

                    $containerSortOrder = $this->nextSortOrder('');

                    $this->ensureTranslationPlaceholder(
                        $navigationNewContainer
                    );

                    $this->ensureContainerTranslations(
                        $navigationNewContainer
                    );

                    $this->insertContainerNavigation(
                        navigationUuid: $containerUuid,
                        parentId: null,
                        position: 'main',
                        translationKey: $navigationNewContainer,
                        sortOrder: $containerSortOrder,
                        enabled: $enabled,
                        align: $align,
                        contextId: $contextId,
                        permissionId: $permissionId,
                        authVisibility: $authVisibility
                    );
                }

                $parentId = $containerUuid;
            }

            /*
             * ---------------------------------------------------------
             * Position bestimmen
             * ---------------------------------------------------------
             */

            $position = $parentId === ''
                ? 'main'
                : 'sub';

            /*
             * ---------------------------------------------------------
             * Navigation-Slug
             * ---------------------------------------------------------
             */

            if ($navigationSlug === '') {
                $navigationSlug = $pageSlug;
            }

            $this->assertSlugExists(
                $navigationSlug
            );

            error_log(
                'NAVIGATION SEARCH PARAMS: '
                    . print_r([
                        'pageUuid'       => $pageUuid,
                        'pageSlug'       => $navigationSlug,
                        'translationKey' => $translationKey,
                        'contextId'      => $contextId,
                    ], true)
            );

            $existingNavigation = $this->findExistingNavigation(
                pageUuid: $pageUuid,
                pageSlug: $navigationSlug,
                translationKey: $translationKey,
                contextId: $contextId
            );

            if ($existingNavigation !== null) {
                if (
                    !$parentProvided
                    && $navigationNewContainer === ''
                ) {
                    $parentId = $existingNavigation['parent_id'] !== null
                        ? (string) $existingNavigation['parent_id']
                        : '';
                }

                if ($sortOrder === null) {
                    $sortOrder = (int) $existingNavigation['sort_order'];
                }
            }

            /*
             * ---------------------------------------------------------
             * Sort Order
             * ---------------------------------------------------------
             */

            if ($sortOrder === null) {
                $sortOrder = $this->nextSortOrder($parentId);
            }

            /*
             * ---------------------------------------------------------
             * Vorhandene UUID behalten oder neue UUID erzeugen
             * ---------------------------------------------------------
             */

            $navigationUuid = $existingNavigation !== null
                ? (string) $existingNavigation['nav_uuid']
                : $this->uuidV4();

            $parentValue = $parentId !== ''
                ? $parentId
                : null;

            /*
             * ---------------------------------------------------------
             * Sortierkonflikt prüfen
             * ---------------------------------------------------------
             */

            $this->assertSortOrderAvailable(
                $parentValue,
                $sortOrder,
                $navigationUuid
            );

            /*
             * ---------------------------------------------------------
             * Vorhandenen Eintrag aktualisieren oder neu einfügen
             * ---------------------------------------------------------
             */

            if ($existingNavigation !== null) {
                $this->updateNavigation(
                    navigationUuid: $navigationUuid,
                    parentId: $parentValue,
                    position: $position,
                    pageUuid: $pageUuid,
                    pageSlug: $navigationSlug,
                    translationKey: $translationKey,
                    sortOrder: $sortOrder,
                    enabled: $enabled,
                    align: $align,
                    contextId: $contextId,
                    permissionId: $permissionId,
                    authVisibility: $authVisibility
                );
            } else {
                $this->insertNavigation(
                    navigationUuid: $navigationUuid,
                    parentId: $parentValue,
                    position: $position,
                    pageUuid: $pageUuid,
                    pageSlug: $navigationSlug,
                    translationKey: $translationKey,
                    sortOrder: $sortOrder,
                    enabled: $enabled,
                    align: $align,
                    contextId: $contextId,
                    permissionId: $permissionId,
                    authVisibility: $authVisibility
                );
            }

            $this->db->commit();

            return [
                'success' => true,

                'navigation_uuid' =>
                $navigationUuid,

                'parent_id' =>
                $parentId !== ''
                    ? $parentId
                    : null,

                'position' =>
                $position,

                'fk_page_uuid' =>
                $pageUuid,

                'seo_slug' =>
                $navigationSlug,

                'translation_key' =>
                $translationKey,

                'sort_order' =>
                $sortOrder,

                'enabled' =>
                $enabled ? 1 : 0,

                'nav_align' =>
                $align,

                'context_id' =>
                $contextId,

                'required_permission_id' =>
                $permissionId,

                'auth_visibility' =>
                $authVisibility,
            ];
        } catch (Throwable $e) {
            $this->db->rollback();

            throw $e;
        }
    }

    /**
     * Lädt eine vorhandene Page.
     *
     * @return array<string,string>
     */
    private function loadPage(
        string $pageUuid
    ): array {
        $sql = '
            SELECT
                page_uuid,
                slug,
                translation_key
            FROM page
            WHERE page_uuid = ?
            LIMIT 1
        ';

        $stmt = $this->db->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare Page-Abfrage fehlgeschlagen: '
                    . $this->db->error
            );
        }

        $stmt->bind_param(
            's',
            $pageUuid
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Page-Abfrage fehlgeschlagen: '
                    . $error
            );
        }

        $result = $stmt->get_result();

        if (
            $result === false
            || $result->num_rows === 0
        ) {
            $stmt->close();

            throw new RuntimeException(
                sprintf(
                    'NavigationGenerator: Page "%s" wurde nicht gefunden.',
                    $pageUuid
                )
            );
        }

        $row = $result->fetch_assoc();

        $stmt->close();

        return [
            'page_uuid' =>
            (string) $row['page_uuid'],

            'slug' =>
            (string) $row['slug'],

            'translation_key' =>
            (string) (
                $row['translation_key']
                ?? ''
            ),
        ];
    }

    /**
     * Prüft, ob ein Parent existiert.
     *
     * Parent darf aus beliebiger Navigationsebene stammen.
     */
    private function assertParentExists(
        string $parentId,
        string $contextId
    ): void {
        $sql = '
            SELECT nav_uuid
            FROM navigation
            WHERE nav_uuid = ?
              AND context_id = ?
              AND enabled = 1
            LIMIT 1
        ';

        $stmt = $this->db->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare Parent-Abfrage fehlgeschlagen: '
                    . $this->db->error
            );
        }

        $stmt->bind_param(
            'ss',
            $parentId,
            $contextId
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Parent-Abfrage fehlgeschlagen: '
                    . $error
            );
        }

        $result = $stmt->get_result();

        $exists =
            $result !== false
            && $result->num_rows > 0;

        $stmt->close();

        if (!$exists) {
            throw new RuntimeException(
                sprintf(
                    'NavigationGenerator: Parent-Navigation "%s" wurde im Kontext "%s" nicht gefunden.',
                    $parentId,
                    $contextId
                )
            );
        }
    }

    /**
     * Prüft Slug Placeholder.
     */
    private function assertSlugExists(
        string $slug
    ): void {
        $sql = '
            SELECT id
            FROM slug_placeholder
            WHERE id = ?
            LIMIT 1
        ';

        $stmt = $this->db->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare Slug-Abfrage fehlgeschlagen: '
                    . $this->db->error
            );
        }

        $stmt->bind_param(
            's',
            $slug
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Slug-Abfrage fehlgeschlagen: '
                    . $error
            );
        }

        $result = $stmt->get_result();

        $exists =
            $result !== false
            && $result->num_rows > 0;

        $stmt->close();

        if (!$exists) {
            throw new RuntimeException(
                sprintf(
                    'NavigationGenerator: Slug-Placeholder "%s" existiert nicht.',
                    $slug
                )
            );
        }
    }

    /**
     * Prüft, ob für eine Page bereits Navigation existiert.
     */
    private function navigationForPageExists(
        ?string $pageUuid
    ): bool {
        $sql = '
            SELECT nav_uuid
            FROM navigation
            WHERE fk_page_uuid = ?
            LIMIT 1
        ';

        $stmt = $this->db->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare Navigation-Prüfung fehlgeschlagen: '
                    . $this->db->error
            );
        }

        $stmt->bind_param(
            's',
            $pageUuid
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Navigation-Prüfung fehlgeschlagen: '
                    . $error
            );
        }

        $result = $stmt->get_result();

        $exists =
            $result !== false
            && $result->num_rows > 0;

        $stmt->close();

        return $exists;
    }

    /**
     * Ermittelt den nächsten Sortierwert unterhalb
     * desselben Parents.
     */
    /**
     * Sucht einen vorhandenen Navigationseintrag.
     *
     * Suche nach Page-UUID oder nach Slug und Translation-Key.
     * Bei mehreren Treffern wird abgebrochen.
     *
     * @return array<string,mixed>|null
     */
    private function findExistingNavigation(
        string $pageUuid,
        string $pageSlug,
        string $translationKey,
        string $contextId
    ): ?array {
        $sql = '
            SELECT
                nav_uuid,
                parent_id,
                position,
                fk_page_uuid,
                seo_slug,
                translation_key,
                sort_order,
                enabled,
                nav_align,
                context_id,
                required_permission_id,
                auth_visibility
            FROM navigation
            WHERE context_id = ?
              AND (
                    fk_page_uuid = ?
                    OR (
                        seo_slug = ?
                        AND translation_key = ?
                    )
              )
        ';

        $stmt = $this->db->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare der Navigation-Suche fehlgeschlagen: '
                    . $this->db->error
            );
        }

        $stmt->bind_param(
            'ssss',
            $contextId,
            $pageUuid,
            $pageSlug,
            $translationKey
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Navigation-Suche fehlgeschlagen: '
                    . $error
            );
        }

        $result = $stmt->get_result();

        if ($result === false) {
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Navigation-Ergebnis konnte nicht gelesen werden.'
            );
        }

        $rows = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (count($rows) === 0) {
            return null;
        }

        if (count($rows) > 1) {
            throw new RuntimeException(
                'NavigationGenerator: Mehrere passende Navigationseinträge gefunden. '
                    . 'Es wird kein Eintrag angelegt oder überschrieben.'
            );
        }

        return $rows[0];
    }

    private function nextSortOrder(
        string $parentId
    ): int {
        if ($parentId === '') {
            $sql = '
                SELECT COALESCE(
                    MAX(sort_order),
                    -1
                ) + 1 AS next_sort
                FROM navigation
                WHERE parent_id IS NULL
            ';

            $stmt = $this->db->prepare($sql);

            if (!$stmt) {
                throw new RuntimeException(
                    'NavigationGenerator: Prepare Sort-Abfrage fehlgeschlagen: '
                        . $this->db->error
                );
            }
        } else {
            $sql = '
                SELECT COALESCE(
                    MAX(sort_order),
                    -1
                ) + 1 AS next_sort
                FROM navigation
                WHERE parent_id = ?
            ';

            $stmt = $this->db->prepare($sql);

            if (!$stmt) {
                throw new RuntimeException(
                    'NavigationGenerator: Prepare Sort-Abfrage fehlgeschlagen: '
                        . $this->db->error
                );
            }

            $stmt->bind_param(
                's',
                $parentId
            );
        }

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Sort-Abfrage fehlgeschlagen: '
                    . $error
            );
        }

        $result = $stmt->get_result();

        if ($result === false) {
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Sort-Ergebnis konnte nicht gelesen werden.'
            );
        }

        $row = $result->fetch_assoc();

        $stmt->close();

        return (int) (
            $row['next_sort'] ?? 0
        );
    }

    /**
     * Stellt sicher, dass der Translation-Placeholder für einen Container existiert.
     */
    private function ensureTranslationPlaceholder(
        string $placeholder
    ): void {
        $sql = '
            INSERT INTO translation_placeholder (
                id
            ) VALUES (?)
            ON DUPLICATE KEY UPDATE
                id = VALUES(id)
        ';

        $stmt = $this->db->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Translation-Placeholder konnte nicht vorbereitet werden: '
                    . $this->db->error
            );
        }

        $stmt->bind_param(
            's',
            $placeholder
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Translation-Placeholder konnte nicht angelegt werden: '
                    . $error
            );
        }

        $stmt->close();
    }

    /**
     * Stellt die initialen DE/EN/FR-Übersetzungen für einen Container sicher.
     *
     * Bestehende Übersetzungen werden nicht überschrieben.
     */
    private function ensureContainerTranslations(
        string $placeholder
    ): void {
        $label =
            ucwords(
                str_replace(
                    '_',
                    ' ',
                    strtolower(
                        trim($placeholder)
                    )
                )
            );

        if ($label === '') {
            throw new RuntimeException(
                'NavigationGenerator: Container-Übersetzung konnte nicht erzeugt werden.'
            );
        }

        $languageResult = $this->db->query(
            'SELECT id FROM trans_language'
        );

        if (!$languageResult) {
            throw new RuntimeException(
                'NavigationGenerator: Sprachen konnten nicht geladen werden: '
                    . $this->db->error
            );
        }

        while ($language = $languageResult->fetch_assoc()) {
            $languageId = $language['id'];
            $translationUuid = $this->uuidV4();

            $sql = '
                INSERT INTO translation (
                    translation_uuid,
                    fk_translation_holder,
                    fk_language_id,
                    label
                ) VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    label = label
            ';

            $stmt = $this->db->prepare($sql);

            if (!$stmt) {
                throw new RuntimeException(
                    'NavigationGenerator: Translation konnte nicht vorbereitet werden: '
                        . $this->db->error
                );
            }

            $stmt->bind_param(
                'ssss',
                $translationUuid,
                $placeholder,
                $languageId,
                $label
            );

            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();

                throw new RuntimeException(
                    'NavigationGenerator: Translation konnte nicht angelegt werden: '
                        . $error
                );
            }

            $stmt->close();
        }

        $languageResult->free();
    }

    /**
     * Fügt einen reinen Navigations-Container ein.
     *
     * Der Container ist nicht an eine Page gebunden.
     */
    private function insertContainerNavigation(
        string $navigationUuid,
        ?string $parentId,
        string $position,
        string $translationKey,
        int $sortOrder,
        bool $enabled,
        string $align,
        string $contextId,
        string $permissionId,
        string $authVisibility
    ): void {
        $sql = '
            INSERT INTO navigation (
                nav_uuid,
                parent_id,
                position,
                is_container,
                fk_page_uuid,
                seo_slug,
                translation_key,
                sort_order,
                enabled,
                nav_align,
                context_id,
                required_permission_id,
                auth_visibility
            ) VALUES (?, ?, ?, 1, NULL, NULL, ?, ?, ?, ?, ?, ?, ?)
        ';

        $stmt = $this->db->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare Container-Insert fehlgeschlagen: '
                    . $this->db->error
            );
        }

        $helpText = '';

        $stmt->bind_param(
            'ssssiissss',
            $navigationUuid,
            $parentId,
            $position,
            $translationKey,
            $sortOrder,
            $enabled,
            $align,
            $contextId,
            $permissionId,
            $authVisibility
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Container konnte nicht angelegt werden: '
                    . $error
            );
        }

        $stmt->close();
    }

    /**
     * Fügt Navigation ein.
     */
    private function insertNavigation(
        string $navigationUuid,
        ?string $parentId,
        string $position,
        ?string $pageUuid,
        ?string $pageSlug,
        string $translationKey,
        int $sortOrder,
        bool $enabled,
        string $align,
        string $contextId,
        string $permissionId,
        string $authVisibility
    ): void {
        $sql = '
            INSERT INTO navigation (
                nav_uuid,
                parent_id,
                position,
                fk_page_uuid,
                seo_slug,
                translation_key,
                sort_order,
                enabled,
                nav_align,
                context_id,
                required_permission_id,
                auth_visibility
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ? )
        ';

        $stmt = $this->db->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare Navigation-Insert fehlgeschlagen: '
                    . $this->db->error
            );
        }

        $helpText = '';

        error_log(
            '[NAVIGATION INSERT VALUES] '
            . json_encode([
                'navigationUuid' => $navigationUuid,
                'pageUuid' => $pageUuid,
                'contextId' => $contextId,
                'permissionId' => $permissionId,
                'authVisibility' => $authVisibility,
            ], JSON_UNESCAPED_UNICODE)
        );

        error_log(
            '[NAVIGATION INSERT VALUES] '
            . json_encode([
                'navigationUuid' => $navigationUuid,
                'pageUuid' => $pageUuid,
                'contextId' => $contextId,
                'permissionId' => $permissionId,
                'authVisibility' => $authVisibility,
            ], JSON_UNESCAPED_UNICODE)
        );

        $stmt->bind_param(
            'ssssssiissss',
            $navigationUuid,
            $parentId,
            $position,
            $pageUuid,
            $pageSlug,
            $translationKey,
            $sortOrder,
            $enabled,
            $align,
            $contextId,
            $permissionId,
            $authVisibility,
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Navigation konnte nicht angelegt werden: '
                    . $error
            );
        }

        $stmt->close();
    }

    /**
     * Aktualisiert einen vorhandenen Navigationseintrag.
     */
    private function updateNavigation(
        string $navigationUuid,
        ?string $parentId,
        string $position,
        ?string $pageUuid,
        ?string $pageSlug,
        string $translationKey,
        int $sortOrder,
        bool $enabled,
        string $align,
        string $contextId,
        string $permissionId,
        string $authVisibility
    ): void {
        $sql = '
            UPDATE navigation
            SET
                parent_id = ?,
                position = ?,
                fk_page_uuid = ?,
                seo_slug = ?,
                translation_key = ?,
                sort_order = ?,
                enabled = ?,
                nav_align = ?,
                context_id = ?,
                required_permission_id = ?,
                auth_visibility = ?
            WHERE nav_uuid = ?
        ';

        $stmt = $this->db->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare Navigation-Update fehlgeschlagen: '
                    . $this->db->error
            );
        }

        $enabledValue = $enabled ? 1 : 0;

        $stmt->bind_param(
            'sssssiisssss',
            $parentId,
            $position,
            $pageUuid,
            $pageSlug,
            $translationKey,
            $sortOrder,
            $enabledValue,
            $align,
            $contextId,
            $permissionId,
            $authVisibility,
            $navigationUuid
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Navigation konnte nicht aktualisiert werden: '
                    . $error
            );
        }

        $stmt->close();
    }

    /**
     * Prüft, ob die Parent-/Sortierkombination bereits
     * von einem anderen Navigationseintrag verwendet wird.
     */
    private function assertSortOrderAvailable(
        ?string $parentId,
        int $sortOrder,
        string $excludeNavigationUuid
    ): void {
        $sql = '
            SELECT nav_uuid
            FROM navigation
            WHERE parent_id <=> ?
              AND sort_order = ?
              AND nav_uuid <> ?
            LIMIT 1
        ';

        $stmt = $this->db->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare Sortierkonflikt-Prüfung fehlgeschlagen: '
                    . $this->db->error
            );
        }

        $stmt->bind_param(
            'sis',
            $parentId,
            $sortOrder,
            $excludeNavigationUuid
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Sortierkonflikt-Prüfung fehlgeschlagen: '
                    . $error
            );
        }

        $result = $stmt->get_result();

        $conflict = $result !== false && $result->num_rows > 0;

        $stmt->close();

        if ($conflict) {
            throw new RuntimeException(
                sprintf(
                    'NavigationGenerator: Die Sortierposition %d ist unter diesem Parent bereits vergeben.',
                    $sortOrder
                )
            );
        }
    }

    /**
     * Sucht einen vorhandenen obersten Navigationscontainer.
     */
    private function loadContainerUuid(
        string $translationKey,
        string $contextId
    ): ?string {
        $sql = '
            SELECT nav_uuid
            FROM navigation
            WHERE translation_key = ?
              AND context_id = ?
              AND parent_id IS NULL
              AND fk_page_uuid IS NULL
            LIMIT 1
        ';

        $stmt = $this->db->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare Container-Suche fehlgeschlagen: '
                    . $this->db->error
            );
        }

        $stmt->bind_param(
            'ss',
            $translationKey,
            $contextId
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Container-Suche fehlgeschlagen: '
                    . $error
            );
        }

        $result = $stmt->get_result();

        if ($result === false || $result->num_rows === 0) {
            $stmt->close();
            return null;
        }

        $row = $result->fetch_assoc();

        $stmt->close();

        return is_array($row)
            ? (string) $row['nav_uuid']
            : null;
    }

    /**
     * Lädt den vorhandenen Navigationseintrag einer Page.
     *
     * @return array<string,mixed>
     */
    private function loadNavigationForPage(
        string $pageUuid
    ): array {
        $sql = '
            SELECT
                nav_uuid,
                parent_id,
                position,
                fk_page_uuid,
                seo_slug,
                translation_key,
                sort_order,
                enabled,
                nav_align,
                context_id,
                required_permission_id,
                auth_visibility
            FROM navigation
            WHERE fk_page_uuid = ?
            LIMIT 1
        ';

        $stmt = $this->db->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare Navigation-Laden fehlgeschlagen: '
                    . $this->db->error
            );
        }

        $stmt->bind_param(
            's',
            $pageUuid
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Navigation-Laden fehlgeschlagen: '
                    . $error
            );
        }

        $result = $stmt->get_result();

        if (
            $result === false
            || $result->num_rows === 0
        ) {
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Navigation wurde nach der Existenzprüfung nicht gefunden.'
            );
        }

        $row = $result->fetch_assoc();

        $stmt->close();

        if (!is_array($row)) {
            throw new RuntimeException(
                'NavigationGenerator: Ungültige Navigation-Daten.'
            );
        }

        return $row;
    }

    /**
     * Normalisiert String.
     */
    private function stringValue(
        mixed $value
    ): string {
        if ($value === null) {
            return '';
        }

        if (is_scalar($value)) {
            return trim(
                (string) $value
            );
        }

        return '';
    }

    /**
     * Normalisiert Boolean.
     */
    private function boolValue(
        mixed $value
    ): bool {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value !== 0;
        }

        if (is_string($value)) {
            return in_array(
                strtolower(trim($value)),
                [
                    '1',
                    'true',
                    'yes',
                    'ja',
                    'on',
                ],
                true
            );
        }

        return false;
    }

    /**
     * UUID v4.
     */
    private function uuidV4(): string
    {
        $data = random_bytes(16);

        $data[6] = chr(
            (ord($data[6]) & 0x0f) | 0x40
        );

        $data[8] = chr(
            (ord($data[8]) & 0x3f) | 0x80
        );

        return sprintf(
            '%s-%s-%s-%s-%s',
            bin2hex(substr($data, 0, 4)),
            bin2hex(substr($data, 4, 2)),
            bin2hex(substr($data, 6, 2)),
            bin2hex(substr($data, 8, 2)),
            bin2hex(substr($data, 10, 6))
        );
    }
}
