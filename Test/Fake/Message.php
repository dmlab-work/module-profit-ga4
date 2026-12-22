<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Test\Fake;

use DmLab\ProfitCore\Api\AttributionInterface;
use DmLab\ProfitCore\Api\ConversionInterface;
use DmLab\ProfitCore\Api\CustomerDataInterface;

/**
 * Message of an order with the cookies of the tag.
 */
class Message implements ConversionInterface, AttributionInterface
{
    public const CLIENT = 'GA1.1.1234567890.1234567890';
    public const SESSION = 'GS2.1.s1234567890$o1$g1$t1234567890$j60$l0$h0';
    public const SESSION_COOKIE = '_ga_TEST123456';

    /**
     * @param array $data Values that differ from those of a first message
     */
    public function __construct(private array $data = [])
    {
        $this->data += [
            'id' => 1, 'number' => '000000001', 'revision' => 1, 'time' => new \DateTimeImmutable('-1 hour'),
            'value' => 12.34, 'acknowledged' => null, 'currency' => 'EUR', 'consent' => self::GRANTED,
            'cookies' => ['_ga' => self::CLIENT, self::SESSION_COOKIE => self::SESSION],
        ];
    }

    public function getOrderId(): int
    {
        return $this->data['id'];
    }

    public function getIncrementId(): string
    {
        return $this->data['number'];
    }

    public function getConversionId(): string
    {
        return '1-' . $this->data['number'];
    }

    public function getRevision(): int
    {
        return $this->data['revision'];
    }

    public function getStoreId(): int
    {
        return 1;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->data['time'];
    }

    public function getValue(): float
    {
        return $this->data['value'];
    }

    public function getAcknowledgedValue(): ?float
    {
        return $this->data['acknowledged'];
    }

    public function getCurrency(): string
    {
        return $this->data['currency'];
    }

    public function isCorrection(): bool
    {
        return $this->data['acknowledged'] !== null;
    }

    public function getAttribution(): AttributionInterface
    {
        return $this;
    }

    public function getCustomerData(): CustomerDataInterface
    {
        throw new \LogicException('An analytics channel has no customer data.');
    }

    public function getClickId(string $param): ?string
    {
        throw new \LogicException('The channel declares no click ID.');
    }

    public function getClickTime(string $param): ?int
    {
        throw new \LogicException('The channel declares no click ID.');
    }

    public function getCookie(string $name): ?string
    {
        return $this->data['cookies'][$name] ?? null;
    }

    public function getConsent(string $signal): string
    {
        return $signal === 'analytics_storage' ? $this->data['consent'] : self::DENIED;
    }

    public function getIp(): ?string
    {
        throw new \LogicException('An analytics channel has no IP address.');
    }

    public function getUserAgent(): ?string
    {
        throw new \LogicException('The channel declares no user agent.');
    }
}
