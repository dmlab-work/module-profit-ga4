<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Model\Api;

use DmLab\ProfitCore\Api\SendReason;
use DmLab\ProfitCore\Api\SendResult;

/**
 * Result of one request.
 */
class ResultMapper
{
    private const COULD_NOT_RESOLVE_HOST = 6;
    private const COULD_NOT_CONNECT = 7;
    private const TIMED_OUT = 28;

    /**
     * Result; a success proves only that Google received the request.
     *
     * @param Response $response
     * @param bool $validateOnly
     * @return SendResult
     */
    public function map(Response $response, bool $validateOnly): SendResult
    {
        $status = $response->status;

        return match (true) {
            $status === 0 => match ($response->curlError) {
                self::COULD_NOT_RESOLVE_HOST, self::COULD_NOT_CONNECT => SendResult::retry(SendReason::NETWORK),
                self::TIMED_OUT => SendResult::unknown(SendReason::TIMEOUT),
                default => SendResult::unknown(SendReason::NETWORK),
            },
            $status >= 200 && $status < 300 => $validateOnly
                ? $this->mapValidation($response)
                : SendResult::ok(null, $status),
            $status === 429 => SendResult::retry(SendReason::RATE_LIMITED, null, $status),
            // Google: "Don't retry the same request."
            $status >= 400 && $status < 500 => SendResult::reject(SendReason::HTTP_ERROR, null, $status),
            default => SendResult::retry(SendReason::HTTP_ERROR, null, $status),
        };
    }

    /**
     * Answer of the validation server.
     *
     * @param Response $response
     * @return SendResult
     */
    private function mapValidation(Response $response): SendResult
    {
        $answer = new ValidationAnswer($response->body);

        return match (true) {
            !$answer->isReadable => SendResult::unknown(SendReason::OTHER, null, $response->status),
            $answer->messages !== []
                => SendResult::reject(SendReason::INVALID, $answer->getCode(), $response->status),
            default => SendResult::ok(null, $response->status),
        };
    }
}
