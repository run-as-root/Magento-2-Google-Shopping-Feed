<?php

declare(strict_types=1);

namespace RunAsRoot\GoogleShoppingFeed\Test\Unit\Service;

use Magento\Bundle\Model\Product\Type as BundleProduct;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type\Simple;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\Collection as ProductCollection;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\GroupedProduct\Model\Product\Type\Grouped;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RunAsRoot\GoogleShoppingFeed\CollectionProvider\ConfigurableChildrenCollectionProvider;
use RunAsRoot\GoogleShoppingFeed\CollectionProvider\ProductsCollectionProvider;
use RunAsRoot\GoogleShoppingFeed\ConfigProvider\FeedConfigProvider;
use RunAsRoot\GoogleShoppingFeed\Converter\ArrayToXmlConverter;
use RunAsRoot\GoogleShoppingFeed\Data\AttributeConfigDataList;
use RunAsRoot\GoogleShoppingFeed\DataProvider\AllowedCategoryIdsProvider;
use RunAsRoot\GoogleShoppingFeed\DataProvider\AttributesConfigListProvider;
use RunAsRoot\GoogleShoppingFeed\DataProvider\ParentProductProvider;
use RunAsRoot\GoogleShoppingFeed\Exception\GenerateFeedForStoreException;
use RunAsRoot\GoogleShoppingFeed\Exception\HandlerIsNotSpecifiedException;
use RunAsRoot\GoogleShoppingFeed\Mapper\ProductToFeedAttributesRowMapper;
use RunAsRoot\GoogleShoppingFeed\Service\GenerateFeedForStore;
use RunAsRoot\GoogleShoppingFeed\SourceModel\ConfigurableExportType;
use RunAsRoot\GoogleShoppingFeed\Writer\FileWriter;
use RunAsRoot\GoogleShoppingFeed\Writer\XmlFileWriterProvider;

final class GenerateFeedForStoreTest extends TestCase
{
    /** @var FeedConfigProvider|MockObject */
    private $configProviderMock;

    /** @var MockObject|AttributesConfigListProvider */
    private $attributesConfigListProviderMock;

    /** @var ProductToFeedAttributesRowMapper|MockObject */
    private $mapperMock;

    /** @var XmlFileWriterProvider|MockObject */
    private $xmlFileWriterProviderMock;

    /** @var ProductsCollectionProvider|MockObject */
    private $productsCollectionProviderMock;

    /** @var AllowedCategoryIdsProvider|MockObject */
    private $allowedCategoryIdsProviderMock;

    /** @var ArrayToXmlConverter|MockObject */
    private $arrayToXmlConverterMock;

    /** @var ProductRepositoryInterface|MockObject */
    private $productRepositoryMock;

    /** @var ConfigurableChildrenCollectionProvider|MockObject */
    private $configurableChildrenCollectionProviderMock;

    private GenerateFeedForStore $sut;

    protected function setUp(): void
    {
        $this->configProviderMock = $this->createMock(FeedConfigProvider::class);
        $this->attributesConfigListProviderMock = $this->createMock(AttributesConfigListProvider::class);
        $this->mapperMock = $this->createMock(ProductToFeedAttributesRowMapper::class);
        $this->xmlFileWriterProviderMock = $this->createMock(XmlFileWriterProvider::class);
        $this->productsCollectionProviderMock = $this->createMock(ProductsCollectionProvider::class);
        $this->allowedCategoryIdsProviderMock = $this->createMock(AllowedCategoryIdsProvider::class);
        $this->arrayToXmlConverterMock = $this->createMock(ArrayToXmlConverter::class);
        $this->productRepositoryMock = $this->createMock(ProductRepositoryInterface::class);
        $this->configurableChildrenCollectionProviderMock = $this->createMock(
            ConfigurableChildrenCollectionProvider::class
        );

        $this->sut = new GenerateFeedForStore(
            $this->configProviderMock,
            $this->attributesConfigListProviderMock,
            $this->mapperMock,
            $this->xmlFileWriterProviderMock,
            $this->productsCollectionProviderMock,
            $this->allowedCategoryIdsProviderMock,
            $this->arrayToXmlConverterMock,
            $this->productRepositoryMock,
            $this->configurableChildrenCollectionProviderMock
        );
    }

    public function testFeedGenerationIsNotEnabled(): void
    {
        $storeId = '1';
        $store = $this->createMock(StoreInterface::class);

        $store->expects($this->once())
            ->method('getId')
            ->willReturn($storeId);

        $this->configProviderMock->expects($this->once())
            ->method('isEnabled')
            ->with((int)$storeId)
            ->willReturn(false);

        $this->xmlFileWriterProviderMock->expects(self::never())->method('get');
        self::assertFalse($this->sut->execute($store));
    }

    public function testNoSuchEntityExceptionThrown(): void
    {
        $storeId = '1';
        $expectedLogMessage = 'The file writer cannot be created for the store with id: ' . $storeId;
        $store = $this->createMock(StoreInterface::class);
        $store->expects($this->once())
            ->method('getId')
            ->willReturn($storeId);

        $this->configProviderMock->expects($this->once())
            ->method('isEnabled')
            ->with((int)$storeId)
            ->willReturn(true);

        $this->xmlFileWriterProviderMock->expects($this->once())
            ->method('get')
            ->with($store)
            ->willThrowException(new NoSuchEntityException());

        $this->expectException(GenerateFeedForStoreException::class);
        $this->expectExceptionMessage($expectedLogMessage);

        $this->sut->execute($store);
    }

    public function testExecute(): void
    {
        $storeMock = $this->createMock(StoreInterface::class);
        $fileWriterMock = $this->createMock(FileWriter::class);
        $storeId = '1';

        $storeMock->expects($this->once())
            ->method('getId')
            ->willReturn($storeId);

        $this->configProviderMock->expects($this->once())
            ->method('isEnabled')
            ->with((int)$storeId)
            ->willReturn(true);

        $this->xmlFileWriterProviderMock
            ->expects($this->once())
            ->method('get')
            ->with($storeMock)
            ->willReturn($fileWriterMock);

        $this->attributesConfigListProviderMock->expects($this->once())
            ->method('get')
            ->willReturn(new AttributeConfigDataList([]));

        $whitelistedCategories = [1, 2, 3];

        $this->allowedCategoryIdsProviderMock
            ->expects($this->once())
            ->method('get')
            ->with((int)$storeId)
            ->willReturn($whitelistedCategories);

        $productOne = $this->createMock(Product::class);
        $productTwo = $this->createMock(Product::class);

        $productItems = [
            $productOne
        ];

        $typeInstanceMock = $this->createMock(Simple::class);

        $productOne->method('getId')
            ->willReturn(1);
        $productOne->expects($this->once())
            ->method('getTypeInstance')
            ->willReturn($typeInstanceMock);

        $collectionMock = $this->createMock(ProductCollection::class);

        $collectionMock->expects($this->once())
            ->method('getItems')
            ->willReturn($productItems);

        $collectionMock->expects($this->once())
            ->method('getPageSize')
            ->willReturn(300);

        $collectionMock->expects($this->once())
            ->method('getSize')
            ->willReturn(count($productItems));

        $this->productsCollectionProviderMock
            ->expects($this->once())
            ->method('get')
            ->with(1, $whitelistedCategories, (int)$storeId)
            ->willReturn($collectionMock);

        $dataRows = [
            [
                'sku' => 'dummy-sku-1',
                'price' => 119.96,
                'category_url' => 'https://website/some-category-1'
            ]
        ];

        $this->mapperMock
            ->expects($this->exactly(count($productItems)))
            ->method('map')
            ->with($productItems[0])
            ->willReturn($dataRows);

        $this->arrayToXmlConverterMock
            ->expects($this->once())
            ->method('convert')
            ->willReturn('xml string');

        $fileWriterMock->expects($this->once())
            ->method('write')
            ->with('xml string')
            ->willReturn(true);

        self::assertTrue($this->sut->execute($storeMock));
    }

    public function testExecuteWithConfigurableProductParentExport(): void
    {
        $storeMock = $this->createMock(StoreInterface::class);
        $fileWriterMock = $this->createMock(FileWriter::class);
        $storeId = '1';

        $storeMock->expects($this->once())
            ->method('getId')
            ->willReturn($storeId);

        $this->configProviderMock->expects($this->once())
            ->method('isEnabled')
            ->with((int)$storeId)
            ->willReturn(true);

        $this->configProviderMock->expects($this->once())
            ->method('getConfigurableExportType')
            ->with((int)$storeId)
            ->willReturn(ConfigurableExportType::EXPORT_PARENT_PRODUCTS);

        $this->xmlFileWriterProviderMock
            ->expects($this->once())
            ->method('get')
            ->with($storeMock)
            ->willReturn($fileWriterMock);

        $this->attributesConfigListProviderMock->expects($this->once())
            ->method('get')
            ->willReturn(new AttributeConfigDataList([]));

        $whitelistedCategories = [1, 2, 3];

        $this->allowedCategoryIdsProviderMock
            ->expects($this->once())
            ->method('get')
            ->with((int)$storeId)
            ->willReturn($whitelistedCategories);

        $configurableProduct = $this->createMock(Product::class);
        $configurableProduct->expects($this->atLeastOnce())
            ->method('getId')
            ->willReturn(1);
        $configurableProduct->expects($this->once())
            ->method('getStoreId')
            ->willReturn($storeId);

        $configurableTypeInstance = $this->createMock(Configurable::class);
        $configurableProduct->expects($this->atLeastOnce())
            ->method('getTypeInstance')
            ->willReturn($configurableTypeInstance);

        $childProduct = $this->createMock(Product::class);
        $childProduct->expects($this->once())
            ->method('getStatus')
            ->willReturn(Status::STATUS_ENABLED);
        $childProduct->expects($this->once())
            ->method('isInStock')
            ->willReturn(true);

        $configurableTypeInstance->expects($this->once())
            ->method('getUsedProducts')
            ->with($configurableProduct)
            ->willReturn([$childProduct]);

        $productItems = [$configurableProduct];

        $collectionMock = $this->createMock(ProductCollection::class);
        $collectionMock->expects($this->once())
            ->method('getItems')
            ->willReturn($productItems);
        $collectionMock->expects($this->once())
            ->method('getPageSize')
            ->willReturn(300);
        $collectionMock->expects($this->once())
            ->method('getSize')
            ->willReturn(count($productItems));

        $this->productsCollectionProviderMock
            ->expects($this->once())
            ->method('get')
            ->with(1, $whitelistedCategories, (int)$storeId)
            ->willReturn($collectionMock);

        $dataRows = [
            'sku' => 'configurable-parent-sku',
            'price' => 99.99,
            'category_url' => 'https://website/some-category'
        ];

        $this->mapperMock
            ->expects($this->once())
            ->method('map')
            ->with($configurableProduct)
            ->willReturn($dataRows);

        $this->arrayToXmlConverterMock
            ->expects($this->once())
            ->method('convert')
            ->willReturn('xml string');

        $fileWriterMock->expects($this->once())
            ->method('write')
            ->with('xml string')
            ->willReturn(true);

        $this->sut->execute($storeMock);
    }

    public function testExecuteWithConfigurableProductChildExport(): void
    {
        $storeMock = $this->createMock(StoreInterface::class);
        $fileWriterMock = $this->createMock(FileWriter::class);
        $storeId = '1';

        $storeMock->expects($this->once())
            ->method('getId')
            ->willReturn($storeId);

        $this->configProviderMock->expects($this->once())
            ->method('isEnabled')
            ->with((int)$storeId)
            ->willReturn(true);

        $this->configProviderMock->expects($this->once())
            ->method('getConfigurableExportType')
            ->with((int)$storeId)
            ->willReturn(ConfigurableExportType::EXPORT_CHILD_PRODUCTS);

        $this->xmlFileWriterProviderMock
            ->expects($this->once())
            ->method('get')
            ->with($storeMock)
            ->willReturn($fileWriterMock);

        $this->attributesConfigListProviderMock->expects($this->once())
            ->method('get')
            ->willReturn(new AttributeConfigDataList([]));

        $whitelistedCategories = [1, 2, 3];

        $this->allowedCategoryIdsProviderMock
            ->expects($this->once())
            ->method('get')
            ->with((int)$storeId)
            ->willReturn($whitelistedCategories);

        $configurableProduct = $this->createMock(Product::class);
        $configurableProduct->expects($this->atLeastOnce())
            ->method('getId')
            ->willReturn(1);
        $configurableProduct->expects($this->once())
            ->method('getStoreId')
            ->willReturn($storeId);

        $configurableTypeInstance = $this->createMock(Configurable::class);
        $configurableProduct->expects($this->atLeastOnce())
            ->method('getTypeInstance')
            ->willReturn($configurableTypeInstance);

        $visibleChildProduct = $this->createMock(Product::class);
        $visibleChildProduct->expects($this->once())
            ->method('getStatus')
            ->willReturn(Status::STATUS_ENABLED);
        $visibleChildProduct->expects($this->atLeastOnce())
            ->method('getId')
            ->willReturn(2);

        $configurableTypeInstance->expects($this->once())
            ->method('getUsedProducts')
            ->with($configurableProduct)
            ->willReturn([$visibleChildProduct]);

        $childCollectionMock = $this->createMock(ProductCollection::class);
        $childCollectionMock->expects($this->once())
            ->method('getItems')
            ->willReturn([2 => $visibleChildProduct]);
        $this->configurableChildrenCollectionProviderMock->expects($this->once())
            ->method('get')
            ->with([2], (int)$storeId)
            ->willReturn($childCollectionMock);

        $productItems = [$configurableProduct];

        $collectionMock = $this->createMock(ProductCollection::class);
        $collectionMock->expects($this->once())
            ->method('getItems')
            ->willReturn($productItems);
        $collectionMock->expects($this->once())
            ->method('getPageSize')
            ->willReturn(300);
        $collectionMock->expects($this->once())
            ->method('getSize')
            ->willReturn(count($productItems));

        $this->productsCollectionProviderMock
            ->expects($this->once())
            ->method('get')
            ->with(1, $whitelistedCategories, (int)$storeId)
            ->willReturn($collectionMock);

        $dataRows = [
            'sku' => 'visible-child-sku',
            'price' => 79.99,
            'category_url' => 'https://website/some-category'
        ];

        $this->mapperMock
            ->expects($this->once())
            ->method('map')
            ->with($visibleChildProduct)
            ->willReturn($dataRows);

        $this->arrayToXmlConverterMock
            ->expects($this->once())
            ->method('convert')
            ->willReturn('xml string');

        $fileWriterMock->expects($this->once())
            ->method('write')
            ->with('xml string')
            ->willReturn(true);

        $this->sut->execute($storeMock);
    }

    public function testExecuteWithConfigurableProductNoAvailableChildren(): void
    {
        $storeMock = $this->createMock(StoreInterface::class);
        $fileWriterMock = $this->createMock(FileWriter::class);
        $storeId = '1';

        $storeMock->expects($this->once())
            ->method('getId')
            ->willReturn($storeId);

        $this->configProviderMock->expects($this->once())
            ->method('isEnabled')
            ->with((int)$storeId)
            ->willReturn(true);

        $this->configProviderMock->expects($this->once())
            ->method('getConfigurableExportType')
            ->with((int)$storeId)
            ->willReturn(ConfigurableExportType::EXPORT_PARENT_PRODUCTS);

        $this->xmlFileWriterProviderMock
            ->expects($this->once())
            ->method('get')
            ->with($storeMock)
            ->willReturn($fileWriterMock);

        $this->attributesConfigListProviderMock->expects($this->once())
            ->method('get')
            ->willReturn(new AttributeConfigDataList([]));

        $whitelistedCategories = [1, 2, 3];

        $this->allowedCategoryIdsProviderMock
            ->expects($this->once())
            ->method('get')
            ->with((int)$storeId)
            ->willReturn($whitelistedCategories);

        $configurableProduct = $this->createMock(Product::class);
        $configurableProduct->expects($this->atLeastOnce())
            ->method('getId')
            ->willReturn(1);
        $configurableProduct->expects($this->once())
            ->method('getStoreId')
            ->willReturn($storeId);

        $configurableTypeInstance = $this->createMock(Configurable::class);
        $configurableProduct->expects($this->atLeastOnce())
            ->method('getTypeInstance')
            ->willReturn($configurableTypeInstance);

        $disabledChildProduct = $this->createMock(Product::class);
        $disabledChildProduct->expects($this->once())
            ->method('getStatus')
            ->willReturn(Status::STATUS_DISABLED);

        $configurableTypeInstance->expects($this->once())
            ->method('getUsedProducts')
            ->with($configurableProduct)
            ->willReturn([$disabledChildProduct]);

        $productItems = [$configurableProduct];

        $collectionMock = $this->createMock(ProductCollection::class);
        $collectionMock->expects($this->once())
            ->method('getItems')
            ->willReturn($productItems);
        $collectionMock->expects($this->once())
            ->method('getPageSize')
            ->willReturn(300);
        $collectionMock->expects($this->once())
            ->method('getSize')
            ->willReturn(count($productItems));

        $this->productsCollectionProviderMock
            ->expects($this->once())
            ->method('get')
            ->with(1, $whitelistedCategories, (int)$storeId)
            ->willReturn($collectionMock);

        $this->mapperMock->expects($this->never())->method('map');

        $this->arrayToXmlConverterMock
            ->expects($this->once())
            ->method('convert')
            ->with([])
            ->willReturn('xml string');

        $fileWriterMock->expects($this->once())
            ->method('write')
            ->with('xml string')
            ->willReturn(true);

        self::assertTrue($this->sut->execute($storeMock));
    }

    public function testExecuteWithGroupedProductMaintainsExistingBehavior(): void
    {
        $storeMock = $this->createMock(StoreInterface::class);
        $fileWriterMock = $this->createMock(FileWriter::class);
        $storeId = '1';

        $storeMock->expects($this->once())
            ->method('getId')
            ->willReturn($storeId);

        $this->configProviderMock->expects($this->once())
            ->method('isEnabled')
            ->with((int)$storeId)
            ->willReturn(true);

        $this->xmlFileWriterProviderMock
            ->expects($this->once())
            ->method('get')
            ->with($storeMock)
            ->willReturn($fileWriterMock);

        $this->attributesConfigListProviderMock->expects($this->once())
            ->method('get')
            ->willReturn(new AttributeConfigDataList([]));

        $whitelistedCategories = [1, 2, 3];

        $this->allowedCategoryIdsProviderMock
            ->expects($this->once())
            ->method('get')
            ->with((int)$storeId)
            ->willReturn($whitelistedCategories);

        $groupedProduct = $this->createMock(Product::class);
        $groupedProduct->expects($this->atLeastOnce())
            ->method('getId')
            ->willReturn(1);

        $groupedTypeInstance = $this->createMock(Grouped::class);
        $groupedProduct->expects($this->atLeastOnce())
            ->method('getTypeInstance')
            ->willReturn($groupedTypeInstance);

        $childProduct = $this->createMock(Product::class);
        $childProduct->expects($this->once())
            ->method('getStatus')
            ->willReturn(Status::STATUS_ENABLED);
        $childProduct->expects($this->once())
            ->method('getVisibility')
            ->willReturn(Visibility::VISIBILITY_BOTH);
        $childProduct->expects($this->once())
            ->method('getSku')
            ->willReturn('grouped-child-sku');
        $childProduct->expects($this->once())
            ->method('getId')
            ->willReturn(2);
        $groupedProduct->expects($this->once())
            ->method('getStoreId')
            ->willReturn($storeId);

        $groupedTypeInstance->expects($this->once())
            ->method('getAssociatedProducts')
            ->with($groupedProduct)
            ->willReturn([$childProduct]);

        $this->productRepositoryMock->expects($this->once())
            ->method('get')
            ->with('grouped-child-sku', false, $storeId)
            ->willReturn($childProduct);

        $productItems = [$groupedProduct];

        $collectionMock = $this->createMock(ProductCollection::class);
        $collectionMock->expects($this->once())
            ->method('getItems')
            ->willReturn($productItems);
        $collectionMock->expects($this->once())
            ->method('getPageSize')
            ->willReturn(300);
        $collectionMock->expects($this->once())
            ->method('getSize')
            ->willReturn(count($productItems));

        $this->productsCollectionProviderMock
            ->expects($this->once())
            ->method('get')
            ->with(1, $whitelistedCategories, (int)$storeId)
            ->willReturn($collectionMock);

        $dataRows = [
            'sku' => 'grouped-child-sku',
            'price' => 59.99,
            'category_url' => 'https://website/some-category'
        ];

        $this->mapperMock
            ->expects($this->once())
            ->method('map')
            ->with($childProduct)
            ->willReturn($dataRows);

        $this->arrayToXmlConverterMock
            ->expects($this->once())
            ->method('convert')
            ->willReturn('xml string');

        $fileWriterMock->expects($this->once())
            ->method('write')
            ->with('xml string')
            ->willReturn(true);

        $this->sut->execute($storeMock);
    }

    public function testExecuteWithConfigurableProductChildExportIncludesNotVisibleChildren(): void
    {
        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getId')->willReturn('1');
        $this->configProviderMock->method('isEnabled')->willReturn(true);
        $this->configProviderMock->method('getConfigurableExportType')
            ->willReturn(ConfigurableExportType::EXPORT_CHILD_PRODUCTS);
        $this->xmlFileWriterProviderMock->method('get')->willReturn($this->createMock(FileWriter::class));
        $this->attributesConfigListProviderMock->method('get')->willReturn(new AttributeConfigDataList([]));
        $this->allowedCategoryIdsProviderMock->method('get')->willReturn([2]);

        $notVisibleChildProduct = $this->createMock(Product::class);
        $notVisibleChildProduct->method('getId')->willReturn(2);
        $notVisibleChildProduct->method('getStatus')->willReturn(Status::STATUS_ENABLED);
        $notVisibleChildProduct->method('getVisibility')->willReturn(Visibility::VISIBILITY_NOT_VISIBLE);

        $configurableTypeInstance = $this->createMock(Configurable::class);
        $configurableTypeInstance->method('getUsedProducts')->willReturn([$notVisibleChildProduct]);
        $configurableProduct = $this->createMock(Product::class);
        $configurableProduct->method('getId')->willReturn(1);
        $configurableProduct->method('getStoreId')->willReturn(1);
        $configurableProduct->method('getTypeInstance')->willReturn($configurableTypeInstance);

        $childCollectionMock = $this->createMock(ProductCollection::class);
        $childCollectionMock->method('getItems')->willReturn([ 2 => $notVisibleChildProduct ]);
        $this->configurableChildrenCollectionProviderMock->expects($this->once())
            ->method('get')
            ->with([ 2 ], 1)
            ->willReturn($childCollectionMock);
        $this->mapperMock->method('map')->willReturnCallback(
            static fn (Product $product): array => [ 'id' => $product->getId() ]
        );

        $collectionMock = $this->createMock(ProductCollection::class);
        $collectionMock->method('getItems')->willReturn([ $configurableProduct ]);
        $collectionMock->method('getPageSize')->willReturn(300);
        $collectionMock->method('getSize')->willReturn(1);
        $this->productsCollectionProviderMock->method('get')->willReturn($collectionMock);

        $this->arrayToXmlConverterMock
            ->expects($this->once())
            ->method('convert')
            ->with([ 2 => [ 'id' => 2 ] ])
            ->willReturn('xml string');

        $this->sut->execute($storeMock);
    }

    public function testExecuteWithConfigurableProductChildExportSkipsDisabledChildren(): void
    {
        $storeMock = $this->createMock(StoreInterface::class);
        $fileWriterMock = $this->createMock(FileWriter::class);
        $storeId = '1';

        $storeMock->expects($this->once())
            ->method('getId')
            ->willReturn($storeId);

        $this->configProviderMock->expects($this->once())
            ->method('isEnabled')
            ->with((int)$storeId)
            ->willReturn(true);

        $this->configProviderMock->expects($this->once())
            ->method('getConfigurableExportType')
            ->with((int)$storeId)
            ->willReturn(ConfigurableExportType::EXPORT_CHILD_PRODUCTS);

        $this->xmlFileWriterProviderMock
            ->expects($this->once())
            ->method('get')
            ->with($storeMock)
            ->willReturn($fileWriterMock);

        $this->attributesConfigListProviderMock->expects($this->once())
            ->method('get')
            ->willReturn(new AttributeConfigDataList([]));

        $whitelistedCategories = [1, 2, 3];

        $this->allowedCategoryIdsProviderMock
            ->expects($this->once())
            ->method('get')
            ->with((int)$storeId)
            ->willReturn($whitelistedCategories);

        $configurableProduct = $this->createMock(Product::class);
        $configurableProduct->expects($this->atLeastOnce())
            ->method('getId')
            ->willReturn(1);
        $configurableProduct->expects($this->once())
            ->method('getStoreId')
            ->willReturn($storeId);

        $configurableTypeInstance = $this->createMock(Configurable::class);
        $configurableProduct->expects($this->atLeastOnce())
            ->method('getTypeInstance')
            ->willReturn($configurableTypeInstance);

        $disabledChildProduct = $this->createMock(Product::class);
        $disabledChildProduct->expects($this->once())
            ->method('getStatus')
            ->willReturn(Status::STATUS_DISABLED);

        $configurableTypeInstance->expects($this->once())
            ->method('getUsedProducts')
            ->with($configurableProduct)
            ->willReturn([$disabledChildProduct]);

        $productItems = [$configurableProduct];

        $collectionMock = $this->createMock(ProductCollection::class);
        $collectionMock->expects($this->once())
            ->method('getItems')
            ->willReturn($productItems);
        $collectionMock->expects($this->once())
            ->method('getPageSize')
            ->willReturn(300);
        $collectionMock->expects($this->once())
            ->method('getSize')
            ->willReturn(count($productItems));

        $this->productsCollectionProviderMock
            ->expects($this->once())
            ->method('get')
            ->with(1, $whitelistedCategories, (int)$storeId)
            ->willReturn($collectionMock);

        $this->mapperMock->expects($this->never())->method('map');

        $this->configurableChildrenCollectionProviderMock->expects($this->never())->method('get');

        $this->arrayToXmlConverterMock
            ->expects($this->once())
            ->method('convert')
            ->with([])
            ->willReturn('xml string');

        $fileWriterMock->expects($this->once())
            ->method('write')
            ->with('xml string')
            ->willReturn(true);

        $this->sut->execute($storeMock);
    }

    public function testExecuteWithConfigurableProductParentExportWithOutOfStockChildren(): void
    {
        $storeMock = $this->createMock(StoreInterface::class);
        $fileWriterMock = $this->createMock(FileWriter::class);
        $storeId = '1';

        $storeMock->expects($this->once())
            ->method('getId')
            ->willReturn($storeId);

        $this->configProviderMock->expects($this->once())
            ->method('isEnabled')
            ->with((int)$storeId)
            ->willReturn(true);

        $this->configProviderMock->expects($this->once())
            ->method('getConfigurableExportType')
            ->with((int)$storeId)
            ->willReturn(ConfigurableExportType::EXPORT_PARENT_PRODUCTS);

        $this->xmlFileWriterProviderMock
            ->expects($this->once())
            ->method('get')
            ->with($storeMock)
            ->willReturn($fileWriterMock);

        $this->attributesConfigListProviderMock->expects($this->once())
            ->method('get')
            ->willReturn(new AttributeConfigDataList([]));

        $whitelistedCategories = [1, 2, 3];

        $this->allowedCategoryIdsProviderMock
            ->expects($this->once())
            ->method('get')
            ->with((int)$storeId)
            ->willReturn($whitelistedCategories);

        $configurableProduct = $this->createMock(Product::class);
        $configurableProduct->expects($this->atLeastOnce())
            ->method('getId')
            ->willReturn(1);
        $configurableProduct->expects($this->once())
            ->method('getStoreId')
            ->willReturn($storeId);

        $configurableTypeInstance = $this->createMock(Configurable::class);
        $configurableProduct->expects($this->atLeastOnce())
            ->method('getTypeInstance')
            ->willReturn($configurableTypeInstance);

        $outOfStockChildProduct = $this->createMock(Product::class);
        $outOfStockChildProduct->expects($this->once())
            ->method('getStatus')
            ->willReturn(Status::STATUS_ENABLED);
        $outOfStockChildProduct->expects($this->once())
            ->method('isInStock')
            ->willReturn(false);

        $configurableTypeInstance->expects($this->once())
            ->method('getUsedProducts')
            ->with($configurableProduct)
            ->willReturn([$outOfStockChildProduct]);

        $productItems = [$configurableProduct];

        $collectionMock = $this->createMock(ProductCollection::class);
        $collectionMock->expects($this->once())
            ->method('getItems')
            ->willReturn($productItems);
        $collectionMock->expects($this->once())
            ->method('getPageSize')
            ->willReturn(300);
        $collectionMock->expects($this->once())
            ->method('getSize')
            ->willReturn(count($productItems));

        $this->productsCollectionProviderMock
            ->expects($this->once())
            ->method('get')
            ->with(1, $whitelistedCategories, (int)$storeId)
            ->willReturn($collectionMock);

        $this->mapperMock->expects($this->never())->method('map');

        $this->arrayToXmlConverterMock
            ->expects($this->once())
            ->method('convert')
            ->with([])
            ->willReturn('xml string');

        $fileWriterMock->expects($this->once())
            ->method('write')
            ->with('xml string')
            ->willReturn(true);

        $this->sut->execute($storeMock);
    }

    public function testExecuteKeepsFirstRowForProductExportedStandaloneAndThroughBundle(): void
    {
        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getId')->willReturn('1');
        $this->configProviderMock->method('isEnabled')->willReturn(true);
        $this->xmlFileWriterProviderMock->method('get')->willReturn($this->createMock(FileWriter::class));
        $this->attributesConfigListProviderMock->method('get')->willReturn(new AttributeConfigDataList([]));
        $this->allowedCategoryIdsProviderMock->method('get')->willReturn([2]);

        $standaloneProduct = $this->createMock(Product::class);
        $standaloneProduct->method('getId')->willReturn(6);
        $standaloneProduct->method('getTypeInstance')->willReturn($this->createMock(Simple::class));

        $bundleTypeInstance = $this->createMock(BundleProduct::class);
        $bundleTypeInstance->method('getChildrenIds')->willReturn([[6 => 6, 7 => 7]]);
        $bundleProduct = $this->createMock(Product::class);
        $bundleProduct->method('getId')->willReturn(10);
        $bundleProduct->method('getTypeInstance')->willReturn($bundleTypeInstance);

        $bundleChildSix = $this->createMock(Product::class);
        $bundleChildSix->method('getId')->willReturn(6);
        $bundleChildSix->method('getStatus')->willReturn(Status::STATUS_ENABLED);
        $bundleChildSeven = $this->createMock(Product::class);
        $bundleChildSeven->method('getId')->willReturn(7);
        $bundleChildSeven->method('getStatus')->willReturn(Status::STATUS_ENABLED);
        $this->productRepositoryMock->method('getById')->willReturnMap([
            [6, false, null, false, $bundleChildSix],
            [7, false, null, false, $bundleChildSeven],
        ]);

        $this->mapperMock->method('map')->willReturnCallback(
            static fn (Product $product): array => [
                'id' => $product->getId(),
                'source' => $product->getTypeInstance() instanceof Simple ? 'standalone' : 'bundle',
            ]
        );

        $collectionMock = $this->createMock(ProductCollection::class);
        $collectionMock->method('getItems')->willReturn([$standaloneProduct, $bundleProduct, $standaloneProduct]);
        $collectionMock->method('getPageSize')->willReturn(300);
        $collectionMock->method('getSize')->willReturn(3);
        $this->productsCollectionProviderMock->method('get')->willReturn($collectionMock);

        $this->arrayToXmlConverterMock
            ->expects($this->once())
            ->method('convert')
            ->with([
                6 => ['id' => 6, 'source' => 'standalone'],
                7 => ['id' => 7, 'source' => 'bundle'],
            ])
            ->willReturn('xml string');

        $this->sut->execute($storeMock);
    }

    public function testExecuteSkipsNotVisibleBundleChildren(): void
    {
        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getId')->willReturn('1');
        $this->configProviderMock->method('isEnabled')->willReturn(true);
        $this->xmlFileWriterProviderMock->method('get')->willReturn($this->createMock(FileWriter::class));
        $this->attributesConfigListProviderMock->method('get')->willReturn(new AttributeConfigDataList([]));
        $this->allowedCategoryIdsProviderMock->method('get')->willReturn([2]);

        $bundleTypeInstance = $this->createMock(BundleProduct::class);
        $bundleTypeInstance->method('getChildrenIds')->willReturn([[ 6 => 6, 7 => 7 ]]);
        $bundleProduct = $this->createMock(Product::class);
        $bundleProduct->method('getId')->willReturn(10);
        $bundleProduct->method('getTypeInstance')->willReturn($bundleTypeInstance);

        $visibleBundleChild = $this->createMock(Product::class);
        $visibleBundleChild->method('getId')->willReturn(6);
        $visibleBundleChild->method('getStatus')->willReturn(Status::STATUS_ENABLED);
        $visibleBundleChild->method('getVisibility')->willReturn(Visibility::VISIBILITY_BOTH);
        $notVisibleBundleChild = $this->createMock(Product::class);
        $notVisibleBundleChild->method('getId')->willReturn(7);
        $notVisibleBundleChild->method('getStatus')->willReturn(Status::STATUS_ENABLED);
        $notVisibleBundleChild->method('getVisibility')->willReturn(Visibility::VISIBILITY_NOT_VISIBLE);
        $this->productRepositoryMock->method('getById')->willReturnMap([
            [ 6, false, null, false, $visibleBundleChild ],
            [ 7, false, null, false, $notVisibleBundleChild ],
        ]);

        $this->mapperMock->method('map')->willReturnCallback(
            static fn (Product $product): array => [ 'id' => $product->getId() ]
        );

        $collectionMock = $this->createMock(ProductCollection::class);
        $collectionMock->method('getItems')->willReturn([ $bundleProduct ]);
        $collectionMock->method('getPageSize')->willReturn(300);
        $collectionMock->method('getSize')->willReturn(1);
        $this->productsCollectionProviderMock->method('get')->willReturn($collectionMock);

        $this->arrayToXmlConverterMock
            ->expects($this->once())
            ->method('convert')
            ->with([ 6 => [ 'id' => 6 ] ])
            ->willReturn('xml string');

        $this->sut->execute($storeMock);
    }

    public function testExecuteSkipsNotVisibleGroupedChildren(): void
    {
        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getId')->willReturn('1');
        $this->configProviderMock->method('isEnabled')->willReturn(true);
        $this->xmlFileWriterProviderMock->method('get')->willReturn($this->createMock(FileWriter::class));
        $this->attributesConfigListProviderMock->method('get')->willReturn(new AttributeConfigDataList([]));
        $this->allowedCategoryIdsProviderMock->method('get')->willReturn([2]);

        $associatedGroupedChild = $this->createMock(Product::class);
        $associatedGroupedChild->method('getSku')->willReturn('grouped-child-sku');
        $associatedGroupedChild->method('getStatus')->willReturn(Status::STATUS_ENABLED);
        $associatedGroupedChild->method('getVisibility')->willReturn(null);
        $groupedTypeInstance = $this->createMock(Grouped::class);
        $groupedTypeInstance->method('getAssociatedProducts')->willReturn([ $associatedGroupedChild ]);
        $groupedProduct = $this->createMock(Product::class);
        $groupedProduct->method('getId')->willReturn(1);
        $groupedProduct->method('getStoreId')->willReturn(1);
        $groupedProduct->method('getTypeInstance')->willReturn($groupedTypeInstance);

        $loadedGroupedChild = $this->createMock(Product::class);
        $loadedGroupedChild->method('getVisibility')->willReturn(Visibility::VISIBILITY_NOT_VISIBLE);
        $this->productRepositoryMock->expects($this->once())
            ->method('get')
            ->with('grouped-child-sku', false, 1)
            ->willReturn($loadedGroupedChild);
        $this->mapperMock->expects($this->never())->method('map');

        $collectionMock = $this->createMock(ProductCollection::class);
        $collectionMock->method('getItems')->willReturn([ $groupedProduct ]);
        $collectionMock->method('getPageSize')->willReturn(300);
        $collectionMock->method('getSize')->willReturn(1);
        $this->productsCollectionProviderMock->method('get')->willReturn($collectionMock);

        $this->arrayToXmlConverterMock
            ->expects($this->once())
            ->method('convert')
            ->with([])
            ->willReturn('xml string');

        $this->sut->execute($storeMock);
    }

    public function testExecuteWithConfigurableProductChildExportUsesStoreChildrenAndMarksTheirParent(): void
    {
        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getId')->willReturn('2');
        $this->configProviderMock->method('isEnabled')->willReturn(true);
        $this->configProviderMock->method('getConfigurableExportType')
            ->willReturn(ConfigurableExportType::EXPORT_CHILD_PRODUCTS);
        $this->xmlFileWriterProviderMock->method('get')->willReturn($this->createMock(FileWriter::class));
        $this->attributesConfigListProviderMock->method('get')->willReturn(new AttributeConfigDataList([]));
        $this->allowedCategoryIdsProviderMock->method('get')->willReturn([2]);

        $usedChildProduct = $this->createMock(Product::class);
        $usedChildProduct->method('getId')->willReturn(11);
        $usedChildProduct->method('getStatus')->willReturn(Status::STATUS_ENABLED);

        $configurableTypeInstance = $this->createMock(Configurable::class);
        $configurableProduct = $this->createMock(Product::class);
        $configurableProduct->method('getId')->willReturn(10);
        $configurableProduct->method('getStoreId')->willReturn(2);
        $configurableProduct->method('getTypeInstance')->willReturn($configurableTypeInstance);
        $configurableTypeInstance->expects($this->once())
            ->method('setStoreFilter')
            ->with(2, $configurableProduct);
        $configurableTypeInstance->method('getUsedProducts')->willReturn([ $usedChildProduct ]);

        $loadedChildProduct = $this->createMock(Product::class);
        $loadedChildProduct->method('getId')->willReturn(11);
        $loadedChildProduct->expects($this->once())
            ->method('setData')
            ->with(ParentProductProvider::VARIANT_PARENT_ID, 10);
        $loadedChildProduct->expects($this->once())
            ->method('unsetData')
            ->with(ParentProductProvider::VARIANT_PARENT_ID);
        $childCollectionMock = $this->createMock(ProductCollection::class);
        $childCollectionMock->method('getItems')->willReturn([ 11 => $loadedChildProduct ]);
        $this->configurableChildrenCollectionProviderMock->expects($this->once())
            ->method('get')
            ->with([ 11 ], 2)
            ->willReturn($childCollectionMock);
        $this->mapperMock->method('map')->willReturn([ 'id' => 11 ]);

        $collectionMock = $this->createMock(ProductCollection::class);
        $collectionMock->method('getItems')->willReturn([ $configurableProduct ]);
        $collectionMock->method('getPageSize')->willReturn(300);
        $collectionMock->method('getSize')->willReturn(1);
        $this->productsCollectionProviderMock->method('get')->willReturn($collectionMock);

        $this->arrayToXmlConverterMock
            ->expects($this->once())
            ->method('convert')
            ->with([ 11 => [ 'id' => 11 ] ])
            ->willReturn('xml string');

        $this->sut->execute($storeMock);
    }

    public function testExecuteWithConfigurableProductParentExportChecksStoreChildren(): void
    {
        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getId')->willReturn('2');
        $this->configProviderMock->method('isEnabled')->willReturn(true);
        $this->configProviderMock->method('getConfigurableExportType')
            ->willReturn(ConfigurableExportType::EXPORT_PARENT_PRODUCTS);
        $this->xmlFileWriterProviderMock->method('get')->willReturn($this->createMock(FileWriter::class));
        $this->attributesConfigListProviderMock->method('get')->willReturn(new AttributeConfigDataList([]));
        $this->allowedCategoryIdsProviderMock->method('get')->willReturn([2]);

        $configurableTypeInstance = $this->createMock(Configurable::class);
        $configurableProduct = $this->createMock(Product::class);
        $configurableProduct->method('getId')->willReturn(10);
        $configurableProduct->method('getStoreId')->willReturn(2);
        $configurableProduct->method('getTypeInstance')->willReturn($configurableTypeInstance);
        $configurableTypeInstance->expects($this->once())
            ->method('setStoreFilter')
            ->with(2, $configurableProduct);
        $configurableTypeInstance->method('getUsedProducts')->willReturn([]);

        $this->mapperMock->expects($this->never())->method('map');

        $collectionMock = $this->createMock(ProductCollection::class);
        $collectionMock->method('getItems')->willReturn([ $configurableProduct ]);
        $collectionMock->method('getPageSize')->willReturn(300);
        $collectionMock->method('getSize')->willReturn(1);
        $this->productsCollectionProviderMock->method('get')->willReturn($collectionMock);

        $this->arrayToXmlConverterMock
            ->expects($this->once())
            ->method('convert')
            ->with([])
            ->willReturn('xml string');

        $this->sut->execute($storeMock);
    }

    public function testExecuteRemovesVariantParentTagWhenMappingFails(): void
    {
        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getId')->willReturn('2');
        $this->configProviderMock->method('isEnabled')->willReturn(true);
        $this->configProviderMock->method('getConfigurableExportType')
            ->willReturn(ConfigurableExportType::EXPORT_CHILD_PRODUCTS);
        $this->xmlFileWriterProviderMock->method('get')->willReturn($this->createMock(FileWriter::class));
        $this->attributesConfigListProviderMock->method('get')->willReturn(new AttributeConfigDataList([]));
        $this->allowedCategoryIdsProviderMock->method('get')->willReturn([2]);

        $usedChildProduct = $this->createMock(Product::class);
        $usedChildProduct->method('getId')->willReturn(11);
        $usedChildProduct->method('getStatus')->willReturn(Status::STATUS_ENABLED);
        $configurableTypeInstance = $this->createMock(Configurable::class);
        $configurableTypeInstance->method('getUsedProducts')->willReturn([ $usedChildProduct ]);
        $configurableProduct = $this->createMock(Product::class);
        $configurableProduct->method('getId')->willReturn(10);
        $configurableProduct->method('getStoreId')->willReturn(2);
        $configurableProduct->method('getTypeInstance')->willReturn($configurableTypeInstance);

        $loadedChildProduct = $this->createPartialMock(Product::class, [ 'getId' ]);
        $loadedChildProduct->method('getId')->willReturn(11);
        $childCollectionMock = $this->createMock(ProductCollection::class);
        $childCollectionMock->method('getItems')->willReturn([ 11 => $loadedChildProduct ]);
        $this->configurableChildrenCollectionProviderMock->method('get')->willReturn($childCollectionMock);
        $this->mapperMock->method('map')->willReturnCallback(
            static function (Product $product): array {
                self::assertSame(10, $product->getData(ParentProductProvider::VARIANT_PARENT_ID));

                throw new HandlerIsNotSpecifiedException(__('No handler'));
            }
        );

        $collectionMock = $this->createMock(ProductCollection::class);
        $collectionMock->method('getItems')->willReturn([ $configurableProduct ]);
        $collectionMock->method('getPageSize')->willReturn(300);
        $collectionMock->method('getSize')->willReturn(1);
        $this->productsCollectionProviderMock->method('get')->willReturn($collectionMock);

        try {
            $this->sut->execute($storeMock);
            $this->fail('GenerateFeedForStoreException was expected');
        } catch (GenerateFeedForStoreException $exception) {
            $this->assertFalse($loadedChildProduct->hasData(ParentProductProvider::VARIANT_PARENT_ID));
        }
    }
}
