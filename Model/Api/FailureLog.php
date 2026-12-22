<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Model\Api;

use Psr\Log\LoggerInterface;

/**
 * One line per request that failed: codes, field paths and the order ID, never the secret, texts or values.
 */
class FailureLog
{
    /**
     * @param LoggerInterface $logger
     */
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    /**
     * A request Google refused or did not answer.
     *
     * @param string $action
     * @param Response $response
     * @param int $storeId
     * @return void
     */
    public function add(string $action, Response $response, int $storeId): void
    {
        $messages = array_map(
            static fn (array $message): string => trim($message['field'] . ' ' . $message['code']) ?: '?',
            (new ValidationAnswer($response->body))->messages
        );
        $this->logger->warning(sprintf(
            'Google Analytics, store view %d: %s failed: HTTP status %d, cURL error %d%s',
            $storeId,
            $action,
            $response->status,
            $response->curlError,
            $messages ? ', ' . implode(', ', $messages) : ''
        ));
    }
}
