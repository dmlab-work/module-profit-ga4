<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Test\Fake;

use DmLab\ProfitGa4\Model\Api\Client;
use GuzzleHttp\Client as Http;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * Plays the answers of Google in the order they were added and remembers the requests. Nothing leaves the test.
 */
class Google
{
    public const GLOBAL_URL = 'https://global.test';
    public const EU_URL = 'https://eu.test';

    /**
     * @var MockHandler
     */
    private MockHandler $handler;

    /**
     * @var array[] Requests with their options
     */
    private array $history = [];

    public function __construct()
    {
        $this->handler = new MockHandler();
    }

    public function client(): Client
    {
        $stack = HandlerStack::create($this->handler);
        $stack->push(Middleware::history($this->history));

        return new Client(new Http(['handler' => $stack]), self::GLOBAL_URL, self::EU_URL);
    }

    /**
     * Text of a file in Test/_files/google.
     *
     * @param string $name
     * @return string
     */
    public static function file(string $name): string
    {
        return (string)file_get_contents(dirname(__DIR__) . '/_files/google/' . $name . '.json');
    }

    /**
     * Add an answer.
     *
     * @param int $status
     * @param string $body
     * @param array $headers
     * @return $this
     */
    public function answer(int $status = 204, string $body = '', array $headers = []): self
    {
        $this->handler->append(new Response($status, $headers, $body));

        return $this;
    }

    /**
     * Add a request that fails with a cURL error; its text holds the address, as in Guzzle.
     *
     * @param int $curlError
     * @return $this
     */
    public function fail(int $curlError): self
    {
        $url = self::GLOBAL_URL . '/mp/collect?api_secret=top-secret';

        return $this->throw(new ConnectException(
            'cURL error ' . $curlError . ' for ' . $url,
            new Request('POST', $url),
            null,
            ['errno' => $curlError]
        ));
    }

    /**
     * Add any failure.
     *
     * @param \Throwable $error
     * @return $this
     */
    public function throw(\Throwable $error): self
    {
        $this->handler->append($error);

        return $this;
    }

    /**
     * @return RequestInterface[]
     */
    public function requests(): array
    {
        return array_column($this->history, 'request');
    }

    /**
     * Decoded bodies of the requests.
     *
     * @return array[]
     */
    public function bodies(): array
    {
        return array_map(
            static fn (RequestInterface $request): array => json_decode((string)$request->getBody(), true),
            $this->requests()
        );
    }

    /**
     * @return array[] Options of the requests
     */
    public function options(): array
    {
        return array_column($this->history, 'options');
    }
}
