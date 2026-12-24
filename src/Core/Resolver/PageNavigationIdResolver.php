<?php

declare(strict_types=1);

namespace CMS\Core\Resolver;

final class PageNavigationIdResolver
{
    public static function resolve(
        string $context,
        ?string $pageCssId = null,
        ?string $currentNavId = null
    ): string {
        $context = strtolower(trim($context));
        $pageCssId = strtolower(trim((string) $pageCssId));
        $currentNavId = trim((string) $currentNavId);

        // CSS-ID-Präfixe, die zugleich eine Navigationsfamilie bezeichnen.
        if (preg_match('/^(admin|member|shop)(?:-|$)/', $pageCssId, $match)) {
            return $match[1].'Nav';
        }

        if ($context === 'frontend' || $context === 'frontend-auth') {
            return $currentNavId !== '' ? $currentNavId : 'generalNav';
        }

        if ($context === 'backend') {
            return $currentNavId !== '' ? $currentNavId : 'adminNav';
        }

        if (str_starts_with($context, 'frontend-')) {
            return substr($context, strlen('frontend-')).'Nav';
        }

        if ($context !== '') {
            return $context.'Nav';
        }

        return $currentNavId !== '' ? $currentNavId : 'generalNav';
    }
}
