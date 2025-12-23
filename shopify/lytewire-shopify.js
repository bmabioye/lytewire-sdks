/**
 * LyteWire Payment Gateway for Shopify
 * Enterprise-grade blockchain payment integration for Shopify stores
 * 
 * @version 2.0.0
 * @author LyteWire
 * @license MIT
 * 
 * Features:
 * - Sub-3-second settlement
 * - Multi-token support (AE Coin, FDUSD, USDT, BNB, EURC, EURT)
 * - Social identity payments (@twitter, @instagram, phone, email)
 * - Enterprise tenant feature whitelisting
 * - Real-time webhook notifications
 * - Automatic refund processing
 */

const LYTEWIRE_VERSION = '2.0.0';

/**
 * LyteWire Shopify Payment Gateway
 */
class LyteWireShopifyGateway {
  /**
   * Initialize the LyteWire Shopify Gateway
   * 
   * @param {Object} config - Configuration object
   * @param {string} config.tenantId - Enterprise tenant ID
   * @param {string} config.apiKey - API key from LyteWire dashboard
   * @param {string} config.secretKey - Secret key for webhook verification
   * @param {string} [config.environment='production'] - 'production' or 'sandbox'
   * @param {Object} [config.features={}] - Feature whitelist configuration
   * @param {string[]} [config.enabledTokens=['FDUSD', 'USDT']] - Enabled payment tokens
   * @param {string[]} [config.enabledIdentifiers=['phone', 'email']] - Enabled social identifiers
   */
  constructor(config) {
    this.validateConfig(config);
    
    this.tenantId = config.tenantId;
    this.apiKey = config.apiKey;
    this.secretKey = config.secretKey;
    this.environment = config.environment || 'production';
    this.features = config.features || {};
    this.enabledTokens = config.enabledTokens || ['FDUSD', 'USDT'];
    this.enabledIdentifiers = config.enabledIdentifiers || ['phone', 'email'];
    
    this.baseUrl = this.environment === 'sandbox'
      ? 'https://sandbox-api.lytewire.com'
      : 'https://api.lytewire.com';
    
    this.webhookEndpoints = new Map();
  }

  /**
   * Validate configuration
   * @private
   */
  validateConfig(config) {
    const required = ['tenantId', 'apiKey', 'secretKey'];
    for (const field of required) {
      if (!config[field]) {
        throw new Error(`LyteWireShopifyGateway: ${field} is required`);
      }
    }
  }

  /**
   * Make authenticated API request
   * @private
   */
  async _request(endpoint, options = {}) {
    const url = `${this.baseUrl}/api/v2/shopify/${this.tenantId}${endpoint}`;
    
    const response = await fetch(url, {
      ...options,
      headers: {
        'Authorization': `Bearer ${this.apiKey}`,
        'Content-Type': 'application/json',
        'X-LyteWire-Version': LYTEWIRE_VERSION,
        'X-Shopify-Integration': 'true',
        ...options.headers
      }
    });

    if (!response.ok) {
      const error = await response.json().catch(() => ({ message: 'Unknown error' }));
      throw new LyteWireShopifyError(error.message, response.status, error.code);
    }

    return response.json();
  }

  // ============================================================================
  // PAYMENT METHODS
  // ============================================================================

  /**
   * Create a payment session for Shopify checkout
   * 
   * @param {Object} params - Payment parameters
   * @param {string} params.orderId - Shopify order ID
   * @param {number} params.amount - Payment amount
   * @param {string} params.currency - Currency code (AED, USD, EUR)
   * @param {string} params.customerEmail - Customer email
   * @param {string} [params.customerPhone] - Customer phone
   * @param {Object} params.billingAddress - Billing address
   * @param {Object} params.shippingAddress - Shipping address
   * @param {Object[]} params.lineItems - Order line items
   * @param {string} [params.redirectUrl] - Post-payment redirect URL
   * @param {string} [params.cancelUrl] - Payment cancellation URL
   * @returns {Promise<Object>} Payment session with checkout URL
   */
  async createPaymentSession(params) {
    return this._request('/payments/session', {
      method: 'POST',
      body: JSON.stringify({
        order_id: params.orderId,
        amount: params.amount,
        currency: params.currency,
        customer: {
          email: params.customerEmail,
          phone: params.customerPhone
        },
        billing_address: params.billingAddress,
        shipping_address: params.shippingAddress,
        line_items: params.lineItems,
        enabled_tokens: this.enabledTokens,
        enabled_identifiers: this.enabledIdentifiers,
        redirect_url: params.redirectUrl,
        cancel_url: params.cancelUrl,
        metadata: {
          platform: 'shopify',
          integration_version: LYTEWIRE_VERSION
        }
      })
    });
  }

  /**
   * Process a direct payment (for API checkout)
   * 
   * @param {Object} params - Payment parameters
   * @param {string} params.orderId - Shopify order ID
   * @param {number} params.amount - Payment amount
   * @param {string} params.currency - Currency code
   * @param {string} params.token - Payment token (AE_COIN, FDUSD, USDT, etc.)
   * @param {string} params.payerIdentifier - Payer identifier (phone, email, wallet)
   * @param {string} [params.note] - Payment note
   * @returns {Promise<Object>} Payment result
   */
  async processPayment(params) {
    // Check if token is enabled for this tenant
    if (!this.enabledTokens.includes(params.token)) {
      throw new LyteWireShopifyError(
        `Token ${params.token} is not enabled for this store`,
        403,
        'TOKEN_NOT_ENABLED'
      );
    }

    return this._request('/payments/process', {
      method: 'POST',
      body: JSON.stringify({
        order_id: params.orderId,
        amount: params.amount,
        currency: params.currency,
        token: params.token,
        payer_identifier: params.payerIdentifier,
        note: params.note,
        metadata: {
          platform: 'shopify',
          integration_version: LYTEWIRE_VERSION
        }
      })
    });
  }

  /**
   * Get payment status
   * 
   * @param {string} paymentId - LyteWire payment ID
   * @returns {Promise<Object>} Payment status
   */
  async getPaymentStatus(paymentId) {
    return this._request(`/payments/${paymentId}`);
  }

  /**
   * Process refund
   * 
   * @param {Object} params - Refund parameters
   * @param {string} params.paymentId - Original payment ID
   * @param {number} params.amount - Refund amount
   * @param {string} [params.reason] - Refund reason
   * @returns {Promise<Object>} Refund result
   */
  async processRefund(params) {
    return this._request(`/payments/${params.paymentId}/refund`, {
      method: 'POST',
      body: JSON.stringify({
        amount: params.amount,
        reason: params.reason
      })
    });
  }

  // ============================================================================
  // ENTERPRISE FEATURE MANAGEMENT
  // ============================================================================

  /**
   * Get enabled features for this tenant
   * 
   * @returns {Promise<Object>} Feature whitelist
   */
  async getEnabledFeatures() {
    return this._request('/features/enabled');
  }

  /**
   * Get available payment tokens for this tenant
   * 
   * @returns {Promise<Object>} Available tokens with fee rates
   */
  async getAvailableTokens() {
    return this._request('/features/tokens');
  }

  /**
   * Get available social identifier types
   * 
   * @returns {Promise<Object>} Available identifier types
   */
  async getAvailableIdentifiers() {
    return this._request('/features/identifiers');
  }

  /**
   * Validate customer identifier
   * 
   * @param {string} identifier - Customer identifier to validate
   * @returns {Promise<Object>} Validation result with resolved wallet
   */
  async validateIdentifier(identifier) {
    return this._request('/identifiers/validate', {
      method: 'POST',
      body: JSON.stringify({ identifier })
    });
  }

  // ============================================================================
  // WEBHOOK MANAGEMENT
  // ============================================================================

  /**
   * Register webhook handlers
   * 
   * @param {string} event - Event type
   * @param {Function} handler - Event handler function
   */
  onWebhook(event, handler) {
    this.webhookEndpoints.set(event, handler);
  }

  /**
   * Verify webhook signature
   * 
   * @param {string} payload - Raw webhook payload
   * @param {string} signature - X-LyteWire-Signature header
   * @returns {boolean} Whether signature is valid
   */
  verifyWebhookSignature(payload, signature) {
    const crypto = require('crypto');
    const expectedSignature = crypto
      .createHmac('sha256', this.secretKey)
      .update(payload)
      .digest('hex');
    
    return crypto.timingSafeEqual(
      Buffer.from(signature),
      Buffer.from(`sha256=${expectedSignature}`)
    );
  }

  /**
   * Process incoming webhook
   * 
   * @param {Object} req - HTTP request object
   * @param {Object} res - HTTP response object
   */
  async handleWebhook(req, res) {
    const signature = req.headers['x-lytewire-signature'];
    const payload = JSON.stringify(req.body);

    if (!this.verifyWebhookSignature(payload, signature)) {
      return res.status(401).json({ error: 'Invalid signature' });
    }

    const { event, data } = req.body;
    const handler = this.webhookEndpoints.get(event);

    if (handler) {
      try {
        await handler(data);
        res.status(200).json({ received: true });
      } catch (error) {
        console.error(`Webhook handler error: ${error.message}`);
        res.status(500).json({ error: 'Handler error' });
      }
    } else {
      res.status(200).json({ received: true, unhandled: true });
    }
  }

  // ============================================================================
  // SHOPIFY APP BRIDGE INTEGRATION
  // ============================================================================

  /**
   * Generate checkout script for Shopify theme
   * 
   * @param {Object} options - Script options
   * @returns {string} JavaScript snippet
   */
  generateCheckoutScript(options = {}) {
    return `
<!-- LyteWire Payment Gateway for Shopify -->
<script src="https://cdn.lytewire.com/shopify/checkout-${LYTEWIRE_VERSION}.js"></script>
<script>
  LyteWireCheckout.init({
    tenantId: '${this.tenantId}',
    environment: '${this.environment}',
    enabledTokens: ${JSON.stringify(this.enabledTokens)},
    enabledIdentifiers: ${JSON.stringify(this.enabledIdentifiers)},
    theme: ${JSON.stringify(options.theme || {})},
    locale: '${options.locale || 'en'}',
    onSuccess: function(payment) {
      console.log('Payment successful:', payment.id);
    },
    onError: function(error) {
      console.error('Payment error:', error.message);
    }
  });
</script>
    `.trim();
  }

  /**
   * Generate payment button HTML
   * 
   * @param {Object} options - Button options
   * @returns {string} HTML snippet
   */
  generatePaymentButton(options = {}) {
    const buttonStyle = options.style || 'primary';
    const buttonText = options.text || 'Pay with LyteWire';
    
    return `
<button 
  id="lytewire-payment-button"
  class="lytewire-btn lytewire-btn-${buttonStyle}"
  data-tenant="${this.tenantId}"
  data-tokens="${this.enabledTokens.join(',')}"
>
  <span class="lytewire-logo"></span>
  <span class="lytewire-text">${buttonText}</span>
</button>
    `.trim();
  }

  // ============================================================================
  // ORDER MANAGEMENT
  // ============================================================================

  /**
   * Sync order status with LyteWire
   * 
   * @param {string} shopifyOrderId - Shopify order ID
   * @returns {Promise<Object>} Synced order data
   */
  async syncOrder(shopifyOrderId) {
    return this._request(`/orders/${shopifyOrderId}/sync`, {
      method: 'POST'
    });
  }

  /**
   * Get order payment history
   * 
   * @param {string} shopifyOrderId - Shopify order ID
   * @returns {Promise<Object>} Payment history
   */
  async getOrderPayments(shopifyOrderId) {
    return this._request(`/orders/${shopifyOrderId}/payments`);
  }

  // ============================================================================
  // ANALYTICS
  // ============================================================================

  /**
   * Get payment analytics for the store
   * 
   * @param {Object} params - Query parameters
   * @param {string} [params.period='month'] - Time period
   * @param {string} [params.groupBy='day'] - Group by interval
   * @returns {Promise<Object>} Analytics data
   */
  async getAnalytics(params = {}) {
    const queryParams = new URLSearchParams(params);
    return this._request(`/analytics?${queryParams}`);
  }

  /**
   * Get settlement report
   * 
   * @param {Object} params - Query parameters
   * @param {string} params.startDate - Start date (YYYY-MM-DD)
   * @param {string} params.endDate - End date (YYYY-MM-DD)
   * @returns {Promise<Object>} Settlement report
   */
  async getSettlementReport(params) {
    const queryParams = new URLSearchParams(params);
    return this._request(`/settlements/report?${queryParams}`);
  }
}

/**
 * LyteWire Shopify Error
 */
class LyteWireShopifyError extends Error {
  constructor(message, status, code) {
    super(message);
    this.name = 'LyteWireShopifyError';
    this.status = status;
    this.code = code;
  }
}

// ============================================================================
// SHOPIFY APP EXTENSION HOOKS
// ============================================================================

/**
 * Shopify Admin API Extension
 * For managing LyteWire settings from Shopify admin
 */
class LyteWireShopifyAdmin {
  constructor(gateway) {
    this.gateway = gateway;
  }

  /**
   * Get dashboard data for Shopify admin
   * 
   * @returns {Promise<Object>} Dashboard data
   */
  async getDashboard() {
    return this.gateway._request('/admin/dashboard');
  }

  /**
   * Update store settings
   * 
   * @param {Object} settings - New settings
   * @returns {Promise<Object>} Updated settings
   */
  async updateSettings(settings) {
    return this.gateway._request('/admin/settings', {
      method: 'PUT',
      body: JSON.stringify(settings)
    });
  }

  /**
   * Get transaction logs
   * 
   * @param {Object} params - Query parameters
   * @returns {Promise<Object>} Transaction logs
   */
  async getTransactionLogs(params = {}) {
    const queryParams = new URLSearchParams(params);
    return this.gateway._request(`/admin/transactions?${queryParams}`);
  }
}

// ============================================================================
// EXPORTS
// ============================================================================

if (typeof module !== 'undefined' && module.exports) {
  module.exports = { 
    LyteWireShopifyGateway, 
    LyteWireShopifyAdmin,
    LyteWireShopifyError,
    LYTEWIRE_VERSION 
  };
} else if (typeof window !== 'undefined') {
  window.LyteWireShopifyGateway = LyteWireShopifyGateway;
  window.LyteWireShopifyAdmin = LyteWireShopifyAdmin;
  window.LyteWireShopifyError = LyteWireShopifyError;
}

export { 
  LyteWireShopifyGateway, 
  LyteWireShopifyAdmin,
  LyteWireShopifyError,
  LYTEWIRE_VERSION 
};

export default LyteWireShopifyGateway;
