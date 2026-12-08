<?php

namespace App\Tests\Service;

use App\Service\ChangeService;
use PHPUnit\Framework\TestCase;

final class ChangeServiceTest extends TestCase
{
    public function testConversionAndRounding(): void
    {
        self::assertSame(1011500.0, ChangeService::convertir(50, 'USD', 'CDF', '20230'));
        self::assertSame(50.0, ChangeService::convertir(1011500, 'CDF', 'USD', '20230'));
        self::assertLessThan(50.0, ChangeService::convertir(1011499, 'CDF', 'USD', '20230', false));
        self::assertSame(2.5, ChangeService::convertir(2.5, 'USD', 'USD', null));
    }

    public function testConversionWithoutRateIsRejected(): void
    {
        $this->expectException(\DomainException::class);
        ChangeService::convertir(1, 'USD', 'CDF', null);
    }
}
