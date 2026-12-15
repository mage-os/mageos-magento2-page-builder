<?php
/**
 * Copyright 2023 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\PageBuilder\Test\Unit\Model\Catalog;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\CatalogWidget\Model\Rule;
use Magento\CatalogWidget\Model\Rule\Condition\Product\CategoryConditionProcessor;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\EntityManager\EntityMetadataInterface;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\PageBuilder\Model\Catalog\ProductTotals;
use Magento\Rule\Model\Condition\Combine;
use Magento\Rule\Model\Condition\Sql\Builder;
use Magento\Widget\Helper\Conditions;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ProductTotalsTest extends TestCase
{
    /**
     * @var CollectionFactory&Stub
     */
    private CollectionFactory $productCollectionFactory;

    /**
     * @var Rule|MockObject
     */
    private Rule $rule;

    /**
     * @var Conditions|MockObject
     */
    private Conditions $conditionsHelper;

    /**
     * @var MetadataPool|MockObject
     */
    private MetadataPool $metadataPool;

    /**
     * @var ResourceConnection|MockObject
     */
    private ResourceConnection $resource;

    /**
     * @var ProductTotals|MockObject
     */
    private ProductTotals $productTotals;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->productCollectionFactory = $this->createStub(CollectionFactory::class);
        $this->rule = $this->createMock(Rule::class);
        $this->conditionsHelper = $this->createMock(Conditions::class);
        $this->metadataPool = $this->createMock(MetadataPool::class);
        $this->resource = $this->createMock(ResourceConnection::class);

        $this->productTotals = new ProductTotals(
            $this->productCollectionFactory,
            $this->createStub(Builder::class),
            $this->rule,
            $this->conditionsHelper,
            $this->createStub(CategoryRepositoryInterface::class),
            $this->metadataPool,
            $this->resource,
            $this->createStub(CategoryConditionProcessor::class)
        );

        parent::setUp();
    }

    /**
     * @return void
     * @throws \Magento\Framework\Exception\LocalizedException
     * @throws \Zend_Db_Select_Exception
     */
    public function testGetProductTotals(): void
    {
        $collection = $this->createMock(Collection::class);
        $collection->expects($this->exactly(3))->method('distinct');
        $collection->expects($this->exactly(3))->method('getAllIds');
        $collection->method('getSize')->willReturn(1);
        $select = $this->createStub(Select::class);
        $select->method('joinLeft')->willReturnSelf();

        $collection->expects($this->exactly(3))->method('getSelect')->willReturn($select);
        $this->productCollectionFactory->method('create')->willReturn($collection);

        $entityMeta = $this->createMock(EntityMetadataInterface::class);
        $entityMeta->expects($this->exactly(3))->method('getLinkField')->willReturn('row_id');
        $this->metadataPool->expects($this->exactly(3))
            ->method('getMetadata')
            ->with(\Magento\Catalog\Api\Data\ProductInterface::class)
            ->willReturn($entityMeta);

        $parentSelect = $this->createStub(Select::class);
        $parentSelect->method('from')->willReturnSelf();
        $parentSelect->method('joinInner')->willReturnSelf();
        $db = $this->createMock(AdapterInterface::class);
        $db->expects($this->exactly(3))->method('select')->willReturn($parentSelect);
        $db->expects($this->exactly(3))->method('fetchCol')->willReturn([1]);
        $this->resource->expects($this->exactly(3))->method('getConnection')->willReturn($db);

        $this->conditionsHelper->expects($this->exactly(3))->method('decode')->willReturn([]);
        $this->rule->expects($this->exactly(3))->method('loadPost');
        $combine = $this->createStub(Combine::class);
        $this->rule->expects($this->exactly(3))->method('getConditions')->willReturn($combine);

        $this->productTotals->getProductTotals('{conditions}');
    }
}
