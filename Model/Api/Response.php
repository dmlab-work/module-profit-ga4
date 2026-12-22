<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Model\Api;

/**
 * Answer of Google, or none.
 */
class Response
{
    /**
     * @param int $status HTTP status; 0 without an answer
     * @param array|null $body Decoded JSON; null for anything else
     * @param int $curlError cURL error number; 0 = none or unknown
     */
    public function __construct(
        public readonly int $status,
        public readonly ?array $body = null,
        public readonly int $curlError = 0
    ) {
    }
}
