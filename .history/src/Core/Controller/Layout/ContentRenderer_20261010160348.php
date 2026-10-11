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

            $template = $pluginKey . '/' . $pluginKey . '.twig';

            if (!$this->twig->getLoader()->exists($template)) {

                error_log(

                    'ContentRenderer: Template nicht gefunden: ' . $template

                );

                continue;
            }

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
}
