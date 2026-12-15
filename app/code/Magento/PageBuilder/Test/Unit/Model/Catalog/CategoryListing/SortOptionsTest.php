<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\PageBuilder\Test\Unit\Model\Catalog\CategoryListing;

use Magento\PageBuilder\Model\Catalog\CategoryListing\SortOptions;
use Magento\PageBuilder\Model\Catalog\Sorting;
use PHPUnit\Framework\TestCase;

class SortOptionsTest extends TestCase
{
    public function testOffersTheCategoryDefaultAndSearchEngineSortOrdersOnly(): void
    {
        $sorting = $this->createStub(Sorting::class);
        $sorting->method('getSortingOptions')->willReturn([
            'position' => 'Position',
            'position_by_sku' => 'Position By SKU',
            'name_ascending' => 'Name: A - Z',
            'sku_ascending' => 'SKU: Ascending',
            'low_stock_first' => 'Low Stock First',
            'price_high_to_low' => 'Price: High To Low',
            'date_newest_top' => 'Newest products first',
        ]);

        $options = (new SortOptions($sorting))->toOptionArray();

        $this->assertSame(
            ['', 'position', 'name_ascending', 'price_high_to_low'],
            array_column($options, 'value')
        );
        $this->assertSame('Use category default', (string)$options[0]['label']);
    }
}
