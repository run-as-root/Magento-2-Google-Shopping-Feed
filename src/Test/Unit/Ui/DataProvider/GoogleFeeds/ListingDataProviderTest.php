<?php

namespace RunAsRoot\GoogleShoppingFeed\Test\Unit\Ui\DataProvider\GoogleFeeds;

use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\Api\Search\ReportingInterface;
use Magento\Framework\Api\Search\SearchCriteriaBuilder;
use Magento\Framework\App\RequestInterface;
use RunAsRoot\GoogleShoppingFeed\Api\Data\FeedInterface;
use RunAsRoot\GoogleShoppingFeed\Api\FeedRepositoryInterface;
use RunAsRoot\GoogleShoppingFeed\Ui\DataProvider\GoogleFeeds\ListingDataProvider;
use PHPUnit\Framework\TestCase;

class ListingDataProviderTest extends TestCase
{
    private ListingDataProvider $sut;

    private FeedRepositoryInterface $feedRepositoryMock;

    protected function setUp(): void
    {
        $name = 'google_shopping_feed_listing_data_source';
        $primaryFieldName = 'filename';
        $requestFieldName = 'filename';
        $reportingMock = $this->createMock(ReportingInterface::class);
        $searchCriteriaBuilderMock = $this->createMock(SearchCriteriaBuilder::class);
        $requestMock = $this->createMock(RequestInterface::class);
        $filterBuilderMock = $this->createMock(FilterBuilder::class);
        $this->feedRepositoryMock = $this->createMock(FeedRepositoryInterface::class);

        $this->sut = new ListingDataProvider(
            $name,
            $primaryFieldName,
            $requestFieldName,
            $reportingMock,
            $searchCriteriaBuilderMock,
            $requestMock,
            $filterBuilderMock,
            $this->feedRepositoryMock
        );
    }

    public function testGetEmptyDataTest(): void
    {
        $this->feedRepositoryMock->method('getList')->willReturn([]);
        $expected = [
            'items' => [],
            'totalRecords' => 0
        ];

        $this->assertEquals($expected, $this->sut->getData());
    }

    public function testEachSerializedRowContainsAllFiveColumns(): void
    {
        $feeds = [];
        $expected = [];
        foreach (['default', 'de'] as $store) {
            $filename = "base_store_{$store}_feed.xml";
            $path = "media/run_as_root/feed/$filename";
            $feed = $this->createStub(FeedInterface::class);
            $feed->method('getFileName')->willReturn($filename);
            $feed->method('getPath')->willReturn($path);
            $feed->method('getLink')->willReturn("https://shop.test/$path");
            $feed->method('getLastGenerated')->willReturn('2026-01-02 03:04:05');
            $feed->method('getStore')->willReturn($store);
            $feeds[] = $feed;
            $expected[] = [
                'filename' => $filename,
                'path' => $path,
                'link' => "https://shop.test/$path",
                'last_generated' => '2026-01-02 03:04:05',
                'store' => $store,
            ];
        }

        $this->feedRepositoryMock->method('getList')->willReturn($feeds);
        $json = json_encode($this->sut->getData(), JSON_THROW_ON_ERROR);
        $result = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(2, $result['totalRecords']);
        self::assertSame($expected, $result['items']);
    }
}
