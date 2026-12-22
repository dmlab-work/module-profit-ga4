<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Model\Api;

/**
 * Codes and field paths of the validation server. Its descriptions are left out: they can repeat values.
 */
class ValidationAnswer
{
    public const CODES = [
        'VALUE_INVALID', 'VALUE_REQUIRED', 'NAME_INVALID', 'NAME_RESERVED', 'VALUE_OUT_OF_BOUNDS',
        'EXCEEDED_MAX_ENTITIES', 'NAME_DUPLICATED',
    ];

    private const PATH = '/^[A-Za-z0-9_.\[\]]{1,200}$/D';

    /**
     * Whether the body is an answer of the validation server.
     *
     * @var bool
     */
    public readonly bool $isReadable;

    /**
     * Field path and code of every message; one that is not readable is empty.
     *
     * @var array[]
     */
    public readonly array $messages;

    /**
     * @param array|null $body
     */
    public function __construct(?array $body)
    {
        $list = $body['validationMessages'] ?? null;
        $this->isReadable = is_array($list);
        $messages = [];
        foreach ($this->isReadable ? $list : [] as $message) {
            $path = is_array($message) ? $message['fieldPath'] ?? null : null;
            $code = is_array($message) ? $message['validationCode'] ?? null : null;
            $messages[] = [
                'field' => is_string($path) && preg_match(self::PATH, $path) === 1 ? $path : '',
                'code' => in_array($code, self::CODES, true) ? $code : '',
            ];
        }
        $this->messages = $messages;
    }

    /**
     * First known code.
     *
     * @return string|null
     */
    public function getCode(): ?string
    {
        return array_values(array_filter(array_column($this->messages, 'code')))[0] ?? null;
    }
}
