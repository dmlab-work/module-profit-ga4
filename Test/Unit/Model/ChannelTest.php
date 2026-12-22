<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Test\Unit\Model;

use DmLab\ProfitCore\Api\SendResult;
use DmLab\ProfitGa4\Model\Api\FailureLog;
use DmLab\ProfitGa4\Model\Api\ResultMapper;
use DmLab\ProfitGa4\Model\Channel;
use DmLab\ProfitGa4\Model\Config;
use DmLab\ProfitGa4\Model\Payload\EventBuilder;
use DmLab\ProfitGa4\Test\Fake\Google;
use DmLab\ProfitGa4\Test\Fake\MemoryLogger;
use DmLab\ProfitGa4\Test\Fake\Message;
use PHPUnit\Framework\TestCase;

class ChannelTest extends TestCase
{
    /**
     * @var Google|null
     */
    private ?Google $google = null;

    /**
     * @var MemoryLogger|null
     */
    private ?MemoryLogger $logger = null;

    /**
     * @var array Return values of the settings by method
     */
    private array $settings = [];

    protected function setUp(): void
    {
        $this->google = new Google();
        $this->logger = new MemoryLogger();
        $this->settings = [
            'isEnabled' => true, 'isComplete' => true, 'isTestMode' => false, 'getMeasurementId' => 'G-TEST123456',
            'getSessionCookie' => Message::SESSION_COOKIE, 'getApiSecret' => 'top-secret', 'isEuRegion' => false,
        ];
    }

    /**
     * Whatever a test did, the log holds nothing secret or personal.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $log = implode("\n", $this->logger?->lines ?? []);
        foreach (['secret', 'https:', 'measurement_id', 'GA1.', 'GS2.', 'invalid name', '12.34'] as $text) {
            self::assertStringNotContainsString($text, $log);
        }
    }

    private function channel(): Channel
    {
        $config = $this->createStub(Config::class);
        foreach ($this->settings as $method => $value) {
            $config->method($method)->willReturn($value);
        }

        return new Channel(
            $config,
            new EventBuilder(),
            $this->google->client(),
            new ResultMapper(),
            new FailureLog($this->logger)
        );
    }

    /**
     * @param SendResult[] $results
     * @return string[]
     */
    private static function format(array $results): array
    {
        return array_map(
            static fn (SendResult $result): string => trim($result->outcome . ' ' . $result->reason),
            $results
        );
    }

    public function testPolicy(): void
    {
        $channel = $this->channel();
        self::assertSame(['ga4', 'Google Analytics 4'], [$channel->getCode(), $channel->getLabel()]);
        $policy = $channel->getPolicy(1);
        self::assertSame(
            [true, false, 'analytics', [], ['_ga', '_ga_TEST123456'], ['_ga'], ['cookie._ga'], [],
                ['analytics_storage'], false, false, false, false, 'G-TEST123456'],
            [
                $policy->enabled, $policy->testMode, $policy->kind, $policy->urlParams, $policy->cookies,
                $policy->browserCookies, $policy->requiredAll, $policy->requiredAny, $policy->consentSignals,
                $policy->email, $policy->phone, $policy->ip, $policy->userAgent, $policy->destination,
            ]
        );
        self::assertSame(
            [255600, 7776000, 0, 0, 0, 0, 0, 1],
            [
                $policy->maxAgeSeconds, $policy->correctionMaxAgeSeconds, $policy->dedupSeconds,
                $policy->correctionDedupSeconds, $policy->sendDelaySeconds, $policy->correctionDelaySeconds,
                $policy->confirmDelaySeconds, $policy->batchSize,
            ]
        );
        self::assertContains('NAME_INVALID', $policy->providerCodes);

        $this->settings = ['isEnabled' => false, 'isTestMode' => true, 'isComplete' => false,
            'getSessionCookie' => ''] + $this->settings;
        $policy = $this->channel()->getPolicy(1);
        self::assertSame(
            [false, true, ['_ga'], ''],
            [$policy->enabled, $policy->testMode, $policy->cookies, $policy->destination]
        );
    }

    public function testOneRequestPerOrder(): void
    {
        $this->google->answer()->answer(400)->fail(7);
        $results = $this->channel()->send([
            7 => new Message(['id' => 7, 'number' => 'A7']),
            8 => new Message(['id' => 8, 'consent' => 'denied']),
            9 => new Message(['id' => 9, 'number' => 'A9']),
            10 => new Message(['id' => 10, 'value' => 5.0, 'acknowledged' => 5.0]),
            11 => new Message(['id' => 11, 'number' => 'A11', 'acknowledged' => 20.0, 'revision' => 3]),
        ], 2);
        self::assertSame(
            [7 => 'ok', 8 => 'skip consent_denied', 9 => 'reject http_error', 10 => 'ok', 11 => 'retry network'],
            self::format($results)
        );
        self::assertSame(
            ['A7', 'A9', 'A11-r3'],
            array_map(
                static fn (array $body): string => $body['events'][0]['params']['transaction_id'],
                $this->google->bodies()
            )
        );
        $url = (string)$this->google->requests()[0]->getUri();
        self::assertSame('https://global.test/mp/collect?measurement_id=G-TEST123456&api_secret=top-secret', $url);
        self::assertSame(
            ['warning Google Analytics, store view 2: sending the order 9 failed: HTTP status 400, cURL error 0',
                'warning Google Analytics, store view 2: sending the order 11 failed: HTTP status 0, cURL error 7'],
            $this->logger->lines
        );
    }

    public function testTestModeOnlyChecks(): void
    {
        $this->settings = ['isTestMode' => true, 'isEuRegion' => true] + $this->settings;
        $this->google->answer(200, Google::file('order.response'))->answer(200, Google::file('invalid.response'))
            ->answer(200, (string)json_encode(['validationMessages' => [
                ['fieldPath' => 'top secret', 'validationCode' => 'secret', 'description' => 'secret'],
            ]]));
        $results = $this->channel()->send(
            [7 => new Message(['id' => 7]), 8 => new Message(['id' => 8]), 9 => new Message(['id' => 9])],
            1
        );
        self::assertSame([7 => 'ok', 8 => 'reject invalid', 9 => 'reject invalid'], self::format($results));
        self::assertSame(['NAME_INVALID', null], [$results[8]->providerCode, $results[9]->providerCode]);
        foreach ($this->google->requests() as $request) {
            self::assertSame('eu.test/debug/mp/collect', $request->getUri()->getHost() . $request->getUri()->getPath());
        }
        self::assertSame(
            ['warning Google Analytics, store view 1: the check of the order 8 failed: HTTP status 200, cURL error 0, '
                . 'events NAME_INVALID',
                'warning Google Analytics, store view 1: the check of the order 9 failed: HTTP status 200, '
                . 'cURL error 0, ?'],
            $this->logger->lines
        );
    }

    public function testConnection(): void
    {
        $this->google->answer(200, Google::file('order.response'))->fail(28);
        $channel = $this->channel();
        self::assertSame(['ok'], self::format([$channel->testConnection(1)]));
        self::assertSame('/debug/mp/collect', $this->google->requests()[0]->getUri()->getPath());
        self::assertSame('1234567890.1234567890', $this->google->bodies()[0]['client_id']);
        self::assertEqualsWithDelta(time() * 1e6, $this->google->bodies()[0]['timestamp_micros'], 5e6);

        self::assertSame(['unknown timeout'], self::format([$channel->testConnection(1)]));
        self::assertSame(
            ['warning Google Analytics, store view 1: the connection test failed: HTTP status 0, cURL error 28'],
            $this->logger->lines
        );

        $this->settings['isComplete'] = false;
        self::assertSame(['reject incomplete'], self::format([$this->channel()->testConnection(1)]));
        self::assertCount(2, $this->google->requests());
    }

    public function testWithoutASecretNothingIsSent(): void
    {
        $this->settings['getApiSecret'] = '';
        self::assertSame([7 => 'retry auth'], self::format($this->channel()->send([7 => new Message()], 1)));
        self::assertSame([], $this->google->requests());
    }
}
