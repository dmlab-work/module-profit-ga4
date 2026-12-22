<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Model\Api;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\RequestOptions;

/**
 * Measurement Protocol and its validation server. It repeats nothing and logs nothing.
 *
 * Guzzle instead of the client of the framework: that one loses the cURL error number, which tells a request that was
 * never sent from one that may have arrived.
 */
class Client
{
    private const CONNECT_TIMEOUT = 5;
    private const TIMEOUT = 10;

    /**
     * @param ClientInterface $http
     * @param string $globalUrl
     * @param string $euUrl
     */
    public function __construct(
        private readonly ClientInterface $http,
        private readonly string $globalUrl,
        private readonly string $euUrl
    ) {
    }

    /**
     * Send one message, without redirects.
     *
     * @param array $body
     * @param string $measurementId
     * @param string $secret
     * @param bool $isEu
     * @param bool $validateOnly Google checks the format and records nothing
     * @return Response
     */
    public function send(
        array $body,
        string $measurementId,
        #[\SensitiveParameter] string $secret,
        bool $isEu,
        bool $validateOnly
    ): Response {
        $url = ($isEu ? $this->euUrl : $this->globalUrl) . ($validateOnly ? '/debug' : '') . '/mp/collect';
        try {
            $response = $this->http->request('POST', $url, [
                RequestOptions::QUERY => ['measurement_id' => $measurementId, 'api_secret' => $secret],
                RequestOptions::JSON => $validateOnly
                    ? ['validation_behavior' => 'ENFORCE_RECOMMENDATIONS'] + $body
                    : $body,
                RequestOptions::CONNECT_TIMEOUT => self::CONNECT_TIMEOUT,
                RequestOptions::TIMEOUT => self::TIMEOUT,
                RequestOptions::ALLOW_REDIRECTS => false,
                RequestOptions::HTTP_ERRORS => false,
                RequestOptions::VERIFY => true,
            ]);
            $answer = json_decode((string)$response->getBody(), true);

            return new Response($response->getStatusCode(), is_array($answer) ? $answer : null);
        } catch (ConnectException | RequestException $e) {
            return new Response(0, null, (int)($e->getHandlerContext()['errno'] ?? 0));
        } catch (GuzzleException) {
            return new Response(0);
        }
    }
}
