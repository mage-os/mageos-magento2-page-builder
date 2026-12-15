<?php
/**
 * Copyright 2024 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\PageBuilder\Test\Unit\Model\Wysiwyg;

use Magento\PageBuilder\Model\Wysiwyg\DefaultConfigProvider;
use Magento\Framework\DataObject;
use Magento\Framework\View\Asset\Repository;
use PHPUnit\Framework\TestCase;

class DefaultConfigProviderTest extends TestCase
{
    /**
     * @return void
     */
    public function testGetConfig(): void
    {
        $config = new DataObject();
        $configProvider = new DefaultConfigProvider($this->createStub(Repository::class), []);
        $result = $configProvider->getConfig($config);
        $this->assertStringContainsString('fontfamily fontsizeinput', $result->getTinymce()['toolbar']);
    }
}
