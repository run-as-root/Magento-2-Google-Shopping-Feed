<?php

declare(strict_types=1);

namespace RunAsRoot\GoogleShoppingFeed\Test\Unit\Service;

use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RunAsRoot\GoogleShoppingFeed\Exception\HandlerIsNotSpecifiedException;
use RunAsRoot\GoogleShoppingFeed\Exception\WrongInstanceException;
use RunAsRoot\GoogleShoppingFeed\Registry\FeedRegistry;
use RunAsRoot\GoogleShoppingFeed\Service\GenerateFeedForStore;
use RunAsRoot\GoogleShoppingFeed\Service\GenerateFeedService;

final class GenerateFeedServiceTest extends TestCase
{
    private GenerateFeedForStore&MockObject $exporter;
    private Emulation&MockObject $emulation;
    private FeedRegistry&MockObject $registry;
    private GenerateFeedService $service;

    protected function setUp(): void
    {
        $stores = [];
        foreach ([1, 2, 3] as $id) {
            $store = $this->createStub(StoreInterface::class);
            $store->method('getId')->willReturn($id);
            $stores[] = $store;
        }

        $manager = $this->createStub(StoreManagerInterface::class);
        $manager->method('getStores')->willReturn($stores);
        $this->exporter = $this->createMock(GenerateFeedForStore::class);
        $this->registry = $this->createMock(FeedRegistry::class);
        $this->emulation = $this->createMock(Emulation::class);
        $this->service = new GenerateFeedService($manager, $this->exporter, $this->registry, $this->emulation);
    }

    public function testCountsOnlyFilesWrittenAndCleansUpEveryStore(): void
    {
        $emulated = [];
        $cleaned = [];
        $this->emulation->method('startEnvironmentEmulation')->willReturnCallback(
            static function (int $id) use (&$emulated): void {
                $emulated[] = $id;
            }
        );
        $this->exporter->expects(self::exactly(3))->method('execute')->willReturnCallback(
            static fn (StoreInterface $store): bool => $store->getId() !== 2
        );
        $this->registry->method('cleanForStore')->willReturnCallback(
            static function (int $id) use (&$cleaned): void {
                $cleaned[] = $id;
            }
        );
        $this->emulation->expects(self::exactly(3))->method('stopEnvironmentEmulation');

        self::assertSame(2, $this->service->execute());
        self::assertSame([1, 2, 3], $emulated);
        self::assertSame($emulated, $cleaned);
    }

    public function testNoEnabledStoreWritesZeroFiles(): void
    {
        $this->exporter->expects(self::exactly(3))->method('execute')->willReturn(false);
        self::assertSame(0, $this->service->execute());
    }

    #[DataProvider('exportFailures')]
    public function testFailureRestoresTheStoreAndPropagatesTheException(string $exceptionClass): void
    {
        $failure = new $exceptionClass(__('Cannot map product.'));
        $this->emulation->expects(self::exactly(2))->method('startEnvironmentEmulation');
        $this->exporter->expects(self::exactly(2))->method('execute')
            ->willReturnOnConsecutiveCalls(true, self::throwException($failure));
        $this->registry->expects(self::exactly(2))->method('cleanForStore');
        $this->emulation->expects(self::exactly(2))->method('stopEnvironmentEmulation');

        $this->expectExceptionObject($failure);
        $this->service->execute();
    }

    public static function exportFailures(): array
    {
        return [[HandlerIsNotSpecifiedException::class], [WrongInstanceException::class]];
    }
}
