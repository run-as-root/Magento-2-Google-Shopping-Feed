<?php

declare(strict_types=1);

namespace RunAsRoot\GoogleShoppingFeed\Test\Integration;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Test\Fixture\Category;
use Magento\Catalog\Test\Fixture\Product;
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Test\Fixture\Store;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\DataFixtureBeforeTransaction;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use RunAsRoot\GoogleShoppingFeed\Service\GenerateFeedService;

final class StoreViewFeedTest extends TestCase
{
    private const CONFIG = 'run_as_root_product_feed/general/';

    #[AppIsolation(true)]
    #[DataFixtureBeforeTransaction(Store::class, ['code' => 'feed_de', 'name' => 'Sport & Reise'], as: 'de')]
    #[DataFixtureBeforeTransaction(Category::class, ['name' => 'Bags'], as: 'bags')]
    #[DataFixtureBeforeTransaction(Category::class, ['parent_id' => '$bags.id$'], as: 'clearance')]
    #[DataFixtureBeforeTransaction(Product::class, [
        'sku' => 'daypack',
        'url_key' => 'day-pack',
        'description' => 'Trail kit with a literal ]]> sequence.',
        // Also in the store root category, which has no path of its own.
        'category_ids' => [2, '$bags.id$'],
    ])]
    #[DataFixtureBeforeTransaction(Product::class, [
        'sku' => 'tote',
        'url_key' => 'tote',
        'category_ids' => ['$bags.id$'],
        'media_gallery_entries' => [
            ['types' => ['image']],
            ['label' => 'Detail'],
            ['disabled' => true],
        ],
    ], scope: 'de')]
    #[DataFixtureBeforeTransaction(Product::class, ['sku' => 'excluded', 'category_ids' => ['$clearance.id$']])]
    public function testOneExportKeepsLinksAndCategoryNamesInTheirOwnStoreViews(): void
    {
        $objects = Bootstrap::getObjectManager();
        $fixtures = DataFixtureStorageManager::getStorage();
        $bags = (int)$fixtures->get('bags')->getId();
        $clearance = (int)$fixtures->get('clearance')->getId();
        $this->translateCatalog((int)$fixtures->get('de')->getId(), $bags);

        $stores = $objects->get(StoreManagerInterface::class);
        $config = $objects->get(MutableScopeConfigInterface::class);
        $media = $objects->get(Filesystem::class)->getDirectoryWrite(DirectoryList::MEDIA);
        // Older Magento versions read this flag at store scope, 2.4.9 reads the global value.
        $config->setValue('web/url/use_store', '1');
        $settings = [
            'web/url/use_store' => '1',
            self::CONFIG . 'enabled' => '1',
            self::CONFIG . 'category_whitelist' => "$bags,$clearance",
            self::CONFIG . 'category_blacklist' => (string)$clearance,
        ];
        $paths = [];
        foreach (['default', 'feed_de'] as $code) {
            foreach ($settings as $path => $value) {
                $config->setValue($path, $value, ScopeInterface::SCOPE_STORE, $code);
            }
            $paths[$code] = "run_as_root/feed/base_store_{$code}_feed.xml";
            self::assertFalse($media->isExist($paths[$code]));
        }

        try {
            self::assertSame(2, $objects->get(GenerateFeedService::class)->execute());
            foreach ($paths as $code => $path) {
                $this->assertStoreFeed($media->readFile($path), $code, $stores->getStore($code)->getName());
            }
        } finally {
            foreach ($paths as $path) {
                $media->delete($path);
            }
        }
    }

    private function translateCatalog(int $storeId, int $categoryId): void
    {
        $objects = Bootstrap::getObjectManager();
        $stores = $objects->get(StoreManagerInterface::class);
        $original = $stores->getStore();
        // The category repository saves to the current store.
        $stores->setCurrentStore($storeId);
        try {
            $categories = $objects->get(CategoryRepositoryInterface::class);
            $categories->save($categories->get($categoryId, $storeId)->setName('Taschen'));
            $products = $objects->get(ProductRepositoryInterface::class);
            $products->save($products->get('daypack', false, $storeId)->setUrlKey('tagesrucksack'));
        } finally {
            $stores->setCurrentStore($original);
        }
    }

    private function assertStoreFeed(string $xml, string $code, string $storeName): void
    {
        $feed = simplexml_load_string($xml);
        self::assertNotFalse($feed);
        $channel = $feed->channel;
        self::assertSame($storeName, (string)$channel->title);
        self::assertStringContainsString($storeName, (string)$channel->description);
        self::assertStringEndsWith("/$code/", (string)$channel->link);
        self::assertCount(2, $channel->item);

        $items = [];
        foreach ($channel->item as $item) {
            $fields = $item->children('http://base.google.com/ns/1.0');
            $items[(string)$fields->id] = $fields;
            self::assertSame($code === 'default' ? 'Bags' : 'Taschen', (string)$fields->product_type);
        }

        self::assertEqualsCanonicalizing(['daypack', 'tote'], array_keys($items));
        $key = $code === 'default' ? 'day-pack' : 'tagesrucksack';
        self::assertSame($channel->link . "$key.html", (string)$items['daypack']->link);
        self::assertSame($channel->link . 'tote.html', (string)$items['tote']->link);
        self::assertSame('Trail kit with a literal ]]> sequence.', (string)$items['daypack']->description);
        // The third gallery image is hidden only in the German view.
        self::assertCount($code === 'feed_de' ? 1 : 2, $items['tote']->additional_image_link);
    }
}
