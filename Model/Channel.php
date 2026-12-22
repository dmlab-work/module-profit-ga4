<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Model;

use DmLab\ProfitCore\Api\ChannelInterface;
use DmLab\ProfitCore\Api\ChannelPolicy;
use DmLab\ProfitCore\Api\SendReason;
use DmLab\ProfitCore\Api\SendResult;
use DmLab\ProfitGa4\Model\Api\Client;
use DmLab\ProfitGa4\Model\Api\FailureLog;
use DmLab\ProfitGa4\Model\Api\ResultMapper;
use DmLab\ProfitGa4\Model\Api\ValidationAnswer;
use DmLab\ProfitGa4\Model\Payload\EventBuilder;

/**
 * Adds the profit of orders to Google Analytics 4 through the Measurement Protocol, for reports.
 */
class Channel implements ChannelInterface
{
    public const CODE = 'ga4';

    /**
     * @param Config $config
     * @param EventBuilder $eventBuilder
     * @param Client $client
     * @param ResultMapper $resultMapper
     * @param FailureLog $failureLog
     */
    public function __construct(
        private readonly Config $config,
        private readonly EventBuilder $eventBuilder,
        private readonly Client $client,
        private readonly ResultMapper $resultMapper,
        private readonly FailureLog $failureLog
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getCode(): string
    {
        return self::CODE;
    }

    /**
     * @inheritDoc
     */
    public function getLabel(): string
    {
        return 'Google Analytics 4';
    }

    /**
     * @inheritDoc
     */
    public function getPolicy(int $storeId): ChannelPolicy
    {
        return new ChannelPolicy(
            enabled: $this->config->isEnabled($storeId),
            testMode: $this->config->isTestMode($storeId),
            kind: ChannelPolicy::KIND_ANALYTICS,
            cookies: array_values(array_filter(
                [EventBuilder::CLIENT_COOKIE, $this->config->getSessionCookie($storeId)]
            )),
            // It keeps one value for two years.
            browserCookies: [EventBuilder::CLIENT_COOKIE],
            requiredAll: ['cookie.' . EventBuilder::CLIENT_COOKIE],
            consentSignals: [EventBuilder::CONSENT_SIGNAL],
            maxAgeSeconds: EventBuilder::MAX_AGE_SECONDS,
            correctionMaxAgeSeconds: 90 * 86400,
            providerCodes: ValidationAnswer::CODES,
            // Analytics recognises no repeat: a crash must leave only the order in progress unknown.
            batchSize: 1,
            destination: $this->config->isComplete($storeId) ? $this->config->getMeasurementId($storeId) : ''
        );
    }

    /**
     * @inheritDoc
     */
    public function send(array $batch, int $storeId): array
    {
        $isTest = $this->config->isTestMode($storeId);
        $sessionCookie = $this->config->getSessionCookie($storeId);
        $results = [];
        foreach ($batch as $key => $conversion) {
            $body = $this->eventBuilder->build($conversion, $sessionCookie, time());
            $results[$key] = $body instanceof SendResult
                ? $body
                : $this->request(
                    ($isTest ? 'the check of the order ' : 'sending the order ') . $conversion->getOrderId(),
                    $body,
                    $storeId,
                    $isTest
                );
        }

        return $results;
    }

    /**
     * @inheritDoc
     */
    public function testConnection(int $storeId): SendResult
    {
        return $this->config->isComplete($storeId)
            ? $this->request('the connection test', $this->eventBuilder->buildTest(time()), $storeId, true)
            : SendResult::reject(SendReason::INCOMPLETE);
    }

    /**
     * Send one body and log a failure.
     *
     * @param string $action
     * @param array $body
     * @param int $storeId
     * @param bool $validateOnly
     * @return SendResult
     */
    private function request(string $action, array $body, int $storeId, bool $validateOnly): SendResult
    {
        $secret = $this->config->getApiSecret($storeId);
        if ($secret === '') {
            return SendResult::retry(SendReason::AUTH);
        }
        $response = $this->client->send(
            $body,
            $this->config->getMeasurementId($storeId),
            $secret,
            $this->config->isEuRegion($storeId),
            $validateOnly
        );
        $result = $this->resultMapper->map($response, $validateOnly);
        if ($result->outcome !== SendResult::OK) {
            $this->failureLog->add($action, $response, $storeId);
        }

        return $result;
    }
}
