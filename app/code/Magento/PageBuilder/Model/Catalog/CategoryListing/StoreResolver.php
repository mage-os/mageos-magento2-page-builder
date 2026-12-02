<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\PageBuilder\Model\Catalog\CategoryListing;

use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Resolves the storefront store view a category listing is built for
 *
 * All Store Views (0), a missing value and an unknown store ID resolve to the current storefront store view,
 * or to the default store view when the current store is the admin store.
 */
class StoreResolver
{
    /**
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Storefront store view ID for the requested store ID
     *
     * @param int|null $storeId
     */
    public function resolve(?int $storeId): int
    {
        if ($storeId !== null
            && $storeId !== Store::DEFAULT_STORE_ID
            && isset($this->storeManager->getStores()[$storeId])
        ) {
            return $storeId;
        }

        $currentStoreId = (int)$this->storeManager->getStore()->getId();
        if ($currentStoreId !== Store::DEFAULT_STORE_ID) {
            return $currentStoreId;
        }

        $defaultStore = $this->storeManager->getDefaultStoreView();

        return $defaultStore === null ? Store::DEFAULT_STORE_ID : (int)$defaultStore->getId();
    }
}
