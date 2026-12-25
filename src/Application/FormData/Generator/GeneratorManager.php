<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Generator;

use mysqli;
use RuntimeException;

final class GeneratorManager
{
    private mysqli $db;
    private array $validPageContexts;

    public function __construct(
        mysqli $db,
        array $validPageContexts = []
    ) {
        $this->db = $db;
        $this->validPageContexts = $validPageContexts;
    }

    /**
     * Führt die komplette Generator-Kette aus.
     *
     * @param array<string,mixed> $config
     * @return array<string,mixed>
     */
    public function generate(array $config): array
    {
        $config = $this->normalizeConfig($config);

        $this->validateConfig($config);

        $results = [
            'page' => null,
            'navigation' => null,
            'form' => null,
            'css' => null,
            'plugin' => null,
            'page_config' => null,
        ];

        /*
         * ---------------------------------------------------------
         * 1. PAGE
         * ---------------------------------------------------------
         */

        if ($config['generate_page'] === true) {
            $pageGenerator = new PageGenerator(
                $this->db,
                $this->validPageContexts
            );

            $pageResult = $pageGenerator->generate($config);

            if (empty($pageResult['page_uuid'])) {
                throw new RuntimeException(
                    'GeneratorManager: PageGenerator hat keine page_uuid zurückgegeben.'
                );
            }

            $config['page_uuid'] = (string) $pageResult['page_uuid'];

            $config['page_slug'] = (string) (
                $pageResult['page_slug']
                ?? $pageResult['slug']
                ?? ''
            );

            if ($config['page_slug'] === '') {
                throw new RuntimeException(
                    'GeneratorManager: PageGenerator hat keinen page_slug zurückgegeben.'
                );
            }

            $results['page'] = $pageResult;

            $config['navigation_translation_placeholder'] =
                (string) ($pageResult['translation_placeholder'] ?? '');

            if ($config['navigation_translation_placeholder'] === '') {
                throw new RuntimeException(
                    'GeneratorManager: PageGenerator hat keinen Translation-Placeholder zurückgegeben.'
                );
            }

        } else {
            /*
             * -----------------------------------------------------
             * VORHANDENE PAGE LADEN
             * -----------------------------------------------------
             */

            $pageResult = $this->loadExistingPage($config['page']);

            $config['page_uuid'] = (string) $pageResult['page_uuid'];
            $config['page_slug'] = (string) $pageResult['slug'];

            /*
             * Nicht angegebene Page-Werte aus der bestehenden
             * Page übernehmen.
             */
            if (empty($config['_context_provided'])) {
                $config['context'] = $pageResult['context'];
            }

            if (empty($config['_permission_provided'])) {
                $config['required_permission_id'] =
                    $pageResult['required_permission_id'];
            }

            if (empty($config['_nav_id_provided'])) {
                $config['nav_id'] = $pageResult['nav_id'];
            }

            if (empty($config['_auth_visibility_provided'])) {
                $config['auth_visibility'] =
                    $pageResult['auth_visibility'];
            }

            if (empty($config['_page_css_provided'])) {
                $config['page_css_id'] = $pageResult['page_css_id'];
            }

            if (empty($config['_meta_title_provided'])) {
                $config['meta_title'] = $pageResult['meta_title'];
            }

            if (empty($config['_meta_description_provided'])) {
                $config['meta_description'] =
                    $pageResult['meta_description'];
            }

            if (empty($config['_enabled_provided'])) {
                $config['enabled'] = (bool) $pageResult['enabled'];
            }

            if (empty($config['_sort_order_provided'])) {
                $config['sort_order'] = $pageResult['sort_order'];
            }

            $this->updateExistingPage($config);

            $results['page'] = $this->loadExistingPage(
                $config['page_uuid']
            );

            // Navigation wird anschließend durch NavigationGenerator geprüft.
            // Falls sie fehlt, wird sie dort neu angelegt.
        }

        /*
         * ---------------------------------------------------------
         * 2. NAVIGATION
         * ---------------------------------------------------------
         *
         * Die Datenbank entscheidet, ob die Navigation bereits
         * vorhanden ist. Ein fehlender Datensatz wird angelegt.
         */

        $navigationGenerator = new NavigationGenerator($this->db);

        $navigationConfig = $config;

        $navigationConfig['page_uuid'] = $config['page_uuid'];
        $navigationConfig['page_slug'] = $config['page_slug'];

        $results['navigation'] = $navigationGenerator->generate(
            $navigationConfig
        );

        /*
         * ---------------------------------------------------------
         * 3. JSON FORM
         * ---------------------------------------------------------
         */

        $table = $config['table'];

        $parts = preg_split('/[^a-zA-Z0-9]+/', $table);
        $className = '';

        foreach ($parts as $part) {
            if ($part !== '') {
                $className .= ucfirst(strtolower($part));
            }
        }

        $handler = [
            'ordner_type' => 'FormData',
            'module' => 'Handler\\'.$className,
            'handler_class' => $className.'Handler',
        ];

        $jsonFormGenerator = new JsonFormGenerator($this->db);

        $formResult = $jsonFormGenerator->generate([
            'table' => $config['table'],
            'form_handler' => $config['form_handler'],
            'input_output_list' => $config['input_output_list'],
            'save_key' => $config['save_key'],
            'context' => $config['context'],
            'handler' => $handler,
        ]);

        if (
            ! isset($formResult['content_uuid'])
            && ! isset($formResult['plugin_content_uuid'])
        ) {
            throw new RuntimeException(
                'GeneratorManager: JsonFormGenerator hat keine Content-UUID zurückgegeben.'
            );
        }

        $pluginContentUuid = (string) (
            $formResult['plugin_content_uuid']
            ?? $formResult['content_uuid']
            ?? ''
        );

        if ($pluginContentUuid === '') {
            throw new RuntimeException(
                'GeneratorManager: Ungültige Plugin-Content-UUID.'
            );
        }

        $config['plugin_content_uuid'] = $pluginContentUuid;

        $results['form'] = $formResult;

        $cssGenerator = new FormCssGenerator($this->db);
        $results['css'] = $cssGenerator->generate($config);
        $config['page_css_id'] = $results['css']['page_css_id'];

        /*
         * ---------------------------------------------------------
         * 4. PLUGIN ERZEUGEN UND REGISTRIEREN
         * ---------------------------------------------------------
         */

        $pluginGenerator = new PluginRegistrationGenerator($this->db);

        $plugin = $pluginGenerator->generate([
            'table' => $config['table'],
            //  'form_type'    => $config['form_type'],
            'form_handler' => $config['form_handler'],
            'save_key' => $config['save_key'],
        ]);

        $registeredPlugin = $pluginGenerator->register($plugin);

        if (empty($registeredPlugin['plugin_uuid'])) {
            throw new RuntimeException(
                'GeneratorManager: PluginRegistrationGenerator hat keine plugin_uuid zurückgegeben.'
            );
        }

        $config['plugin_uuid'] = (string) $registeredPlugin['plugin_uuid'];

        $results['plugin'] = $registeredPlugin;

        /*
         * ---------------------------------------------------------
         * 4a. POST ENTRY PLUGIN
         * ---------------------------------------------------------
         */

        /*
         * ---------------------------------------------------------
         * 5. PAGE CONFIG
         * ---------------------------------------------------------
         */

        $pageConfigGenerator = new PageConfigGenerator($this->db);

        $results['page_config'] = $pageConfigGenerator->generate([
            'page_uuid' => $config['page_uuid'],
            'plugin_uuid' => $config['plugin_uuid'],
            'plugin_content_uuid' => $config['plugin_content_uuid'],
            'content_label' => $this->contentLabelForContext(
                $config['context'],
                $config['save_key']
            ),
            'input_output_list' => $config['input_output_list'],
        ]);

        /*
         * ---------------------------------------------------------
         * 6. RESULT
         * ---------------------------------------------------------
         */

        return [
            'success' => true,
            'message' => 'Generator erfolgreich ausgeführt.',
            'config' => $config,
            'results' => $results,
        ];
    }

    /**
     * Normalisiert die Generator-Konfiguration.
     *
     * @param array<string,mixed> $config
     * @return array<string,mixed>
     */
    private function normalizeConfig(array $config): array
    {
        /*
         * ---------------------------------------------------------
         * BASIS
         * ---------------------------------------------------------
         */

        $config['table'] = $this->stringValue(
            $config['table'] ?? $config['db_table'] ?? ''
        );

        //  $config['form_type'] = $this->stringValue(
        //     $config['form_type'] ?? 'entry'
        // );

        $config['save_key'] = $this->stringValue(
            $config['save_key'] ?? ''
        );

        $config['form_handler'] = $this->stringValue(
            $config['form_handler'] ?? 'entry'
        );

        $config['input_output_list'] = $this->boolValue(
            $config['input_output_list'] ?? false
        );

        /*
         * ---------------------------------------------------------
         * PAGE
         * ---------------------------------------------------------
         */

        $config['own_page'] = $this->boolValue(
            $config['own_page'] ?? false
        );

        $config['generate_page'] = $this->boolValue(
            $config['generate_page']
            ?? $config['own_page']
            ?? false
        );

        $config['page'] = $this->nullableString(
            $config['page'] ?? null
        );

        $config['slug_mode'] = $this->stringValue(
            $config['slug_mode'] ?? 'new'
        );

        $config['slug'] = $this->nullableString(
            $config['slug'] ?? null
        );

        $config['new_slug'] = $this->nullableString(
            $config['new_slug'] ?? null
        );

        /*
         * ---------------------------------------------------------
         * PAGE-EINSTELLUNGEN
         * ---------------------------------------------------------
         */

        $config['_context_provided'] =
            array_key_exists('context', $config);

        $config['_permission_provided'] =
            array_key_exists('required_permission_id', $config);

        $config['_nav_id_provided'] =
            array_key_exists('nav_id', $config);

        $config['_auth_visibility_provided'] =
            array_key_exists('auth_visibility', $config);

        $config['_page_css_provided'] =
            array_key_exists('page_css_id', $config);

        $config['_meta_title_provided'] =
            array_key_exists('meta_title', $config);

        $config['_meta_description_provided'] =
            array_key_exists('meta_description', $config);

        $config['_enabled_provided'] =
            array_key_exists('enabled', $config);

        $config['_sort_order_provided'] =
            array_key_exists('sort_order', $config);

        $config['context'] = $this->stringValue(
            $config['context'] ?? 'frontend'
        );

        $config['nav_id'] = $this->stringValue(
            $config['nav_id'] ?? ''
        );

        $config['required_permission_id'] = $this->nullableString(
            $config['required_permission_id'] ?? null
        );

        $config['auth_visibility'] = $this->stringValue(
            $config['auth_visibility'] ?? 'public'
        );

        $config['page_css_id'] = $this->nullableString(
            $config['page_css_id'] ?? null
        );

        $config['meta_title'] = $this->nullableString(
            $config['meta_title'] ?? null
        );

        $config['meta_description'] = $this->nullableString(
            $config['meta_description'] ?? null
        );

        $config['enabled'] = $this->boolValue(
            $config['enabled'] ?? true
        );

        $config['sort_order'] = $this->intValue(
            $config['sort_order'] ?? 0
        );

        /*
         * ---------------------------------------------------------
         * NAVIGATION
         * ---------------------------------------------------------
         */

        $config['create_navigation'] = $this->boolValue(
            $config['create_navigation'] ?? false
        );

        $config['navigation'] = $this->stringValue(
            $config['navigation'] ?? 'none'
        );

        $config['navigation_parent_id'] = $this->nullableString(
            $config['navigation_parent_id'] ?? null
        );

        $config['new_navigation_container'] = $this->nullableString(
            $config['new_navigation_container'] ?? null
        );

        $config['navigation_slug'] = $this->nullableString(
            $config['navigation_slug'] ?? null
        );

        $config['navigation_translation_placeholder'] =
            $this->nullableString(
                $config['navigation_translation_placeholder'] ?? null
            );

        $config['navigation_sort_order'] = $this->intValue(
            $config['navigation_sort_order'] ?? 0
        );

        $config['navigation_enabled'] = $this->boolValue(
            $config['navigation_enabled'] ?? true
        );

        $navigationAlignDefault = $this->getColumnDefault(
            'navigation',
            'nav_align'
        );

        $config['navigation_align'] = $this->stringValue(
            $config['navigation_align']
            ?? $navigationAlignDefault
            ?? ''
        );

        /*
         * ---------------------------------------------------------
         * NAVIGATION CONTEXT
         * ---------------------------------------------------------
         *
         * Wichtig:
         * navigation_context_id kommt direkt aus der
         * Generator-Konfiguration.
         *
         * Keine Ableitung aus page.context.
         * Keine Zuordnung über nav_id.
         * Keine Abfrage über navigation.nav_uuid.
         */

        $config['navigation_context_id'] = $this->stringValue(
            $config['navigation_context_id'] ?? ''
        );

        /*
         * Die Berechtigung der Navigation ist unabhängig
         * von der Berechtigung der Page.
         */

        $config['navigation_permission_id'] = $this->nullableString(
            $config['navigation_permission_id'] ?? null
        );

        $config['navigation_auth_visibility'] = $this->stringValue(
            $config['navigation_auth_visibility'] ?? 'public'
        );

        /*
         * ---------------------------------------------------------
         * INTERNE WERTE
         * ---------------------------------------------------------
         */

        $config['page_uuid'] = $this->nullableString(
            $config['page_uuid'] ?? null
        );

        $config['page_slug'] = $this->nullableString(
            $config['page_slug'] ?? null
        );

        $config['plugin_uuid'] = $this->nullableString(
            $config['plugin_uuid'] ?? null
        );

        $config['plugin_content_uuid'] = $this->nullableString(
            $config['plugin_content_uuid'] ?? null
        );

        return $config;
    }

    /**
     * Validiert die Generator-Konfiguration.
     *
     * @param array<string,mixed> $config
     */
    private function validateConfig(array $config): void
    {
        /*
         * ---------------------------------------------------------
         * BASIS
         * ---------------------------------------------------------
         */

        if ($config['table'] === '') {
            throw new RuntimeException(
                'GeneratorManager: Keine Datenbanktabelle angegeben.'
            );
        }

        if ($config['save_key'] === '') {
            throw new RuntimeException(
                'GeneratorManager: Kein save_key angegeben.'
            );
        }

        if (! preg_match('/^[a-zA-Z0-9_]+$/', $config['save_key'])) {
            throw new RuntimeException(
                'GeneratorManager: Ungültiger save_key "'.
                $config['save_key'].'".'
            );
        }

        if (
            $config['form_type'] !== 'entry'
            && $config['form_type'] !== 'simple'
        ) {
            //  throw new RuntimeException(
            //     'GeneratorManager: Ungültiger form_type "' .
            //    $config['form_type'] . '".'
            //  );
        }

        if (
            $config['form_handler'] !== 'entry'
            && $config['form_handler'] !== 'formular'
        ) {
            throw new RuntimeException(
                'GeneratorManager: Ungültiger form_handler "'.
                $config['form_handler'].'".'
            );
        }

        /*
         * ---------------------------------------------------------
         * PAGE CONTEXT
         * ---------------------------------------------------------
         */

        if ($config['context'] === '') {
            throw new RuntimeException(
                'GeneratorManager: Page-Kontext darf nicht leer sein.'
            );
        }

        if (! $this->contextExists($config['context'])) {
            throw new RuntimeException(
                'GeneratorManager: Page-Kontext "'.
                $config['context'].
                '" ist nicht in context_placeholder vorhanden.'
            );
        }

        if (
            $config['auth_visibility'] !== 'public'
            && $config['auth_visibility'] !== 'guest'
            && $config['auth_visibility'] !== 'logged_in'
        ) {
            throw new RuntimeException(
                'GeneratorManager: Ungültige auth_visibility "'.
                $config['auth_visibility'].'".'
            );
        }

        if ($config['sort_order'] < 0) {
            throw new RuntimeException(
                'GeneratorManager: sort_order darf nicht negativ sein.'
            );
        }

        if (
            $config['meta_title'] !== null
            && mb_strlen($config['meta_title']) > 150
        ) {
            throw new RuntimeException(
                'GeneratorManager: meta_title ist zu lang.'
            );
        }

        if (
            $config['meta_description'] !== null
            && mb_strlen($config['meta_description']) > 255
        ) {
            throw new RuntimeException(
                'GeneratorManager: meta_description ist zu lang.'
            );
        }

        /*
         * ---------------------------------------------------------
         * OWN PAGE
         * ---------------------------------------------------------
         */

        if ($config['generate_page'] === true) {
            if ($config['slug_mode'] === 'existing') {
                if (
                    $config['slug'] === null
                    || $config['slug'] === ''
                ) {
                    throw new RuntimeException(
                        'GeneratorManager: Bei slug_mode=existing muss ein Slug angegeben werden.'
                    );
                }
            } elseif ($config['slug_mode'] === 'new') {
                if (
                    $config['new_slug'] === null
                    || $config['new_slug'] === ''
                ) {
                    throw new RuntimeException(
                        'GeneratorManager: Bei slug_mode=new muss ein neuer Slug angegeben werden.'
                    );
                }
            } else {
                throw new RuntimeException(
                    'GeneratorManager: Ungültiger slug_mode "'.
                    $config['slug_mode'].'".'
                );
            }

            if ($config['nav_id'] === '') {
                throw new RuntimeException(
                    'GeneratorManager: Für eine neue Page muss nav_id angegeben werden.'
                );
            }
        } else {
            if (
                $config['page'] === null
                || $config['page'] === ''
            ) {
                throw new RuntimeException(
                    'GeneratorManager: Keine vorhandene Page angegeben.'
                );
            }
        }

        /*
         * ---------------------------------------------------------
         * NAVIGATION
         * ---------------------------------------------------------
         */

        if ($config['create_navigation'] === true) {
            if ($config['navigation_sort_order'] < 0) {
                throw new RuntimeException(
                    'GeneratorManager: navigation_sort_order darf nicht negativ sein.'
                );
            }

            $navigationAlignValues = $this->getEnumValues(
                'navigation',
                'nav_align'
            );

            if (
                $navigationAlignValues === []
                || ! in_array(
                    $config['navigation_align'],
                    $navigationAlignValues,
                    true
                )
            ) {
                throw new RuntimeException(
                    'GeneratorManager: Ungültiger Wert für navigation_align.'
                );
            }

            if (
                $config['navigation_auth_visibility'] !== 'public'
                && $config['navigation_auth_visibility'] !== 'guest'
                && $config['navigation_auth_visibility'] !== 'logged_in'
            ) {
                throw new RuntimeException(
                    'GeneratorManager: Ungültige Navigation auth_visibility.'
                );
            }

            if ($config['navigation_context_id'] === '') {
                throw new RuntimeException(
                    'GeneratorManager: navigation_context_id muss in der Generator-Konfiguration angegeben werden.'
                );
            }

            if (! $this->contextExists($config['navigation_context_id'])) {
                throw new RuntimeException(
                    'GeneratorManager: Navigation-Kontext "'.
                    $config['navigation_context_id'].
                    '" ist nicht in context_placeholder vorhanden.'
                );
            }
        }
    }

    /**
     * Prüft, ob ein Kontext in context_placeholder existiert.
     */
    private function contextExists(string $context): bool
    {
        $sql = '
            SELECT id
            FROM context_placeholder
            WHERE id = ?
            LIMIT 1
        ';

        $stmt = $this->db->prepare($sql);

        if (! $stmt) {
            throw new RuntimeException(
                'GeneratorManager: Context-Prüfung konnte nicht vorbereitet werden: '.
                $this->db->error
            );
        }

        $stmt->bind_param('s', $context);

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'GeneratorManager: Context-Prüfung fehlgeschlagen: '.$error
            );
        }

        $result = $stmt->get_result();
        $exists = $result !== false && $result->num_rows > 0;

        $stmt->close();

        return $exists;
    }

    /**
     * Aktualisiert eine vorhandene Page.
     *
     * @param array<string,mixed> $config
     */
    private function updateExistingPage(array $config): void
    {
        $pageUuid = (string) ($config['page_uuid'] ?? '');

        if ($pageUuid === '') {
            throw new RuntimeException(
                'GeneratorManager: Keine page_uuid zum Aktualisieren angegeben.'
            );
        }

        $requiredPermissionId = $this->nullableString(
            $config['required_permission_id'] ?? null
        );

        $pageCssId = $this->nullableString(
            $config['page_css_id'] ?? null
        );

        $metaTitle = $this->nullableString(
            $config['meta_title'] ?? null
        );

        $metaDescription = $this->nullableString(
            $config['meta_description'] ?? null
        );

        $enabled = ! empty($config['enabled']) ? 1 : 0;

        $sortOrder = (int) ($config['sort_order'] ?? 0);

        $context = (string) ($config['context'] ?? 'frontend');

        $navId = (string) ($config['nav_id'] ?? '');

        $authVisibility = (string) (
            $config['auth_visibility'] ?? 'public'
        );

        $sql = '
            UPDATE page
            SET
                required_permission_id = ?,
                page_css_id = ?,
                meta_title = ?,
                meta_description = ?,
                enabled = ?,
                sort_order = ?,
                context = ?,
                nav_id = ?,
                auth_visibility = ?
            WHERE page_uuid = ?
        ';

        $stmt = $this->db->prepare($sql);

        if (! $stmt) {
            throw new RuntimeException(
                'GeneratorManager: Prepare Page UPDATE fehlgeschlagen: '.
                $this->db->error
            );
        }

        $stmt->bind_param(
            'ssssiissss',
            $requiredPermissionId,
            $pageCssId,
            $metaTitle,
            $metaDescription,
            $enabled,
            $sortOrder,
            $context,
            $navId,
            $authVisibility,
            $pageUuid
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'GeneratorManager: Page UPDATE fehlgeschlagen: '.$error
            );
        }

        $stmt->close();
    }

    /**
     * Lädt eine vorhandene Page vollständig.
     *
     * @return array<string,mixed>
     */
    private function loadExistingPage(?string $page): array
    {
        if ($page === null || $page === '') {
            throw new RuntimeException(
                'GeneratorManager: Keine Page zum Laden angegeben.'
            );
        }

        $sql = '
            SELECT
                page_uuid,
                slug,
                name,
                required_permission_id,
                page_css_id,
                meta_title,
                meta_description,
                enabled,
                sort_order,
                context,
                nav_id,
                auth_visibility
            FROM page
            WHERE page_uuid = ?
            LIMIT 1
        ';

        $stmt = $this->db->prepare($sql);

        if (! $stmt) {
            throw new RuntimeException(
                'GeneratorManager: Prepare Page SELECT fehlgeschlagen: '.
                $this->db->error
            );
        }

        $stmt->bind_param('s', $page);

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'GeneratorManager: Page SELECT fehlgeschlagen: '.$error
            );
        }

        $result = $stmt->get_result();

        if ($result === false || $result->num_rows === 0) {
            $stmt->close();

            throw new RuntimeException(
                'GeneratorManager: Page "'.$page.'" wurde nicht gefunden.'
            );
        }

        $row = $result->fetch_assoc();

        $stmt->close();

        if (! is_array($row)) {
            throw new RuntimeException(
                'GeneratorManager: Ungültige Page-Daten.'
            );
        }

        return [
            'page_uuid' => (string) ($row['page_uuid'] ?? ''),
            'slug' => (string) ($row['slug'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),

            'required_permission_id' =>
                $row['required_permission_id'] !== null
                ? (string) $row['required_permission_id']
                : null,

            'page_css_id' =>
                $row['page_css_id'] !== null
                ? (string) $row['page_css_id']
                : null,

            'meta_title' =>
                $row['meta_title'] !== null
                ? (string) $row['meta_title']
                : null,

            'meta_description' =>
                $row['meta_description'] !== null
                ? (string) $row['meta_description']
                : null,

            'enabled' => (int) ($row['enabled'] ?? 0),
            'sort_order' => (int) ($row['sort_order'] ?? 0),
            'context' => (string) ($row['context'] ?? 'frontend'),
            'nav_id' => (string) ($row['nav_id'] ?? ''),
            'auth_visibility' => (string) ($row['auth_visibility'] ?? 'public'),
        ];
    }

    /**
     * Liefert den Default-Wert einer DB-Spalte.
     */
    private function getColumnDefault(
        string $table,
        string $column
    ): ?string {
        $sql = '
            SELECT COLUMN_DEFAULT
            FROM information_schema.columns
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
              AND COLUMN_NAME = ?
            LIMIT 1
        ';

        $stmt = $this->db->prepare($sql);

        if (! $stmt) {
            throw new RuntimeException(
                'GeneratorManager: Spalten-Default konnte nicht vorbereitet werden: '.
                $this->db->error
            );
        }

        $stmt->bind_param('ss', $table, $column);

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'GeneratorManager: Spalten-Default konnte nicht gelesen werden: '.
                $error
            );
        }

        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;

        $stmt->close();

        if (! $row || $row['COLUMN_DEFAULT'] === null) {
            return null;
        }

        return (string) $row['COLUMN_DEFAULT'];
    }

    /**
     * Liefert die ENUM-Werte einer DB-Spalte.
     *
     * @return array<int,string>
     */
    private function getEnumValues(
        string $table,
        string $column
    ): array {
        $sql = '
            SELECT COLUMN_TYPE
            FROM information_schema.columns
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
              AND COLUMN_NAME = ?
            LIMIT 1
        ';

        $stmt = $this->db->prepare($sql);

        if (! $stmt) {
            throw new RuntimeException(
                'GeneratorManager: ENUM-Spalte konnte nicht vorbereitet werden: '.
                $this->db->error
            );
        }

        $stmt->bind_param('ss', $table, $column);

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'GeneratorManager: ENUM-Spalte konnte nicht gelesen werden: '.
                $error
            );
        }

        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;

        $stmt->close();

        if (! $row) {
            return [];
        }

        $columnType = strtolower(
            trim((string) $row['COLUMN_TYPE'])
        );

        if (! str_starts_with($columnType, 'enum(')) {
            return [];
        }

        preg_match_all(
            "/'((?:[^'\\\\]|\\\\.)*)'/",
            $columnType,
            $matches
        );

        return array_map(
            static fn (string $value): string => stripcslashes($value),
            $matches[1] ?? []
        );
    }

    private function contentLabelForContext(
        string $context,
        string $saveKey
    ): string {
        $context = strtolower(trim($context));
        $saveKey = trim($saveKey);

        return $context === ''
            ? $saveKey
            : $context.'-'.$saveKey;
    }

    /**
     * Stringwert.
     */
    private function stringValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_scalar($value)) {
            return trim((string) $value);
        }

        return '';
    }

    /**
     * Nullable String.
     */
    private function nullableString(mixed $value): ?string
    {
        $value = $this->stringValue($value);

        return $value === '' ? null : $value;
    }

    /**
     * Booleanwert.
     */
    private function boolValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return ((int) $value) === 1;
        }

        if (is_string($value)) {
            return in_array(
                strtolower(trim($value)),
                ['1', 'true', 'yes', 'ja', 'on'],
                true
            );
        }

        return false;
    }

    /**
     * Integerwert.
     */
    private function intValue(mixed $value): int
    {
        if (
            is_int($value)
            || is_float($value)
            || is_string($value)
        ) {
            return (int) $value;
        }

        return 0;
    }
}
