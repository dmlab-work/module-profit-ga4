<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Where the property collects data.
 */
class Region implements OptionSourceInterface
{
    public const GLOBAL = 'global';
    public const EU = 'eu';

    /**
     * @inheritDoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::GLOBAL, 'label' => __('Global')],
            ['value' => self::EU, 'label' => __('EU')],
        ];
    }
}
