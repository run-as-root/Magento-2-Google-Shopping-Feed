<?php

declare(strict_types=1);

namespace RunAsRoot\GoogleShoppingFeed\Test\Unit\Console\Command;

use Magento\Framework\App\State;
use Magento\Framework\Console\Cli;
use PHPUnit\Framework\TestCase;
use RunAsRoot\GoogleShoppingFeed\Console\Command\TriggerProductFeedCommand;
use RunAsRoot\GoogleShoppingFeed\Service\GenerateFeedService;
use Symfony\Component\Console\Tester\CommandTester;

final class TriggerProductFeedCommandTest extends TestCase
{
    public function testDisabledStoresReportASkippedExport(): void
    {
        $output = $this->runExport(0);

        self::assertStringContainsString('Skipped', $output);
        self::assertStringContainsString('0 files written', $output);
        self::assertStringNotContainsString('[OK]', $output);
    }

    public function testReportsTheNumberOfFilesWritten(): void
    {
        self::assertStringContainsString('1 file written', $this->runExport(1));
        self::assertStringContainsString('2 files written', $this->runExport(2));
    }

    private function runExport(int $count): string
    {
        $service = $this->createMock(GenerateFeedService::class);
        $service->expects(self::once())->method('execute')->willReturn($count);
        $command = new TriggerProductFeedCommand($this->createStub(State::class), $service);
        $tester = new CommandTester($command);
        self::assertSame(Cli::RETURN_SUCCESS, $tester->execute([]));
        return $tester->getDisplay();
    }
}
