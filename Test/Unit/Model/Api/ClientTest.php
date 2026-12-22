<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Test\Unit\Model\Api;

use DmLab\ProfitGa4\Model\Api\Client;
use DmLab\ProfitGa4\Model\Api\Response;
use DmLab\ProfitGa4\Test\Fake\Google;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\TestCase;

class ClientTest extends TestCase
{
    private static function send(Client $client, bool $isEu = false, bool $validateOnly = false): Response
    {
        return $client->send(['client_id' => 'c', 'events' => []], 'G-TEST123456', 'a/b&c', $isEu, $validateOnly);
    }

    public function testAddresses(): void
    {
        $google = (new Google())->answer()->answer()->answer()->answer();
        $client = $google->client();
        foreach ([[false, false], [true, false], [false, true], [true, true]] as [$isEu, $validateOnly]) {
            self::send($client, $isEu, $validateOnly);
        }
        $query = '?measurement_id=G-TEST123456&api_secret=a%2Fb%26c';
        self::assertSame(
            [
                'POST https://global.test/mp/collect' . $query,
                'POST https://eu.test/mp/collect' . $query,
                'POST https://global.test/debug/mp/collect' . $query,
                'POST https://eu.test/debug/mp/collect' . $query,
            ],
            array_map(
                static fn ($request): string => $request->getMethod() . ' ' . $request->getUri(),
                $google->requests()
            )
        );
        $body = ['client_id' => 'c', 'events' => []];
        $strict = $body + ['validation_behavior' => 'ENFORCE_RECOMMENDATIONS'];
        self::assertEquals([$body, $body, $strict, $strict], $google->bodies());
        foreach ($google->options() as $index => $options) {
            self::assertSame('application/json', $google->requests()[$index]->getHeaderLine('Content-Type'));
            self::assertSame(
                [5, 10, false, false, true],
                [$options['connect_timeout'], $options['timeout'], $options['allow_redirects'],
                    $options['http_errors'], $options['verify']]
            );
        }
    }

    public function testAnswers(): void
    {
        $google = (new Google())
            ->answer()
            ->answer(200, Google::file('invalid.response'))
            ->answer(502, '<html>')
            ->answer(302, '', ['Location' => 'https://elsewhere.test/']);
        $client = $google->client();
        $answers = [];
        for ($i = 0; $i < 4; $i++) {
            $response = self::send($client);
            $answers[] = [$response->status, $response->body['validationMessages'][0]['validationCode'] ?? null];
        }
        self::assertSame([[204, null], [200, 'NAME_INVALID'], [502, null], [302, null]], $answers);
        self::assertCount(4, $google->requests(), 'neither repeated nor redirected');
    }

    public function testNoAnswerKeepsTheErrorNumber(): void
    {
        $request = new Request('POST', Google::GLOBAL_URL);
        $google = (new Google())->fail(7)->fail(28)
            ->throw(new RequestException('partial', $request, null, null, ['errno' => 18]))
            ->throw(new RequestException('no context', $request))
            ->throw(new TransferException('other'));
        $client = $google->client();
        foreach ([7, 28, 18, 0, 0] as $number) {
            $response = self::send($client);
            self::assertSame([0, null, $number], [$response->status, $response->body, $response->curlError]);
        }
    }
}
