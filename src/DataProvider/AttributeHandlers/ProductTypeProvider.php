<?php

declare(strict_types=1);

namespace RunAsRoot\GoogleShoppingFeed\DataProvider\AttributeHandlers;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Framework\Exception\NoSuchEntityException;

class ProductTypeProvider implements AttributeHandlerInterface
{
    private CategoryRepositoryInterface $categoryRepository;

    /** @var array<int, array<int, string>> Paths by store view and category ID. */
    private array $cache = [];

    public function __construct(CategoryRepositoryInterface $categoryRepository)
    {
        $this->categoryRepository = $categoryRepository;
    }

    public function get(Product $product)
    {
        $categoryIds = $product->getCategoryIds();

        if (empty($categoryIds)) {
            return '';
        }

        $categoryId = (int)$categoryIds[0];
        $storeId = (int)$product->getStoreId();

        if (isset($this->cache[$storeId][$categoryId])) {
            return $this->cache[$storeId][$categoryId];
        }

        try {
            $category = $this->categoryRepository->get($categoryId, $storeId);

            if (!$category instanceof Category) {
                return '';
            }

            $pathIds = array_reverse(explode(',', $category->getPathInStore()));
            /** @var Category[] $categories */
            $categories = $category->getParentCategories();
        } catch (NoSuchEntityException) {
            return '';
        }

        $names = [];

        foreach ($pathIds as $pathId) {
            $name = ($categories[$pathId] ?? null)?->getName();

            if ($name === null || $name === '') {
                continue;
            }

            $names[] = $name;
        }

        $this->cache[$storeId][$categoryId] = implode(' > ', $names);
        return $this->cache[$storeId][$categoryId];
    }
}
