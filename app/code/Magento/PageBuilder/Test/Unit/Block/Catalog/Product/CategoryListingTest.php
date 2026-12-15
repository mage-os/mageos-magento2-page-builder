<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\PageBuilder\Test\Unit\Block\Catalog\Product;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\ViewModel\Product\OptionsData;
use Magento\CatalogWidget\Model\Rule\Condition\Product\CategoryConditionProcessor;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\Url\EncoderInterface;
use Magento\Framework\View\LayoutFactory;
use Magento\PageBuilder\Block\Catalog\Product\CategoryListing;
use Magento\PageBuilder\Model\Catalog\CategoryListing\CollectionBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class CategoryListingTest extends TestCase
{
    /**
     * @var CollectionBuilder&MockObject
     */
    private MockObject $collectionBuilder;

    /**
     * @var ObjectManager
     */
    private ObjectManager $objectManager;

    protected function setUp(): void
    {
        $this->collectionBuilder = $this->createMock(CollectionBuilder::class);
        $this->objectManager = new ObjectManager($this);
    }

    public function testCollectionIsBuiltFromTheWidgetParameters(): void
    {
        $collection = $this->createStub(Collection::class);
        $block = $this->createBlock([
            'category_id' => '42',
            'sort_order' => 'name_ascending',
            'products_count' => '8',
        ]);

        $this->collectionBuilder->expects($this->once())
            ->method('build')
            ->with(42, 'name_ascending', 8, $block)
            ->willReturn($collection);

        $this->assertSame($collection, $block->createCollection());
    }

    public function testCollectionIsBuiltOnlyOnce(): void
    {
        $collection = $this->createStub(Collection::class);
        $block = $this->createBlock(['category_id' => '42', 'products_count' => '8']);

        $this->collectionBuilder->expects($this->once())
            ->method('build')
            ->with(42, null, 8, $block)
            ->willReturn($collection);

        $block->createCollection();
        $block->getBaseCollection();
    }

    public function testCategoryIsResolvedFromTheWidgetChooserIdPath(): void
    {
        $collection = $this->createStub(Collection::class);
        $block = $this->createBlock([
            'id_path' => 'category/42',
            'category_id' => '',
            'products_count' => '8',
        ]);

        $this->collectionBuilder->expects($this->once())
            ->method('build')
            ->with(42, null, 8, $block)
            ->willReturn($collection);

        $this->assertSame($collection, $block->createCollection());
    }

    public function testCategoryIdTakesPrecedenceOverIdPath(): void
    {
        $block = $this->createBlock([
            'id_path' => 'category/7',
            'category_id' => '42',
            'products_count' => '8',
        ]);

        $this->collectionBuilder->expects($this->once())
            ->method('build')
            ->with(42, null, 8, $block)
            ->willReturn($this->createStub(Collection::class));

        $block->createCollection();
    }

    #[DataProvider('invalidProductsCountProvider')]
    public function testInvalidProductsCountRequestsNoProducts(mixed $productsCount): void
    {
        $block = $this->createBlock(['category_id' => '42', 'products_count' => $productsCount]);

        $this->collectionBuilder->expects($this->once())
            ->method('build')
            ->with(42, null, 0, $block)
            ->willReturn($this->createStub(Collection::class));

        $block->createCollection();
    }

    public static function invalidProductsCountProvider(): array
    {
        return [
            'zero' => ['0'],
            'negative' => ['-5'],
            'not numeric' => ['ten'],
            'fraction' => ['2.5'],
        ];
    }

    #[DataProvider('identityBlockDataProvider')]
    public function testIdentitiesContainTheCategoryAndCategoryProductTags(array $data): void
    {
        $collection = $this->createStub(Collection::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator([]));
        $block = $this->createBlock($data + ['products_count' => '8']);
        $block->setProductCollection($collection);
        $this->collectionBuilder->expects($this->never())->method('build');

        $identities = $block->getIdentities();

        $this->assertContains(Category::CACHE_TAG . '_42', $identities);
        $this->assertContains(Product::CACHE_PRODUCT_CATEGORY_TAG . '_42', $identities);
    }

    public static function identityBlockDataProvider(): array
    {
        return [
            'page builder category' => [['category_id' => '42']],
            'widget chooser category' => [['id_path' => 'category/42']],
        ];
    }

    private function createBlock(array $data): CategoryListing
    {
        return $this->objectManager->getObject(CategoryListing::class, [
            'collectionBuilder' => $this->collectionBuilder,
            'data' => $data,
            'json' => $this->createStub(Json::class),
            'layoutFactory' => $this->createStub(LayoutFactory::class),
            'urlEncoder' => $this->createStub(EncoderInterface::class),
            'categoryRepository' => $this->createStub(CategoryRepositoryInterface::class),
            'optionsData' => $this->createStub(OptionsData::class),
            'categoryConditionProcessor' => $this->createStub(CategoryConditionProcessor::class),
        ]);
    }
}
