<?php

namespace RunAsRoot\GoogleShoppingFeed\Test\Unit\DataProvider\AttributeHandlers;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Category;
use Magento\Framework\Exception\NoSuchEntityException;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use RunAsRoot\GoogleShoppingFeed\DataProvider\AttributeHandlers\ProductTypeProvider;

final class ProductTypeProviderTest extends TestCase
{
    /**
     * @var CategoryRepositoryInterface|MockObject
     */
    private CategoryRepositoryInterface $categoryRepositoryMock;

    /**
     * @var Product|MockObject
     */
    private Product $productMock;

    private ProductTypeProvider $sut;

    protected function setUp(): void
    {
        $this->categoryRepositoryMock = $this->createMock(CategoryRepositoryInterface::class);
        $this->productMock = $this->createMock(Product::class);

        $this->sut = new ProductTypeProvider($this->categoryRepositoryMock);
    }

    public function testProductTypeInCaseOfEmptyCategoryIds(): void
    {
        $this->productMock->method('getCategoryIds')->willReturn([]);
        $this->assertEquals('', $this->sut->get($this->productMock));
    }

    public function testProductTypeInCaseOfNonExistingCategory(): void
    {
        $this->productMock->method('getCategoryIds')->willReturn([1000]);
        $this->categoryRepositoryMock->method('get')->willThrowException(new NoSuchEntityException());
        $this->assertEquals('', $this->sut->get($this->productMock));
    }

    public function testProductTypeInCaseOfExistingCategory(): void
    {
        $this->productMock->method('getCategoryIds')->willReturn([10]);
        $this->productMock->method('getStoreId')->willReturn(1);
        $this->categoryRepositoryMock->method('get')->with(10, 1)
            ->willReturn($this->categoryWithParent('Parent Category Name', 'Child Category Name'));

        $this->assertEquals('Parent Category Name > Child Category Name', $this->sut->get($this->productMock));
    }

    public function testTranslatedCategoryPathIsCachedPerStore(): void
    {
        $this->productMock->method('getCategoryIds')->willReturn([10]);
        $this->productMock->method('getStoreId')->willReturn(1);
        $germanProduct = $this->createMock(Product::class);
        $germanProduct->method('getCategoryIds')->willReturn([10]);
        $germanProduct->method('getStoreId')->willReturn(2);
        $this->categoryRepositoryMock->expects($this->exactly(2))->method('get')->willReturnMap([
            [10, 1, $this->categoryWithParent('Gear', 'Bags')],
            [10, 2, $this->categoryWithParent('Ausrüstung', 'Taschen')],
        ]);

        $this->assertSame('Gear > Bags', $this->sut->get($this->productMock));
        $this->assertSame('Ausrüstung > Taschen', $this->sut->get($germanProduct));
        $this->assertSame('Gear > Bags', $this->sut->get($this->productMock));
        $this->assertSame('Ausrüstung > Taschen', $this->sut->get($germanProduct));
    }

    private function categoryWithParent(string $parentName, string $name): Category
    {
        $parent = $this->createMock(Category::class);
        $parent->method('getName')->willReturn($parentName);
        $category = $this->createMock(Category::class);
        $category->method('getName')->willReturn($name);
        $category->method('getPathInStore')->willReturn('10,2');
        $category->method('getParentCategories')->willReturn([2 => $parent, 10 => $category]);

        return $category;
    }
}
