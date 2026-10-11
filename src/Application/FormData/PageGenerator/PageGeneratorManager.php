<?php

declare(strict_types=1);

namespace CMS\Application\FormData\PageGenerator;

use CMS\Application\FormData\Generator\NavigationGenerator;
use CMS\Application\FormData\Generator\PageGenerator;
use mysqli;

final class PageGeneratorManager
{
    public function __construct(
        private mysqli $db
    ) {
    }

    /**
     * @param array<string,mixed> $config
     *
     * @return array<string,mixed>
     */
    public function generate(array $config): array
    {
        $pageGenerator = new PageGenerator(
            $this->db
        );

        $pageResult = $pageGenerator->generate(
            $config
        );

        $navigationGenerator = new NavigationGenerator(
            $this->db
        );

        $navigationConfig = [
            ...$config,

            'page_uuid' => $pageResult['page_uuid'],
            'page_slug' => $pageResult['slug'],

            'navigation_translation_placeholder' =>
                trim(
                    (string) (
                        $config['navigation_translation_placeholder']
                        ?? ''
                    )
                ) !== ''
                    ? trim(
                        (string) $config[
                            'navigation_translation_placeholder'
                        ]
                    )
                    : $pageResult[
                        'translation_placeholder'
                    ],
        ];

        $navigationResult = $navigationGenerator->generate(
            $navigationConfig
        );

        return [
            'success' => true,
            'page' => $pageResult,
            'navigation' => $navigationResult,
        ];
    }
}
