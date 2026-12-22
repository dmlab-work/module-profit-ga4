<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Test\Unit\Model\Config;

use DmLab\ProfitGa4\Model\Config\Backend\MeasurementId;
use DmLab\ProfitGa4\Model\Config\Source\Region;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use PHPUnit\Framework\TestCase;

class MeasurementIdTest extends TestCase
{
    private function save(?string $value): string
    {
        $context = $this->createStub(Context::class);
        $context->method('getEventDispatcher')->willReturn($this->createStub(ManagerInterface::class));
        $model = new MeasurementId(
            $context,
            $this->createStub(Registry::class),
            $this->createStub(ScopeConfigInterface::class),
            $this->createStub(TypeListInterface::class)
        );
        $model->setValue($value);
        $model->beforeSave();

        return $model->getValue();
    }

    public function testAnIdIsCleaned(): void
    {
        self::assertSame('G-ABC1234567', $this->save(" g-abc1234567\u{00A0}"));
        self::assertSame('', $this->save(' '));
        self::assertSame('', $this->save(null));
    }

    public function testAnythingElseIsRefused(): void
    {
        $values = ['UA-1234567-1', 'AW-1234567890', 'GTM-ABC1234', 'G-ABC', 'G-' . str_repeat('A', 21), '1234567890',
            'G-ABC_123', "\xff"];
        foreach ($values as $value) {
            try {
                $this->save($value);
            } catch (LocalizedException $e) {
                self::assertSame('A measurement ID starts with G-, e.g. G-XXXXXXXXXX.', $e->getMessage());
                continue;
            }
            self::fail('Not refused: ' . bin2hex($value));
        }
    }

    public function testRegions(): void
    {
        self::assertSame(
            ['global' => 'Global', 'eu' => 'EU'],
            array_map('strval', array_column((new Region())->toOptionArray(), 'label', 'value'))
        );
    }
}
