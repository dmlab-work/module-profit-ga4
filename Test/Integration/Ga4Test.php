<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Test\Integration;

use DmLab\ProfitCore\Model\Attribution\Browser;
use DmLab\ProfitCore\Model\Attribution\Collector;
use DmLab\ProfitCore\Model\Attribution\StorageCookie;
use DmLab\ProfitCore\Model\Channel\ChannelPool;
use DmLab\ProfitCore\Test\Integration\OutboxTestCase;
use DmLab\ProfitGa4\Model\Api\Client;
use DmLab\ProfitGa4\Model\Api\FailureLog;
use DmLab\ProfitGa4\Model\Channel;
use DmLab\ProfitGa4\Model\Config;
use DmLab\ProfitGa4\Test\Fake\Google;
use DmLab\ProfitGa4\Test\Fake\MemoryLogger;
use DmLab\ProfitGa4\Test\Fake\Message;
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Quote\Model\QuoteFactory;
use Magento\Store\Test\Fixture\Group as GroupFixture;
use Magento\Store\Test\Fixture\Store as StoreFixture;
use Magento\Store\Test\Fixture\Website as WebsiteFixture;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;

/**
 * Orders on their way to a made-up Google.
 */
#[AppArea('adminhtml'), DbIsolation(false)]
class Ga4Test extends OutboxTestCase
{
    private const CONSENT_MODE = 'dmlab_profit/consent/mode';

    /**
     * @var Google|null
     */
    private ?Google $google = null;

    /**
     * @var MemoryLogger|null
     */
    private ?MemoryLogger $logger = null;

    /**
     * @var array[]|null Settings to put back: path, value, scope type and code
     */
    private ?array $changed = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->google = new Google();
        $this->logger = new MemoryLogger();
        $manager = Bootstrap::getObjectManager();
        foreach ([Channel::class, Client::class . '\Proxy'] as $class) {
            $manager->removeSharedInstance($class);
        }
        $manager->addSharedInstance($this->google->client(), Client::class);
        $manager->addSharedInstance(new FailureLog($this->logger), FailureLog::class);
        $this->install([$this->get(Channel::class)]);
        $this->configure('base', 'G-TEST123456');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        foreach (array_reverse($this->changed ?? []) as [$path, $value, $scope, $code]) {
            $this->get(MutableScopeConfigInterface::class)->setValue($path, $value, $scope, $code);
        }
        foreach ([Channel::class, Client::class . '\Proxy', Client::class, FailureLog::class] as $class) {
            Bootstrap::getObjectManager()->removeSharedInstance($class);
        }
    }

    /**
     * Change a setting until the end of the test.
     *
     * @param string $path
     * @param string $value
     * @param string $code
     * @param string $scope
     * @return void
     */
    private function setting(string $path, string $value, string $code = 'base', string $scope = 'website'): void
    {
        $config = $this->get(MutableScopeConfigInterface::class);
        $this->changed[] = [$path, $config->getValue($path, $scope, $code), $scope, $code];
        $config->setValue($path, $value, $scope, $code);
    }

    /**
     * Complete settings of a website.
     *
     * @param string $website
     * @param string $measurementId
     * @return void
     */
    private function configure(string $website, string $measurementId): void
    {
        $this->setting(Config::XML_PATH_ENABLED, '1', $website);
        $this->setting(Config::XML_PATH_MEASUREMENT_ID, $measurementId, $website);
        $this->setting(
            Config::XML_PATH_API_SECRET,
            $this->get(EncryptorInterface::class)->encrypt('top-secret'),
            $website
        );
    }

    protected function visit(int $id, string $consent): void
    {
        $seen = static fn (string $value): array => ['v' => $value, 't' => time() - 7200];
        $this->db()->insertOnDuplicate('dmlab_profit_attribution', [
            'order_id' => $id, 'store_id' => 1, 'expires_at' => self::ago(-864000),
            'data' => json_encode(['cookie' => [
                '_ga' => $seen(Message::CLIENT), Message::SESSION_COOKIE => $seen(Message::SESSION),
            ]]),
            'consent' => json_encode(['ok' => true, 'n' => time() - 7200, 'cs' => ['analytics_storage' => $consent]]),
        ]);
    }

    public function testTheModuleRegistersItsChannel(): void
    {
        $channel = Bootstrap::getObjectManager()->create(ChannelPool::class)->get('ga4');
        self::assertInstanceOf(Channel::class, $channel);
    }

    public function testAnOrderIsSentAtOnceAndARefundAsTheDifference(): void
    {
        $id = $this->message();
        self::assertSame(['pending', 60.0], $this->columns($id, ['status', 'value']));
        $this->google->answer()->answer();
        self::assertSame(1, $this->dispatch());
        self::assertSame(['sent', 60.0], $this->columns($id, ['status', 'acked_value']));

        $this->correct($id);
        self::assertSame(1, $this->dispatch());
        self::assertSame(['sent', 30.0], $this->columns($id, ['status', 'acked_value']));
        self::assertSame(0, $this->dispatch());

        $order = $this->load($id);
        [$first, $change] = $this->google->bodies();
        self::assertSame(
            [
                'client_id' => Message::CLIENT,
                'timestamp_micros' => strtotime($order->getCreatedAt() . ' UTC') * 1000000,
                'events' => [['name' => 'order_profit', 'params' => [
                    'transaction_id' => $order->getIncrementId(), 'profit' => 60, 'currency' => 'USD',
                    'session_id' => Message::SESSION, 'engagement_time_msec' => 1,
                ]]],
            ],
            $first
        );
        $transactionId = $change['events'][0]['params']['transaction_id'];
        self::assertStringStartsWith($order->getIncrementId() . '-r', $transactionId);
        self::assertSame(
            ['client_id' => Message::CLIENT, 'events' => [['name' => 'order_profit_change', 'params' => [
                'transaction_id' => $transactionId, 'profit' => -30, 'currency' => 'USD', 'engagement_time_msec' => 1,
            ]]]],
            $change
        );
        self::assertSame(['sent:', 'sent:'], $this->log($id));
        self::assertSame([], $this->logger->lines);
    }

    public function testAnAnswerThatNeverCameWaitsForAPerson(): void
    {
        $id = $this->message();
        $this->google->fail(7)->fail(28);
        $this->dispatch();
        $this->assertState('pending', 'network', $id);
        $this->wait($id);
        $this->dispatch();
        $this->assertState('unknown', 'timeout', $id);
        self::assertNull($this->columns($id, ['available_at'])[0], 'a repeat could count twice');
        self::assertCount(2, $this->logger->lines);
        self::assertStringNotContainsString('secret', implode($this->logger->lines));
    }

    public function testTestModeSendsNothingLater(): void
    {
        $this->setting(Config::XML_PATH_TEST_MODE, '1');
        $ids = [$this->message(), $this->message()];
        $this->google->answer(200, Google::file('order.response'))->answer(200, Google::file('invalid.response'));
        self::assertSame(2, $this->dispatch());
        foreach ($ids as $id) {
            $this->assertState('skipped', 'test_mode', $id);
        }
        // The orders are checked in any sequence.
        self::assertEqualsCanonicalizing(['test:', 'test:invalid'], array_merge(...array_map([$this, 'log'], $ids)));
        foreach ($this->google->requests() as $request) {
            self::assertSame('/debug/mp/collect', $request->getUri()->getPath());
        }

        $this->setting(Config::XML_PATH_TEST_MODE, '0');
        $this->correct($ids[0]);
        self::assertSame(0, $this->dispatch());
        $this->assertState('skipped', 'test_mode', $ids[0]);
    }

    public function testARefusalOfTheVisitorCountsInEveryMode(): void
    {
        $id = $this->message([], 'd');
        $this->assertState('blocked', 'consent_denied', $id);
        $this->setting(self::CONSENT_MODE, 'always', 'default', 'store');
        $this->requeue($id);
        $this->calculate();
        $this->assertState('pending', '', $id);
        self::assertSame(1, $this->dispatch());
        $this->assertState('skipped', 'consent_denied', $id);
        self::assertSame([], $this->google->requests());
    }

    public function testAnOrderWithoutTheCookieOfTheTagIsNotSent(): void
    {
        $id = $this->message([], null);
        $this->visit($id, 'g');
        $session = ['v' => Message::SESSION, 't' => time() - 7200];
        $this->db()->update(
            'dmlab_profit_attribution',
            ['data' => json_encode(['cookie' => [Message::SESSION_COOKIE => $session]])],
            ['order_id = ?' => $id]
        );
        $this->requeue($id);
        $this->calculate();
        $this->assertState('blocked', 'no_identifier', $id);
    }

    public function testACorrectionNeverGoesToAnotherStream(): void
    {
        $id = $this->message();
        $this->google->answer();
        $this->dispatch();
        self::assertSame(['sent', 'G-TEST123456'], $this->columns($id, ['status', 'destination']));

        $this->setting(Config::XML_PATH_MEASUREMENT_ID, 'G-OTHER12345');
        $this->correct($id);
        self::assertSame(0, $this->dispatch());
        $this->assertState('sent', 'destination_changed', $id);
        self::assertCount(1, $this->google->requests());
    }

    public function testAVisitorWhoFirstCameLongAgoIsStillKnown(): void
    {
        $quote = Bootstrap::getObjectManager()->get(QuoteFactory::class)->create();
        $quote->setStoreId(1)->setCustomerEmail('profit-guest@example.com')->save();
        $cookies = $_COOKIE;
        $_COOKIE = [
            '_ga' => Message::CLIENT, Message::SESSION_COOKIE => Message::SESSION,
            'dmlab_pk_1' => json_encode(['_ga' => [hash('fnv1a32', Message::CLIENT), time() - 200 * 86400]]),
            $this->get(StorageCookie::class)->getName(1) => base64_encode((string)json_encode([
                'v' => 1, 's' => 1, 't' => 'abcdefghijklmnopqrstu1', 'ok' => true, 'n' => time() - 7200, 'c' => [],
                'cs' => ['analytics_storage' => 'g'],
            ])),
        ];
        foreach ([Browser::class, Collector::class] as $class) {
            Bootstrap::getObjectManager()->removeSharedInstance($class);
        }
        try {
            $this->get(Collector::class)->collect($quote->load($quote->getId()));
        } finally {
            $_COOKIE = $cookies;
        }
        $id = $this->message([], null);
        $this->db()->update(
            'dmlab_profit_attribution',
            ['quote_id' => null, 'order_id' => $id],
            ['quote_id = ?' => $quote->getId()]
        );
        $this->requeue($id);
        $this->calculate();
        $this->google->answer();
        self::assertSame(1, $this->dispatch());
        $body = $this->google->bodies()[0];
        self::assertSame(Message::CLIENT, $body['client_id']);
        self::assertSame(Message::SESSION, $body['events'][0]['params']['session_id']);
    }

    #[
        DataFixture(WebsiteFixture::class, ['code' => 'profit_ga4_second'], 'website'),
        DataFixture(GroupFixture::class, ['website_id' => '$website.id$'], 'group'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$group.id$'], 'second')
    ]
    public function testEveryWebsiteHasItsStream(): void
    {
        $store = (int)DataFixtureStorageManager::getStorage()->get('second')->getId();
        $this->configure('profit_ga4_second', 'G-SECOND1234');
        $this->setting(Config::XML_PATH_REGION, 'eu', 'profit_ga4_second');
        $ids = [$this->message(), $this->message(['store_id' => $store])];
        $this->db()->update('dmlab_profit_attribution', ['store_id' => $store], ['order_id = ?' => $ids[1]]);
        $this->requeue($ids[1]);
        $this->calculate();
        $this->google->answer()->answer();
        self::assertSame(2, $this->dispatch());

        $streams = [];
        foreach ($this->google->requests() as $index => $request) {
            parse_str($request->getUri()->getQuery(), $query);
            $params = $this->google->bodies()[$index]['events'][0]['params'];
            $streams[$params['transaction_id']] = [
                $request->getUri()->getHost(), $query['measurement_id'], isset($params['session_id']),
            ];
        }
        self::assertEquals(
            [
                $this->load($ids[0])->getIncrementId() => ['global.test', 'G-TEST123456', true],
                // The cookie of the other stream is not its session.
                $this->load($ids[1])->getIncrementId() => ['eu.test', 'G-SECOND1234', false],
            ],
            $streams
        );
    }
}
