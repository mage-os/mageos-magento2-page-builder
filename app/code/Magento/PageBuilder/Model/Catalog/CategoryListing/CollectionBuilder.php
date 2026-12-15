<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\PageBuilder\Model\Catalog\CategoryListing;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Config;
use Magento\Catalog\Model\Layer\CategoryFactory;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Builds the category listing product collection through the storefront catalog layer of the current store
 *
 * The caller keeps the store current until the collection is loaded: the search request and the price scope
 * are resolved from the current store when the collection loads, not when it is built.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class CollectionBuilder
{
    public const PREPARE_EVENT = 'pagebuilder_products_category_listing_prepare';

    /**
     * Sort options the search engine can apply, as [field, direction] per Page Builder sort key
     */
    public const SORT_ORDERS = [
        'position' => ['position', 'asc'],
        'name_ascending' => ['name', 'asc'],
        'name_descending' => ['name', 'desc'],
        'price_low_to_high' => ['price', 'asc'],
        'price_high_to_low' => ['price', 'desc'],
    ];

    private const XML_PATH_DEFAULT_SORT_BY = 'catalog/frontend/default_sort_by';

    private const POSITION_ORDER = 'position';

    private const CATEGORY_DEFAULT_DIRECTION = 'asc';

    private const CURRENT_CATEGORY = 'current_category';

    /**
     * @param CategoryFactory $layerFactory
     * @param CategoryRepositoryInterface $categoryRepository
     * @param Config $catalogConfig
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     * @param ManagerInterface $eventManager
     * @param CollectionFactory $productCollectionFactory
     * @param Registry $registry
     */
    public function __construct(
        private readonly CategoryFactory $layerFactory,
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly Config $catalogConfig,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager,
        private readonly ManagerInterface $eventManager,
        private readonly CollectionFactory $productCollectionFactory,
        private readonly Registry $registry
    ) {
    }

    /**
     * Build the product collection a category page would render for the given category
     *
     * A null page size leaves the collection unlimited for counting; a non-positive page size lists no products.
     * A sort order outside SORT_ORDERS, including an empty one, applies the category default sorting.
     *
     * @param int $categoryId
     * @param string|null $sortOrder
     * @param int|null $pageSize
     * @param AbstractBlock|null $block
     */
    public function build(
        int $categoryId,
        ?string $sortOrder = null,
        ?int $pageSize = null,
        ?AbstractBlock $block = null
    ): Collection {
        $storeId = (int)$this->storeManager->getStore()->getId();
        $category = $pageSize === null || $pageSize > 0 ? $this->getCategory($categoryId, $storeId) : null;

        if ($category === null) {
            return $this->productCollectionFactory->create()->addIdFilter([0]);
        }

        $layer = $this->layerFactory->create();

        $this->eventManager->dispatch(
            self::PREPARE_EVENT,
            [
                'category' => $category,
                'layer' => $layer,
                'store_id' => $storeId,
                'block' => $block,
            ]
        );

        // Out-of-stock sorting plugins read the category to sort for from the registry, not from the collection
        $previousCategory = $this->registry->registry(self::CURRENT_CATEGORY);
        $this->registry->unregister(self::CURRENT_CATEGORY);
        $this->registry->register(self::CURRENT_CATEGORY, $category);

        try {
            $layer->setCurrentCategory($category);
            $collection = $layer->getProductCollection();
            $collection->addCategoryFilter($category);
            $this->applySorting($collection, $category, $sortOrder, $storeId);
        } finally {
            $this->registry->unregister(self::CURRENT_CATEGORY);
            if ($previousCategory !== null) {
                $this->registry->register(self::CURRENT_CATEGORY, $previousCategory);
            }
        }

        if ($pageSize !== null) {
            $collection->setPageSize($pageSize)->setCurPage(1);
        }

        return $collection;
    }

    /**
     * Load the requested category, or null when it cannot be listed
     *
     * @param int $categoryId
     * @param int $storeId
     */
    private function getCategory(int $categoryId, int $storeId): ?Category
    {
        if ($categoryId <= 0) {
            return null;
        }

        try {
            $category = $this->categoryRepository->get($categoryId, $storeId);
        } catch (NoSuchEntityException $exception) {
            return null;
        }

        if (!$category instanceof Category || !$category->getIsActive()) {
            return null;
        }

        return $category;
    }

    /**
     * Apply the chosen sorting option, or the sorting the category page would apply
     *
     * @param Collection $collection
     * @param Category $category
     * @param string|null $sortOrder
     * @param int $storeId
     */
    private function applySorting(
        Collection $collection,
        Category $category,
        ?string $sortOrder,
        int $storeId
    ): void {
        if ($sortOrder !== null && isset(self::SORT_ORDERS[$sortOrder])) {
            [$field, $direction] = self::SORT_ORDERS[$sortOrder];
        } else {
            $field = $this->resolveCategoryOrder($category, $storeId);
            $direction = self::CATEGORY_DEFAULT_DIRECTION;
        }

        if ($field === null) {
            return;
        }

        if ($field === self::POSITION_ORDER) {
            $collection->addAttributeToSort($field, $direction);
        } else {
            $collection->setOrder($field, $direction);
        }
    }

    /**
     * Resolve the order field the way Toolbar::getCurrentOrder() does for a category page
     *
     * @param Category $category
     * @param int $storeId
     */
    private function resolveCategoryOrder(Category $category, int $storeId): ?string
    {
        $availableOrders = $category->getAvailableSortByOptions();
        if (empty($availableOrders)) {
            $availableOrders = $this->catalogConfig->getAttributeUsedForSortByArray();
        }

        $order = $category->getDefaultSortBy();
        if (empty($order) || !isset($availableOrders[$order])) {
            $order = $this->scopeConfig->getValue(
                self::XML_PATH_DEFAULT_SORT_BY,
                ScopeInterface::SCOPE_STORE,
                $storeId
            );
        }

        if (empty($order) || !isset($availableOrders[$order])) {
            $order = array_key_first($availableOrders);
        }

        return $order === null ? null : (string)$order;
    }
}
