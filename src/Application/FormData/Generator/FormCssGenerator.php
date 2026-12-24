<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Generator;

use mysqli;
use RuntimeException;

final class FormCssGenerator
{
    public function __construct(
        private readonly mysqli $db
    ) {
    }

    /**
     * Erzeugt eine tabellenspezifische Stylesheet-Datei.
     *
     * @param array<string,mixed> $config
     * @return array{success:bool,filename:string,path:string,backup:?string,page_css_id:string}
     */
    public function generate(array $config): array
    {
        $table = trim((string) ($config['table'] ?? ''));

        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $table)) {
            throw new RuntimeException(
                'FormCssGenerator: Ungültiger Datenbanktabellenname.'
            );
        }

        $permissionCssPrefix = $this->cssPrefixFromPermission(
            $config['required_permission_id'] ?? null
        );
        $baseCssId = trim((string) ($config['page_css_id'] ?? ''));

        if ($baseCssId === '') {
            $baseCssId = $table;
        }

        // Wenn page_css_id schon den Berechtigungspräfix enthält, erst
        // entfernen. So bleibt die Ableitung bei erneutem Lauf idempotent.
        if (
            $permissionCssPrefix !== null
            && preg_match('/^(admin|shop|member|guest)[_-]/i', $baseCssId)
        ) {
            $baseCssId = preg_replace(
                '/^(admin|shop|member|guest)[_-]/i',
                '',
                $baseCssId
            ) ?? $baseCssId;
        }

        if (! preg_match('/^[a-zA-Z0-9_-]+$/', $baseCssId)) {
            throw new RuntimeException(
                'FormCssGenerator: Ungültige page_css_id.'
            );
        }

        $pageCssId = $permissionCssPrefix !== null
            ? $permissionCssPrefix.'_'.$baseCssId
            : $baseCssId;
        $filename = $pageCssId.'.css';

        $cssDirectory = dirname(__DIR__, 4).'/Public/assets/css';

        if (! is_dir($cssDirectory)) {
            throw new RuntimeException(
                'FormCssGenerator: CSS-Verzeichnis existiert nicht.'
            );
        }

        $css = $this->previewCss($config);
        $target = $cssDirectory.DIRECTORY_SEPARATOR.$filename;
        $backup = null;

        if (is_file($target)) {
            $backup = $this->backupExistingCss(
                $target,
                $filename,
                $cssDirectory
            );

            $existingCss = file_get_contents($target);

            if ($existingCss === false) {
                throw new RuntimeException(
                    'FormCssGenerator: Vorhandene CSS-Datei konnte nicht gelesen werden.'
                );
            }

            $css = $this->mergeGeneratedCss($existingCss, $css, $table);
        } else {
            $css = $this->mergeGeneratedCss('', $css, $table);
        }

        $temporary = tempnam($cssDirectory, '.form-css-');

        if ($temporary === false) {
            throw new RuntimeException(
                'FormCssGenerator: Temporäre CSS-Datei konnte nicht angelegt werden.'
            );
        }

        try {
            if (file_put_contents($temporary, $css, LOCK_EX) === false) {
                throw new RuntimeException(
                    'FormCssGenerator: CSS-Inhalt konnte nicht geschrieben werden.'
                );
            }

            if (! chmod($temporary, 0644)) {
                throw new RuntimeException(
                    'FormCssGenerator: CSS-Dateirechte konnten nicht gesetzt werden.'
                );
            }

            if (! rename($temporary, $target)) {
                throw new RuntimeException(
                    'FormCssGenerator: CSS-Datei konnte nicht gespeichert werden.'
                );
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }

        $pageUuid = trim((string) ($config['page_uuid'] ?? ''));
        $currentPageCssId = trim((string) ($config['page_css_id'] ?? ''));

        if ($pageUuid !== '' && $currentPageCssId !== $pageCssId) {
            $stmt = $this->db->prepare(
                'UPDATE page SET page_css_id = ? WHERE page_uuid = ?'
            );

            if (! $stmt) {
                throw new RuntimeException(
                    'FormCssGenerator: Page-CSS-Zuordnung konnte nicht vorbereitet werden: '
                    .$this->db->error
                );
            }

            $stmt->bind_param('ss', $pageCssId, $pageUuid);

            if (! $stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();

                throw new RuntimeException(
                    'FormCssGenerator: Page-CSS-Zuordnung konnte nicht gespeichert werden: '
                    .$error
                );
            }

            $stmt->close();
        }

        return [
            'success' => true,
            'filename' => $filename,
            'path' => $target,
            'backup' => $backup,
            'page_css_id' => $pageCssId,
        ];
    }

    /**
     * Berechtigungs-IDs wie perm-view-admin und view_shop werden zu
     * Dateinamenspräfixen wie admin und shop.
     */
    private function cssPrefixFromPermission(mixed $permissionId): ?string
    {
        $permissionId = strtolower(trim((string) ($permissionId ?? '')));

        if (preg_match('/^(?:perm-)?view[-_]([a-z0-9_-]+)$/', $permissionId, $match)) {
            return trim($match[1], '-_');
        }

        return null;
    }

    private function mergeGeneratedCss(
        string $existingCss,
        string $generatedCss,
        string $table
    ): string {
        $startMarker = '/* BEGIN FormCssGenerator: '.$table.' */';
        $endMarker = '/* END FormCssGenerator: '.$table.' */';
        $pattern = '~^'.preg_quote($startMarker, '~')
            .'\R.*?^'.preg_quote($endMarker, '~').'\R?~m';

        $existingCss = preg_replace($pattern, '', $existingCss) ?? $existingCss;
        $existingCss = trim($existingCss);
        $managedCss = $startMarker."\n"
            .trim($generatedCss)."\n"
            .$endMarker;

        return $existingCss === ''
            ? $managedCss."\n"
            : $existingCss."\n\n".$managedCss."\n";
    }

    /**
     * Sichert die vorhandene Datei. Falls das zentrale Backup-Verzeichnis
     * nicht beschreibbar ist, werden beschreibbare Verzeichnisse beim CSS
     * als Fallback verwendet.
     */
    private function backupExistingCss(
        string $target,
        string $filename,
        string $cssDirectory
    ): string {
        $backupName = $filename.'.'.date('Ymd_His')
            .'_'.bin2hex(random_bytes(4)).'.bak';
        $projectRoot = dirname(__DIR__, 4);
        $backupDirectories = [
            $projectRoot.'/var/backups/css-generator',
            $cssDirectory.'/.backups',
            $cssDirectory,
        ];
        $errors = [];

        foreach ($backupDirectories as $backupDirectory) {
            if (
                ! is_dir($backupDirectory)
                && ! @mkdir($backupDirectory, 0750, true)
                && ! is_dir($backupDirectory)
            ) {
                $errors[] = $backupDirectory.': Verzeichnis nicht anlegbar';
                continue;
            }

            $backup = $backupDirectory.DIRECTORY_SEPARATOR.$backupName;

            if (! @copy($target, $backup)) {
                @unlink($backup);
                $errors[] = $backupDirectory.': Kopieren fehlgeschlagen';
                continue;
            }

            $sourceHash = @hash_file('sha256', $target);
            $backupHash = @hash_file('sha256', $backup);

            if (
                is_string($sourceHash)
                && $sourceHash !== ''
                && hash_equals($sourceHash, (string) $backupHash)
            ) {
                return $backup;
            }

            @unlink($backup);
            $errors[] = $backupDirectory.': Sicherung konnte nicht verifiziert werden';
        }

        throw new RuntimeException(
            'FormCssGenerator: Vorhandene CSS-Datei konnte nicht gesichert werden. '
            .implode('; ', $errors)
        );
    }

    /**
     * Liefert das CSS für die Live-Vorschau, ohne eine Datei zu speichern.
     *
     * @param array<string,mixed> $config
     */
    public function previewCss(array $config): string
    {
        $table = trim((string) ($config['table'] ?? ''));

        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $table)) {
            throw new RuntimeException(
                'FormCssGenerator: Ungültiger Datenbanktabellenname.'
            );
        }

        $preview = (new JsonFormGenerator($this->db))->previewFields(
            $table,
            $this->boolValue($config['input_output_list'] ?? false)
        );

        return $this->buildCss($table, $config, $preview['fields']);
    }

    /**
     * @param array<string,mixed> $config
     */
    private function buildCss(
        string $table,
        array $config,
        array $fields
    ): string
    {
        $scope = '.form-'.$table;
        $inputBackground = $this->boolValue(
            $config['css_input_transparent'] ?? false
        )
            ? 'transparent'
            : $this->color($config['css_input_background'] ?? '#ffffff');
        $inputText = $this->color(
            $config['css_input_text_color'] ?? '#1f2937'
        );
        $inputBorder = $this->color(
            $config['css_input_border_color'] ?? '#6b7280'
        );
        $inputRadius = $this->radius(
            $config['css_input_radius'] ?? 6
        );
        $selectBackground = $this->color(
            $config['css_select_background'] ?? '#ffffff'
        );
        $selectText = $this->color(
            $config['css_select_text_color'] ?? '#1f2937'
        );
        $selectBorder = $this->color(
            $config['css_select_border_color'] ?? '#6b7280'
        );
        $selectRadius = $this->radius(
            $config['css_select_radius'] ?? 6
        );
        $buttonBackground = $this->color(
            $config['css_button_background'] ?? '#2563eb'
        );
        $buttonText = $this->color(
            $config['css_button_text_color'] ?? '#ffffff'
        );
        $buttonRadius = $this->radius(
            $config['css_button_radius'] ?? 6
        );

        $css = "/* Generated by FormCssGenerator for {$table}. */\n";
        $css .= "{$scope} {\n";
        $css .= "    display: grid;\n";
        $css .= "    grid-template-columns: repeat(6, minmax(0, 1fr));\n";
        $css .= "    grid-auto-rows: auto;\n";
        $css .= "    gap: 12px;\n";
        $css .= "    width: 100%;\n";
        $css .= "    box-sizing: border-box;\n";
        $css .= "}\n\n";
        $css .= "{$scope} h1 { grid-column: 1 / -1; margin: 0 0 10px; }\n";
        $css .= "{$scope} .form-group {\n";
        $css .= "    display: grid;\n";
        $css .= "    grid-template-columns: 1fr;\n";
        $css .= "    gap: 6px;\n";
        $css .= "    min-width: 0;\n";
        $css .= "}\n\n";

        foreach ($fields as $index => $field) {
            $type = (string) ($field['ui']['type'] ?? 'text');
            $span = match ($type) {
                'select' => 2,
                'textarea' => 3,
                default => 1,
            };

            $css .= "{$scope} .form-group[data-form-field-index=\"{$index}\"] {\n";
            $css .= "    grid-column: span {$span};\n";
            $css .= "}\n";
        }

        $css .= "\n{$scope} .form-group label { display: block; margin: 0; font-weight: 600; }\n";
        $css .= "{$scope} .form-group input:not([type=checkbox]), {$scope} .form-group select, {$scope} .form-group textarea {\n";
        $css .= "    display: block;\n";
        $css .= "    grid-row: 2;\n";
        $css .= "    width: 100%;\n";
        $css .= "    min-width: 0;\n";
        $css .= "    box-sizing: border-box;\n";
        $css .= "}\n\n";
        $css .= "{$scope} .checkbox-group { display: flex; align-items: center; gap: 10px; }\n";
        $css .= "{$scope} .checkbox-group input[type=checkbox] { width: 18px; height: 18px; }\n\n";

        $css .= "{$scope} input:not([type=checkbox]), {$scope} textarea {\n";
        $css .= "    box-sizing: border-box;\n";
        $css .= "    width: 100%;\n";
        $css .= "    color: {$inputText};\n";
        $css .= "    background: {$inputBackground};\n";
        $css .= "    border: 1px solid {$inputBorder};\n";
        $css .= "    border-radius: {$inputRadius}px;\n";
        $css .= "}\n\n";

        $css .= "{$scope} select,\n";
        $css .= "{$scope} .visitor-record-controls select {\n";
        $css .= "    box-sizing: border-box;\n";
        $css .= "    width: 100%;\n";
        $css .= "    color: {$selectText};\n";
        $css .= "    background-color: {$selectBackground};\n";
        $css .= "    border: 1px solid {$selectBorder};\n";
        $css .= "    border-radius: {$selectRadius}px;\n";
        $css .= "}\n\n";

        $css .= "{$scope} button[type=submit], {$scope} .form-actions button {\n";
        $css .= "    color: {$buttonText};\n";
        $css .= "    background: {$buttonBackground};\n";
        $css .= "    border-radius: {$buttonRadius}px;\n";
        $css .= "}\n\n";

        $css .= "{$scope} .form-actions {\n";
        $css .= "    grid-column: 1 / -1;\n";
        $css .= "    display: flex;\n";
        $css .= "    justify-content: space-between;\n";
        $css .= "    align-items: center;\n";
        $css .= "    width: 100%;\n";
        $css .= "    margin-top: 20px;\n";
        $css .= "    padding-top: 15px;\n";
        $css .= "    box-sizing: border-box;\n";
        $css .= "}\n\n";

        if ($this->boolValue($config['input_output_list'] ?? false)) {
            $listBorder = $this->color(
                $config['css_list_border_color'] ?? '#d1d5db'
            );
            $listHeaderBackground = $this->color(
                $config['css_list_header_background'] ?? '#f3f4f6'
            );
            $listHeaderText = $this->color(
                $config['css_list_header_text_color'] ?? '#1f2937'
            );

            $css .= "{$scope} .visitor-record-list {\n";
            $css .= "    grid-column: 1 / -1;\n";
            $css .= "    width: 100%;\n";
            $css .= "    overflow-x: auto;\n";
            $css .= "}\n\n";
            $css .= "{$scope} .visitor-record-controls {\n";
            $css .= "    display: flex;\n";
            $css .= "    flex-wrap: wrap;\n";
            $css .= "    align-items: flex-start;\n";
            $css .= "    gap: 12px;\n";
            $css .= "    margin-bottom: 14px;\n";
            $css .= "}\n\n";
            $css .= "{$scope} .visitor-record-controls .form-group { min-width: 220px; }\n";
            $css .= "{$scope} .visitor-record-controls output { flex: 0 0 100%; padding: 0; font-weight: 600; }\n\n";
            $css .= "{$scope} .visitor-record-table-wrapper { width: 100%; overflow-x: auto; }\n";
            $css .= "{$scope} .visitor-record-table {\n";
            $css .= "    width: 100%;\n";
            $css .= "    border-collapse: collapse;\n";
            $css .= "}\n\n";
            $css .= "{$scope} .visitor-record-table th,\n";
            $css .= "{$scope} .visitor-record-table td {\n";
            $css .= "    padding: 8px;\n";
            $css .= "    border: 1px solid {$listBorder};\n";
            $css .= "    text-align: left;\n";
            $css .= "}\n\n";
            $css .= "{$scope} .visitor-record-table th {\n";
            $css .= "    color: {$listHeaderText};\n";
            $css .= "    background: {$listHeaderBackground};\n";
            $css .= "    font-weight: 700;\n";
            $css .= "    white-space: nowrap;\n";
            $css .= "}\n";
            $css .= "{$scope} .visitor-record-table td input[data-record-field] {\n";
            $css .= "    width: 100%;\n";
            $css .= "    min-width: 120px;\n";
            $css .= "    padding: 4px 0;\n";
            $css .= "    border: 0;\n";
            $css .= "    outline: 0;\n";
            $css .= "    box-shadow: none;\n";
            $css .= "    background: transparent;\n";
            $css .= "    color: inherit;\n";
            $css .= "    font: inherit;\n";
            $css .= "}\n";
            $css .= "{$scope} .visitor-record-table [data-record-row][hidden] { display: none; }\n";
            $css .= "{$scope} .visitor-record-table [data-record-selected=\"1\"] { outline: 2px solid {$listBorder}; outline-offset: -2px; }\n";
            $css .= "{$scope} .visitor-record-page-info { margin-top: 12px; }\n";
        }

        $css .= "\n@media (max-width: 650px) {\n";
        $css .= "    {$scope} { grid-template-columns: repeat(2, minmax(0, 1fr)); }\n";
        $css .= "    {$scope} .form-group { grid-column: span 1 !important; }\n";

        if ($fields !== []) {
            $css .= "    {$scope} .form-group[data-form-field-index=\"0\"] { grid-column: 1 / -1 !important; }\n";
        }

        $css .= "    {$scope} .form-actions, {$scope} .visitor-record-list { grid-column: 1 / -1; }\n";
        $css .= "}\n";

        return $css;
    }

    private function color(mixed $value): string
    {
        $color = trim((string) $value);

        if (! preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            throw new RuntimeException(
                'FormCssGenerator: Ungültiger Farbwert.'
            );
        }

        return strtolower($color);
    }

    private function radius(mixed $value): int
    {
        if (! is_numeric($value)) {
            throw new RuntimeException(
                'FormCssGenerator: Ungültiger Kantenradius.'
            );
        }

        $radius = (int) $value;

        if ($radius < 0 || $radius > 50) {
            throw new RuntimeException(
                'FormCssGenerator: Kantenradius muss zwischen 0 und 50 liegen.'
            );
        }

        return $radius;
    }

    private function boolValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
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
}
