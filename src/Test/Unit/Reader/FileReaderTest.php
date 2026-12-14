<?php

declare(strict_types=1);

namespace RunAsRoot\GoogleShoppingFeed\Test\Unit\Reader;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\UrlInterface;
use RunAsRoot\GoogleShoppingFeed\Reader\FileReader;
use PHPUnit\Framework\TestCase;
use DateTime;

final class FileReaderTest extends TestCase
{
    private UrlInterface $urlBuilderMock;

    private DateTime $dateTimeMock;

    private FileReader $sut;

    private $dirFactoryMock;

    private $dirMock;

    private const DESTINATION = 'run_as_root/feed';

    protected function setUp(): void
    {
        $this->urlBuilderMock = $this->getMockBuilder(UrlInterface::class)->getMock();
        $this->dirFactoryMock = $this->createMock(\FilesystemIteratorFactory::class);
        $this->dateTimeMock = $this->getMockBuilder(DateTime::class)->getMock();

        $this->dirMock = $this->createMock(\FilesystemIterator::class);

        $this->sut = new FileReader($this->urlBuilderMock, $this->dirFactoryMock, $this->dateTimeMock);
        $this->sut->setDestination(self::DESTINATION);
    }

    public function testDirDoesntExists(): void
    {
        $this->dirFactoryMock->method('create')->with([
            'directory' => DirectoryList::MEDIA . DIRECTORY_SEPARATOR . self::DESTINATION,
            'flags' => \FilesystemIterator::SKIP_DOTS
        ])->willThrowException(new \UnexpectedValueException);

        $this->assertEquals([], $this->sut->read());
    }

    public function testReadWithoutFiles(): void
    {
        $this->dirFactoryMock->method('create')->willReturn($this->dirMock);
        $this->dirMock->method('valid')->willReturnOnConsecutiveCalls(true, true, false);

        $storeMediaUrl = 'https://local.magento2.com/media';
        $this->urlBuilderMock->method('getBaseUrl')
            ->with(['_type' => UrlInterface::URL_TYPE_MEDIA])
            ->willReturn($storeMediaUrl);

        $this->dirMock->method('isDir')->willReturn(true);

        $this->assertEquals([], $this->sut->read());
    }

    public function testReadReturnsAllGridFieldsForTheStoreInTheFilename(): void
    {
        $directory = DirectoryList::MEDIA . '/' . self::DESTINATION;
        $this->dirFactoryMock->method('create')->with([
            'directory' => $directory,
            'flags' => \FilesystemIterator::SKIP_DOTS,
        ])->willReturn($this->dirMock);
        $this->dirMock->method('valid')->willReturn(true, false);
        $this->dirMock->method('isDir')->willReturn(false);
        $this->dirMock->method('getPath')->willReturn($directory);
        $this->dirMock->method('getFilename')->willReturn('base_store_de_feed.xml');
        $this->dirMock->method('getMTime')->willReturn(1663686469);
        $this->urlBuilderMock->method('getBaseUrl')
            ->with(['_type' => UrlInterface::URL_TYPE_MEDIA])
            ->willReturn('https://shop.test/media/');
        $this->dateTimeMock->expects(self::once())->method('setTimestamp')->with(1663686469)->willReturnSelf();
        $this->dateTimeMock->method('format')
            ->with('Y-m-d H:i:s')
            ->willReturn('2022-09-20 15:07:49');

        self::assertSame([[
            'path' => 'media/run_as_root/feed/base_store_de_feed.xml',
            'fileGenerationTime' => '2022-09-20 15:07:49',
            'link' => 'https://shop.test/media/run_as_root/feed/base_store_de_feed.xml',
            'fileName' => 'base_store_de_feed.xml',
            'store' => 'de',
        ]], $this->sut->read());
    }
}
