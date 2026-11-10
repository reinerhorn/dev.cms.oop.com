<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Generator;

use RuntimeException;

final class TemplateRenderer
{
    private string $templatePath;


    public function __construct(
        ?string $templatePath = null
    ) {
        /*
         * Standardpfad:
         *
         * src/Application/FormData/Generator
         *
         * zurück nach src:
         *
         * dirname(__DIR__, 3)
         *
         * anschließend:
         *
         * src/Templates/Generator
         */
        $this->templatePath =
            $templatePath
            ?? dirname(__DIR__, 3) .
            '/Templates/Generator';
    }


    public function render(
        string $templateFile,
        array $variables = []
    ): string {
        /*
         * Vollständiger Dateipfad
         */
        $file =
            $this->templatePath .
            '/' .
            $templateFile;


        /*
         * Prüfen, ob das Template existiert
         */
        if (!is_file($file)) {
            throw new RuntimeException(
                'Template nicht gefunden: ' .
                $file
            );
        }


        /*
         * Template lesen
         */
        $content = file_get_contents($file);


        if ($content === false) {
            throw new RuntimeException(
                'Template konnte nicht gelesen werden: ' .
                $file
            );
        }


        /*
         * Alle übergebenen Variablen ersetzen.
         *
         * Unterstützt beide Varianten:
         *
         * {{table}}
         * {{TABLE}}
         *
         * {{className}}
         * {{CLASSNAME}}
         *
         * Dadurch können ältere und neuere
         * Generator-Templates gleichzeitig
         * verwendet werden.
         */
        $replacements = [];

        foreach ($variables as $key => $value) {
            $replacements['{{' . $key . '}}'] = (string) $value;
            $replacements['{{' . strtoupper($key) . '}}'] = (string) $value;
        }

        $content = preg_replace_callback(
            '/{{[A-Za-z0-9_]+}}/',
            static function (array $matches) use ($replacements): string {
                return $replacements[$matches[0]] ?? $matches[0];
            },
            $content
        );


        /*
         * Prüfen, ob noch Platzhalter
         * im generierten Code vorhanden sind.
         */
        if (
            preg_match(
                '/{{[A-Za-z0-9_]+}}/',
                $content,
                $matches
            )
        ) {
            throw new RuntimeException(
                'Nicht ersetzter Template-Platzhalter: ' .
                $matches[0] .
                ' in Template: ' .
                $templateFile
            );
        }


        return $content;
    }
}

