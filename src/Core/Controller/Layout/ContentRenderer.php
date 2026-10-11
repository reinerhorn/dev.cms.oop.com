<?php

declare(strict_types=1);

namespace CMS\Core\Controller\Layout;

use RuntimeException;
use Twig\Environment;

final class ContentRenderer
{
    public function __construct(
        private Environment $twig
    ) {}

    public function render(array $blocks, array $viewData = []): string
    {
        $html = '';

        foreach ($blocks as $block) {
            $pluginKey = strtolower(
                trim((string) ($block['plugin_key'] ?? ''))
            );

            if ($pluginKey === '') {
                error_log('ContentRenderer: plugin_key fehlt.');
                continue;
            }

            $template = $this->findTemplate($pluginKey);

            if ($template === null) {
                error_log(
                    'ContentRenderer: Kein Template für plugin_key: '
                    . $pluginKey
                );
                continue;
            }

            $context = array_merge($viewData, [
                'block' => $block,
            ]);

            $html .= $this->twig->render($template, $context);
        }

        return $html;
    }

    private function findTemplate(string $pluginKey): ?string
    {
        $loader = $this->twig->getLoader();

        if (!$loader instanceof \Twig\Loader\FilesystemLoader) {
            throw new RuntimeException(
                'ContentRenderer benötigt einen FilesystemLoader.'
            );
        }

        foreach ($loader->getPaths() as $directory) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(
                    $directory,
                    \FilesystemIterator::SKIP_DOTS
                )
            );

            foreach ($iterator as $file) {
                if (
                    $file->isFile()
                    && $file->getExtension() === 'twig'
                    && $file->getBasename('.twig') === $pluginKey
                ) {
                    return str_replace(
                        $directory . DIRECTORY_SEPARATOR,
                        '',
                        $file->getPathname()
                    );
                }
            }
        }

        return null;
    }

}
