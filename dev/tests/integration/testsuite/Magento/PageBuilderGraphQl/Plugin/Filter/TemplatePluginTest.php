<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\PageBuilderGraphQl\Plugin\Filter;

use Magento\Framework\App\Area;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Widget\Model\Template\Filter;
use PHPUnit\Framework\TestCase;

class TemplatePluginTest extends TestCase
{
    #[AppArea(Area::AREA_GRAPHQL)]
    public function testFilterPreservesBackgroundImagesWithoutGeneratedCss(): void
    {
        $content = <<<'HTML'
<div data-content-type="row" data-background-images='{"desktop_image":"https://example.test/image.jpg"}'></div>
HTML;
        $filter = Bootstrap::getObjectManager()->create(Filter::class);

        $result = $filter->filter($content);

        self::assertSame($content, $result);
        self::assertStringNotContainsString('background-image-', $result);
        self::assertStringNotContainsString('<style', $result);
    }
}
