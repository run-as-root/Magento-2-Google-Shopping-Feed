<?php

declare(strict_types=1);

namespace RunAsRoot\GoogleShoppingFeed\Test\Unit\DataProvider\AttributeHandlers;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\Url;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RunAsRoot\GoogleShoppingFeed\ConfigProvider\UrlSuffixProvider;
use RunAsRoot\GoogleShoppingFeed\DataProvider\AttributeHandlers\ProductUrlProvider;
use RunAsRoot\GoogleShoppingFeed\DataProvider\ParentProductProvider;

final class ProductUrlProviderTest extends TestCase
{
    private ProductUrlProvider $sut;

    /** @var Url|MockObject */
    private $urlMock;

    /** @var ParentProductProvider|MockObject */
    private $productProviderMock;

    /** @var UrlSuffixProvider|MockObject */
    private $urlSuffixProviderMock;

    protected function setUp(): void
    {
        $this->urlMock = $this->createMock(Url::class);
        $this->productProviderMock = $this->createMock(ParentProductProvider::class);
        $this->urlSuffixProviderMock = $this->createMock(UrlSuffixProvider::class);
        $this->sut = new ProductUrlProvider(
            $this->urlMock,
            $this->productProviderMock,
            $this->urlSuffixProviderMock
        );
    }

    public function testProductLinksUseEachStoreBaseUrlEvenForSharedKeys(): void
    {
        $this->productProviderMock->method('get')->willReturnArgument(0);
        $this->urlSuffixProviderMock->method('get')->willReturn('.html');
        $this->urlMock->method('getBaseUrl')->willReturnMap([
            [['_scope' => 1], 'https://shop.test/default/'],
            [['_scope' => 2], 'https://shop.test/de/'],
        ]);

        $this->assertSame('https://shop.test/default/tote.html', $this->sut->get($this->product(1, 'tote')));
        $this->assertSame('https://shop.test/de/tote.html', $this->sut->get($this->product(2, 'tote')));
        $this->assertSame('https://shop.test/de/tasche.html', $this->sut->get($this->product(2, 'tasche')));
    }

    public function testVariantsLinkToTheParentWithAllSelectedOptions(): void
    {
        $this->urlMock->method('getBaseUrl')->with(['_scope' => 2])->willReturn('https://shop.test/de/');
        $this->urlSuffixProviderMock->method('get')->willReturn('');
        $parent = $this->product(2, 'tasche');
        $this->productProviderMock->method('get')->willReturn($parent);
        $type = $this->createMock(Configurable::class);
        $parent->method('getTypeInstance')->willReturn($type);
        $color = $this->createMock(Attribute::class);
        $color->method('getAttributeCode')->willReturn('color');
        $size = $this->createMock(Attribute::class);
        $size->method('getAttributeCode')->willReturn('size');
        $type->method('getUsedProductAttributes')->with($parent)->willReturn([93 => $color, 144 => $size]);

        foreach (['12', '13'] as $optionId) {
            $child = $this->createMock(Product::class);
            $child->method('getStoreId')->willReturn(2);
            $child->method('getData')->willReturnMap([['color', null, $optionId], ['size', null, 23]]);

            $this->assertSame(
                "https://shop.test/de/tasche?color=$optionId&size=23#93=$optionId&144=23",
                $this->sut->get($child)
            );
        }

        $this->assertSame('https://shop.test/de/tasche', $this->sut->get($parent));
    }

    private function product(int $storeId, string $urlKey): Product
    {
        $product = $this->createMock(Product::class);
        $product->method('getStoreId')->willReturn($storeId);
        $product->method('getData')->with('url_key')->willReturn($urlKey);

        return $product;
    }
}
