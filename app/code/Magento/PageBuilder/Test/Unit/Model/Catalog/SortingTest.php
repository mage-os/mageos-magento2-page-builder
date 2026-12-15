<?php
/**
 * Copyright 2019 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\PageBuilder\Test\Unit\Model\Catalog;

use Magento\PageBuilder\Model\Catalog\Sorting;
use Magento\PageBuilder\Model\Catalog\Sorting\Factory;
use Magento\PageBuilder\Model\Catalog\Sorting\OptionInterface;
use PHPUnit\Framework\TestCase;

/**
 * Test for Sorting.
 */
class SortingTest extends TestCase
{
    /**
     * Tests getSortingInstance method.
     *
     * @return void
     */
    public function testGetSortingInstance(): void
    {
        $sortClasses = [
            'position' => 'Magento\PageBuilder\Model\Catalog\Sorting\Position',
            'position_by_sku' => 'Magento\PageBuilder\Model\Catalog\Sorting\PositionBySku',
        ];
        $position = $this->createStub(OptionInterface::class);
        $positionBySku = $this->createStub(OptionInterface::class);
        $factory = $this->createStub(Factory::class);
        $factory->method('create')->willReturnMap([
            [$sortClasses['position'], [], $position],
            [$sortClasses['position_by_sku'], [], $positionBySku],
        ]);

        $model = new Sorting($factory, $sortClasses);

        $this->assertSame($position, $model->getSortingInstance('position'));
        $this->assertSame($positionBySku, $model->getSortingInstance('position_by_sku'));
        $this->assertNull($model->getSortingInstance('non-existent-class'));
    }
}
