<?php

declare(strict_types=1);

namespace RunAsRoot\GoogleShoppingFeed\Service;

use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\StoreManagerInterface;
use RunAsRoot\GoogleShoppingFeed\Registry\FeedRegistry;

use function gc_collect_cycles;

class GenerateFeedService
{
    private StoreManagerInterface $storeManager;
    private GenerateFeedForStore $generateFeedForStore;
    private FeedRegistry $registry;
    private Emulation $emulation;

    public function __construct(
        StoreManagerInterface $storeManager,
        GenerateFeedForStore $generateFeedForStore,
        FeedRegistry $registry,
        Emulation $emulation
    ) {
        $this->storeManager = $storeManager;
        $this->generateFeedForStore = $generateFeedForStore;
        $this->registry = $registry;
        $this->emulation = $emulation;
    }

    /**
     * @return int Number of XML files written, including feeds with no products.
     * @throws FileSystemException
     * @throws LocalizedException
     */
    public function execute(): int
    {
        $filesWritten = 0;

        foreach ($this->storeManager->getStores() as $store) {
            $this->emulation->startEnvironmentEmulation($store->getId());

            try {
                if ($this->generateFeedForStore->execute($store)) {
                    $filesWritten++;
                }
            } finally {
                $this->registry->cleanForStore((int)$store->getId());
                $this->emulation->stopEnvironmentEmulation();
            }

            gc_collect_cycles();
        }

        return $filesWritten;
    }
}
