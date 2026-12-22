<?php
/**
 * Copyright © DMLab. All rights reserved.
 * Licensed under the Open Software License version 3.0 (OSL-3.0). See LICENSE.
 */
declare(strict_types=1);

namespace DmLab\ProfitGa4\Model;

use DmLab\ProfitGa4\Model\Config\Source\Region;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Settings of the channel for the website of a store view. Values of the store view itself do not count.
 */
class Config
{
    public const XML_PATH_ENABLED = 'dmlab_profit/ga4/enabled';
    public const XML_PATH_TEST_MODE = 'dmlab_profit/ga4/test_mode';
    public const XML_PATH_MEASUREMENT_ID = 'dmlab_profit/ga4/measurement_id';
    public const XML_PATH_API_SECRET = 'dmlab_profit/ga4/api_secret';
    public const XML_PATH_REGION = 'dmlab_profit/ga4/region';

    public const MEASUREMENT_ID_PATTERN = '/^G-[A-Z0-9]{4,20}$/D';
    public const SPACES = '/[\s\p{Z}]+/u';

    /**
     * Beginning of a value that Magento encrypted: number of the key and of the cipher.
     */
    private const ENCRYPTED_PATTERN = '/^\d+:\d+:/';

    private const SECRET_PATTERN = '/^[\x21-\x7E]+$/D';

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param EncryptorInterface $encryptor
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Switched on and complete.
     *
     * @param int $storeId
     * @return bool
     */
    public function isEnabled(int $storeId): bool
    {
        return $this->isSet(self::XML_PATH_ENABLED, $storeId) && $this->isComplete($storeId);
    }

    /**
     * Whether the measurement ID and the secret can be used.
     *
     * @param int $storeId
     * @return bool
     */
    public function isComplete(int $storeId): bool
    {
        return $this->getMeasurementId($storeId) !== '' && $this->getApiSecret($storeId) !== '';
    }

    /**
     * Whether Google only checks the messages.
     *
     * @param int $storeId
     * @return bool
     */
    public function isTestMode(int $storeId): bool
    {
        return $this->isSet(self::XML_PATH_TEST_MODE, $storeId);
    }

    /**
     * Measurement ID; empty when it is missing or not valid. It can come from env.php, past the check of the form.
     *
     * @param int $storeId
     * @return string
     */
    public function getMeasurementId(int $storeId): string
    {
        $id = strtoupper((string)preg_replace(
            self::SPACES,
            '',
            $this->getValue(self::XML_PATH_MEASUREMENT_ID, $storeId)
        ));

        return preg_match(self::MEASUREMENT_ID_PATTERN, $id) === 1 ? $id : '';
    }

    /**
     * Name of the cookie in which the tag keeps the session; empty without a measurement ID.
     *
     * @param int $storeId
     * @return string
     */
    public function getSessionCookie(int $storeId): string
    {
        $id = $this->getMeasurementId($storeId);

        return $id === '' ? '' : '_ga_' . substr($id, 2);
    }

    /**
     * Secret of the Measurement Protocol; empty when it is missing or not readable.
     *
     * @param int $storeId
     * @return string
     */
    public function getApiSecret(int $storeId): string
    {
        $secret = trim($this->getValue(self::XML_PATH_API_SECRET, $storeId));
        // From an environment variable it comes as plain text.
        if (preg_match(self::ENCRYPTED_PATTERN, $secret) === 1) {
            $secret = trim((string)$this->encryptor->decrypt($secret));
        }

        return preg_match(self::SECRET_PATTERN, $secret) === 1 ? $secret : '';
    }

    /**
     * Whether the property collects data in the EU.
     *
     * @param int $storeId
     * @return bool
     */
    public function isEuRegion(int $storeId): bool
    {
        return $this->getValue(self::XML_PATH_REGION, $storeId) === Region::EU;
    }

    /**
     * Scope of the settings of a store view; the default one for the admin and for a deleted store view.
     *
     * @param int $storeId
     * @return array Type and code
     */
    private function getScope(int $storeId): array
    {
        $websiteId = (int)($this->storeManager->getStores(true)[$storeId] ?? null)?->getWebsiteId();

        return $websiteId === 0
            ? [ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null]
            : [ScopeInterface::SCOPE_WEBSITE, $websiteId];
    }

    /**
     * Value of a switch.
     *
     * @param string $path
     * @param int $storeId
     * @return bool
     */
    private function isSet(string $path, int $storeId): bool
    {
        return $this->scopeConfig->isSetFlag($path, ...$this->getScope($storeId));
    }

    /**
     * Stored text.
     *
     * @param string $path
     * @param int $storeId
     * @return string
     */
    private function getValue(string $path, int $storeId): string
    {
        return (string)$this->scopeConfig->getValue($path, ...$this->getScope($storeId));
    }
}
