<?php declare(strict_types=1);

namespace Abeta\PunchOut\Service\Login;

use Abeta\PunchOut\Api\Config\RepositoryInterface as ConfigProvider;
use Abeta\PunchOut\Api\Log\RepositoryInterface as LogRepository;
use Abeta\PunchOut\Api\LoginToken\RepositoryInterface as TokenRepository;
use Magento\Customer\Api\AccountManagementInterface;
use Magento\Customer\Api\CustomerRepositoryInterface as CustomerRepository;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Config\Share as ShareConfig;
use Magento\Framework\App\Area;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Math\Random;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Login API Service Class
 */
class CreateToken
{

    private const REQUIRED_FIELDS = [
        'username',
        'password',
        'session_id',
        'api_key'
    ];

    private array $loginData = [];
    private ?int $requestedStoreId = null;
    private LogRepository $logRepository;
    private ConfigProvider $configProvider;
    private Random $mathRandom;
    private TokenRepository $tokenRepository;
    private CustomerRepository $customerRepository;
    private AccountManagementInterface $accountManagement;
    private Emulation $appEmulation;
    private StoreManagerInterface $storeManager;
    private ResourceConnection $resourceConnection;
    private ShareConfig $shareConfig;

    public function __construct(
        LogRepository $logRepository,
        ConfigProvider $configProvider,
        TokenRepository $tokenRepository,
        Random $mathRandom,
        CustomerRepository $customerRepository,
        AccountManagementInterface $accountManagement,
        Emulation $appEmulation,
        StoreManagerInterface $storeManager,
        ResourceConnection $resourceConnection,
        ShareConfig $shareConfig
    ) {
        $this->logRepository = $logRepository;
        $this->configProvider = $configProvider;
        $this->tokenRepository = $tokenRepository;
        $this->mathRandom = $mathRandom;
        $this->customerRepository = $customerRepository;
        $this->accountManagement = $accountManagement;
        $this->appEmulation = $appEmulation;
        $this->storeManager = $storeManager;
        $this->resourceConnection = $resourceConnection;
        $this->shareConfig = $shareConfig;
    }

    /**
     * @throws LocalizedException
     */
    public function execute(array $postData): array
    {
        $this->validatePostData($postData);
        $customer = $this->getCustomer();

        $token = $this->createLoginToken($customer);

        return ['success' => true, 'one_time_url' => $this->buildLoginUrl($token)];
    }

    /**
     * @param $postData
     * @return void
     * @throws LocalizedException
     */
    private function validatePostData($postData): void
    {
        $this->logRepository->addDebugLog("ValidatePostData - Login", $this->maskSensitiveData($postData));

        foreach (self::REQUIRED_FIELDS as $requiredField) {
            if (empty($postData[$requiredField])) {
                throw new LocalizedException(__('%1 not set or empty', $requiredField));
            }
        }

        $this->loginData = array_map('trim', $postData);
        $this->requestedStoreId = $this->getRequestedStoreId();

        if (!$this->isValidApiKey($this->requestedStoreId)) {
            throw new LocalizedException(__('Invalid API-key'));
        }

        foreach (['empty_cart_on_login', 'logout_on_punchout'] as $key) {
            $this->loginData[$key] = !isset($this->loginData[$key]) || (bool)$this->loginData[$key];
        }

        $this->loginData['login_only'] = isset($this->loginData['login_only']) && $this->loginData['login_only'];
    }

    /**
     * Optional store_id from the request. When set, the API key is validated against that
     * store's configuration and the customer is logged in on that store. When not set,
     * the Default Config API key and the customer's own store are used.
     *
     * @return int|null
     * @throws LocalizedException
     * @throws NoSuchEntityException When the store does not exist
     */
    private function getRequestedStoreId(): ?int
    {
        $storeId = (int)($this->loginData['store_id'] ?? 0);
        if (!$storeId) {
            return null;
        }

        if (!$this->storeManager->getStore($storeId)->getIsActive()) {
            throw new LocalizedException(__('Invalid store_id'));
        }

        return $storeId;
    }

    /**
     * Compare the posted API key with the key configured for the store (or Default Config
     * when no store is given). An empty configured key never matches.
     *
     * @param int|null $storeId
     * @return bool
     */
    private function isValidApiKey(?int $storeId): bool
    {
        $configuredKey = trim((string)$this->configProvider->getApiKey($storeId));

        return $configuredKey !== '' && hash_equals($configuredKey, (string)$this->loginData['api_key']);
    }

    /**
     * Mask credentials before the post data is written to the debug log.
     * The password is fully masked; the API key keeps its last 3 characters
     * so it is still possible to see which key was used.
     *
     * @param array $postData
     * @return array
     */
    private function maskSensitiveData(array $postData): array
    {
        if (isset($postData['password'])) {
            $postData['password'] = '***';
        }

        if (isset($postData['api_key']) && is_string($postData['api_key'])) {
            $apiKey = $postData['api_key'];
            $postData['api_key'] = strlen($apiKey) > 6
                ? str_repeat('*', strlen($apiKey) - 3) . substr($apiKey, -3)
                : '***';
        }

        return $postData;
    }

    /**
     * @param CustomerInterface $customer
     * @return string
     * @throws LocalizedException
     */
    private function createLoginToken(CustomerInterface $customer): string
    {
        $loginToken = $this->tokenRepository->create();
        $loginToken->setCustomerId((int)$customer->getId())
            ->setToken($this->mathRandom->getUniqueHash('AB'))
            ->setSessionId($this->loginData['session_id'] ?? null)
            ->setStoreId((int)$this->loginData['store_id'])
            ->setReturnUrl($this->loginData['return_url'] ?? null)
            ->setRedirectUrl($this->loginData['redirect_url'] ?? null)
            ->setEmptyCartOnLogin($this->loginData['empty_cart_on_login'])
            ->setLogoutOnPunchout($this->loginData['logout_on_punchout'])
            ->setLoginOnly((bool)$this->loginData['login_only']);

        return $this->tokenRepository->save($loginToken)->getToken();
    }

    /**
     * @return CustomerInterface
     * @throws LocalizedException
     * @throws NoSuchEntityException
     */
    private function getCustomer(): CustomerInterface
    {
        $customerRow = $this->findCustomerByEmail($this->loginData['username'], $this->getRequestedWebsiteId());

        // Without a requested store the customer's own store is used, so it must be set.
        if ($customerRow === null || ($this->requestedStoreId === null && !(int)$customerRow['store_id'])) {
            throw new LocalizedException(__('No active customer found for %1', $this->loginData['username']));
        }

        $this->loginData['store_id'] = $this->requestedStoreId ?? (int)$customerRow['store_id'];

        $this->appEmulation
            ->startEnvironmentEmulation((int)$this->loginData['store_id'], Area::AREA_FRONTEND, true);

        $this->accountManagement->authenticate($this->loginData['username'], $this->loginData['password']);
        $customer = $this->customerRepository->get(
            $this->loginData['username'],
            $this->getWebsiteIdFromRow($customerRow)
        );

        $this->appEmulation->stopEnvironmentEmulation();

        return $customer;
    }

    /**
     * Website the customer must belong to: the website of the requested store, but only
     * when customer accounts are shared per website. With global account sharing a
     * customer may log in on every website.
     *
     * @return int|null
     * @throws NoSuchEntityException
     */
    private function getRequestedWebsiteId(): ?int
    {
        if ($this->requestedStoreId === null || !$this->shareConfig->isWebsiteScope()) {
            return null;
        }

        return (int)$this->storeManager->getStore($this->requestedStoreId)->getWebsiteId();
    }

    /**
     * Find an active customer by email, optionally limited to one website.
     *
     * @param string $email
     * @param int|null $websiteId
     * @return array|null Row with store_id and website_id, or null if not found
     */
    private function findCustomerByEmail(string $email, ?int $websiteId = null): ?array
    {
        $connection = $this->resourceConnection->getConnection();
        $select = $connection->select()
            ->from($this->resourceConnection->getTableName('customer_entity'), ['store_id', 'website_id'])
            ->where('email = ?', $email)
            ->where('is_active = 1')
            ->limit(1);

        if ($websiteId !== null) {
            $select->where('website_id = ?', $websiteId);
        }

        $row = $connection->fetchRow($select);

        return $row ?: null;
    }

    /**
     * Website ID of the found customer row, so the repository looks up the customer
     * on the correct website when account sharing is set per website.
     *
     * @param array $row
     * @return int|null
     */
    private function getWebsiteIdFromRow(array $row): ?int
    {
        return $row['website_id'] !== null ? (int)$row['website_id'] : null;
    }

    /**
     * @param string $token
     * @return string
     * @throws NoSuchEntityException
     */
    private function buildLoginUrl(string $token): string
    {
        return $this->storeManager->getStore((int)$this->loginData['store_id'])
            ->getUrl('abeta/login', ['token' => $token, '_current' => true]);
    }
}
