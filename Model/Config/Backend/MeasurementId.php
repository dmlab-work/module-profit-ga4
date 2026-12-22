<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Model\Config\Backend;

use DmLab\ProfitGa4\Model\Config;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

/**
 * Measurement ID of a web data stream; empty is allowed.
 */
class MeasurementId extends Value
{
    /**
     * Remove spaces, change to capitals and check the ID.
     *
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        // Null: the text is not UTF-8.
        $id = preg_replace(Config::SPACES, '', (string)$this->getValue());
        if ($id === null || $id !== '' && preg_match(Config::MEASUREMENT_ID_PATTERN, strtoupper($id)) !== 1) {
            throw new LocalizedException(__('A measurement ID starts with G-, e.g. G-XXXXXXXXXX.'));
        }
        $this->setValue(strtoupper($id));

        return parent::beforeSave();
    }
}
