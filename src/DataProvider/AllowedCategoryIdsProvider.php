<?php

declare(strict_types=1);

namespace RunAsRoot\GoogleShoppingFeed\DataProvider;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use RunAsRoot\GoogleShoppingFeed\ConfigProvider\FeedConfigProvider;
use RunAsRoot\GoogleShoppingFeed\Registry\FeedRegistry;

class AllowedCategoryIdsProvider
{
    private const REGISTRY_KEY = 'allowed_category_ids';

    private CollectionFactory $collectionFactory;
    private FeedConfigProvider $configProvider;
    private FeedRegistry $registry;

    public function __construct(
        CollectionFactory $collectionFactory,
        FeedConfigProvider $configProvider,
        FeedRegistry $registry
    ) {
        $this->collectionFactory = $collectionFactory;
        $this->configProvider = $configProvider;
        $this->registry = $registry;
    }

    public function get(int $storeId): array
    {
        $registryValue = $this->registry->registryForStore(self::REGISTRY_KEY, $storeId);

        if ($registryValue !== null) {
            return $registryValue;
        }

        $ids = $this->getAllowedCategoryIds($storeId);
        $this->registry->registerForStore(self::REGISTRY_KEY, $storeId, $ids);

        return $ids;
    }

    private function getAllowedCategoryIds(int $storeId): array
    {
        $categoriesWhiteListIds = $this->configProvider->getCategoryWhitelist($storeId);

        if (count($categoriesWhiteListIds) === 0) {
            return [];
        }

        $categoryIds = [];

        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('entity_id', [ 'in' => $categoriesWhiteListIds ]);

        /** @var Category $category */
        foreach ($collection->getItems() as $category) {
            $categoryIds[] = $category->getId();
            $childCategories = $category->getChildren(true);

            if (empty($childCategories)) {
                continue;
            }

            array_push($categoryIds, ...explode(',', $childCategories));
        }

        $blacklist = $this->configProvider->getCategoryBlacklist($storeId);
        return array_values(array_diff(array_unique($categoryIds), $blacklist));
    }
}
