<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\PageBuilder\Test\Unit\Model\Catalog\CategoryListing;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Config;
use Magento\Catalog\Model\Layer;
use Magento\Catalog\Model\Layer\CategoryFactory;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\PageBuilder\Model\Catalog\CategoryListing\CollectionBuilder;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class CollectionBuilderTest extends TestCase
{
    private const STORE_ID = 1;

    private const CATEGORY_ID = 42;

    /**
     * @var CategoryFactory&MockObject
     */
    private MockObject $layerFactory;

    /**
     * @var CategoryRepositoryInterface&Stub
     */
    private Stub $categoryRepository;

    /**
     * @var Config&Stub
     */
    private Stub $catalogConfig;

    /**
     * @var ScopeConfigInterface&Stub
     */
    private Stub $scopeConfig;

    /**
     * @var ManagerInterface&MockObject
     */
    private MockObject $eventManager;

    /**
     * @var CollectionFactory&Stub
     */
    private Stub $productCollectionFactory;

    /**
     * @var Collection&MockObject
     */
    private MockObject $collection;

    /**
     * @var Layer&MockObject
     */
    private MockObject $layer;

    /**
     * @var Registry
     */
    private Registry $registry;

    /**
     * @var string[]
     */
    private array $calls = [];

    /**
     * @var array
     */
    private array $eventData = [];

    /**
     * @var CollectionBuilder
     */
    private CollectionBuilder $builder;

    protected function setUp(): void
    {
        $this->layerFactory = $this->createMock(CategoryFactory::class);
        $this->categoryRepository = $this->createStub(CategoryRepositoryInterface::class);
        $this->catalogConfig = $this->createStub(Config::class);
        $this->scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $this->eventManager = $this->createMock(ManagerInterface::class);
        $this->productCollectionFactory = $this->createStub(CollectionFactory::class);
        $this->registry = new Registry();

        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(self::STORE_ID);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $this->builder = new CollectionBuilder(
            $this->layerFactory,
            $this->categoryRepository,
            $this->catalogConfig,
            $this->scopeConfig,
            $storeManager,
            $this->eventManager,
            $this->productCollectionFactory,
            $this->registry
        );
    }

    #[DataProvider('engineSortOrderProvider')]
    public function testChosenSortOrderIsAppliedThroughTheSearchEngine(
        string $sortOrder,
        string $field,
        string $direction
    ): void {
        $this->expectCategory('position', ['position' => 'Position', 'name' => 'Name', 'price' => 'Price']);

        $this->collection->expects($this->once())->method('setOrder')->with($field, $direction);
        $this->collection->expects($this->never())->method('addAttributeToSort');

        $this->builder->build(self::CATEGORY_ID, $sortOrder, 8);
    }

    public static function engineSortOrderProvider(): array
    {
        return [
            'name ascending' => ['name_ascending', 'name', 'asc'],
            'name descending' => ['name_descending', 'name', 'desc'],
            'price low to high' => ['price_low_to_high', 'price', 'asc'],
            'price high to low' => ['price_high_to_low', 'price', 'desc'],
        ];
    }

    public function testChosenPositionIsAppliedAsAttributeSort(): void
    {
        $this->expectCategory('name', ['position' => 'Position', 'name' => 'Name']);

        $this->collection->expects($this->once())->method('addAttributeToSort')->with('position', 'asc');
        $this->collection->expects($this->never())->method('setOrder');

        $this->builder->build(self::CATEGORY_ID, 'position', 8);
    }

    #[DataProvider('categoryDefaultSortOrderProvider')]
    public function testCategoryDefaultSortByIsApplied(?string $sortOrder): void
    {
        $this->expectCategory('name', ['position' => 'Position', 'name' => 'Name']);

        $this->collection->expects($this->once())->method('setOrder')->with('name', 'asc');
        $this->collection->expects($this->never())->method('addAttributeToSort');

        $this->builder->build(self::CATEGORY_ID, $sortOrder, 8);
    }

    public static function categoryDefaultSortOrderProvider(): array
    {
        return [
            'no sort order' => [null],
            'use category default' => [''],
            'sku is not sortable by the search engine' => ['sku_ascending'],
            'stock is not indexed for the search engine' => ['low_stock_first'],
            'unknown sort order' => ['unknown'],
        ];
    }

    public function testCategoryDefaultPositionIsAppliedAsAttributeSort(): void
    {
        $this->expectCategory('position', ['position' => 'Position', 'name' => 'Name']);

        $this->collection->expects($this->once())->method('addAttributeToSort')->with('position', 'asc');
        $this->collection->expects($this->never())->method('setOrder');

        $this->builder->build(self::CATEGORY_ID, null, 8);
    }

    public function testConfigDefaultIsUsedWhenCategoryHasNoDefaultSortBy(): void
    {
        $this->expectCategory(null, ['position' => 'Position', 'name' => 'Name']);
        $this->scopeConfig->method('getValue')->willReturn('name');

        $this->collection->expects($this->once())->method('setOrder')->with('name', 'asc');

        $this->builder->build(self::CATEGORY_ID, null, 8);
    }

    public function testFirstAvailableOrderIsUsedWhenNoDefaultIsConfigured(): void
    {
        $this->expectCategory(null, []);
        $this->catalogConfig->method('getAttributeUsedForSortByArray')
            ->willReturn(['name' => 'Name', 'price' => 'Price']);
        $this->scopeConfig->method('getValue')->willReturn(null);

        $this->collection->expects($this->once())->method('setOrder')->with('name', 'asc');

        $this->builder->build(self::CATEGORY_ID, null, 8);
    }

    public function testPageSizeAndPageAreApplied(): void
    {
        $this->expectCategory('position', ['position' => 'Position']);

        $this->collection->expects($this->once())->method('setPageSize')->with(8)->willReturnSelf();
        $this->collection->expects($this->once())->method('setCurPage')->with(1)->willReturnSelf();

        $this->builder->build(self::CATEGORY_ID, null, 8);
    }

    public function testMissingPageSizeLeavesTheCollectionUnlimited(): void
    {
        $this->expectCategory('position', ['position' => 'Position']);

        $this->collection->expects($this->never())->method('setPageSize');

        $this->assertSame($this->collection, $this->builder->build(self::CATEGORY_ID));
    }

    #[DataProvider('nonPositivePageSizeProvider')]
    public function testNonPositivePageSizeReturnsAnEmptyCollection(int $pageSize): void
    {
        $emptyCollection = $this->expectEmptyCollection();
        $this->layerFactory->expects($this->never())->method('create');
        $this->eventManager->expects($this->never())->method('dispatch');

        $this->assertSame($emptyCollection, $this->builder->build(self::CATEGORY_ID, null, $pageSize));
    }

    public static function nonPositivePageSizeProvider(): array
    {
        return [
            'zero' => [0],
            'negative' => [-3],
        ];
    }

    public function testPrepareEventIsDispatchedBeforeTheLayerIsPrepared(): void
    {
        $category = $this->expectCategory('position', ['position' => 'Position']);
        $block = $this->createStub(AbstractBlock::class);

        $this->builder->build(self::CATEGORY_ID, null, 8, $block);

        $this->assertSame(['dispatch', 'setCurrentCategory', 'getProductCollection'], $this->calls);
        $this->assertSame(
            [
                'category' => $category,
                'layer' => $this->layer,
                'store_id' => self::STORE_ID,
                'block' => $block,
            ],
            $this->eventData
        );
    }

    public function testSelectedCategoryIsCurrentWhileSortingAndPreviousOneIsRestored(): void
    {
        $category = $this->expectCategory('name', ['position' => 'Position', 'name' => 'Name']);
        $pageCategory = $this->createStub(Category::class);
        $this->registry->register('current_category', $pageCategory);

        $this->collection->expects($this->once())
            ->method('setOrder')
            ->willReturnCallback(function () use ($category) {
                $this->assertSame($category, $this->registry->registry('current_category'));
                return $this->collection;
            });

        $this->builder->build(self::CATEGORY_ID, null, 8);

        $this->assertSame($pageCategory, $this->registry->registry('current_category'));
    }

    public function testCurrentCategoryIsClearedAgainWhenNoneWasRegistered(): void
    {
        $this->expectCategory('name', ['position' => 'Position', 'name' => 'Name']);
        $this->collection->expects($this->once())
            ->method('setOrder')
            ->willThrowException(new \RuntimeException('Search failed'));

        try {
            $this->builder->build(self::CATEGORY_ID, null, 8);
            $this->fail('The sorting exception was expected to propagate.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Search failed', $exception->getMessage());
        }

        $this->assertNull($this->registry->registry('current_category'));
    }

    public function testMissingCategoryReturnsAnEmptyCollection(): void
    {
        $this->categoryRepository->method('get')
            ->willThrowException(new NoSuchEntityException(__('No such entity.')));
        $emptyCollection = $this->expectEmptyCollection();

        $this->layerFactory->expects($this->never())->method('create');
        $this->eventManager->expects($this->never())->method('dispatch');

        $this->assertSame($emptyCollection, $this->builder->build(self::CATEGORY_ID, null, 8));
    }

    public function testDisabledCategoryReturnsAnEmptyCollection(): void
    {
        $category = $this->createStub(Category::class);
        $category->method('getIsActive')->willReturn(false);
        $this->categoryRepository->method('get')->willReturn($category);
        $emptyCollection = $this->expectEmptyCollection();

        $this->layerFactory->expects($this->never())->method('create');
        $this->eventManager->expects($this->never())->method('dispatch');

        $this->assertSame($emptyCollection, $this->builder->build(self::CATEGORY_ID, null, 8));
    }

    /**
     * Configure the repository, the layer, the event and the collection for an existing category
     */
    private function expectCategory(?string $defaultSortBy, array $availableSortByOptions): Category&Stub
    {
        $category = $this->createStub(Category::class);
        $category->method('getIsActive')->willReturn(true);
        $category->method('getDefaultSortBy')->willReturn($defaultSortBy);
        $category->method('getAvailableSortByOptions')->willReturn($availableSortByOptions);

        $this->categoryRepository->method('get')
            ->willReturnCallback(function (int $categoryId, int $storeId) use ($category) {
                $this->assertSame(self::CATEGORY_ID, $categoryId);
                $this->assertSame(self::STORE_ID, $storeId);
                return $category;
            });

        $this->collection = $this->createMock(Collection::class);
        $this->collection->expects($this->once())->method('addCategoryFilter')->with($category)->willReturnSelf();
        $this->collection->method('setPageSize')->willReturnSelf();
        $this->collection->method('setCurPage')->willReturnSelf();

        $this->layer = $this->createMock(Layer::class);
        $this->layer->expects($this->once())
            ->method('setCurrentCategory')
            ->with($category)
            ->willReturnCallback(function () {
                $this->calls[] = 'setCurrentCategory';
                return $this->layer;
            });
        $this->layer->expects($this->once())
            ->method('getProductCollection')
            ->willReturnCallback(function () {
                $this->calls[] = 'getProductCollection';
                return $this->collection;
            });
        $this->layerFactory->expects($this->once())->method('create')->willReturn($this->layer);

        $this->eventManager->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function (string $eventName, array $data) {
                $this->assertSame(CollectionBuilder::PREPARE_EVENT, $eventName);
                $this->calls[] = 'dispatch';
                $this->eventData = $data;
            });

        return $category;
    }

    private function expectEmptyCollection(): Collection&MockObject
    {
        $emptyCollection = $this->createMock(Collection::class);
        $emptyCollection->expects($this->once())->method('addIdFilter')->with([0])->willReturnSelf();
        $this->productCollectionFactory->method('create')->willReturn($emptyCollection);

        return $emptyCollection;
    }
}
