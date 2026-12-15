<?php
/**
 * Copyright 2019 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\PageBuilder\Controller\Adminhtml\Form\Element;

use Exception;
use Magento\Backend\App\Action\Context;
use Magento\CatalogWidget\Controller\Adminhtml\Product\Widget;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\PageBuilder\Model\Catalog\ProductTotals as TotalsModel;

/**
 * Returns the number of products that match the provided conditions
 */
class ProductTotals extends Widget implements HttpPostActionInterface
{

    /**
     * @var \Magento\PageBuilder\Model\Catalog\ProductTotals
     */
    private $productTotals;

    /**
     * @var JsonFactory
     */
    private $jsonFactory;

    /**
     * @param Context $context
     * @param \Magento\PageBuilder\Model\Catalog\ProductTotals $productTotals
     * @param JsonFactory $jsonFactory
     */
    public function __construct(
        Context $context,
        \Magento\PageBuilder\Model\Catalog\ProductTotals $productTotals,
        JsonFactory $jsonFactory
    ) {
        $this->jsonFactory = $jsonFactory;
        $this->productTotals = $productTotals;
        parent::__construct($context);
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $request = $this->getRequest();

        try {
            if ($request->getParam('conditionOption') === TotalsModel::CONDITION_OPTION_CATEGORY_LISTING) {
                $storeId = $request->getParam('storeId');
                $response = $this->productTotals->getCategoryListingTotals(
                    (int)$request->getParam('categoryId'),
                    $storeId === null || $storeId === '' ? null : (int)$storeId
                );
            } else {
                $response = $this->productTotals->getProductTotals((string)$request->getParam('conditionValue'));
            }
        } catch (Exception $e) {
            $response = [
                'total' => 0,
                'disabled' => 0,
                'notVisible' => 0,
            ];
        }

        return $this->jsonFactory->create()->setData($response);
    }
}
