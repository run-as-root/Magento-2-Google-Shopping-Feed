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

    /** @var array<int, array<int, string[]>> Category names from the store root down, by store view and category ID. */
    private array $cache = [];

    public function __construct(CategoryRepositoryInterface $categoryRepository)
    {
        $this->categoryRepository = $categoryRepository;
    }

    /**
     * Returns the most specific category path of the product, e.g. "Gear > Bags > Daypacks".
     *
     * Store root categories have no path and are skipped. When the product sits in several categories,
     * the deepest path wins; on a tie, the category listed first.
     */
    public function get(Product $product)
    {
        $storeId = (int)$product->getStoreId();
        $best = [];

        foreach ((array)$product->getCategoryIds() as $categoryId) {
            $names = $this->getNames((int)$categoryId, $storeId);

            if (count($names) <= count($best)) {
                continue;
            }

            $best = $names;
        }

        return implode(' > ', $best);
    }

    /**
     * @return string[]
     */
    private function getNames(int $categoryId, int $storeId): array
    {
        if (isset($this->cache[$storeId][$categoryId])) {
            return $this->cache[$storeId][$categoryId];
        }

        $this->cache[$storeId][$categoryId] = $this->loadNames($categoryId, $storeId);
        return $this->cache[$storeId][$categoryId];
    }

    /**
     * @return string[]
     */
    private function loadNames(int $categoryId, int $storeId): array
    {
        try {
            $category = $this->categoryRepository->get($categoryId, $storeId);
        } catch (NoSuchEntityException) {
            return [];
        }

        if (!$category instanceof Category) {
            return [];
        }

        $pathIds = array_reverse(explode(',', (string)$category->getPathInStore()));
        /** @var Category[] $categories */
        $categories = $category->getParentCategories();
        $names = [];

        foreach ($pathIds as $pathId) {
            $name = (string)($categories[$pathId] ?? null)?->getName();

            if ($name === '') {
                continue;
            }

            $names[] = $name;
        }

        return $names;
    }
}
