<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\PageBuilder\Test\Unit\Model\Catalog\CategoryListing;

use Magento\PageBuilder\Model\Catalog\CategoryListing\StoreResolver;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StoreResolverTest extends TestCase
{
    private const DEFAULT_STORE_VIEW_ID = 1;

    private const OTHER_STORE_VIEW_ID = 3;

    #[DataProvider('storefrontRequestProvider')]
    public function testResolvesFromTheStorefront(?int $requestedStoreId, int $expectedStoreId): void
    {
        $resolver = new StoreResolver($this->createStoreManager(self::OTHER_STORE_VIEW_ID));

        $this->assertSame($expectedStoreId, $resolver->resolve($requestedStoreId));
    }

    public static function storefrontRequestProvider(): array
    {
        return [
            'explicit store view' => [self::DEFAULT_STORE_VIEW_ID, self::DEFAULT_STORE_VIEW_ID],
            'all store views' => [0, self::OTHER_STORE_VIEW_ID],
            'no store' => [null, self::OTHER_STORE_VIEW_ID],
            'unknown store' => [99, self::OTHER_STORE_VIEW_ID],
        ];
    }

    #[DataProvider('adminRequestProvider')]
    public function testResolvesFromTheAdminStore(?int $requestedStoreId, int $expectedStoreId): void
    {
        $resolver = new StoreResolver($this->createStoreManager(0));

        $this->assertSame($expectedStoreId, $resolver->resolve($requestedStoreId));
    }

    public static function adminRequestProvider(): array
    {
        return [
            'explicit store view' => [self::OTHER_STORE_VIEW_ID, self::OTHER_STORE_VIEW_ID],
            'all store views' => [0, self::DEFAULT_STORE_VIEW_ID],
            'no store' => [null, self::DEFAULT_STORE_VIEW_ID],
        ];
    }

    private function createStoreManager(int $currentStoreId): StoreManagerInterface
    {
        $currentStore = $this->createStub(StoreInterface::class);
        $currentStore->method('getId')->willReturn($currentStoreId);
        $defaultStoreView = $this->createStub(StoreInterface::class);
        $defaultStoreView->method('getId')->willReturn(self::DEFAULT_STORE_VIEW_ID);
        $otherStoreView = $this->createStub(StoreInterface::class);
        $otherStoreView->method('getId')->willReturn(self::OTHER_STORE_VIEW_ID);

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($currentStore);
        $storeManager->method('getDefaultStoreView')->willReturn($defaultStoreView);
        $storeManager->method('getStores')->willReturn([
            self::DEFAULT_STORE_VIEW_ID => $defaultStoreView,
            self::OTHER_STORE_VIEW_ID => $otherStoreView,
        ]);

        return $storeManager;
    }
}
