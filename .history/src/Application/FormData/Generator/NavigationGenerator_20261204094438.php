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

        $parentId = $this->stringValue(
            $config['navigation_parent_id']
            ?? $config['parent_id']
            ?? ''
        );

        $navigationNewContainer =
            $this->stringValue(
                $config['new_navigation_container']
                ?? ''
            );

        $containerParentId = $parentId !== ''
            ? $parentId
            : null;

        $containerUuid = null;
        $containerTranslationKey = null;
        $containerSortOrder = null;
        $containerPosition = null;

        $navigationSlug = $this->stringValue(
            $config['navigation_slug'] ?? ''
        );

        $translationPlaceholder = $this->stringValue(
            $config['navigation_translation_placeholder'] ?? ''
        );

        $sortOrder = $this->nullableInt(
            $config['navigation_sort_order'] ?? null
        );

        $enabled = $this->boolValue(
            $config['navigation_enabled'] ?? true
        );

        $align = $this->stringValue(
            $config['navigation_align'] ?? ''
        );

        error_log(
            'NAVIGATION ALIGN: ['
            .$align
            .']'
        );

        $contextId = $this->stringValue(
            $config['navigation_context_id'] ?? ''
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

        if (! in_array(
            $align,
            ['left', 'right'],
            true
        )) {
            throw new RuntimeException(
                'NavigationGenerator: Ungültige Navigation-Ausrichtung.'
            );
        }

        if (! in_array(
            $authVisibility,
            ['public', 'guest', 'logged_in'],
            true
        )) {
            throw new RuntimeException(
                'NavigationGenerator: Ungültige auth_visibility.'
            );
        }

        if (
            $sortOrder !== null
            && $sortOrder < 0
        ) {
            throw new RuntimeException(
                'NavigationGenerator: sort_order darf nicht negativ sein.'
            );
        }

        /*
         * ---------------------------------------------------------
         * Page laden
         * ---------------------------------------------------------
         *
         * Wir vertrauen nicht blind auf page_slug oder
         * translation_placeholder aus dem POST.
         */

        $page = $this->loadPage(
            $pageUuid
        );

        $pageSlug = $page['slug'];

        if ($navigationSlug === '') {
            $navigationSlug = $pageSlug;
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
 * Vorhandene Navigation wiederverwenden
 * ---------------------------------------------------------
 */

$existingNavigationExists = $this->navigationForPageExists(
    $pageUuid,
    $contextId
);

$existingNavigation = null;

if ($existingNavigationExists) {
    $existingNavigation = $this->loadNavigationForPage(
        $pageUuid,
        $contextId
    );

    /*
     * Ohne neuen Container bleibt der vorhandene Eintrag unverändert.
     */
    if ($navigationNewContainer === '') {
        return [
            'success' => true,
            'existing' => true,
            ...$existingNavigation,
        ];
    }

    /*
     * Vorhandene UUID weiterverwenden.
     */
    $existingNavigationUuid = $existingNavigation['nav_uuid']
        ?? $existingNavigation['navigation_uuid']
        ?? null;

    if ($existingNavigationUuid === null) {
        throw new RuntimeException(
            'NavigationGenerator: UUID der vorhandenen Navigation fehlt.'
        );
    }
}

/*
 * ---------------------------------------------------------
 * Translation-Placeholder prüfen
 * ---------------------------------------------------------
 */

if ($translationPlaceholder === '') {
    $translationPlaceholder = 'PAGE_'
        .strtoupper(
            preg_replace(
                '/[^A-Za-z0-9]+/',
                '_',
                trim($pageSlug)
            )
        )
        .'_LABEL';
}

$this->ensureTranslationPlaceholder(
    $translationPlaceholder
);

/*
 * ---------------------------------------------------------
 * Parent prüfen
 * ---------------------------------------------------------
 */

/*
 * ---------------------------------------------------------
 * Neuen Navigation-Container vorbereiten
 * ---------------------------------------------------------
 */

if ($parentId !== '') {
    $this->assertParentExists(
        $parentId,
        $contextId
    );
}

if ($navigationNewContainer !== '') {

    $containerLabel = trim($navigationNewContainer);

    if ($containerLabel === '') {
        throw new RuntimeException(
            'NavigationGenerator: Container-Name darf nicht leer sein.'
        );
    }

    $containerTranslationKey = strtoupper(
        preg_replace(
            '/[^A-Za-z0-9]+/',
            '_',
            $containerLabel
        )
    ).'_TRANSLATION';

    $containerUuid = $this->uuidV4();

    $containerPosition = $parentId === ''
        ? 'main'
        : 'sub';

    $containerSortOrder = $this->nextSortOrder(
        $containerParentId ?? '',
        $contextId
    );

    $parentId = $containerUuid;
    $position = 'sub';
}

$this->assertSlugExists(
    $navigationSlug
);

        /*
         * ---------------------------------------------------------
         * Sort Order
         * ---------------------------------------------------------
         */

        if ($sortOrder === null) {
            $sortOrder = $this->nextSortOrder(
                $parentId,
                $contextId
            );
        }

        /*
         * ---------------------------------------------------------
         * Navigation UUID
         * ---------------------------------------------------------
         */

        $navigationUuid = $this->uuidV4();

        /*
         * ---------------------------------------------------------
         * Insert
         * ---------------------------------------------------------
         */

        $this->db->begin_transaction();

        try {

            error_log(
                'PAGE NAVIGATION INSERT VALUES: '
                .var_export([
                    'navigationUuid' => $navigationUuid,
                    'parentId' => $parentId,
                    'position' => $position,
                    'pageUuid' => $pageUuid,
                    'pageSlug' => $pageSlug,
                ], true)
            );

            if ($containerUuid !== null) {

                $pageGenerator = new PageGenerator(
                    $this->db
                );

                $pageGenerator->createNavigationTranslation(
                    $containerTranslationKey,
                    $navigationNewContainer
                );

                $this->insertContainerNavigation(
                    navigationUuid: $containerUuid,
                    parentId: $containerParentId,
                    position: $containerPosition,
                    translationPlaceholder: $containerTranslationKey,
                    sortOrder: $containerSortOrder,
                    enabled: $enabled,
                    align: $align,
                    contextId: $contextId,
                    permissionId: $permissionId,
                    authVisibility: $authVisibility
                );
            }

            if ($existingNavigationExists) {

                /*
                 * Vorhandenen Seiteneintrag dem neuen Container zuordnen.
                 * Translation-Key und SEO-Slug bleiben unverändert.
                 */
                $this->updateExistingNavigationParent(
                    parentId: $containerUuid,
                    pageUuid: $pageUuid,
                    contextId: $contextId
                );

            } else {

                $this->insertNavigation(
                    navigationUuid: $navigationUuid,
                    parentId: $parentId !== ''
                    ? $parentId
                    : null,
                    position: $position,
                    pageUuid: $pageUuid,
                    pageSlug: $pageSlug,
                    translationKey: $translationPlaceholder,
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
                    $existingNavigationExists
                    ? $existingNavigationUuid
                    : $navigationUuid,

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
                    $translationPlaceholder,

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
                slug
            FROM page
            WHERE page_uuid = ?
            LIMIT 1
        ';

        $stmt = $this->db->prepare($sql);

        if (! $stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare Page-Abfrage fehlgeschlagen: '
                .$this->db->error
            );
        }

        $stmt->bind_param(
            's',
            $pageUuid
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Page-Abfrage fehlgeschlagen: '
                .$error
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

        if (! $stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare Parent-Abfrage fehlgeschlagen: '
                .$this->db->error
            );
        }

        $stmt->bind_param(
            'ss',
            $parentId,
            $contextId
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Parent-Abfrage fehlgeschlagen: '
                .$error
            );
        }

        $result = $stmt->get_result();

        $exists =
            $result !== false
            && $result->num_rows > 0;

        $stmt->close();

        if (! $exists) {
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

        if (! $stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare Slug-Abfrage fehlgeschlagen: '
                .$this->db->error
            );
        }

        $stmt->bind_param(
            's',
            $slug
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Slug-Abfrage fehlgeschlagen: '
                .$error
            );
        }

        $result = $stmt->get_result();

        $exists =
            $result !== false
            && $result->num_rows > 0;

        $stmt->close();

        if (! $exists) {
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
        ?string $pageUuid,
        string $contextId
    ): bool {
        $sql = '
            SELECT nav_uuid
            FROM navigation
            WHERE fk_page_uuid = ?
              AND context_id = ?
            LIMIT 1
        ';

        $stmt = $this->db->prepare($sql);

        if (! $stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare Navigation-Prüfung fehlgeschlagen: '
                .$this->db->error
            );
        }

        $stmt->bind_param(
            'ss',
            $pageUuid,
            $contextId
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Navigation-Prüfung fehlgeschlagen: '
                .$error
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
    private function nextSortOrder(
        string $parentId,
        string $contextId
    ): int {
        if ($parentId === '') {
            $sql = '
                SELECT COALESCE(
                    MAX(sort_order),
                    -1
                ) + 1 AS next_sort
                FROM navigation
                WHERE parent_id IS NULL
                  AND context_id = ?
            ';

            $stmt = $this->db->prepare($sql);

            if (! $stmt) {
                throw new RuntimeException(
                    'NavigationGenerator: Prepare Sort-Abfrage fehlgeschlagen: '
                    .$this->db->error
                );
            }

            $stmt->bind_param(
                's',
                $contextId
            );
        } else {
            $sql = '
                SELECT COALESCE(
                    MAX(sort_order),
                    -1
                ) + 1 AS next_sort
                FROM navigation
                WHERE parent_id = ?
                  AND context_id = ?
            ';

            $stmt = $this->db->prepare($sql);

            if (! $stmt) {
                throw new RuntimeException(
                    'NavigationGenerator: Prepare Sort-Abfrage fehlgeschlagen: '
                    .$this->db->error
                );
            }

            $stmt->bind_param(
                'ss',
                $parentId,
                $contextId
            );
        }

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Sort-Abfrage fehlgeschlagen: '
                .$error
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

        if (! $stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Translation-Placeholder konnte nicht vorbereitet werden: '
                .$this->db->error
            );
        }

        $stmt->bind_param(
            's',
            $placeholder
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Translation-Placeholder konnte nicht angelegt werden: '
                .$error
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

        foreach (['de', 'en', 'fr'] as $languageId) {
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

            if (! $stmt) {
                throw new RuntimeException(
                    'NavigationGenerator: Translation konnte nicht vorbereitet werden: '
                    .$this->db->error
                );
            }

            $stmt->bind_param(
                'ssss',
                $translationUuid,
                $placeholder,
                $languageId,
                $label
            );

            if (! $stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();

                throw new RuntimeException(
                    'NavigationGenerator: Translation konnte nicht angelegt werden: '
                    .$error
                );
            }

            $stmt->close();
        }
    }

    /**
     * Fügt einen reinen Navigations-Container ein.
     *
     * Der Container ist nicht an eine Page gebunden.
     */


    /**
     * Ordnet einen bereits vorhandenen Seiteneintrag
     * einem neu angelegten Container unter.
     *
     * Andere Eigenschaften bleiben unverändert.
     */
    private function updateExistingNavigationParent(
        ?string $parentId,
        ?string $pageUuid,
        string $contextId
    ): void {

        $sql = '
            UPDATE navigation
            SET
                parent_id = ?,
                position = "sub"
            WHERE
                fk_page_uuid = ?
                AND context_id = ?
                AND is_container = 0
        ';

        $stmt = $this->db->prepare($sql);

        if (! $stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare Navigation-Update fehlgeschlagen: '
                .$this->db->error
            );
        }

        $stmt->bind_param(
            'sss',
            $parentId,
            $pageUuid,
            $contextId
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Navigation-Update fehlgeschlagen: '
                .$error
            );
        }

        $stmt->close();
    }

    private function insertContainerNavigation(
        string $navigationUuid,
        ?string $parentId,
        string $position,
        string $translationPlaceholder,
        int $sortOrder,
        bool $enabled,
        string $align,
        string $contextId,
        string $permissionId,
        string $authVisibility
    ): void {

        error_log(
            'CONTAINER INSERT VALUES: '
            .var_export([
                'align' => $align,
                'contextId' => $contextId,
                'authVisibility' => $authVisibility,
                'position' => $position,
                'enabled' => $enabled,
            ], true)
        );
        $sql = '
            INSERT INTO navigation (
                nav_uuid,
                parent_id,
                is_container,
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
            ) VALUES (?, ?, 1, ?, NULL, NULL, ?, ?, ?, ?, ?, ?, ?)
        ';

        $stmt = $this->db->prepare($sql);

        if (! $stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare Container-Insert fehlgeschlagen: '
                .$this->db->error
            );
        }

        $stmt->bind_param(
            'ssssiissss',
            $navigationUuid,
            $parentId,
            $position,
            $translationPlaceholder,
            $sortOrder,
            $enabled,
            $align,
            $contextId,
            $permissionId,
            $authVisibility,
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Container konnte nicht angelegt werden: '
                .$error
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
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ';

        $stmt = $this->db->prepare($sql);

        if (! $stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare Navigation-Insert fehlgeschlagen: '
                .$this->db->error
            );
        }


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

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Navigation konnte nicht angelegt werden: '
                .$error
            );
        }

        $stmt->close();

        error_log(
            'NAVIGATION INSERT RESULT: '
            .json_encode([
                'pageUuid' => $pageUuid,
                'contextId' => $contextId,
                'affectedRows' => $this->db->affected_rows,
            ])
        );
    }

    /**
     * Lädt den vorhandenen Navigationseintrag einer Page.
     *
     * @return array<string,mixed>
     */
    public function loadNavigationForPage(
        string $pageUuid,
        string $contextId
    ): array {
        error_log(
            'LOAD NAVIGATION PARAMS: '
            .json_encode([
                'pageUuid' => $pageUuid,
                'contextId' => $contextId,
            ])
        );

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
              AND context_id = ?
            LIMIT 1
        ';

        $stmt = $this->db->prepare($sql);

        if (! $stmt) {
            throw new RuntimeException(
                'NavigationGenerator: Prepare Navigation-Laden fehlgeschlagen: '
                .$this->db->error
            );
        }

        $stmt->bind_param(
            'ss',
            $pageUuid,
            $contextId
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'NavigationGenerator: Navigation-Laden fehlgeschlagen: '
                .$error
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

        if (! is_array($row)) {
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
     * Nullable Integer.
     */
    private function nullableInt(
        mixed $value
    ): ?int {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (
            is_string($value)
            && preg_match(
                '/^-?\d+$/',
                trim($value)
            )
        ) {
            return (int) $value;
        }

        throw new RuntimeException(
            'NavigationGenerator: Ungültiger Sortierwert.'
        );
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
