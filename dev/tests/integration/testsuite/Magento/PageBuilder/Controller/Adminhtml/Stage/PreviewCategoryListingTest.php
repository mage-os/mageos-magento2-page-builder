<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\PageBuilder\Controller\Adminhtml\Stage;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Test\Fixture\Category as CategoryFixture;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\App\Http;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Indexer\Test\Fixture\Indexer as IndexerFixture;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Test\Fixture\Group as StoreGroupFixture;
use Magento\Store\Test\Fixture\Store as StoreFixture;
use Magento\Store\Test\Fixture\Website as WebsiteFixture;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorage;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * Stage preview of the category listing source in the store chosen in the admin store switcher
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
#[
    DbIsolation(false),
]
class PreviewCategoryListingTest extends AbstractBackendController
{
    /**
     * @var DataFixtureStorage
     */
    private DataFixtureStorage $fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtures = DataFixtureStorageManager::getStorage();
    }

    #[
        DataFixture(
            CategoryFixture::class,
            [
                'is_active' => false,
                'is_anchor' => 1,
                'available_sort_by' => ['position', 'name'],
                'custom_attributes' => ['default_sort_by' => 'position'],
            ],
            'category'
        ),
        DataFixture(
            ProductFixture::class,
            [
                'sku' => 'pclp_zebra',
                'name' => 'PCLP Zebra',
                'extension_attributes' => ['category_links' => [['category_id' => '$category.id$', 'position' => 1]]],
            ]
        ),
        DataFixture(
            ProductFixture::class,
            [
                'sku' => 'pclp_alpha',
                'name' => 'PCLP Alpha',
                'extension_attributes' => ['category_links' => [['category_id' => '$category.id$', 'position' => 2]]],
            ]
        ),
    ]
    public function testAllStoreViewsPreviewUsesTheDefaultStoreViewCategoryValues(): void
    {
        $categoryId = (int)$this->fixtures->get('category')->getId();
        $defaultStoreId = (int)$this->_objectManager->get(StoreManagerInterface::class)->getDefaultStoreView()->getId();

        /** @var Category $category */
        $category = $this->_objectManager->create(Category::class)->setStoreId($defaultStoreId)->load($categoryId);
        $category->setIsActive(1)->setDefaultSortBy('name');
        $category->getResource()->saveAttribute($category, 'is_active');
        $category->getResource()->saveAttribute($category, 'default_sort_by');
        $this->reindex();

        $content = $this->renderPreview($categoryId, '0');

        $this->assertStringContainsString('PCLP Alpha', $content);
        $this->assertLessThan(strpos($content, 'PCLP Zebra'), strpos($content, 'PCLP Alpha'));
    }

    #[
        Config('catalog/price/scope', 1),
        DataFixture(WebsiteFixture::class, as: 'website2'),
        DataFixture(StoreGroupFixture::class, ['website_id' => '$website2.id$'], 'group2'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$group2.id$'], 'store2'),
        DataFixture(CategoryFixture::class, ['is_anchor' => 1], 'category'),
        DataFixture(
            ProductFixture::class,
            [
                'sku' => 'pclp_shared',
                'name' => 'PCLP Shared',
                'price' => 10,
                'extension_attributes' => [
                    'website_ids' => [1, '$website2.id$'],
                    'category_links' => [['category_id' => '$category.id$', 'position' => 1]],
                ],
            ],
            'shared'
        ),
        DataFixture(
            ProductFixture::class,
            [
                'sku' => 'pclp_main_only',
                'name' => 'PCLP Main Only',
                'extension_attributes' => [
                    'website_ids' => [1],
                    'category_links' => [['category_id' => '$category.id$', 'position' => 2]],
                ],
            ]
        ),
        DataFixture(
            ProductFixture::class,
            [
                'sku' => 'pclp_second_only',
                'name' => 'PCLP Second Only',
                'extension_attributes' => [
                    'website_ids' => ['$website2.id$'],
                    'category_links' => [['category_id' => '$category.id$', 'position' => 3]],
                ],
            ]
        ),
        DataFixture(
            ProductFixture::class,
            [
                'sku' => 'pclp_second_extra',
                'name' => 'PCLP Second Extra',
                'extension_attributes' => [
                    'website_ids' => ['$website2.id$'],
                    'category_links' => [['category_id' => '$category.id$', 'position' => 4]],
                ],
            ]
        ),
        DataFixture(IndexerFixture::class),
    ]
    public function testSelectedStoreOfAnotherWebsiteDrivesPreviewAndTotals(): void
    {
        $categoryId = (int)$this->fixtures->get('category')->getId();
        $secondStore = $this->fixtures->get('store2');
        $secondStoreId = (int)$secondStore->getId();
        $this->_objectManager->get(MutableScopeConfigInterface::class)
            ->setValue('general/locale/code', 'fr_FR', ScopeInterface::SCOPE_STORE, $secondStore->getCode());

        $shared = $this->fixtures->get('shared');
        $shared->setStoreId($secondStoreId)->setPrice(99);
        $shared->getResource()->saveAttribute($shared, 'price');
        $this->reindex();

        $storeManager = $this->_objectManager->get(StoreManagerInterface::class);
        $localeResolver = $this->_objectManager->get(ResolverInterface::class);
        $storeIdBefore = (int)$storeManager->getStore()->getId();
        $localeBefore = $localeResolver->getLocale();

        $content = $this->renderPreview($categoryId, (string)$secondStoreId);

        $this->assertStringContainsString('PCLP Shared', $content);
        $this->assertStringContainsString('PCLP Second Only', $content);
        $this->assertStringContainsString('PCLP Second Extra', $content);
        $this->assertStringNotContainsString('PCLP Main Only', $content);
        $this->assertStringContainsString('99,00', $content, 'Prices are formatted in the selected store locale.');
        $this->assertSame($storeIdBefore, (int)$storeManager->getStore()->getId());
        $this->assertSame($localeBefore, $localeResolver->getLocale());

        $this->assertSame(3, $this->requestTotals($categoryId, (string)$secondStoreId));
        $this->assertSame(2, $this->requestTotals($categoryId, '1'));
    }

    /**
     * Ask the product totals endpoint for the category listing count of a store view, as the badge does
     *
     * @param int $categoryId
     * @param string $storeId
     */
    private function requestTotals(int $categoryId, string $storeId): int
    {
        $this->_objectManager->removeSharedInstance(Http::class);
        $this->_objectManager->removeSharedInstance(HttpRequest::class);
        $this->resetRequest();
        $this->getRequest()
            ->setMethod(HttpRequest::METHOD_POST)
            ->setPostValue([
                'conditionOption' => 'category_listing',
                'conditionValue' => '',
                'categoryId' => (string)$categoryId,
                'storeId' => $storeId,
                'form_key' => $this->_objectManager->get(FormKey::class)->getFormKey(),
            ]);
        $this->dispatch('backend/pagebuilder/form/element_producttotals');

        $response = $this->_objectManager->get(SerializerInterface::class)
            ->unserialize($this->getResponse()->getBody());

        return (int)($response['total'] ?? -1);
    }

    /**
     * Post a category listing directive to the stage preview as the products content type does
     *
     * @param int $categoryId
     * @param string $storeId
     */
    private function renderPreview(int $categoryId, string $storeId): string
    {
        $directive = sprintf(
            '{{widget type="Magento\PageBuilder\Block\Catalog\Product\CategoryListing"'
            . ' template="Magento_CatalogWidget::product/widget/content/grid.phtml" anchor_text="" id_path=""'
            . ' show_pager="0" products_count="5" condition_option="category_listing"'
            . ' condition_option_value="%1$d" category_id="%1$d" type_name="Catalog Products List"'
            . ' store_id="%2$s"}}',
            $categoryId,
            $storeId
        );

        $this->getRequest()
            ->setMethod(HttpRequest::METHOD_POST)
            ->setPostValue([
                'role' => 'products',
                'directive' => $directive,
                'store_id' => $storeId,
                'form_key' => $this->_objectManager->get(FormKey::class)->getFormKey(),
            ]);
        $this->dispatch('backend/pagebuilder/stage/preview');

        $response = $this->_objectManager->get(SerializerInterface::class)
            ->unserialize($this->getResponse()->getBody());

        return (string)($response['data']['content'] ?? '');
    }

    private function reindex(): void
    {
        $indexerRegistry = $this->_objectManager->get(IndexerRegistry::class);
        foreach (['catalog_category_product', 'catalog_product_price', 'catalogsearch_fulltext'] as $indexerId) {
            $indexerRegistry->get($indexerId)->reindexAll();
        }
    }
}
