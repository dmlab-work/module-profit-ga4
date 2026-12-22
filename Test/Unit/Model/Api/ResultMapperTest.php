<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Test\Unit\Model\Api;

use DmLab\ProfitGa4\Model\Api\Response;
use DmLab\ProfitGa4\Model\Api\ResultMapper;
use DmLab\ProfitGa4\Test\Fake\Google;
use PHPUnit\Framework\TestCase;

class ResultMapperTest extends TestCase
{
    /**
     * Result as "outcome reason code status".
     *
     * @param Response $response
     * @param bool $validateOnly
     * @return string
     */
    private function map(Response $response, bool $validateOnly = false): string
    {
        $result = (new ResultMapper())->map($response, $validateOnly);

        return implode(' ', [$result->outcome, $result->reason ?: '-', $result->providerCode ?? '-',
            $result->httpStatus ?? '-']);
    }

    /**
     * Answer of the validation server with messages.
     *
     * @param mixed ...$messages
     * @return Response
     */
    private static function messages(mixed ...$messages): Response
    {
        return new Response(200, ['validationMessages' => $messages]);
    }

    public function testAnswers(): void
    {
        self::assertSame('ok - - 204', $this->map(new Response(204)));
        self::assertSame('ok - - 200', $this->map(new Response(200)));
        $cases = [
            'reject http_error - 400' => new Response(400),
            'reject http_error - 404' => new Response(404),
            'reject http_error - 413' => new Response(413),
            'retry rate_limited - 429' => new Response(429),
            'retry http_error - 500' => new Response(500),
            'retry http_error - 503' => new Response(503),
            'retry http_error - 302' => new Response(302),
            'unknown timeout - -' => new Response(0, null, 28),
            'unknown network - -' => new Response(0, null, 56),
        ];
        foreach ($cases as $expected => $response) {
            self::assertSame($expected, $this->map($response));
            self::assertSame($expected, $this->map($response, true), 'validation');
        }
        foreach ([6, 7] as $error) {
            self::assertSame('retry network - -', $this->map(new Response(0, null, $error)));
        }
        self::assertSame('unknown network - -', $this->map(new Response(0)));
    }

    public function testValidation(): void
    {
        $file = static fn (string $name): Response => new Response(200, json_decode(Google::file($name), true));
        self::assertSame('ok - - 200', $this->map($file('order.response'), true));
        self::assertSame('ok - - 200', $this->map($file('change.response'), true));
        self::assertSame('reject invalid NAME_INVALID 200', $this->map($file('invalid.response'), true));
        self::assertSame(
            'reject invalid VALUE_REQUIRED 200',
            $this->map(self::messages('x', ['validationCode' => 'NEW'], ['validationCode' => 'VALUE_REQUIRED']), true)
        );
        self::assertSame(
            'reject invalid - 200',
            $this->map(self::messages(['validationCode' => ['x'], 'fieldPath' => 5]), true)
        );
    }

    public function testAnAnswerThatIsNoValidationProvesNothing(): void
    {
        foreach ([null, [], ['validationMessages' => 'x']] as $body) {
            self::assertSame('unknown other - 200', $this->map(new Response(200, $body), true));
        }
        self::assertSame('unknown other - 204', $this->map(new Response(204), true));
    }
}
