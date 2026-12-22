<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Test\Unit\Model\Payload;

use DmLab\ProfitCore\Api\SendResult;
use DmLab\ProfitGa4\Model\Payload\EventBuilder;
use DmLab\ProfitGa4\Test\Fake\Google;
use DmLab\ProfitGa4\Test\Fake\Message;
use PHPUnit\Framework\TestCase;

class EventBuilderTest extends TestCase
{
    private const NOW = 1797945025;

    /**
     * @param array $data Values that differ from the message Google checked
     * @return array|SendResult
     */
    private function build(array $data = []): array|SendResult
    {
        $data += ['time' => new \DateTimeImmutable('@1797941425.595520')];

        return (new EventBuilder())->build(new Message($data), Message::SESSION_COOKIE, self::NOW);
    }

    /**
     * Message Google's validation server found valid.
     *
     * @param string $name
     * @return array
     */
    private static function checked(string $name): array
    {
        $body = json_decode(Google::file($name . '.request'), true);
        unset($body['validation_behavior']);

        return $body;
    }

    private function assertResult(string $expected, array|SendResult $result, string $message = ''): void
    {
        self::assertInstanceOf(SendResult::class, $result, $message);
        self::assertSame($expected, trim($result->outcome . ' ' . $result->reason), $message);
    }

    public function testAnOrderIsTheMessageGoogleFoundValid(): void
    {
        self::assertSame(self::checked('order'), $this->build());
    }

    public function testACorrectionIsTheMessageGoogleFoundValid(): void
    {
        $change = ['value' => 6.84, 'acknowledged' => 12.34, 'revision' => 2];
        self::assertSame(self::checked('change'), $this->build($change));
        self::assertSame(
            self::checked('change'),
            $this->build($change + ['time' => new \DateTimeImmutable('@' . (self::NOW - 80 * 86400))]),
            'its age does not count'
        );
    }

    public function testProfitHasTwoDecimals(): void
    {
        $profit = fn (array $data): string => json_encode($this->build($data)['events'][0]['params']['profit']);
        self::assertSame('0', $profit(['value' => 0.0]));
        self::assertSame('0.1', $profit(['value' => 0.3, 'acknowledged' => 0.2]));
        self::assertSame('-4.1', $profit(['value' => 12.34, 'acknowledged' => 16.44]));
        self::assertSame('-60', $profit(['value' => 0.0, 'acknowledged' => 60.0]));
    }

    public function testNoDifferenceNeedsNoMessage(): void
    {
        $this->assertResult('ok', $this->build(['value' => 12.34, 'acknowledged' => 12.34]));
        $this->assertResult('ok', $this->build(['value' => 0.3, 'acknowledged' => 0.1 + 0.2]));
    }

    public function testWithoutASessionTheOrderIsStillSent(): void
    {
        foreach ([[], ['_ga_OTHER' => Message::SESSION], [Message::SESSION_COOKIE => "a\nb"]] as $cookies) {
            $body = $this->build(['cookies' => $cookies + ['_ga' => Message::CLIENT]]);
            self::assertSame(Message::CLIENT, $body['client_id']);
            self::assertSame(
                ['transaction_id', 'profit', 'currency', 'engagement_time_msec'],
                array_keys($body['events'][0]['params'])
            );
        }
    }

    public function testWithoutAClientNothingIsSent(): void
    {
        foreach ([[], ['_ga' => ''], ['_ga' => "a\xff"]] as $cookies) {
            $this->assertResult('reject invalid', $this->build(['cookies' => $cookies]));
            $this->assertResult('reject invalid', $this->build(['cookies' => $cookies, 'acknowledged' => 1.0]));
        }
        $this->assertResult('reject invalid', $this->build(['currency' => 'eur']));
    }

    public function testConsent(): void
    {
        foreach (['granted', 'unknown'] as $state) {
            self::assertIsArray($this->build(['consent' => $state]), $state);
        }
        $this->assertResult('skip consent_denied', $this->build(['consent' => 'denied']));
        $this->assertResult('skip consent_denied', $this->build(['consent' => 'denied', 'acknowledged' => 1.0]));
    }

    public function testAnOrderOlderThan71HoursWouldGetAFalseTime(): void
    {
        $time = static fn (int $age): array => ['time' => new \DateTimeImmutable('@' . (self::NOW - $age))];
        self::assertSame((self::NOW - 255600) * 1000000, $this->build($time(255600))['timestamp_micros']);
        $this->assertResult('reject too_old', $this->build($time(255601)));
        self::assertSame(self::NOW * 1000000, $this->build($time(-5))['timestamp_micros'], 'clock ahead');
    }

    public function testTheTestMessageIsMadeUp(): void
    {
        self::assertSame(
            ['client_id' => '1234567890.1234567890', 'timestamp_micros' => self::NOW * 1000000, 'events' => [[
                'name' => 'order_profit',
                'params' => ['transaction_id' => 'dmlab-profit-test', 'profit' => 1.0, 'currency' => 'USD',
                    'engagement_time_msec' => 1],
            ]]],
            (new EventBuilder())->buildTest(self::NOW)
        );
    }
}
