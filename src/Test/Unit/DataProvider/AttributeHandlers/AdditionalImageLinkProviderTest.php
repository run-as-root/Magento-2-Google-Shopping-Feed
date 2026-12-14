<?php

declare(strict_types=1);

namespace RunAsRoot\GoogleShoppingFeed\Test\Unit\DataProvider\AttributeHandlers;

use Magento\Catalog\Api\Data\ProductAttributeMediaGalleryEntryInterface;
use Magento\Catalog\Model\Product;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RunAsRoot\GoogleShoppingFeed\DataProvider\AttributeHandlers\AdditionalImageLinkProvider;
use RunAsRoot\GoogleShoppingFeed\DataProvider\ParentProductProvider;
use RunAsRoot\GoogleShoppingFeed\DataProvider\ProductImageUrlProvider;

final class AdditionalImageLinkProviderTest extends TestCase
{
    private AdditionalImageLinkProvider $sut;

    /** @var ParentProductProvider|MockObject */
    private $parentProductProviderMock;

    /** @var ProductImageUrlProvider|MockObject */
    private $productImageUrlProviderMock;

    /** @var StoreManagerInterface|MockObject */
    private $storeManagerProviderMock;

    protected function setUp(): void
    {
        $this->parentProductProviderMock = $this->createMock(ParentProductProvider::class);
        $this->productImageUrlProviderMock = $this->createMock(ProductImageUrlProvider::class);
        $this->storeManagerProviderMock = $this->createMock(StoreManagerInterface::class);

        $this->sut = new AdditionalImageLinkProvider(
            $this->parentProductProviderMock,
            $this->productImageUrlProviderMock,
            $this->storeManagerProviderMock
        );
    }

    public function testGet(): void
    {
        $productMock = $this->createMock(Product::class);
        $productImageOne = 'o/e/image-one.jpg';
        $productImageTwo = 'o/e/image-two.jpg';
        $productImageThree = 'o/e/image-three.jpg';

        $productMock->expects($this->once())
            ->method('getImage')
            ->willReturn(null);

        $productMock->expects($this->once())
            ->method('getMediaGalleryEntries')
            ->willReturn([]);

        $parentProductMock = $this->createMock(Product::class);
        $this->parentProductProviderMock
            ->expects($this->once())
            ->method('get')
            ->with($productMock)
            ->willReturn($parentProductMock);

        $parentProductMock->expects($this->once())
            ->method('getImage')
            ->willReturn('o/e/image-one.jpg');

        $mediaGalleryEntryOne = $this->createMock(ProductAttributeMediaGalleryEntryInterface::class);
        $mediaGalleryEntryTwo = $this->createMock(ProductAttributeMediaGalleryEntryInterface::class);
        $mediaGalleryEntryThree = $this->createMock(ProductAttributeMediaGalleryEntryInterface::class);
        $hidden = $this->createStub(ProductAttributeMediaGalleryEntryInterface::class);
        $hidden->method('getFile')->willReturn('hidden.jpg');
        $hidden->method('isDisabled')->willReturn(true);
        $mediaGalleryEntries = [
            $mediaGalleryEntryOne,
            $mediaGalleryEntryTwo,
            $hidden,
            $mediaGalleryEntryThree,
        ];

        $parentProductMock->expects($this->once())
            ->method('getMediaGalleryEntries')
            ->willReturn($mediaGalleryEntries);

        $productMock->expects($this->once())
            ->method('getStoreId')
            ->willReturn(1);

        $this->storeManagerProviderMock
            ->expects($this->once())
            ->method('setCurrentStore')
            ->with(1);

        $mediaGalleryEntryOne->expects($this->once())
            ->method('getFile')
            ->willReturn($productImageOne);

        $mediaGalleryEntryTwo->expects($this->once())
            ->method('getFile')
            ->willReturn($productImageTwo);

        $mediaGalleryEntryThree->expects($this->once())
            ->method('getFile')
            ->willReturn($productImageThree);

        $productImageLinkTwo = 'https://app.default.test/media/catalog/product/o/e/image-two.jpg';
        $productImageLinkThree = 'https://app.default.test/media/catalog/product/o/e/image-three.jpg';

        $invokedCount = $this->exactly(2);
        $this->productImageUrlProviderMock
            ->expects($invokedCount)
            ->method('get')
            ->willReturnCallback(function ($imageFile) use ($productImageTwo, $productImageThree, $productImageLinkTwo, $productImageLinkThree, $invokedCount) {
                return match ($invokedCount->numberOfInvocations()) {
                    1 => $this->assertEquals($productImageTwo, $imageFile) ?: $productImageLinkTwo,
                    2 => $this->assertEquals($productImageThree, $imageFile) ?: $productImageLinkThree,
                };
            });

        $expected = [$productImageLinkTwo, $productImageLinkThree];

        $this->assertEquals($expected, $this->sut->get($productMock));
    }

    public function testSkipsHiddenImagesInProductsOwnGallery(): void
    {
        $hidden = $this->createStub(ProductAttributeMediaGalleryEntryInterface::class);
        $hidden->method('getFile')->willReturn('hidden.jpg');
        $hidden->method('isDisabled')->willReturn(true);
        $visible = $this->createStub(ProductAttributeMediaGalleryEntryInterface::class);
        $visible->method('getFile')->willReturn('detail.jpg');
        $product = $this->createStub(Product::class);
        $product->method('getMediaGalleryEntries')->willReturn([$hidden, $visible]);
        $this->parentProductProviderMock->expects(self::never())->method('get');
        $this->productImageUrlProviderMock->expects(self::once())->method('get')
            ->with('detail.jpg')->willReturn('https://shop.test/detail.jpg');

        self::assertSame(['https://shop.test/detail.jpg'], $this->sut->get($product));
    }
}
