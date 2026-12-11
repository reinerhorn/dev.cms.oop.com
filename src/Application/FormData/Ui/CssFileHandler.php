<?php
declare(strict_types=1);

namespace CMS\Application\FormData\Ui;

use RuntimeException;

final class CssFileHandler
{
    private string $cssDirectory;
    private string $backupDirectory;

    public function __construct()
    {
        $projectRoot = dirname(__DIR__, 4);

        $this->cssDirectory = $projectRoot . '/public/assets/css';
        $this->backupDirectory = $projectRoot . '/storage/backups/css';
    }

    public function handle(array $postData, array $pageMeta = []): array
    {
        try {
            $operation = trim((string) ($postData['css_operation'] ?? ''));
            $filename = trim((string) ($postData['filename'] ?? ''));

            if ($operation === 'load') {
                return [
                    'success' => true,
                    'filename' => $filename,
                    'css_content' => $this->load($filename),
                    'message' => 'CSS-Datei geladen.',
                ];
            }

            if ($operation === 'save') {
                $content = (string) ($postData['css_content'] ?? '');
                $backup = $this->save($filename, $content);

                return [
                    'success' => true,
                    'filename' => $filename,
                    'backup' => $backup,
                    'message' => 'CSS-Datei gespeichert.',
                ];
            }

            throw new RuntimeException('Ungültige CSS-Operation.');
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function load(string $filename): string
    {
        $file = $this->resolveCssFile($filename);

        if (!is_file($file) || !is_readable($file)) {
            throw new RuntimeException(
                'CSS-Datei existiert nicht oder ist nicht lesbar.'
            );
        }

        $content = file_get_contents($file);

        if ($content === false) {
            throw new RuntimeException('CSS-Datei konnte nicht gelesen werden.');
        }

        return $content;
    }

    public function save(string $filename, string $content): string
    {
        $file = $this->resolveCssFile($filename);

        if (!is_file($file) || !is_writable($file)) {
            throw new RuntimeException(
                'CSS-Datei existiert nicht oder ist nicht beschreibbar.'
            );
        }

        $backup = $this->createBackup($file, $filename);

        $handle = fopen($file, 'c+');

        if ($handle === false) {
            throw new RuntimeException('CSS-Datei konnte nicht geöffnet werden.');
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException('CSS-Datei konnte nicht gesperrt werden.');
            }

            if (!ftruncate($handle, 0)) {
                throw new RuntimeException('CSS-Datei konnte nicht geleert werden.');
            }

            rewind($handle);

            $length = strlen($content);
            $written = 0;

            while ($written < $length) {
                $result = fwrite($handle, substr($content, $written));

                if ($result === false || $result === 0) {
                    throw new RuntimeException('CSS-Inhalt konnte nicht vollständig geschrieben werden.');
                }

                $written += $result;
            }

            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }

        return $backup;
    }

    private function resolveCssFile(string $filename): string
    {
        if (
            $filename === ''
            || basename($filename) !== $filename
            || !preg_match('/^[a-zA-Z0-9_-][a-zA-Z0-9._-]*\.css$/', $filename)
        ) {
            throw new RuntimeException('Ungültiger CSS-Dateiname.');
        }

        $root = realpath($this->cssDirectory);

        if ($root === false || !is_dir($root)) {
            throw new RuntimeException('CSS-Verzeichnis nicht gefunden.');
        }

        $file = $root . DIRECTORY_SEPARATOR . $filename;

        if (is_link($file)) {
            throw new RuntimeException('Symbolische Links sind nicht erlaubt.');
        }

        $realFile = realpath($file);

        if (
            $realFile === false
            || dirname($realFile) !== $root
        ) {
            throw new RuntimeException(
                'CSS-Datei liegt nicht im erlaubten Verzeichnis.'
            );
        }

        return $realFile;
    }

    private function createBackup(string $file, string $filename): string
    {
        if (
            !is_dir($this->backupDirectory)
            && !mkdir($this->backupDirectory, 0750, true)
            && !is_dir($this->backupDirectory)
        ) {
            throw new RuntimeException(
                'Backup-Verzeichnis konnte nicht angelegt werden.'
            );
        }

        $backupName = $filename . '.' . date('Ymd_His')
            . '_' . bin2hex(random_bytes(4)) . '.bak';

        $backupFile = $this->backupDirectory
            . DIRECTORY_SEPARATOR . $backupName;

        if (!copy($file, $backupFile)) {
            throw new RuntimeException(
                'Backup der CSS-Datei konnte nicht erstellt werden.'
            );
        }

        return $backupFile;
    }
}
