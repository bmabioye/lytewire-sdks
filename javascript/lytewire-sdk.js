/**
 * LyteWire Enterprise API JavaScript SDK
 * Official SDK for integrating with LyteWire's enterprise payment platform
 *
 * @version 2.0.0
 * @author LyteWire
 * @license MIT
 * 
 * Features:
 * - Sub-3-second blockchain settlement on opBNB L2
 * - Multi-token support (AE Coin, FDUSD, USDT, BNB, EURC, EURT)
 * - Social identity payments (phone, email, @twitter, @instagram, @telegram, ENS)
 * - Enterprise tenant feature whitelisting
 * - Real-time webhook notifications
 * - Business account approval workflows
 */

const LYTEWIRE_SDK_VERSION = '2.0.0';

class LyteWireError extends Error {
  constructor(message, status, code) {
    super(message);
    this.name = 'LyteWireError';
    this.status = status;
    this.code = code;
  }
}

class LyteWireAPI {
  /**
   * Initialize the LyteWire API client
   *
   * @param {Object} config - Configuration object
   * @param {string} config.tenantId - Your tenant ID
   * @param {string} config.apiKey - Your API key
   * @param {string} [config.environment='production'] - Environment ('production' or 'sandbox')
   * @param {string} [config.baseURL] - Custom base URL (optional)
   * @param {number} [config.timeout=30000] - Request timeout in milliseconds
   */
  constructor(config) {
    if (!config.tenantId || !config.apiKey) {
      throw new Error('tenantId and apiKey are required');
    }

    this.tenantId = config.tenantId;
    this.apiKey = config.apiKey;
    this.environment = config.environment || 'production';
    this.timeout = config.timeout || 30000;

    this.baseURL = config.baseURL ||
      (this.environment === 'sandbox'
        ? 'https://sandbox-api.lytewire.com'
        : 'https://api.lytewire.com');

    this.defaultHeaders = {
      'Authorization': `Bearer ${this.apiKey}`,
      'Content-Type': 'application/json',
      'User-Agent': 'LyteWire-JS-SDK/2.0.0',
      'X-LyteWire-Version': LYTEWIRE_SDK_VERSION
    };

    // Feature whitelist cache
    this._featureCache = null;
    this._featureCacheExpiry = 0;
  }

  /**
   * Make an HTTP request to the API
   *
   * @private
   * @param {string} endpoint - API endpoint (without base URL)
   * @param {Object} options - Fetch options
   * @returns {Promise<Object>} Response data
   */
  async _request(endpoint, options = {}) {
    const url = `${this.baseURL}/api/v1/enterprise/${this.tenantId}${endpoint}`;

    const config = {
      timeout: this.timeout,
      headers: { ...this.defaultHeaders, ...options.headers },
      ...options
    };

    try {
      const controller = new AbortController();
      const timeoutId = setTimeout(() => controller.abort(), this.timeout);

      const response = await fetch(url, {
        ...config,
        signal: controller.signal
      });

      clearTimeout(timeoutId);

      if (!response.ok) {
        const errorData = await response.json().catch(() => ({ message: 'Unknown error' }));
        throw new LyteWireError(
          errorData.message || `HTTP ${response.status}`,
          response.status,
          errorData.code
        );
      }

      return await response.json();
    } catch (error) {
      if (error.name === 'AbortError') {
        throw new LyteWireError('Request timeout', 408, 'TIMEOUT');
      }
      if (error instanceof LyteWireError) {
        throw error;
      }
      throw new LyteWireError(error.message, 0, 'NETWORK_ERROR');
    }
  }

  // ============================================================================
  // USERS API
  // ============================================================================

  /**
   * List users
   *
   * @param {Object} params - Query parameters
   * @param {number} [params.page=1] - Page number
   * @param {number} [params.limit=20] - Results per page
   * @param {string} [params.status] - Filter by status
   * @returns {Promise<Object>} Users list with pagination
   */
  async getUsers(params = {}) {
    const queryParams = new URLSearchParams();
    if (params.page) queryParams.append('page', params.page);
    if (params.limit) queryParams.append('limit', params.limit);
    if (params.status) queryParams.append('status', params.status);

    const query = queryParams.toString();
    return this._request(`/users${query ? `?${query}` : ''}`);
  }

  /**
   * Get a specific user
   *
   * @param {string} userId - User ID
   * @returns {Promise<Object>} User data
   */
  async getUser(userId) {
    return this._request(`/users/${userId}`);
  }

  /**
   * Create a new user
   *
   * @param {Object} userData - User data
   * @param {string} userData.email - User email
   * @param {string} userData.first_name - First name
   * @param {string} userData.last_name - Last name
   * @param {string} [userData.phone] - Phone number
   * @param {string} [userData.date_of_birth] - Date of birth (YYYY-MM-DD)
   * @returns {Promise<Object>} Created user data
   */
  async createUser(userData) {
    return this._request('/users', {
      method: 'POST',
      body: JSON.stringify(userData)
    });
  }

  /**
   * Update a user
   *
   * @param {string} userId - User ID
   * @param {Object} userData - Updated user data
   * @returns {Promise<Object>} Updated user data
   */
  async updateUser(userId, userData) {
    return this._request(`/users/${userId}`, {
      method: 'PUT',
      body: JSON.stringify(userData)
    });
  }

  /**
   * Delete a user
   *
   * @param {string} userId - User ID
   * @returns {Promise<Object>} Deletion confirmation
   */
  async deleteUser(userId) {
    return this._request(`/users/${userId}`, {
      method: 'DELETE'
    });
  }

  // ============================================================================
  // TRANSACTIONS API
  // ============================================================================

  /**
   * List transactions
   *
   * @param {Object} params - Query parameters
   * @param {number} [params.page=1] - Page number
   * @param {number} [params.limit=20] - Results per page
   * @param {string} [params.status] - Filter by status
   * @param {string} [params.date_from] - Start date (YYYY-MM-DD)
   * @param {string} [params.date_to] - End date (YYYY-MM-DD)
   * @returns {Promise<Object>} Transactions list with pagination
   */
  async getTransactions(params = {}) {
    const queryParams = new URLSearchParams();
    Object.entries(params).forEach(([key, value]) => {
      if (value !== undefined && value !== null) {
        queryParams.append(key, value);
      }
    });

    const query = queryParams.toString();
    return this._request(`/transactions${query ? `?${query}` : ''}`);
  }

  /**
   * Get a specific transaction
   *
   * @param {string} transactionId - Transaction ID
   * @returns {Promise<Object>} Transaction data
   */
  async getTransaction(transactionId) {
    return this._request(`/transactions/${transactionId}`);
  }

  /**
   * Create a transaction
   *
   * @param {Object} transactionData - Transaction data
   * @param {string} transactionData.user_id - User ID
   * @param {number} transactionData.amount - Transaction amount
   * @param {string} transactionData.currency - Currency code
   * @param {string} transactionData.type - Transaction type
   * @returns {Promise<Object>} Created transaction data
   */
  async createTransaction(transactionData) {
    return this._request('/transactions', {
      method: 'POST',
      body: JSON.stringify(transactionData)
    });
  }

  // ============================================================================
  // WALLETS API
  // ============================================================================

  /**
   * List wallets
   *
   * @param {Object} params - Query parameters
   * @param {string} [params.user_id] - Filter by user ID
   * @returns {Promise<Object>} Wallets list
   */
  async getWallets(params = {}) {
    const queryParams = new URLSearchParams();
    if (params.user_id) queryParams.append('user_id', params.user_id);

    const query = queryParams.toString();
    return this._request(`/wallets${query ? `?${query}` : ''}`);
  }

  /**
   * Get a specific wallet
   *
   * @param {string} walletId - Wallet ID
   * @returns {Promise<Object>} Wallet data
   */
  async getWallet(walletId) {
    return this._request(`/wallets/${walletId}`);
  }

  /**
   * Create a wallet
   *
   * @param {Object} walletData - Wallet data
   * @param {string} walletData.user_id - User ID
   * @param {string} walletData.currency - Currency code
   * @returns {Promise<Object>} Created wallet data
   */
  async createWallet(walletData) {
    return this._request('/wallets', {
      method: 'POST',
      body: JSON.stringify(walletData)
    });
  }

  /**
   * Get wallet balance
   *
   * @param {string} walletId - Wallet ID
   * @returns {Promise<Object>} Wallet balance data
   */
  async getWalletBalance(walletId) {
    return this._request(`/wallets/${walletId}/balance`);
  }

  // ============================================================================
  // ANALYTICS API
  // ============================================================================

  /**
   * Get analytics overview
   *
   * @param {Object} params - Query parameters
   * @param {string} [params.period='month'] - Time period
   * @returns {Promise<Object>} Analytics data
   */
  async getAnalyticsOverview(params = {}) {
    const queryParams = new URLSearchParams();
    if (params.period) queryParams.append('period', params.period);

    const query = queryParams.toString();
    return this._request(`/analytics/overview${query ? `?${query}` : ''}`);
  }

  /**
   * Get user analytics
   *
   * @param {Object} params - Query parameters
   * @param {string} [params.period='month'] - Time period
   * @returns {Promise<Object>} User analytics data
   */
  async getUserAnalytics(params = {}) {
    const queryParams = new URLSearchParams();
    if (params.period) queryParams.append('period', params.period);

    const query = queryParams.toString();
    return this._request(`/analytics/users${query ? `?${query}` : ''}`);
  }

  /**
   * Get transaction analytics
   *
   * @param {Object} params - Query parameters
   * @param {string} [params.period='month'] - Time period
   * @returns {Promise<Object>} Transaction analytics data
   */
  async getTransactionAnalytics(params = {}) {
    const queryParams = new URLSearchParams();
    if (params.period) queryParams.append('period', params.period);

    const query = queryParams.toString();
    return this._request(`/analytics/transactions${query ? `?${query}` : ''}`);
  }

  // ============================================================================
  // WEBHOOKS API
  // ============================================================================

  /**
   * List webhooks
   *
   * @returns {Promise<Array>} Webhooks list
   */
  async getWebhooks() {
    return this._request('/webhooks');
  }

  /**
   * Create a webhook
   *
   * @param {Object} webhookData - Webhook data
   * @param {string} webhookData.name - Webhook name
   * @param {string} webhookData.url - Webhook URL
   * @param {Array<string>} webhookData.events - Events to subscribe to
   * @returns {Promise<Object>} Created webhook data
   */
  async createWebhook(webhookData) {
    return this._request('/webhooks', {
      method: 'POST',
      body: JSON.stringify(webhookData)
    });
  }

  /**
   * Test a webhook
   *
   * @param {string} webhookId - Webhook ID
   * @returns {Promise<Object>} Test result
   */
  async testWebhook(webhookId) {
    return this._request(`/webhooks/${webhookId}/test`, {
      method: 'POST'
    });
  }

  // ============================================================================
  // API KEYS API
  // ============================================================================

  /**
   * List API keys
   *
   * @returns {Promise<Array>} API keys list
   */
  async getAPIKeys() {
    return this._request('/api-keys');
  }

  /**
   * Create an API key
   *
   * @param {Object} keyData - API key data
   * @param {string} keyData.name - Key name
   * @param {string} [keyData.tier='starter'] - API tier
   * @returns {Promise<Object>} Created API key data
   */
  async createAPIKey(keyData) {
    return this._request('/api-keys', {
      method: 'POST',
      body: JSON.stringify(keyData)
    });
  }

  /**
   * Regenerate an API key
   *
   * @param {string} keyId - API key ID
   * @returns {Promise<Object>} New API key data
   */
  async regenerateAPIKey(keyId) {
    return this._request(`/api-keys/${keyId}/regenerate`, {
      method: 'PATCH'
    });
  }

  /**
   * Delete an API key
   *
   * @param {string} keyId - API key ID
   * @returns {Promise<Object>} Deletion confirmation
   */
  async deleteAPIKey(keyId) {
    return this._request(`/api-keys/${keyId}`, {
      method: 'DELETE'
    });
  }

  // ============================================================================
  // FEATURE WHITELIST API
  // ============================================================================

  /**
   * Get enabled features for this tenant
   * Features are cached for 5 minutes
   *
   * @param {boolean} [forceRefresh=false] - Force refresh from server
   * @returns {Promise<Object>} Enabled features
   */
  async getEnabledFeatures(forceRefresh = false) {
    const now = Date.now();
    
    if (!forceRefresh && this._featureCache && now < this._featureCacheExpiry) {
      return this._featureCache;
    }

    const features = await this._request('/features/enabled');
    this._featureCache = features;
    this._featureCacheExpiry = now + (5 * 60 * 1000); // 5 minutes
    
    return features;
  }

  /**
   * Get available features with tier requirements
   *
   * @returns {Promise<Object>} Available features by category
   */
  async getAvailableFeatures() {
    return this._request('/features/available');
  }

  /**
   * Check if a specific feature is enabled
   *
   * @param {string} featureName - Feature name (e.g., 'social_twitter', 'merchants')
   * @returns {Promise<boolean>} Whether feature is enabled
   */
  async isFeatureEnabled(featureName) {
    const features = await this.getEnabledFeatures();
    return features[featureName] === true;
  }

  /**
   * Update enabled features (requires admin permissions)
   *
   * @param {Object} features - Features to enable/disable
   * @returns {Promise<Object>} Updated feature list
   */
  async updateFeatures(features) {
    const result = await this._request('/features/update', {
      method: 'PUT',
      body: JSON.stringify(features)
    });
    
    // Invalidate cache
    this._featureCache = null;
    
    return result;
  }

  /**
   * Get feature tier packages
   *
   * @returns {Promise<Object>} Available tier packages with pricing
   */
  async getFeatureTiers() {
    return this._request('/features/tiers');
  }

  /**
   * Apply a feature tier package
   *
   * @param {string} tierName - Tier name ('starter', 'professional', 'enterprise')
   * @returns {Promise<Object>} Applied tier details
   */
  async applyFeatureTier(tierName) {
    const result = await this._request(`/features/tiers/${tierName}/apply`, {
      method: 'POST'
    });
    
    // Invalidate cache
    this._featureCache = null;
    
    return result;
  }

  // ============================================================================
  // SOCIAL IDENTITY API
  // ============================================================================

  /**
   * Get available social identifier types for this tenant
   *
   * @returns {Promise<Object>} Available identifier types with validation rules
   */
  async getAvailableIdentifiers() {
    return this._request('/identifiers/types');
  }

  /**
   * Validate a social identifier
   *
   * @param {string} identifier - Identifier to validate (phone, email, @twitter:user, etc.)
   * @returns {Promise<Object>} Validation result with detected type and resolved wallet
   */
  async validateIdentifier(identifier) {
    return this._request('/identifiers/validate', {
      method: 'POST',
      body: JSON.stringify({ identifier })
    });
  }

  /**
   * Resolve identifier to wallet address
   *
   * @param {string} identifier - Social identifier
   * @returns {Promise<Object>} Resolved wallet address and user info
   */
  async resolveIdentifier(identifier) {
    return this._request(`/identifiers/resolve/${encodeURIComponent(identifier)}`);
  }

  /**
   * Link a social identity to user account
   *
   * @param {Object} params - Link parameters
   * @param {string} params.platform - Platform name (twitter, instagram, telegram, etc.)
   * @param {string} params.handle - Social handle
   * @param {string} [params.verificationCode] - Verification code if required
   * @returns {Promise<Object>} Link result
   */
  async linkSocialIdentity(params) {
    return this._request('/identifiers/link', {
      method: 'POST',
      body: JSON.stringify(params)
    });
  }

  /**
   * Get linked social identities for a user
   *
   * @param {string} userId - User ID
   * @returns {Promise<Object>} Linked identities
   */
  async getLinkedIdentities(userId) {
    return this._request(`/users/${userId}/identities`);
  }

  // ============================================================================
  // SOCIAL PAYMENTS API
  // ============================================================================

  /**
   * Send payment to social identifier
   *
   * @param {Object} params - Payment parameters
   * @param {string} params.recipient - Recipient identifier (phone, email, @twitter:user, etc.)
   * @param {number} params.amount - Payment amount
   * @param {string} params.token - Payment token (AE_COIN, FDUSD, USDT, etc.)
   * @param {string} [params.note] - Payment note
   * @param {Object} [params.metadata] - Additional metadata
   * @returns {Promise<Object>} Payment result
   */
  async sendSocialPayment(params) {
    // Validate identifier first
    const validation = await this.validateIdentifier(params.recipient);
    
    if (!validation.valid) {
      throw new LyteWireError(
        `Invalid identifier: ${validation.error}`,
        400,
        'INVALID_IDENTIFIER'
      );
    }

    if (!validation.enabled) {
      throw new LyteWireError(
        `Identifier type '${validation.type}' is not enabled for this tenant`,
        403,
        'IDENTIFIER_NOT_ENABLED'
      );
    }

    return this._request('/payments/social', {
      method: 'POST',
      body: JSON.stringify({
        recipient: params.recipient,
        amount: params.amount,
        token: params.token,
        note: params.note,
        metadata: params.metadata
      })
    });
  }

  /**
   * Request payment from social identifier
   *
   * @param {Object} params - Request parameters
   * @param {string} params.from - Payer identifier
   * @param {number} params.amount - Requested amount
   * @param {string} params.token - Payment token
   * @param {string} [params.note] - Request note
   * @returns {Promise<Object>} Payment request result
   */
  async requestSocialPayment(params) {
    return this._request('/payments/request', {
      method: 'POST',
      body: JSON.stringify(params)
    });
  }

  // ============================================================================
  // BUSINESS ACCOUNTS API
  // ============================================================================

  /**
   * Create a business account
   *
   * @param {Object} params - Business account parameters
   * @param {string} params.businessName - Business name
   * @param {string} [params.industry] - Industry type
   * @param {string} [params.jurisdiction] - Jurisdiction code
   * @param {number} [params.approvalThreshold] - Amount threshold for approvals
   * @param {string[]} [params.approvers] - Approver wallet addresses
   * @returns {Promise<Object>} Created business account
   */
  async createBusinessAccount(params) {
    return this._request('/business/accounts', {
      method: 'POST',
      body: JSON.stringify(params)
    });
  }

  /**
   * Get business accounts
   *
   * @returns {Promise<Object>} Business accounts list
   */
  async getBusinessAccounts() {
    return this._request('/business/accounts');
  }

  /**
   * Initiate business payment (may require approval)
   *
   * @param {Object} params - Payment parameters
   * @param {string} params.businessId - Business account ID
   * @param {string} params.recipient - Recipient identifier
   * @param {number} params.amount - Payment amount
   * @param {string} params.token - Payment token
   * @param {string} [params.note] - Payment note
   * @returns {Promise<Object>} Payment or pending approval
   */
  async initiateBusinessPayment(params) {
    return this._request('/business/payments/initiate', {
      method: 'POST',
      body: JSON.stringify(params)
    });
  }

  /**
   * Get pending approvals for business account
   *
   * @param {string} businessId - Business account ID
   * @returns {Promise<Object>} Pending approvals list
   */
  async getPendingApprovals(businessId) {
    return this._request(`/business/accounts/${businessId}/pending`);
  }

  /**
   * Approve a pending payment
   *
   * @param {string} paymentId - Pending payment ID
   * @returns {Promise<Object>} Approval result
   */
  async approvePayment(paymentId) {
    return this._request(`/business/payments/${paymentId}/approve`, {
      method: 'POST'
    });
  }

  /**
   * Reject a pending payment
   *
   * @param {string} paymentId - Pending payment ID
   * @param {string} [reason] - Rejection reason
   * @returns {Promise<Object>} Rejection result
   */
  async rejectPayment(paymentId, reason) {
    return this._request(`/business/payments/${paymentId}/reject`, {
      method: 'POST',
      body: JSON.stringify({ reason })
    });
  }

  // ============================================================================
  // CROSS-BORDER PAYMENTS API
  // ============================================================================

  /**
   * Get cross-border limits and fees
   *
   * @param {string} fromCountry - Source country code
   * @param {string} toCountry - Destination country code
   * @returns {Promise<Object>} Limits and fees for corridor
   */
  async getCrossBorderInfo(fromCountry, toCountry) {
    return this._request(`/cross-border/info?from=${fromCountry}&to=${toCountry}`);
  }

  /**
   * Initiate cross-border transfer
   *
   * @param {Object} params - Transfer parameters
   * @param {string} params.recipient - Recipient identifier
   * @param {number} params.amount - Transfer amount
   * @param {string} params.sourceCurrency - Source currency
   * @param {string} params.targetCurrency - Target currency
   * @param {string} [params.note] - Transfer note
   * @returns {Promise<Object>} Transfer result
   */
  async initiateCrossBorderTransfer(params) {
    return this._request('/cross-border/transfer', {
      method: 'POST',
      body: JSON.stringify(params)
    });
  }

  // ============================================================================
  // ADVANCED ANALYTICS API
  // ============================================================================

  /**
   * Get dashboard metrics
   *
   * @param {string} [timeRange='month'] - Time range (hour, day, week, month, quarter, year)
   * @returns {Promise<Object>} Dashboard metrics
   */
  async getDashboardMetrics(timeRange = 'month') {
    return this._request(`/analytics/dashboard?time_range=${timeRange}`);
  }

  /**
   * Get revenue metrics
   *
   * @param {string} [timeRange='month'] - Time range
   * @returns {Promise<Object>} Revenue metrics with projections
   */
  async getRevenueMetrics(timeRange = 'month') {
    return this._request(`/analytics/revenue?time_range=${timeRange}`);
  }

  /**
   * Export analytics data
   *
   * @param {Object} params - Export parameters
   * @param {string} params.format - Export format (csv, json, xlsx)
   * @param {string} params.startDate - Start date (YYYY-MM-DD)
   * @param {string} params.endDate - End date (YYYY-MM-DD)
   * @param {string[]} [params.metrics] - Metrics to include
   * @returns {Promise<Object>} Export job result with download URL
   */
  async exportAnalytics(params) {
    return this._request('/analytics/export', {
      method: 'POST',
      body: JSON.stringify(params)
    });
  }
}

// Export for different module systems
if (typeof module !== 'undefined' && module.exports) {
  // CommonJS
  module.exports = { LyteWireAPI, LyteWireError };
} else if (typeof define === 'function' && define.amd) {
  // AMD
  define([], function() {
    return { LyteWireAPI, LyteWireError };
  });
} else if (typeof window !== 'undefined') {
  // Browser global
  window.LyteWireAPI = LyteWireAPI;
  window.LyteWireError = LyteWireError;
}

// ES6 export
export { LyteWireAPI, LyteWireError };

// Default export
export default LyteWireAPI;