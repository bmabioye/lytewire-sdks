<?php
/**
 * LyteWire Enterprise API PHP SDK
 * Official SDK for integrating with LyteWire's enterprise payment platform
 *
 * @package    LyteWire\EnterpriseSDK
 * @version    2.0.0
 * @author     LyteWire
 * @license    MIT
 * @link       https://docs.lytewire.com/sdk/php
 *
 * Features:
 * - Sub-3-second blockchain settlement on opBNB L2
 * - Multi-token support (AE Coin, FDUSD, USDT, BNB, EURC, EURT)
 * - Social identity payments (phone, email, @twitter, @instagram, @telegram, ENS)
 * - Enterprise tenant feature whitelisting
 * - Real-time webhook notifications
 * - Business account approval workflows
 *
 * Supported Tokens & Fees:
 * - AE_COIN: 0.30% (native token)
 * - FDUSD: 0.50% (fiat-backed stablecoin)
 * - USDT: 0.50% (stablecoin)
 * - BNB: 0.75% (native BNB)
 * - EURC/EURT: 0.25% (Euro stablecoins)
 *
 * Social Identifier Types:
 * - phone, email, twitter, instagram, telegram, discord, ens, business_alias
 */

namespace LyteWire;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\ConnectException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * LyteWire API Exception
 */
class LyteWireException extends \Exception
{
    /** @var int */
    private $statusCode;

    /** @var string */
    private $errorCode;

    /**
     * @param string $message
     * @param int $statusCode
     * @param string $errorCode
     */
    public function __construct($message, $statusCode = null, $errorCode = null)
    {
        parent::__construct($message);
        $this->statusCode = $statusCode;
        $this->errorCode = $errorCode;
    }

    /**
     * @return int
     */
    public function getStatusCode()
    {
        return $this->statusCode;
    }

    /**
     * @return string
     */
    public function getErrorCode()
    {
        return $this->errorCode;
    }
}

/**
 * LyteWire Enterprise API Client
 */
class LyteWireAPI
{
    /** @var string */
    private $tenantId;

    /** @var string */
    private $apiKey;

    /** @var string */
    private $environment;

    /** @var string */
    private $baseUrl;

    /** @var Client */
    private $httpClient;

    /** @var LoggerInterface */
    private $logger;

    /** @var int */
    private $timeout;

    /** @var int */
    private $retries;

    /** @var array|null Feature cache */
    private $featureCache = null;

    /** @var int Feature cache expiry timestamp */
    private $featureCacheExpiry = 0;

    /**
     * Initialize the LyteWire API client
     *
     * @param array $config Configuration array
     * @param string $config['tenant_id'] Your tenant ID
     * @param string $config['api_key'] Your API key
     * @param string $config['environment'] Environment ('production' or 'sandbox') - defaults to 'production'
     * @param string $config['base_url'] Custom base URL (optional)
     * @param int $config['timeout'] Request timeout in seconds - defaults to 30
     * @param int $config['retries'] Number of retries for failed requests - defaults to 3
     * @param LoggerInterface $config['logger'] PSR-3 logger (optional)
     *
     * @throws \InvalidArgumentException
     */
    public function __construct(array $config)
    {
        if (empty($config['tenant_id']) || empty($config['api_key'])) {
            throw new \InvalidArgumentException('tenant_id and api_key are required');
        }

        $this->tenantId = $config['tenant_id'];
        $this->apiKey = $config['api_key'];
        $this->environment = $config['environment'] ?? 'production';
        $this->timeout = $config['timeout'] ?? 30;
        $this->retries = $config['retries'] ?? 3;
        $this->logger = $config['logger'] ?? new NullLogger();

        $this->baseUrl = $config['base_url'] ??
            ($this->environment === 'sandbox'
                ? 'https://sandbox-api.lytewire.com'
                : 'https://api.lytewire.com');

        $this->httpClient = new Client([
            'base_uri' => $this->baseUrl,
            'timeout' => $this->timeout,
            'headers' => [
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Content-Type' => 'application/json',
                'User-Agent' => 'LyteWire-PHP-SDK/2.0.0',
                'X-LyteWire-Version' => '2.0.0'
            ]
        ]);
    }

    /**
     * Make an HTTP request to the API
     *
     * @param string $method HTTP method
     * @param string $endpoint API endpoint (without base URL)
     * @param array $options Request options
     * @return array Response data
     * @throws LyteWireException
     */
    private function request($method, $endpoint, array $options = [])
    {
        $url = "/api/v1/enterprise/{$this->tenantId}{$endpoint}";

        $lastException = null;

        for ($attempt = 0; $attempt <= $this->retries; $attempt++) {
            try {
                $this->logger->debug("Making {$method} request to {$url}");

                $response = $this->httpClient->request($method, $url, $options);

                $statusCode = $response->getStatusCode();
                $body = json_decode($response->getBody()->getContents(), true);

                if ($statusCode >= 200 && $statusCode < 300) {
                    return $body;
                }

                $errorMessage = $body['message'] ?? "HTTP {$statusCode}";
                $errorCode = $body['code'] ?? null;

                throw new LyteWireException($errorMessage, $statusCode, $errorCode);

            } catch (ConnectException $e) {
                $lastException = $e;
                if ($attempt < $this->retries) {
                    $waitTime = pow(2, $attempt); // Exponential backoff
                    $this->logger->warning("Request failed (attempt " . ($attempt + 1) . "), retrying in {$waitTime}s: " . $e->getMessage());
                    sleep($waitTime);
                } else {
                    throw new LyteWireException("Request failed after " . ($this->retries + 1) . " attempts: " . $e->getMessage());
                }
            } catch (RequestException $e) {
                $lastException = $e;
                if ($attempt < $this->retries) {
                    $waitTime = pow(2, $attempt);
                    $this->logger->warning("Request failed (attempt " . ($attempt + 1) . "), retrying in {$waitTime}s: " . $e->getMessage());
                    sleep($waitTime);
                } else {
                    throw new LyteWireException("Network error: " . $e->getMessage());
                }
            }
        }

        if ($lastException) {
            throw new LyteWireException("Request failed: " . $lastException->getMessage());
        }
    }

    // ============================================================================
    // USERS API
    // ============================================================================

    /**
     * List users
     *
     * @param array $params Query parameters
     * @param int $params['page'] Page number (default: 1)
     * @param int $params['limit'] Results per page (default: 20)
     * @param string $params['status'] Filter by status
     * @return array Users list with pagination
     */
    public function getUsers(array $params = [])
    {
        $queryParams = array_filter([
            'page' => $params['page'] ?? 1,
            'limit' => $params['limit'] ?? 20,
            'status' => $params['status'] ?? null
        ]);

        return $this->request('GET', '/users', ['query' => $queryParams]);
    }

    /**
     * Get a specific user
     *
     * @param string $userId User ID
     * @return array User data
     */
    public function getUser($userId)
    {
        return $this->request('GET', "/users/{$userId}");
    }

    /**
     * Create a new user
     *
     * @param array $userData User data
     * @param string $userData['email'] User email (required)
     * @param string $userData['first_name'] First name (required)
     * @param string $userData['last_name'] Last name (required)
     * @param string $userData['phone'] Phone number (optional)
     * @param string $userData['date_of_birth'] Date of birth (YYYY-MM-DD) (optional)
     * @return array Created user data
     */
    public function createUser(array $userData)
    {
        return $this->request('POST', '/users', ['json' => $userData]);
    }

    /**
     * Update a user
     *
     * @param string $userId User ID
     * @param array $userData Updated user data
     * @return array Updated user data
     */
    public function updateUser($userId, array $userData)
    {
        return $this->request('PUT', "/users/{$userId}", ['json' => $userData]);
    }

    /**
     * Delete a user
     *
     * @param string $userId User ID
     * @return array Deletion confirmation
     */
    public function deleteUser($userId)
    {
        return $this->request('DELETE', "/users/{$userId}");
    }

    // ============================================================================
    // TRANSACTIONS API
    // ============================================================================

    /**
     * List transactions
     *
     * @param array $params Query parameters
     * @param int $params['page'] Page number (default: 1)
     * @param int $params['limit'] Results per page (default: 20)
     * @param string $params['status'] Filter by status
     * @param string $params['date_from'] Start date (YYYY-MM-DD)
     * @param string $params['date_to'] End date (YYYY-MM-DD)
     * @return array Transactions list with pagination
     */
    public function getTransactions(array $params = [])
    {
        $queryParams = array_filter([
            'page' => $params['page'] ?? 1,
            'limit' => $params['limit'] ?? 20,
            'status' => $params['status'] ?? null,
            'date_from' => $params['date_from'] ?? null,
            'date_to' => $params['date_to'] ?? null
        ]);

        return $this->request('GET', '/transactions', ['query' => $queryParams]);
    }

    /**
     * Get a specific transaction
     *
     * @param string $transactionId Transaction ID
     * @return array Transaction data
     */
    public function getTransaction($transactionId)
    {
        return $this->request('GET', "/transactions/{$transactionId}");
    }

    /**
     * Create a transaction
     *
     * @param array $transactionData Transaction data
     * @param string $transactionData['user_id'] User ID (required)
     * @param float $transactionData['amount'] Transaction amount (required)
     * @param string $transactionData['currency'] Currency code (required)
     * @param string $transactionData['type'] Transaction type (required)
     * @return array Created transaction data
     */
    public function createTransaction(array $transactionData)
    {
        return $this->request('POST', '/transactions', ['json' => $transactionData]);
    }

    // ============================================================================
    // WALLETS API
    // ============================================================================

    /**
     * List wallets
     *
     * @param array $params Query parameters
     * @param string $params['user_id'] Filter by user ID
     * @return array Wallets list
     */
    public function getWallets(array $params = [])
    {
        $queryParams = array_filter([
            'user_id' => $params['user_id'] ?? null
        ]);

        return $this->request('GET', '/wallets', ['query' => $queryParams]);
    }

    /**
     * Get a specific wallet
     *
     * @param string $walletId Wallet ID
     * @return array Wallet data
     */
    public function getWallet($walletId)
    {
        return $this->request('GET', "/wallets/{$walletId}");
    }

    /**
     * Create a wallet
     *
     * @param array $walletData Wallet data
     * @param string $walletData['user_id'] User ID (required)
     * @param string $walletData['currency'] Currency code (required)
     * @return array Created wallet data
     */
    public function createWallet(array $walletData)
    {
        return $this->request('POST', '/wallets', ['json' => $walletData]);
    }

    /**
     * Get wallet balance
     *
     * @param string $walletId Wallet ID
     * @return array Wallet balance data
     */
    public function getWalletBalance($walletId)
    {
        return $this->request('GET', "/wallets/{$walletId}/balance");
    }

    // ============================================================================
    // ANALYTICS API
    // ============================================================================

    /**
     * Get analytics overview
     *
     * @param array $params Query parameters
     * @param string $params['period'] Time period ('day', 'week', 'month', 'year') - default: 'month'
     * @return array Analytics data
     */
    public function getAnalyticsOverview(array $params = [])
    {
        $queryParams = [
            'period' => $params['period'] ?? 'month'
        ];

        return $this->request('GET', '/analytics/overview', ['query' => $queryParams]);
    }

    /**
     * Get user analytics
     *
     * @param array $params Query parameters
     * @param string $params['period'] Time period - default: 'month'
     * @return array User analytics data
     */
    public function getUserAnalytics(array $params = [])
    {
        $queryParams = [
            'period' => $params['period'] ?? 'month'
        ];

        return $this->request('GET', '/analytics/users', ['query' => $queryParams]);
    }

    /**
     * Get transaction analytics
     *
     * @param array $params Query parameters
     * @param string $params['period'] Time period - default: 'month'
     * @return array Transaction analytics data
     */
    public function getTransactionAnalytics(array $params = [])
    {
        $queryParams = [
            'period' => $params['period'] ?? 'month'
        ];

        return $this->request('GET', '/analytics/transactions', ['query' => $queryParams]);
    }

    // ============================================================================
    // WEBHOOKS API
    // ============================================================================

    /**
     * List webhooks
     *
     * @return array Webhooks list
     */
    public function getWebhooks()
    {
        return $this->request('GET', '/webhooks');
    }

    /**
     * Create a webhook
     *
     * @param array $webhookData Webhook data
     * @param string $webhookData['name'] Webhook name (required)
     * @param string $webhookData['url'] Webhook URL (required)
     * @param array $webhookData['events'] Events to subscribe to (required)
     * @return array Created webhook data
     */
    public function createWebhook(array $webhookData)
    {
        return $this->request('POST', '/webhooks', ['json' => $webhookData]);
    }

    /**
     * Test a webhook
     *
     * @param string $webhookId Webhook ID
     * @return array Test result
     */
    public function testWebhook($webhookId)
    {
        return $this->request('POST', "/webhooks/{$webhookId}/test");
    }

    // ============================================================================
    // API KEYS API
    // ============================================================================

    /**
     * List API keys
     *
     * @return array API keys list
     */
    public function getApiKeys()
    {
        return $this->request('GET', '/api-keys');
    }

    /**
     * Create an API key
     *
     * @param array $keyData API key data
     * @param string $keyData['name'] Key name (required)
     * @param string $keyData['tier'] API tier - default: 'starter'
     * @return array Created API key data
     */
    public function createApiKey(array $keyData)
    {
        return $this->request('POST', '/api-keys', ['json' => $keyData]);
    }

    /**
     * Regenerate an API key
     *
     * @param string $keyId API key ID
     * @return array New API key data
     */
    public function regenerateApiKey($keyId)
    {
        return $this->request('PATCH', "/api-keys/{$keyId}/regenerate");
    }

    /**
     * Delete an API key
     *
     * @param string $keyId API key ID
     * @return array Deletion confirmation
     */
    public function deleteApiKey($keyId)
    {
        return $this->request('DELETE', "/api-keys/{$keyId}");
    }

    // ============================================================================
    // FEATURE WHITELIST API
    // ============================================================================

    /**
     * Get enabled features for this tenant (cached for 5 minutes)
     *
     * @param bool $forceRefresh Force refresh from server
     * @return array Enabled features
     */
    public function getEnabledFeatures($forceRefresh = false)
    {
        $now = time();

        if (!$forceRefresh && $this->featureCache !== null && $now < $this->featureCacheExpiry) {
            return $this->featureCache;
        }

        $features = $this->request('GET', '/features/enabled');
        $this->featureCache = $features;
        $this->featureCacheExpiry = $now + (5 * 60); // 5 minutes

        return $features;
    }

    /**
     * Get available features with tier requirements
     *
     * @return array Available features by category
     */
    public function getAvailableFeatures()
    {
        return $this->request('GET', '/features/available');
    }

    /**
     * Check if a specific feature is enabled
     *
     * @param string $featureName Feature name (e.g., 'social_twitter', 'merchants')
     * @return bool Whether feature is enabled
     */
    public function isFeatureEnabled($featureName)
    {
        $features = $this->getEnabledFeatures();
        return isset($features[$featureName]) && $features[$featureName] === true;
    }

    /**
     * Update enabled features (requires admin permissions)
     *
     * @param array $features Features to enable/disable
     * @return array Updated feature list
     */
    public function updateFeatures(array $features)
    {
        $result = $this->request('PUT', '/features/update', ['json' => $features]);
        $this->featureCache = null; // Invalidate cache
        return $result;
    }

    /**
     * Get feature tier packages
     *
     * @return array Available tier packages with pricing
     */
    public function getFeatureTiers()
    {
        return $this->request('GET', '/features/tiers');
    }

    /**
     * Apply a feature tier package
     *
     * @param string $tierName Tier name ('starter', 'professional', 'enterprise')
     * @return array Applied tier details
     */
    public function applyFeatureTier($tierName)
    {
        $result = $this->request('POST', "/features/tiers/{$tierName}/apply");
        $this->featureCache = null; // Invalidate cache
        return $result;
    }

    // ============================================================================
    // SOCIAL IDENTITY API
    // ============================================================================

    /**
     * Get available social identifier types for this tenant
     *
     * @return array Available identifier types with validation rules
     */
    public function getAvailableIdentifiers()
    {
        return $this->request('GET', '/identifiers/types');
    }

    /**
     * Validate a social identifier
     *
     * @param string $identifier Identifier to validate (phone, email, @twitter:user, etc.)
     * @return array Validation result with detected type and resolved wallet
     */
    public function validateIdentifier($identifier)
    {
        return $this->request('POST', '/identifiers/validate', [
            'json' => ['identifier' => $identifier]
        ]);
    }

    /**
     * Resolve identifier to wallet address
     *
     * @param string $identifier Social identifier
     * @return array Resolved wallet address and user info
     */
    public function resolveIdentifier($identifier)
    {
        return $this->request('GET', '/identifiers/resolve/' . urlencode($identifier));
    }

    /**
     * Link a social identity to user account
     *
     * @param string $platform Platform name (twitter, instagram, telegram, etc.)
     * @param string $handle Social handle
     * @param string|null $verificationCode Verification code if required
     * @return array Link result
     */
    public function linkSocialIdentity($platform, $handle, $verificationCode = null)
    {
        $data = [
            'platform' => $platform,
            'handle' => $handle
        ];

        if ($verificationCode !== null) {
            $data['verification_code'] = $verificationCode;
        }

        return $this->request('POST', '/identifiers/link', ['json' => $data]);
    }

    /**
     * Get linked social identities for a user
     *
     * @param string $userId User ID
     * @return array Linked identities
     */
    public function getLinkedIdentities($userId)
    {
        return $this->request('GET', "/users/{$userId}/identities");
    }

    // ============================================================================
    // SOCIAL PAYMENTS API
    // ============================================================================

    /**
     * Send payment to social identifier
     *
     * @param string $recipient Recipient identifier (phone, email, @twitter:user, etc.)
     * @param float $amount Payment amount
     * @param string $token Payment token (AE_COIN, FDUSD, USDT, etc.)
     * @param string|null $note Payment note
     * @param array|null $metadata Additional metadata
     * @return array Payment result
     * @throws LyteWireException If identifier is invalid or not enabled
     */
    public function sendSocialPayment($recipient, $amount, $token, $note = null, array $metadata = null)
    {
        // Validate identifier first
        $validation = $this->validateIdentifier($recipient);

        if (!isset($validation['valid']) || !$validation['valid']) {
            throw new LyteWireException(
                "Invalid identifier: " . ($validation['error'] ?? 'Unknown error'),
                400,
                'INVALID_IDENTIFIER'
            );
        }

        if (!isset($validation['enabled']) || !$validation['enabled']) {
            throw new LyteWireException(
                "Identifier type '" . ($validation['type'] ?? 'unknown') . "' is not enabled for this tenant",
                403,
                'IDENTIFIER_NOT_ENABLED'
            );
        }

        $data = [
            'recipient' => $recipient,
            'amount' => $amount,
            'token' => $token
        ];

        if ($note !== null) {
            $data['note'] = $note;
        }

        if ($metadata !== null) {
            $data['metadata'] = $metadata;
        }

        return $this->request('POST', '/payments/social', ['json' => $data]);
    }

    /**
     * Request payment from social identifier
     *
     * @param string $fromIdentifier Payer identifier
     * @param float $amount Requested amount
     * @param string $token Payment token
     * @param string|null $note Request note
     * @return array Payment request result
     */
    public function requestSocialPayment($fromIdentifier, $amount, $token, $note = null)
    {
        $data = [
            'from' => $fromIdentifier,
            'amount' => $amount,
            'token' => $token
        ];

        if ($note !== null) {
            $data['note'] = $note;
        }

        return $this->request('POST', '/payments/request', ['json' => $data]);
    }

    // ============================================================================
    // BUSINESS ACCOUNTS API
    // ============================================================================

    /**
     * Create a business account
     *
     * @param string $businessName Business name
     * @param string|null $industry Industry type
     * @param string|null $jurisdiction Jurisdiction code
     * @param float|null $approvalThreshold Amount threshold for approvals
     * @param array|null $approvers Approver wallet addresses
     * @return array Created business account
     */
    public function createBusinessAccount(
        $businessName,
        $industry = null,
        $jurisdiction = null,
        $approvalThreshold = null,
        array $approvers = null
    ) {
        $data = ['business_name' => $businessName];

        if ($industry !== null) {
            $data['industry'] = $industry;
        }
        if ($jurisdiction !== null) {
            $data['jurisdiction'] = $jurisdiction;
        }
        if ($approvalThreshold !== null) {
            $data['approval_threshold'] = $approvalThreshold;
        }
        if ($approvers !== null) {
            $data['approvers'] = $approvers;
        }

        return $this->request('POST', '/business/accounts', ['json' => $data]);
    }

    /**
     * Get business accounts
     *
     * @return array Business accounts list
     */
    public function getBusinessAccounts()
    {
        return $this->request('GET', '/business/accounts');
    }

    /**
     * Initiate business payment (may require approval)
     *
     * @param string $businessId Business account ID
     * @param string $recipient Recipient identifier
     * @param float $amount Payment amount
     * @param string $token Payment token
     * @param string|null $note Payment note
     * @return array Payment or pending approval
     */
    public function initiateBusinessPayment($businessId, $recipient, $amount, $token, $note = null)
    {
        $data = [
            'business_id' => $businessId,
            'recipient' => $recipient,
            'amount' => $amount,
            'token' => $token
        ];

        if ($note !== null) {
            $data['note'] = $note;
        }

        return $this->request('POST', '/business/payments/initiate', ['json' => $data]);
    }

    /**
     * Get pending approvals for business account
     *
     * @param string $businessId Business account ID
     * @return array Pending approvals list
     */
    public function getPendingApprovals($businessId)
    {
        return $this->request('GET', "/business/accounts/{$businessId}/pending");
    }

    /**
     * Approve a pending payment
     *
     * @param string $paymentId Pending payment ID
     * @return array Approval result
     */
    public function approvePayment($paymentId)
    {
        return $this->request('POST', "/business/payments/{$paymentId}/approve");
    }

    /**
     * Reject a pending payment
     *
     * @param string $paymentId Pending payment ID
     * @param string|null $reason Rejection reason
     * @return array Rejection result
     */
    public function rejectPayment($paymentId, $reason = null)
    {
        $data = [];
        if ($reason !== null) {
            $data['reason'] = $reason;
        }

        return $this->request('POST', "/business/payments/{$paymentId}/reject", ['json' => $data]);
    }

    // ============================================================================
    // CROSS-BORDER PAYMENTS API
    // ============================================================================

    /**
     * Get cross-border limits and fees
     *
     * @param string $fromCountry Source country code
     * @param string $toCountry Destination country code
     * @return array Limits and fees for corridor
     */
    public function getCrossBorderInfo($fromCountry, $toCountry)
    {
        return $this->request('GET', "/cross-border/info?from={$fromCountry}&to={$toCountry}");
    }

    /**
     * Initiate cross-border transfer
     *
     * @param string $recipient Recipient identifier
     * @param float $amount Transfer amount
     * @param string $sourceCurrency Source currency
     * @param string $targetCurrency Target currency
     * @param string|null $note Transfer note
     * @return array Transfer result
     */
    public function initiateCrossBorderTransfer($recipient, $amount, $sourceCurrency, $targetCurrency, $note = null)
    {
        $data = [
            'recipient' => $recipient,
            'amount' => $amount,
            'source_currency' => $sourceCurrency,
            'target_currency' => $targetCurrency
        ];

        if ($note !== null) {
            $data['note'] = $note;
        }

        return $this->request('POST', '/cross-border/transfer', ['json' => $data]);
    }

    // ============================================================================
    // ADVANCED ANALYTICS API
    // ============================================================================

    /**
     * Get dashboard metrics
     *
     * @param string $timeRange Time range (hour, day, week, month, quarter, year)
     * @return array Dashboard metrics
     */
    public function getDashboardMetrics($timeRange = 'month')
    {
        return $this->request('GET', "/analytics/dashboard?time_range={$timeRange}");
    }

    /**
     * Get revenue metrics
     *
     * @param string $timeRange Time range
     * @return array Revenue metrics with projections
     */
    public function getRevenueMetrics($timeRange = 'month')
    {
        return $this->request('GET', "/analytics/revenue?time_range={$timeRange}");
    }

    /**
     * Export analytics data
     *
     * @param string $format Export format (csv, json, xlsx)
     * @param string $startDate Start date (YYYY-MM-DD)
     * @param string $endDate End date (YYYY-MM-DD)
     * @param array|null $metrics Metrics to include
     * @return array Export job result with download URL
     */
    public function exportAnalytics($format, $startDate, $endDate, array $metrics = null)
    {
        $data = [
            'format' => $format,
            'start_date' => $startDate,
            'end_date' => $endDate
        ];

        if ($metrics !== null) {
            $data['metrics'] = $metrics;
        }

        return $this->request('POST', '/analytics/export', ['json' => $data]);
    }
}