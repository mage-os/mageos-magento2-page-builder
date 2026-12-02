<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\PageBuilder\Model\Catalog\CategoryListing;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\PageBuilder\Model\Catalog\Sorting;

/**
 * Sort options of the category listing source: the category default and the orders the search engine can apply
 */
class SortOptions implements OptionSourceInterface
{
    public const CATEGORY_DEFAULT = '';

    /**
     * @param Sorting $sorting
     */
    public function __construct(
        private readonly Sorting $sorting
    ) {
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        $options = [
            [
                'value' => self::CATEGORY_DEFAULT,
                'label' => __('Use category default'),
            ],
        ];

        foreach ($this->sorting->getSortingOptions() as $key => $label) {
            if (isset(CollectionBuilder::SORT_ORDERS[$key])) {
                $options[] = [
                    'value' => $key,
                    'label' => $label,
                ];
            }
        }

        return $options;
    }
}
