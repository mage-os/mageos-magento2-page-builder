<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\PageBuilder\Block\Catalog\Product;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Block\Product\ListProduct;
use Magento\Catalog\Block\Product\ProductList\Toolbar;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Layer\Resolver;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Test\Fixture\Category as CategoryFixture;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\Registry;
use Magento\Framework\View\LayoutInterface;
use Magento\Indexer\Test\Fixture\Indexer as IndexerFixture;
use Magento\PageBuilder\Model\Catalog\ProductTotals;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Cache;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorage;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
#[
    AppArea('frontend'),
    DbIsolation(false),
    DataFixture(
        CategoryFixture::class,
        [
            'available_sort_by' => ['position', 'name', 'price'],
            'custom_attributes' => ['default_sort_by' => 'position'],
            'is_anchor' => 1,
        ],
        'category'
    ),
    DataFixture(
        ProductFixture::class,
        [
            'sku' => 'pcl_zebra',
            'name' => 'PCL Zebra',
            'price' => 30,
            'extension_attributes' => ['category_links' => [['category_id' => '$category.id$', 'position' => 10]]],
        ]
    ),
    DataFixture(
        ProductFixture::class,
        [
            'sku' => 'pcl_alpha',
            'name' => 'PCL Alpha',
            'price' => 20,
            'extension_attributes' => ['category_links' => [['category_id' => '$category.id$', 'position' => 20]]],
        ]
    ),
    DataFixture(
        ProductFixture::class,
        [
            'sku' => 'pcl_yankee',
            'name' => 'PCL Yankee',
            'price' => 50,
            'extension_attributes' => ['category_links' => [['category_id' => '$category.id$', 'position' => 5]]],
        ]
    ),
    DataFixture(
        ProductFixture::class,
        [
            'sku' => 'pcl_mike',
            'name' => 'PCL Mike',
            'price' => 5,
            'extension_attributes' => ['category_links' => [['category_id' => '$category.id$', 'position' => 30]]],
        ]
    ),
    DataFixture(
        ProductFixture::class,
        [
            'sku' => 'pcl_disabled',
            'name' => 'PCL Disabled',
            'price' => 1,
            'status' => Status::STATUS_DISABLED,
            'extension_attributes' => ['category_links' => [['category_id' => '$category.id$', 'position' => 1]]],
        ]
    ),
    DataFixture(
        ProductFixture::class,
        [
            'sku' => 'pcl_out_of_stock',
            'name' => 'PCL Out Of Stock',
            'price' => 2,
            'extension_attributes' => [
                'category_links' => [['category_id' => '$category.id$', 'position' => 2]],
                'stock_item' => ['qty' => 0, 'is_in_stock' => false],
            ],
        ]
    ),
    DataFixture(
        ProductFixture::class,
        [
            'sku' => 'pcl_not_visible',
            'name' => 'PCL Not Visible',
            'price' => 3,
            'visibility' => Visibility::VISIBILITY_NOT_VISIBLE,
            'extension_attributes' => ['category_links' => [['category_id' => '$category.id$', 'position' => 3]]],
        ]
    ),
    DataFixture(IndexerFixture::class),
]
class CategoryListingTest extends TestCase
{
    private const PRODUCTS_COUNT = 3;

    /**
     * @var ObjectManager
     */
    private ObjectManager $objectManager;

    /**
     * @var DataFixtureStorage
     */
    private DataFixtureStorage $fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->objectManager = Bootstrap::getObjectManager();
        $this->fixtures = DataFixtureStorageManager::getStorage();
    }

    #[DataProvider('sortOrderDataProvider')]
    public function testListingMatchesTheCategoryPage(
        ?string $sortOrder,
        ?string $categoryPageOrder,
        string $direction,
        array $expectedSkus
    ): void {
        $blockCollection = $this->createBlock(['sort_order' => $sortOrder])->createCollection();
        $blockCollection->load();

        $this->assertSame($expectedSkus, $blockCollection->getColumnValues('sku'));
        $this->assertSame(
            $this->categoryPageIds($categoryPageOrder, $direction),
            array_map('intval', $blockCollection->getColumnValues('entity_id'))
        );
    }

    public static function sortOrderDataProvider(): array
    {
        return [
            'category default (position)' => [null, null, 'asc', ['pcl_yankee', 'pcl_zebra', 'pcl_alpha']],
            'use category default' => ['', null, 'asc', ['pcl_yankee', 'pcl_zebra', 'pcl_alpha']],
            'name ascending' => ['name_ascending', 'name', 'asc', ['pcl_alpha', 'pcl_mike', 'pcl_yankee']],
            'price low to high' => ['price_low_to_high', 'price', 'asc', ['pcl_mike', 'pcl_alpha', 'pcl_zebra']],
            'price high to low' => ['price_high_to_low', 'price', 'desc', ['pcl_yankee', 'pcl_zebra', 'pcl_alpha']],
        ];
    }

    public function testListingFollowsAChangedCategoryDefaultSortBy(): void
    {
        $categoryRepository = $this->objectManager->get(CategoryRepositoryInterface::class);
        $category = $categoryRepository->get($this->categoryId());
        $category->setDefaultSortBy('name');
        $categoryRepository->save($category);

        $collection = $this->createBlock(['sort_order' => ''])->createCollection();
        $collection->load();

        $this->assertSame(['pcl_alpha', 'pcl_mike', 'pcl_yankee'], $collection->getColumnValues('sku'));
    }

    #[
        Config('cataloginventory/options/show_out_of_stock', 1),
        DataFixture(CategoryFixture::class, ['is_anchor' => 1], 'stock_category'),
        DataFixture(
            ProductFixture::class,
            [
                'sku' => 'pcl_stock_alpha',
                'name' => 'PCL Stock Alpha',
                'extension_attributes' => [
                    'category_links' => [['category_id' => '$stock_category.id$', 'position' => 1]],
                    'stock_item' => ['qty' => 0, 'is_in_stock' => false],
                ],
            ]
        ),
        DataFixture(
            ProductFixture::class,
            [
                'sku' => 'pcl_stock_zulu',
                'name' => 'PCL Stock Zulu',
                'extension_attributes' => [
                    'category_links' => [['category_id' => '$stock_category.id$', 'position' => 2]],
                ],
            ]
        ),
        DataFixture(IndexerFixture::class),
    ]
    public function testOutOfStockSortingFollowsTheSelectedCategoryInsteadOfThePageCategory(): void
    {
        $registry = $this->objectManager->get(Registry::class);
        $pageCategory = $this->objectManager->create(Category::class);
        $pageCategory->setData('automatic_sorting', 2);
        $registry->unregister('current_category');
        $registry->register('current_category', $pageCategory);

        $collection = $this->createBlock([
            'category_id' => $this->fixtures->get('stock_category')->getId(),
            'sort_order' => 'name_ascending',
        ])->createCollection();
        $collection->load();

        $this->assertSame(['pcl_stock_alpha', 'pcl_stock_zulu'], $collection->getColumnValues('sku'));
        $this->assertSame($pageCategory, $registry->registry('current_category'));
        $registry->unregister('current_category');
    }

    #[
        Cache('block_html', true),
        DataFixture(CategoryFixture::class, ['is_anchor' => 1], 'cache_category'),
        DataFixture(
            ProductFixture::class,
            [
                'sku' => 'pcl_cache_listed',
                'name' => 'PCL Cache Listed',
                'extension_attributes' => [
                    'category_links' => [['category_id' => '$cache_category.id$', 'position' => 1]],
                ],
            ]
        ),
        DataFixture(
            ProductFixture::class,
            [
                'sku' => 'pcl_cache_excluded',
                'name' => 'PCL Cache Excluded',
                'extension_attributes' => [
                    'category_links' => [['category_id' => '$cache_category.id$', 'position' => 2]],
                    'stock_item' => ['qty' => 0, 'is_in_stock' => false],
                ],
            ]
        ),
        DataFixture(IndexerFixture::class),
    ]
    public function testCachedListingShowsAProductThatBecomesSalable(): void
    {
        if (!$this->objectManager->get(ModuleManager::class)->isEnabled('Magento_InventoryCache')) {
            $this->markTestSkipped('Only Magento_InventoryCache flushes category-product tags on salability changes.');
        }

        $categoryId = (int)$this->fixtures->get('cache_category')->getId();

        $warmHtml = $this->renderListing($categoryId);
        $this->assertStringContainsString('PCL Cache Listed', $warmHtml);
        $this->assertStringNotContainsString('PCL Cache Excluded', $warmHtml);

        $stockRegistry = $this->objectManager->get(StockRegistryInterface::class);
        $stockItem = $stockRegistry->getStockItemBySku('pcl_cache_excluded');
        $stockItem->setQty(100)->setIsInStock(true);
        $stockRegistry->updateStockItemBySku('pcl_cache_excluded', $stockItem);
        $this->objectManager->get(IndexerRegistry::class)->get('catalogsearch_fulltext')->reindexAll();

        $this->assertStringContainsString(
            'PCL Cache Excluded',
            $this->renderListing($categoryId),
            'The salability change has to invalidate the cached listing through its cat_p_c tag.'
        );
    }

    public function testCacheKeyIncludesCategorySortOrderAndCurrentStore(): void
    {
        $currentStoreId = $this->objectManager->get(StoreManagerInterface::class)->getStore()->getId();
        $cacheKeyInfo = $this->createBlock(['sort_order' => 'name_ascending'])->getCacheKeyInfo();

        $this->assertContains($this->categoryId(), $cacheKeyInfo);
        $this->assertContains('name_ascending', $cacheKeyInfo);
        $this->assertContains($currentStoreId, $cacheKeyInfo);
    }

    public function testIdentitiesIncludeTheCategoryProductTag(): void
    {
        $block = $this->createBlock([]);
        $block->setProductCollection($block->createCollection());

        $this->assertContains(Product::CACHE_PRODUCT_CATEGORY_TAG . '_' . $this->categoryId(), $block->getIdentities());
        $this->assertContains(Category::CACHE_TAG . '_' . $this->categoryId(), $block->getIdentities());
    }

    #[DataProvider('invalidProductsCountProvider')]
    public function testInvalidProductsCountListsNoProducts(mixed $productsCount): void
    {
        $collection = $this->createBlock(['products_count' => $productsCount])->createCollection();
        $collection->load();

        $this->assertSame([], $collection->getItems());
    }

    public static function invalidProductsCountProvider(): array
    {
        return [
            'zero' => ['0'],
            'negative' => ['-1'],
            'not numeric' => ['all'],
        ];
    }

    public function testTotalsCountTheListedProductsForAllStoreViews(): void
    {
        $totals = $this->objectManager->get(ProductTotals::class)->getCategoryListingTotals($this->categoryId(), 0);

        $this->assertSame(['total' => 4, 'disabled' => 0, 'notVisible' => 0], $totals);
    }

    public function testMissingCategoryProducesAnEmptyCollection(): void
    {
        $collection = $this->createBlock(['category_id' => 999999])->createCollection();
        $collection->load();

        $this->assertSame([], $collection->getItems());
    }

    private function createBlock(array $data): CategoryListing
    {
        $categoryId = $data['category_id'] ?? $this->categoryId();
        $data += [
            'category_id' => $categoryId,
            'condition_option' => 'category_listing',
            'condition_option_value' => $categoryId,
            'products_count' => self::PRODUCTS_COUNT,
            'show_pager' => 0,
        ];

        return $this->objectManager->create(CategoryListing::class, ['data' => array_filter($data, 'is_scalar')]);
    }

    private function renderListing(int $categoryId): string
    {
        return $this->objectManager->get(LayoutInterface::class)
            ->createBlock(
                CategoryListing::class,
                uniqid('listing', true),
                [
                    'data' => [
                        'category_id' => $categoryId,
                        'products_count' => 5,
                        'template' => 'Magento_CatalogWidget::product/widget/content/grid.phtml',
                    ],
                ]
            )
            ->toHtml();
    }

    private function categoryId(): int
    {
        return (int)$this->fixtures->get('category')->getId();
    }

    /**
     * Ids a category page renders for the fixture category, through ListProduct and Toolbar
     *
     * @return int[]
     */
    private function categoryPageIds(?string $forcedOrder, string $direction): array
    {
        /** @var Category $category */
        $category = $this->objectManager->create(CategoryRepositoryInterface::class)->get($this->categoryId());

        $registry = $this->objectManager->get(Registry::class);
        $registry->unregister('current_category');
        $registry->register('current_category', $category);

        $this->objectManager->get(Resolver::class)->get()->setCurrentCategory($category);

        $layout = $this->objectManager->get(LayoutInterface::class);
        /** @var ListProduct $listProduct */
        $listProduct = $layout->createBlock(ListProduct::class, uniqid('list', true));
        $collection = $listProduct->getLoadedProductCollection();

        /** @var Toolbar $toolbar */
        $toolbar = $layout->createBlock(Toolbar::class, uniqid('toolbar', true));
        $availableOrders = $category->getAvailableSortByOptions();
        $toolbar->setAvailableOrders($availableOrders);
        $toolbar->setDefaultOrder($forcedOrder ?? $category->getDefaultSortBy());
        $toolbar->setDefaultDirection($direction);
        $toolbar->setCollection($collection);
        $collection->setPageSize(self::PRODUCTS_COUNT);
        $collection->setCurPage(1);

        $ids = [];
        foreach ($collection as $product) {
            $ids[] = (int)$product->getId();
        }

        $registry->unregister('current_category');

        return $ids;
    }
}
