<?php

declare(strict_types=1);

namespace RunAsRoot\GoogleShoppingFeed\Test\Integration;

use Magento\Catalog\Test\Fixture\Category;
use Magento\Catalog\Test\Fixture\Product;
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixtureBeforeTransaction;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use RunAsRoot\GoogleShoppingFeed\Service\GenerateFeedService;

final class GenerateFeedTest extends TestCase
{
    // Magento 2.4.7 and 2.4.8 treat suppressed file cache misses as errors during transaction setup.
    #[AppIsolation(true)]
    #[Config('run_as_root_product_feed/general/enabled', '1', 'store', 'default')]
    #[DataFixtureBeforeTransaction(Category::class, as: 'category')]
    #[DataFixtureBeforeTransaction(Product::class, [
        'sku' => 'feed-daypack',
        'name' => 'Daypack & Trail Kit',
        'category_ids' => ['$category.id$'],
        'price' => 64,
        'special_price' => 42,
    ])]
    #[DataFixtureBeforeTransaction(Product::class, ['sku' => 'outside-feed'])]
    public function testExportWritesOnlySelectedProductsWithRegularAndSalePrices(): void
    {
        $objects = Bootstrap::getObjectManager();
        $category = DataFixtureStorageManager::getStorage()->get('category');
        $objects->get(MutableScopeConfigInterface::class)->setValue(
            'run_as_root_product_feed/general/category_whitelist',
            (string) $category->getId(),
            ScopeInterface::SCOPE_STORE,
            'default'
        );

        $media = $objects->get(Filesystem::class)->getDirectoryWrite(DirectoryList::MEDIA);
        $file = 'run_as_root/feed/base_store_default_feed.xml';
        self::assertFalse($media->isExist($file));

        try {
            $objects->get(GenerateFeedService::class)->execute();
            $feed = simplexml_load_string($media->readFile($file));
            self::assertNotFalse($feed);
            self::assertCount(1, $feed->channel->item);

            $product = $feed->channel->item[0]->children('http://base.google.com/ns/1.0');
            self::assertSame('feed-daypack', (string) $product->id);
            self::assertSame('Daypack & Trail Kit', (string) $product->title);
            self::assertSame('64.00 USD', (string) $product->price);
            self::assertSame('42.00 USD', (string) $product->sale_price);
        } finally {
            $media->delete($file);
        }
    }
}
