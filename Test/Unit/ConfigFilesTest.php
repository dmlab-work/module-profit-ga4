<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Test\Unit;

use DmLab\ProfitGa4\Model\Config;
use PHPUnit\Framework\TestCase;

class ConfigFilesTest extends TestCase
{
    private static function load(string $file): \SimpleXMLElement
    {
        $xml = simplexml_load_file(dirname(__DIR__, 2) . '/etc/' . $file);
        self::assertInstanceOf(\SimpleXMLElement::class, $xml);

        return $xml;
    }

    public function testEverySettingHasADefaultAndNothingIsSentByDefault(): void
    {
        $paths = array_filter(
            (new \ReflectionClass(Config::class))->getConstants(),
            static fn (string $name): bool => str_starts_with($name, 'XML_PATH_'),
            ARRAY_FILTER_USE_KEY
        );
        $defaults = [];
        foreach (self::load('config.xml')->default->dmlab_profit->ga4->children() as $field) {
            $defaults['dmlab_profit/ga4/' . $field->getName()] = (string)$field;
        }
        self::assertEqualsCanonicalizing(array_values($paths), array_keys($defaults));
        self::assertSame(['0', '', 'global'], array_values(array_unique($defaults)));
    }

    public function testTheSecretStaysOutOfTheConfigurationDump(): void
    {
        foreach (['sensitive', 'environment'] as $name) {
            $items = self::load('di.xml')->xpath(
                '//type[@name="Magento\Config\Model\Config\TypePool"]//argument[@name="' . $name . '"]/item/@name'
            );
            self::assertSame([Config::XML_PATH_API_SECRET], array_map('strval', $items ?: []));
        }
    }

    public function testRequestsGoToGoogleOnly(): void
    {
        $arguments = [];
        $path = '//type[@name="DmLab\ProfitGa4\Model\Api\Client"]//argument';
        foreach (self::load('di.xml')->xpath($path) as $node) {
            $arguments[(string)$node['name']] = (string)$node;
        }
        self::assertSame(
            [
                'http' => 'GuzzleHttp\Client',
                'globalUrl' => 'https://www.google-analytics.com',
                'euUrl' => 'https://region1.google-analytics.com',
            ],
            $arguments
        );
    }
}
