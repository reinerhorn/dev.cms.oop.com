<?php

declare(strict_types=1);

namespace CMS\Application\FormData\PageGenerator;

use mysqli;

final class PageGeneratorManagerHandler
{
    public function __construct(
        private mysqli $db
    ) {
    }

    public function handle(array $postData): array
    {
        $manager = new PageGeneratorManager(
            $this->db
        );

        return $manager->generate(
            $postData
        );
    }
}
