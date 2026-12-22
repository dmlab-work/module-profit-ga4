<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Test\Unit;

use DmLab\ProfitCore\Block\Adminhtml\System\Config\TestConnection;
use DmLab\ProfitGa4\Model\Config;
use DmLab\ProfitGa4\Model\Config\Backend\MeasurementId;
use DmLab\ProfitGa4\Model\Config\Source\Region;
use Magento\Config\Model\Config\Backend\Encrypted;
use PHPUnit\Framework\TestCase;

class AdminConfigTest extends TestCase
{
    /**
     * @return array<string, \SimpleXMLElement>
     */
    private static function fields(): array
    {
        $xml = simplexml_load_file(dirname(__DIR__, 2) . '/etc/adminhtml/system.xml');
        self::assertInstanceOf(\SimpleXMLElement::class, $xml);
        $fields = [];
        foreach ($xml->xpath('//field') ?: [] as $field) {
            $group = $field->xpath('..')[0];
            $fields[$group->xpath('..')[0]['id'] . '/' . $group['id'] . '/' . $field['id']] = $field;
        }

        return $fields;
    }

    public function testEverySettingHasAFieldPerWebsite(): void
    {
        $paths = array_filter(
            (new \ReflectionClass(Config::class))->getConstants(),
            static fn (string $name): bool => str_starts_with($name, 'XML_PATH_'),
            ARRAY_FILTER_USE_KEY
        );
        $fields = self::fields();
        $paths[] = 'dmlab_profit/ga4/test';
        self::assertEqualsCanonicalizing(array_values($paths), array_keys($fields));
        foreach ($fields as $path => $field) {
            self::assertSame(
                ['1', '1', ''],
                [(string)$field['showInDefault'], (string)$field['showInWebsite'], (string)$field['showInStore']],
                $path
            );
        }
    }

    public function testClassesExistAndTheSecretIsEncryptedAndObscured(): void
    {
        $fields = self::fields();
        foreach ($fields as $path => $field) {
            foreach (['frontend_model', 'backend_model', 'source_model'] as $kind) {
                if (isset($field->{$kind})) {
                    self::assertTrue(class_exists((string)$field->{$kind}), $path);
                }
            }
        }
        $secret = $fields[Config::XML_PATH_API_SECRET];
        self::assertSame(['obscure', Encrypted::class], [(string)$secret['type'], (string)$secret->backend_model]);
        self::assertSame(MeasurementId::class, (string)$fields[Config::XML_PATH_MEASUREMENT_ID]->backend_model);
        self::assertSame(Region::class, (string)$fields[Config::XML_PATH_REGION]->source_model);
    }

    public function testTheButtonTestsThisChannel(): void
    {
        $button = self::fields()['dmlab_profit/ga4/test'];
        self::assertSame(TestConnection::class, (string)$button->frontend_model);
        self::assertSame('ga4', (string)$button->attribute);
        self::assertSame('channel', (string)$button->attribute['type']);
        self::assertStringContainsString(
            'Google does not confirm the measurement ID or the secret there',
            (string)$button->comment
        );
    }

    public function testTheSwitchSaysThatRefusalsAreNeverSent(): void
    {
        self::assertStringContainsString(
            'Orders of visitors who refused are never sent.',
            (string)self::fields()[Config::XML_PATH_ENABLED]->comment
        );
    }
}
