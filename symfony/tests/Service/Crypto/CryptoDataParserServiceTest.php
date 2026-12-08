<?php

namespace App\Tests\Service\Crypto;

use App\Document\Crypto;
use App\Service\Crypto\CryptoApiService;
use App\Service\Crypto\CryptoDataParserService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class CryptoDataParserServiceTest extends TestCase
{
    public function testCombinesHoldingsAndCalculatesValueAndCostBasis(): void
    {
        $api = $this->createMock(CryptoApiService::class);
        $api->expects(self::once())
            ->method('getCryptoData')
            ->with('listings/latest')
            ->willReturn(['data' => [
                ['symbol' => 'BTC', 'quote' => [['price' => 100]]],
            ]]);

        $service = new CryptoDataParserService($api, new NullLogger());
        $result = $service->parse([
            (new Crypto())->setCoin('Bitcoin', 'BTC')->setPrice(50)->setQuantity(1),
            (new Crypto())->setCoin('Bitcoin', 'BTC')->setPrice(100)->setQuantity(2),
        ]);

        self::assertCount(1, $result);
        self::assertEquals(150, $result['Bitcoin']['price']);
        self::assertEquals(3, $result['Bitcoin']['quantity']);
        self::assertEquals(50, $result['Bitcoin']['costBasis']);
        self::assertEquals(300, $result['Bitcoin']['value']);
    }

    public function testMissingOrMalformedMarketDataDoesNotCreateAValue(): void
    {
        $api = $this->createStub(CryptoApiService::class);
        $api->method('getCryptoData')->willReturn(['data' => [
            ['symbol' => 'ETH', 'quote' => []],
        ]]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');
        $logger->expects(self::once())->method('error');

        $result = (new CryptoDataParserService($api, $logger))->parse([
            (new Crypto())->setCoin('Bitcoin', 'BTC')->setPrice(20)->setQuantity(2),
            (new Crypto())->setCoin('Ethereum', 'ETH')->setPrice(30)->setQuantity(3),
        ]);

        self::assertNull($result['Bitcoin']['liveData']);
        self::assertNull($result['Ethereum']['liveData']);
        self::assertSame(0, $result['Bitcoin']['value']);
        self::assertSame(0, $result['Ethereum']['value']);
    }
}
