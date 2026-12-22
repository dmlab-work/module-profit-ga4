<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Model\Payload;

use DmLab\ProfitCore\Api\AttributionInterface;
use DmLab\ProfitCore\Api\ConversionInterface;
use DmLab\ProfitCore\Api\SendReason;
use DmLab\ProfitCore\Api\SendResult;

/**
 * Body of a request of the Measurement Protocol for one order.
 */
class EventBuilder
{
    /**
     * Cookie in which the tag keeps the client ID.
     */
    public const CLIENT_COOKIE = '_ga';

    public const CONSENT_SIGNAL = 'analytics_storage';

    /**
     * Google moves an event older than 72 hours to another time; one hour is left for the way.
     */
    public const MAX_AGE_SECONDS = 71 * 3600;

    private const EVENT_ORDER = 'order_profit';

    /**
     * Analytics cannot change an event, so a correction is one more, with the difference.
     */
    private const EVENT_CHANGE = 'order_profit_change';

    private const COOKIE_PATTERN = '/^[\x21-\x7E]+$/D';

    /**
     * Body, or the result of a message that needs no request.
     *
     * @param ConversionInterface $conversion
     * @param string $sessionCookie Name of the cookie
     * @param int $now Unix time
     * @return array|SendResult
     */
    public function build(ConversionInterface $conversion, string $sessionCookie, int $now): array|SendResult
    {
        $attribution = $conversion->getAttribution();
        if ($attribution->getConsent(self::CONSENT_SIGNAL) === AttributionInterface::DENIED) {
            return SendResult::skip(SendReason::CONSENT_DENIED);
        }
        $clientId = $this->getCookie($attribution, self::CLIENT_COOKIE);
        if ($clientId === null || preg_match('/^[A-Z]{3}$/D', $conversion->getCurrency()) !== 1) {
            return SendResult::reject(SendReason::INVALID);
        }

        return $conversion->isCorrection()
            ? $this->buildChange($conversion, $clientId)
            : $this->buildOrder($conversion, $clientId, $this->getCookie($attribution, $sessionCookie), $now);
    }

    /**
     * Made-up message for the test of the connection.
     *
     * @param int $now Unix time
     * @return array
     */
    public function buildTest(int $now): array
    {
        return ['client_id' => '1234567890.1234567890', 'timestamp_micros' => $now * 1000000]
            + $this->getEvents(self::EVENT_ORDER, 'dmlab-profit-test', 1.0, 'USD');
    }

    /**
     * First message of an order.
     *
     * @param ConversionInterface $conversion
     * @param string $clientId
     * @param string|null $sessionId
     * @param int $now
     * @return array|SendResult
     */
    private function buildOrder(
        ConversionInterface $conversion,
        string $clientId,
        ?string $sessionId,
        int $now
    ): array|SendResult {
        $time = $conversion->getOccurredAt();
        if ($now - $time->getTimestamp() > self::MAX_AGE_SECONDS) {
            return SendResult::reject(SendReason::TOO_OLD);
        }

        return [
            'client_id' => $clientId,
            // The clock of the database can be ahead.
            'timestamp_micros' => min($time->getTimestamp() * 1000000 + (int)$time->format('u'), $now * 1000000),
        ] + $this->getEvents(
            self::EVENT_ORDER,
            $conversion->getIncrementId(),
            $conversion->getValue(),
            $conversion->getCurrency(),
            // Without it the event stands under "Unassigned"; Google forbids a made-up one.
            $sessionId === null ? [] : ['session_id' => $sessionId]
        );
    }

    /**
     * Correction; it happens now and outside the session of the order.
     *
     * @param ConversionInterface $conversion
     * @param string $clientId
     * @return array|SendResult
     */
    private function buildChange(ConversionInterface $conversion, string $clientId): array|SendResult
    {
        $change = round($conversion->getValue() - (float)$conversion->getAcknowledgedValue(), 2);
        if ($change === 0.0) {
            return SendResult::ok();
        }

        return ['client_id' => $clientId] + $this->getEvents(
            self::EVENT_CHANGE,
            // Google can drop a second event with the same name and ID.
            $conversion->getIncrementId() . '-r' . $conversion->getRevision(),
            $change,
            $conversion->getCurrency()
        );
    }

    /**
     * The only event of a body.
     *
     * The parameter is not "value": the metric "Event value" adds up all of these, those of purchases included.
     *
     * @param string $name
     * @param string $transactionId
     * @param float $profit
     * @param string $currency
     * @param array $session
     * @return array
     */
    private function getEvents(
        string $name,
        string $transactionId,
        float $profit,
        string $currency,
        array $session = []
    ): array {
        return ['events' => [[
            'name' => $name,
            'params' => ['transaction_id' => $transactionId, 'profit' => round($profit, 2), 'currency' => $currency]
                + $session
                // Google asks for it, else the event may be missing in Realtime.
                + ['engagement_time_msec' => 1],
        ]]];
    }

    /**
     * Full value of a cookie, as Google accepts it for the client and the session.
     *
     * @param AttributionInterface $attribution
     * @param string $name
     * @return string|null
     */
    private function getCookie(AttributionInterface $attribution, string $name): ?string
    {
        $value = (string)$attribution->getCookie($name);

        return preg_match(self::COOKIE_PATTERN, $value) === 1 ? $value : null;
    }
}
