<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Test\Integration;

use DmLab\ProfitCore\Model\Channel\ChannelPool;
use DmLab\ProfitGa4\Model\Api\Client;
use DmLab\ProfitGa4\Model\Channel;
use DmLab\ProfitGa4\Model\Config;
use DmLab\ProfitGa4\Test\Fake\Google;
use Magento\Config\Model\Config\Factory;
use Magento\Config\Model\Config\TypePool;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * Settings and the connection test in the admin.
 */
#[AppArea('adminhtml')]
class AdminTest extends AbstractBackendController
{
    private const SECRET = 'a-Secret_of-Google-1';

    protected function tearDown(): void
    {
        parent::tearDown();
        Bootstrap::getObjectManager()->get(ReinitableConfigInterface::class)->reinit();
    }

    /**
     * Save fields of the group the way the form does.
     *
     * @param array $values
     * @return void
     */
    private function save(array $values): void
    {
        $this->_objectManager->get(Factory::class)->create(['data' => [
            'section' => 'dmlab_profit', 'website' => null, 'store' => null,
            'groups' => ['ga4' => ['fields' => array_map(
                static fn (string $value): array => ['value' => $value],
                $values
            )]],
        ]])->save();
        $this->_objectManager->get(ReinitableConfigInterface::class)->reinit();
    }

    private function saveAll(): void
    {
        $this->save(['enabled' => '1', 'measurement_id' => ' g-abc1234567', 'api_secret' => self::SECRET]);
    }

    /**
     * Stored text of the secret; empty without one.
     *
     * @return string
     */
    private function storedSecret(): string
    {
        $resource = $this->_objectManager->get(ResourceConnection::class);

        return (string)$resource->getConnection()->fetchOne(
            $resource->getConnection()->select()
                ->from($resource->getTableName('core_config_data'), ['value'])
                ->where('path = ?', Config::XML_PATH_API_SECRET)
        );
    }

    public function testTheSecretIsStoredEncryptedAndKept(): void
    {
        $this->saveAll();
        $stored = $this->storedSecret();
        self::assertNotSame('', $stored);
        self::assertStringNotContainsString(self::SECRET, $stored);
        $config = $this->_objectManager->create(Config::class);
        self::assertSame(
            ['G-ABC1234567', self::SECRET, true, false],
            [$config->getMeasurementId(1), $config->getApiSecret(1), $config->isEnabled(1), $config->isEuRegion(1)]
        );

        $this->save(['api_secret' => '******', 'region' => 'eu']);
        self::assertSame($stored, $this->storedSecret(), 'the stars of the form keep the secret');
        self::assertTrue($this->_objectManager->create(Config::class)->isEuRegion(1));

        $this->save(['api_secret' => '']);
        self::assertFalse($this->_objectManager->create(Config::class)->isEnabled(1));
    }

    public function testAnInvalidMeasurementIdIsRefused(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('A measurement ID starts with G-');
        $this->save(['measurement_id' => 'UA-1234567-1']);
    }

    public function testThePageNeverShowsTheSecret(): void
    {
        $this->saveAll();
        $this->dispatch('backend/admin/system_config/edit/section/dmlab_profit');
        $body = html_entity_decode($this->getResponse()->getBody(), ENT_QUOTES | ENT_HTML5);
        self::assertStringContainsString('groups[ga4][fields][api_secret][value]', $body);
        self::assertStringContainsString('G-ABC1234567', $body);
        self::assertStringNotContainsString(self::SECRET, $body);
        self::assertStringNotContainsString($this->storedSecret(), $body);

        $types = $this->_objectManager->get(TypePool::class);
        foreach ([TypePool::TYPE_SENSITIVE, TypePool::TYPE_ENVIRONMENT] as $type) {
            self::assertTrue($types->isPresent(Config::XML_PATH_API_SECRET, $type));
        }
    }

    public function testConnectionTest(): void
    {
        $classes = [ChannelPool::class, Channel::class, Client::class, Client::class . '\Proxy'];
        foreach ($classes as $class) {
            $this->_objectManager->removeSharedInstance($class);
        }
        $google = new Google();
        $this->_objectManager->addSharedInstance($google->client(), Client::class);
        try {
            self::assertSame([false, 'The settings are not complete.'], $this->connect());
            self::assertSame([], $google->requests(), 'nothing is saved yet');

            $this->saveAll();
            $google->answer(200, Google::file('order.response'))->answer(200, Google::file('invalid.response'))
                ->fail(7);
            self::assertSame([true, 'The connection works.'], $this->connect());
            self::assertSame(
                [false, 'The provider refuses the settings. Check the IDs. (NAME_INVALID)'],
                $this->connect()
            );
            self::assertSame([false, 'The provider did not answer. Try again later.'], $this->connect());
            self::assertSame(
                Google::GLOBAL_URL . '/debug/mp/collect?measurement_id=G-ABC1234567&api_secret=' . self::SECRET,
                (string)$google->requests()[0]->getUri()
            );
        } finally {
            foreach ($classes as $class) {
                $this->_objectManager->removeSharedInstance($class);
            }
        }
    }

    /**
     * Press the button in the default scope.
     *
     * @return array Success and message
     */
    private function connect(): array
    {
        $this->getRequest()->setMethod(HttpRequest::METHOD_POST)
            ->setParams(['channel' => 'ga4', 'store' => '', 'website' => '']);
        $this->getResponse()->clearBody();
        $this->dispatch('backend/dmlab_profit/channel/test');

        return array_values(json_decode($this->getResponse()->getBody(), true));
    }
}
