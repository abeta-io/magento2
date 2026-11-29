<?php declare(strict_types=1);

namespace Abeta\PunchOut\Block\Cart;

use Abeta\PunchOut\Api\Config\RepositoryInterface as ConfigProvider;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

class Button extends Template
{
    /**
     * @var ConfigProvider
     */
    private $configProvider;
    /**
     * @var CheckoutSession
     */
    private $checkoutSession;
    /**
     * @var UrlInterface
     */
    private $urlBuilder;
    /**
     * @var Json
     */
    private $json;

    public function __construct(
        Context $context,
        ConfigProvider $configProvider,
        CheckoutSession $checkoutSession,
        Json $json,
        array $data = []
    ) {
        $this->configProvider = $configProvider;
        $this->checkoutSession = $checkoutSession;
        $this->json = $json;
        $this->urlBuilder = $context->getUrlBuilder();
        parent::__construct($context, $data);
    }

    /**
     * Get the label for the PunchOut button
     *
     * @return string
     */
    public function getButtonLabel(): string
    {
        return $this->configProvider->getButtonLabel() ?? 'Punch Out';
    }

    /**
     * Determine if the PunchOut button should be displayed
     *
     * @return bool
     */
    public function isNeedToShow(): bool
    {
        return $this->configProvider->isEnabled()
            && $this->checkoutSession->getAbetaSessionId();
    }

    /**
     * Check if the PunchOut button should open in a modal
     *
     * @return bool
     */
    public function useModal(): bool
    {
        return $this->configProvider->useModal();
    }

    /**
     * Retrieve any custom CSS for the PunchOut button
     *
     * @return string|null
     */
    public function getCustomCss(): ?string
    {
        return $this->configProvider->getCustomCss();
    }

    /**
     * Generate the PunchOut URL
     *
     * @return string
     */
    public function getPunchOutUrl(): string
    {
        return $this->urlBuilder->getUrl('abeta/punchOut');
    }

    /**
     * REST URL of an Abeta endpoint for the current store, e.g. /rest/{store_code}/V1/abeta/cart.
     *
     * The store code makes Magento resolve the current store (and so the website's cart and
     * configuration), also when the store is not the default one or store codes are used in URLs.
     *
     * @param string $endpoint
     * @return string
     */
    public function getRestUrl(string $endpoint): string
    {
        $store = $this->_storeManager->getStore();

        return $store->getBaseUrl(UrlInterface::URL_TYPE_WEB)
            . 'rest/' . rawurlencode((string)$store->getCode())
            . '/V1/abeta/' . ltrim($endpoint, '/');
    }

    /**
     * Widget configuration for the PunchOut modal (data-mage-init).
     *
     * @return string
     */
    public function getModalConfig(): string
    {
        return $this->json->serialize([
            'Abeta_PunchOut/js/abeta-modal' => [
                'buttonLabel' => $this->_escaper->escapeHtml($this->getButtonLabel()),
                'cartUrl' => $this->getRestUrl('cart'),
                'checkoutUrl' => $this->getRestUrl('checkout'),
            ],
        ]);
    }
}
