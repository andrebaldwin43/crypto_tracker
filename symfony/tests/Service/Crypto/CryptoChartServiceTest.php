<?php

namespace App\Tests\Service\Crypto;

use App\Service\Crypto\CryptoApiService;
use App\Service\Crypto\CryptoChartService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CryptoChartServiceTest extends TestCase
{
    #[DataProvider('invalidRequests')]
    public function testRejectsInvalidRequests(int $coinId, string $range): void
    {
        $api = $this->createMock(CryptoApiService::class);
        $api->expects(self::never())->method('getCryptoData');

        $this->expectException(\InvalidArgumentException::class);
        (new CryptoChartService($api))->getPriceHistory($coinId, $range);
    }

    public static function invalidRequests(): iterable
    {
        yield 'invalid coin' => [0, '24h'];
        yield 'invalid range' => [1, '2y'];
    }

    public function testTransformsValidQuotesAndSkipsMalformedOnes(): void
    {
        $api = $this->createMock(CryptoApiService::class);
        $api->expects(self::once())->method('getCryptoData')
            ->with('quotes/historical', self::callback(
                fn (array $query): bool => $query['id'] === 1
                    && $query['interval'] === 'hourly'
                    && $query['convert'] === 'USD'
            ))
            ->willReturn(['data' => [1 => ['quotes' => [
                ['timestamp' => '2025-01-01T00:00:00Z', 'quote' => ['USD' => ['price' => '123.45']]],
                ['timestamp' => '2025-01-01T01:00:00Z', 'quote' => ['USD' => ['price' => 'invalid']]],
                ['quote' => ['USD' => ['price' => 50]]],
            ]]]]);

        self::assertSame(
            [['timestamp' => '2025-01-01T00:00:00Z', 'price' => 123.45]],
            (new CryptoChartService($api))->getPriceHistory(1, '24h')
        );
    }
}
