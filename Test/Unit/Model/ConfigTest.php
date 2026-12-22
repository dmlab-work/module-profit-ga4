<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Test\Unit\Model;

use DmLab\ProfitGa4\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    /**
     * @param array $changes Values by path that differ from complete settings
     * @param array $scope Type and code of the scope that has them; store view 2 belongs to website 5
     * @return Config
     */
    private function config(array $changes = [], array $scope = ['website', 5]): Config
    {
        $values = $changes + [
            Config::XML_PATH_ENABLED => '1',
            Config::XML_PATH_MEASUREMENT_ID => 'G-ABC1234567',
            Config::XML_PATH_API_SECRET => '0:3:' . strrev('a-Secret_1'),
        ];
        $read = static fn (string $path, string $type, $code) => [$type, $code] === $scope
            ? $values[$path] ?? null
            : null;
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback($read);
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $path, string $type, $code): bool => (bool)$read($path, $type, $code)
        );
        $encryptor = $this->createStub(EncryptorInterface::class);
        $encryptor->method('decrypt')->willReturnCallback(
            static fn (string $text): string => strrev((string)preg_replace('/^0:3:/', '', $text))
        );

        $stores = [];
        foreach ([0 => 0, 1 => 1, 2 => 5] as $storeId => $websiteId) {
            $stores[$storeId] = $this->createStub(StoreInterface::class);
            $stores[$storeId]->method('getWebsiteId')->willReturn($websiteId);
        }
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($stores);

        return new Config($scopeConfig, $encryptor, $storeManager);
    }

    public function testValues(): void
    {
        $config = $this->config([
            Config::XML_PATH_MEASUREMENT_ID => " g-abc1234567\u{00A0}",
            Config::XML_PATH_API_SECRET => '0:3:' . strrev(" a-Secret_1\n"),
            Config::XML_PATH_TEST_MODE => '1',
            Config::XML_PATH_REGION => 'eu',
        ]);
        self::assertSame(
            ['G-ABC1234567', '_ga_ABC1234567', 'a-Secret_1'],
            [$config->getMeasurementId(2), $config->getSessionCookie(2), $config->getApiSecret(2)]
        );
        self::assertSame(
            [true, true, true],
            [$config->isEnabled(2), $config->isTestMode(2), $config->isEuRegion(2)]
        );
        self::assertSame(
            ['', '', '', false, false, false],
            [$config->getMeasurementId(1), $config->getSessionCookie(1), $config->getApiSecret(1),
                $config->isEnabled(1), $config->isTestMode(1), $config->isEuRegion(1)]
        );
        self::assertFalse($this->config([Config::XML_PATH_REGION => 'global'])->isEuRegion(2));
    }

    public function testEnabledOnlyWhenComplete(): void
    {
        self::assertTrue($this->config()->isEnabled(2));
        self::assertFalse($this->config([Config::XML_PATH_ENABLED => '0'])->isEnabled(2));
        self::assertTrue($this->config([Config::XML_PATH_ENABLED => '0'])->isComplete(2));
        $cases = [
            [Config::XML_PATH_MEASUREMENT_ID => null], [Config::XML_PATH_MEASUREMENT_ID => 'UA-1234567-1'],
            [Config::XML_PATH_MEASUREMENT_ID => "\xffG-ABC1234567"], [Config::XML_PATH_MEASUREMENT_ID => 'G-ABC'],
            [Config::XML_PATH_API_SECRET => null], [Config::XML_PATH_API_SECRET => ' '],
            [Config::XML_PATH_API_SECRET => "\xff\x01"], [Config::XML_PATH_API_SECRET => '0:3:'],
            [Config::XML_PATH_API_SECRET => "0:3:\x01\xff"],
        ];
        foreach ($cases as $index => $case) {
            $config = $this->config($case);
            self::assertSame([false, false], [$config->isEnabled(2), $config->isComplete(2)], (string)$index);
        }
    }

    public function testAPlainSecretFromTheEnvironmentIsUsedAsItIs(): void
    {
        foreach (['a-Secret_1', " a-Secret_1\n"] as $secret) {
            $config = $this->config([Config::XML_PATH_API_SECRET => $secret]);
            self::assertSame(['a-Secret_1', true], [$config->getApiSecret(2), $config->isEnabled(2)]);
        }
    }

    public function testTheWebsiteDecidesNotTheStoreView(): void
    {
        self::assertFalse($this->config([], ['store', 2])->isEnabled(2));
        foreach ([0 => 'admin', 9 => 'deleted'] as $storeId => $name) {
            self::assertTrue($this->config([], ['default', null])->isEnabled($storeId), $name);
        }
    }
}
