<?php declare(strict_types=1);

namespace Abeta\PunchOut\Model\Config;

use Abeta\PunchOut\Api\Config\RepositoryInterface as ConfigRepositoryInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;

/**
 * Config repository class
 */
class Repository implements ConfigRepositoryInterface
{

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * Repository constructor.
     *
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig
    ) {
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * @inheritDoc
     */
    public function getExtensionVersion(): string
    {
        return $this->getStoreValue(self::XML_PATH_EXTENSION_VERSION);
    }

    /**
     * Get Configuration data
     *
     * A null store ID reads the value for the current store, so website and store view
     * values apply (e.g. the store of the storefront page or of the REST URL's store code).
     *
     * @param string $path
     * @param int|null $storeId
     *
     * @return string
     */
    private function getStoreValue(string $path, ?int $storeId = null): string
    {
        return (string)$this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @inheritDoc
     */
    public function isDebugMode(?int $storeId = null): bool
    {
        return $this->isSetFlag(self::XML_PATH_DEBUG, $storeId);
    }

    /**
     * A null store ID reads the flag for the current store, like getStoreValue().
     *
     * @param string $path
     * @param int|null $storeId
     *
     * @return bool
     */
    private function isSetFlag(string $path, ?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag($path, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @inheritDoc
     */
    public function isEnabled(?int $storeId = null): bool
    {
        return $this->isSetFlag(self::XML_PATH_EXTENSION_ENABLE, $storeId);
    }

    /**
     * @inheritDoc
     */
    public function getApiKey(?int $storeId = null): ?string
    {
        // Without a store ID the key is read from Default Config, not the current store:
        // a login without store_id must keep using the global key.
        return $this->getStoreValue(self::XML_PATH_API_KEY, $storeId ?? Store::DEFAULT_STORE_ID);
    }

    /**
     * @inheritDoc
     */
    public function getApiVersion(): ?string
    {
        return $this->getStoreValue(self::XML_PATH_API_VERSION);
    }

    /**
     * @inheritDoc
     */
    public function getButtonLabel(): ?string
    {
        return $this->getStoreValue(self::XML_PATH_BUTTON_LABEL);
    }

    /**
     * @inheritDoc
     */
    public function getCustomCss(): ?string
    {
        return $this->getStoreValue(self::XML_PATH_CUSTOM_CSS);
    }

    /**
     * @inheritDoc
     */
    public function getShippingMethod(): ?string
    {
        return $this->getStoreValue(self::XML_PATH_SHIPPING_METHOD);
    }

    /**
     * @inheritDoc
     */
    public function useModal(?int $storeId = null): bool
    {
        return $this->isSetFlag(self::XML_PATH_USE_MODAL, $storeId);
    }

    /**
     * @inheritDoc
     */
    public function getStoreInformation(?int $storeId = null): array
    {
        return [
            'country_id' => $this->getStoreValue(self::XML_PATH_STORE_COUNTRY_ID, $storeId),
            'postcode' => $this->getStoreValue(self::XML_PATH_STORE_POSTCODE, $storeId),
        ];
    }
}
