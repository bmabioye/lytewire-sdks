# Enterprise Tenant Onboarding Guide

> Complete guide for integrating LyteWire enterprise payment infrastructure

---

## 📋 Pre-Onboarding Checklist

Before beginning integration, ensure you have:

- [ ] Enterprise tenant account credentials
- [ ] API key for your environment (sandbox/production)
- [ ] HTTPS-capable webhook endpoint
- [ ] Compliance documentation reviewed
- [ ] Development environment set up

---

## 🚀 Phase 1: Initial Setup (Step 1)

### 1.1 Install SDK

Choose your preferred SDK and install:

**JavaScript/Node.js:**
```bash
npm install @lytewire/sdk
```

**Python:**
```bash
pip install lytewire-sdk
```

**PHP:**
```bash
composer require lytewire/enterprise-sdk
```

### 1.2 Initialize Client

```javascript
// JavaScript
import LyteWireAPI from '@lytewire/sdk';

const client = new LyteWireAPI({
  tenantId: process.env.LYTEWIRE_TENANT_ID,
  apiKey: process.env.LYTEWIRE_API_KEY,
  environment: 'sandbox' // Start with sandbox
});
```

```python
# Python
from lytewire_sdk import LyteWireAPI

client = LyteWireAPI(
    tenant_id=os.environ['LYTEWIRE_TENANT_ID'],
    api_key=os.environ['LYTEWIRE_API_KEY'],
    environment='sandbox'
)
```

```php
// PHP
use LyteWire\LyteWireAPI;

$client = new LyteWireAPI([
    'tenant_id' => $_ENV['LYTEWIRE_TENANT_ID'],
    'api_key' => $_ENV['LYTEWIRE_API_KEY'],
    'environment' => 'sandbox'
]);
```

### 1.3 Verify Connection

```javascript
// Test API connectivity
const user = await client.getUser('test-user-id');
console.log('API connected successfully');
```

---

## ⚙️ Phase 2: Feature Configuration (Step 1-2)

### 2.1 Review Available Features

```javascript
// Get all available features with tier requirements
const available = await client.getAvailableFeatures();
console.log(available);
```

**Response Structure:**
```json
{
  "social_identifiers": {
    "social_phone": { "tier": "starter", "description": "Phone number payments" },
    "social_email": { "tier": "starter", "description": "Email payments" },
    "social_twitter": { "tier": "professional", "description": "Twitter handle payments" },
    "social_instagram": { "tier": "professional", "description": "Instagram payments" },
    "social_telegram": { "tier": "professional", "description": "Telegram payments" },
    "social_discord": { "tier": "enterprise", "description": "Discord payments" },
    "social_ens": { "tier": "enterprise", "description": "ENS domain payments" },
    "business_alias": { "tier": "professional", "description": "Business alias payments" }
  },
  "business": {
    "merchants": { "tier": "professional", "description": "Merchant accounts" },
    "business_accounts": { "tier": "enterprise", "description": "Business multi-sig" },
    "approval_workflows": { "tier": "enterprise", "description": "Payment approvals" }
  },
  "analytics": {
    "analytics_basic": { "tier": "starter", "description": "Basic dashboard" },
    "analytics_advanced": { "tier": "professional", "description": "Advanced metrics" },
    "analytics_export": { "tier": "enterprise", "description": "Data export" }
  }
}
```

### 2.2 Choose Feature Tier

| Tier | Monthly | Features | Best For |
|------|---------|----------|----------|
| **Starter** | Free | Phone, email, basic analytics | Testing, small projects |
| **Professional** | 500 AED | + Twitter, Instagram, Telegram, merchants | Growing businesses |
| **Enterprise** | 2,000 AED | + Discord, ENS, business accounts, advanced analytics | Large enterprises |

```javascript
// Apply professional tier
await client.applyFeatureTier('professional');
```

### 2.3 Custom Feature Configuration

If you need specific features outside tier packages:

```javascript
// Enable specific features
await client.updateFeatures({
  social_phone: true,
  social_email: true,
  social_twitter: true,
  merchants: true,
  analytics_advanced: true
});

// Verify configuration
const enabled = await client.getEnabledFeatures();
console.log('Enabled features:', enabled);
```

### 2.4 Feature Validation Helper

Create a validation function for your app:

```javascript
async function requireFeature(featureName) {
  const enabled = await client.isFeatureEnabled(featureName);
  if (!enabled) {
    throw new Error(`Feature '${featureName}' is not enabled. Please upgrade your plan.`);
  }
}

// Usage
await requireFeature('social_twitter');
await client.sendSocialPayment('@twitter:user', 100, 'AE_COIN');
```

---

## 👤 Phase 3: Social Identity Setup(Step 2-3)

### 3.1 Supported Identifier Types

| Type | Feature Key | Format | Example |
|------|-------------|--------|---------|
| Phone | `social_phone` | E.164 | `+971501234567` |
| Email | `social_email` | Standard | `user@domain.com` |
| Twitter | `social_twitter` | `@twitter:handle` | `@twitter:lytewire` |
| Instagram | `social_instagram` | `@instagram:handle` | `@instagram:lytewire` |
| Telegram | `social_telegram` | `@telegram:handle` | `@telegram:lytewire` |
| Discord | `social_discord` | `@discord:user#tag` | `@discord:user#1234` |
| ENS | `social_ens` | Domain | `name.eth` |
| Business | `business_alias` | `@biz:alias` | `@biz:acme-corp` |

### 3.2 Implement Identifier Resolution

```javascript
class PaymentService {
  constructor(client) {
    this.client = client;
  }

  async resolveRecipient(identifier) {
    // Validate identifier format and availability
    const validation = await this.client.validateIdentifier(identifier);
    
    if (!validation.valid) {
      throw new Error(`Invalid identifier: ${validation.error}`);
    }
    
    if (!validation.enabled) {
      throw new Error(
        `Identifier type '${validation.type}' is not enabled. ` +
        `Enable the '${validation.required_feature}' feature.`
      );
    }
    
    return {
      type: validation.type,
      wallet: validation.wallet_address,
      user: validation.user_info
    };
  }

  async sendPayment(recipient, amount, token, note = null) {
    const resolved = await this.resolveRecipient(recipient);
    
    return await this.client.sendSocialPayment(
      recipient,
      amount,
      token,
      note
    );
  }
}
```

### 3.3 Identity Linking Flow

Allow users to link social identities:

```javascript
class IdentityLinkingService {
  constructor(client) {
    this.client = client;
  }

  // Step 1: Request verification
  async requestVerification(userId, platform, handle) {
    const result = await this.client.linkSocialIdentity(platform, handle);
    
    // Store pending verification
    await this.storePendingVerification(userId, {
      platform,
      handle,
      requestId: result.request_id,
      expiresAt: result.expires_at
    });
    
    return {
      message: result.message, // "Verification code sent via Twitter DM"
      expiresIn: result.expires_in
    };
  }

  // Step 2: Complete verification
  async completeVerification(userId, verificationCode) {
    const pending = await this.getPendingVerification(userId);
    
    if (!pending) {
      throw new Error('No pending verification found');
    }
    
    const result = await this.client.linkSocialIdentity(
      pending.platform,
      pending.handle,
      verificationCode
    );
    
    if (result.linked) {
      await this.clearPendingVerification(userId);
      return { success: true, identity: result.identity };
    }
    
    throw new Error(result.error || 'Verification failed');
  }

  // Get all linked identities for user
  async getLinkedIdentities(userId) {
    return await this.client.getLinkedIdentities(userId);
  }
}
```

---

## 🔔 Phase 4: Webhook Integration(Step 3-4)

### 4.1 Create Webhook Endpoint

```javascript
// Express.js example
import express from 'express';
import crypto from 'crypto';

const app = express();
app.use(express.json());

// Webhook signature verification
function verifySignature(payload, signature, secret) {
  const expected = crypto
    .createHmac('sha256', secret)
    .update(JSON.stringify(payload))
    .digest('hex');
  
  return crypto.timingSafeEqual(
    Buffer.from(signature),
    Buffer.from(expected)
  );
}

app.post('/webhooks/lytewire', async (req, res) => {
  const signature = req.headers['x-lytewire-signature'];
  
  // Verify signature
  if (!verifySignature(req.body, signature, process.env.WEBHOOK_SECRET)) {
    console.error('Invalid webhook signature');
    return res.status(401).json({ error: 'Invalid signature' });
  }
  
  const { event, data, timestamp, idempotency_key } = req.body;
  
  // Check idempotency to prevent duplicate processing
  if (await isProcessed(idempotency_key)) {
    return res.status(200).json({ status: 'already_processed' });
  }
  
  try {
    await processWebhookEvent(event, data);
    await markProcessed(idempotency_key);
    res.status(200).json({ status: 'processed' });
  } catch (error) {
    console.error('Webhook processing error:', error);
    res.status(500).json({ error: 'Processing failed' });
  }
});
```

### 4.2 Event Handlers

```javascript
async function processWebhookEvent(event, data) {
  switch (event) {
    case 'payment.completed':
      await handlePaymentCompleted(data);
      break;
      
    case 'payment.failed':
      await handlePaymentFailed(data);
      break;
      
    case 'approval.pending':
      await handleApprovalPending(data);
      break;
      
    case 'approval.completed':
      await handleApprovalCompleted(data);
      break;
      
    case 'identity.linked':
      await handleIdentityLinked(data);
      break;
      
    case 'refund.completed':
      await handleRefundCompleted(data);
      break;
      
    default:
      console.log(`Unhandled event type: ${event}`);
  }
}

async function handlePaymentCompleted(data) {
  const { transaction_id, amount, token, recipient, sender, timestamp } = data;
  
  // Update your order/payment status
  await updateOrderStatus(data.metadata?.order_id, 'paid');
  
  // Send confirmation to user
  await sendPaymentConfirmation(recipient, {
    amount,
    token,
    from: sender,
    txId: transaction_id
  });
}

async function handleApprovalPending(data) {
  const { payment_id, amount, token, initiator, approvers } = data;
  
  // Notify approvers
  for (const approver of approvers) {
    await sendApprovalRequest(approver, {
      paymentId: payment_id,
      amount,
      token,
      initiatedBy: initiator
    });
  }
}
```

### 4.3 Register Webhook

```javascript
// Register webhook with LyteWire
const webhook = await client.createWebhook({
  url: 'https://lytewire.com/webhooks/lytewire',
  events: [
    'payment.completed',
    'payment.failed',
    'payment.pending',
    'approval.pending',
    'approval.completed',
    'identity.linked',
    'refund.completed'
  ],
  secret: process.env.WEBHOOK_SECRET
});

console.log('Webhook created:', webhook.id);

// Test webhook
await client.testWebhook(webhook.id);
```

---

## 💼 Phase 5: Business Features(Step 4-5)

### 5.1 Business Account Setup

For enterprise tier customers with multi-signature requirements:

```javascript
// Create business account with approval workflow
const business = await client.createBusinessAccount(
  'Acme Corporation',
  'technology',        // industry
  'UAE',               // jurisdiction
  10000,               // approval threshold (amount above requires approval)
  [                    // approvers
    '0x1234...', // CFO wallet
    '0x5678...'  // CEO wallet
  ]
);

console.log('Business account:', business.id);
```

### 5.2 Payment with Approval Workflow

```javascript
class BusinessPaymentService {
  constructor(client) {
    this.client = client;
  }

  async initiatePayment(businessId, recipient, amount, token, note) {
    const result = await this.client.initiateBusinessPayment(
      businessId,
      recipient,
      amount,
      token,
      note
    );
    
    if (result.status === 'pending_approval') {
      // Payment requires approval
      return {
        status: 'pending',
        paymentId: result.payment_id,
        requiredApprovals: result.required_approvals,
        currentApprovals: result.current_approvals
      };
    }
    
    // Payment executed immediately (under threshold)
    return {
      status: 'completed',
      transactionId: result.transaction_id
    };
  }

  async approvePayment(paymentId) {
    return await this.client.approvePayment(paymentId);
  }

  async rejectPayment(paymentId, reason) {
    return await this.client.rejectPayment(paymentId, reason);
  }

  async getPendingApprovals(businessId) {
    return await this.client.getPendingApprovals(businessId);
  }
}
```

### 5.3 Spending Controls

```javascript
// Set spending limits per user/role
await client.setSpendingControls(businessId, {
  daily_limit: 50000,
  single_transaction_limit: 10000,
  approval_threshold: 5000,
  allowed_tokens: ['AE_COIN', 'FDUSD', 'USDT'],
  restricted_recipients: [] // Blocked addresses
});
```

---

## 📊 Phase 6: Analytics Integration(Step 5-6)

### 6.1 Dashboard Metrics

```javascript
// Get dashboard overview
const metrics = await client.getDashboardMetrics('month');

console.log('Dashboard:', {
  totalTransactions: metrics.total_transactions,
  totalVolume: metrics.total_volume,
  activeUsers: metrics.active_users,
  averageTransactionSize: metrics.avg_transaction_size
});
```

### 6.2 Revenue Analytics

```javascript
// Get revenue metrics with projections
const revenue = await client.getRevenueMetrics('quarter');

console.log('Revenue:', {
  current: revenue.current_period,
  previous: revenue.previous_period,
  growth: revenue.growth_percentage,
  projection: revenue.projected_next_period
});
```

### 6.3 Data Export

```javascript
// Export transaction data
const exportJob = await client.exportAnalytics(
  'csv',                    // format
  '2024-01-01',            // start date
  '2024-03-31',            // end date
  ['transactions', 'users', 'revenue'] // metrics
);

// Poll for completion
let status = await client.getExportStatus(exportJob.job_id);
while (status.status === 'processing') {
  await sleep(5000);
  status = await client.getExportStatus(exportJob.job_id);
}

// Download export
console.log('Download URL:', status.download_url);
```

---

## 🛒 Phase 7: E-Commerce Integration(Step 6-7)

### 7.1 Shopify Integration

```bash
npm install @lytewire/shopify-gateway
```

```javascript
import { LyteWireShopifyGateway } from '@lytewire/shopify-gateway';

const shopifyGateway = new LyteWireShopifyGateway({
  tenantId: process.env.LYTEWIRE_TENANT_ID,
  apiKey: process.env.LYTEWIRE_API_KEY,
  shopifyApiKey: process.env.SHOPIFY_API_KEY,
  shopifyApiSecret: process.env.SHOPIFY_API_SECRET,
  shopDomain: 'your-store.myshopify.com',
  webhookUrl: 'https://lytewire.com/webhooks/shopify-lytewire'
});

// Handle checkout
app.post('/api/shopify/checkout', async (req, res) => {
  const { orderId, amount, currency, customerEmail } = req.body;
  
  const session = await shopifyGateway.createPaymentSession({
    orderId,
    amount,
    currency,
    customerEmail,
    tokens: ['AE_COIN', 'FDUSD', 'USDT'],
    identifiers: ['phone', 'email']
  });
  
  res.json(session);
});
```

### 7.2 WooCommerce Integration

1. Install plugin via Composer or WordPress admin
2. Navigate to WooCommerce → Settings → Payments
3. Enable "LyteWire Gateway"
4. Configure:
   - Tenant ID
   - API Key
   - Enabled tokens
   - Enabled identifier types
   - Webhook URL

---

## ✅ Phase 8: Go-Live Checklist(Step 7+)

### Pre-Production Checklist

- [ ] All sandbox tests passing
- [ ] Webhook signature verification implemented
- [ ] Idempotency handling for webhooks
- [ ] Error handling for all API calls
- [ ] Rate limiting considered
- [ ] Logging and monitoring set up
- [ ] Security review completed

### Switch to Production

```javascript
// Update environment configuration
const productionClient = new LyteWireAPI({
  tenantId: process.env.LYTEWIRE_TENANT_ID,
  apiKey: process.env.LYTEWIRE_PRODUCTION_API_KEY,
  environment: 'production'
});
```

### Post-Launch Monitoring

```javascript
// Set up health checks
setInterval(async () => {
  try {
    const health = await client.healthCheck();
    if (!health.healthy) {
      alertOps('LyteWire health check failed');
    }
  } catch (error) {
    alertOps('LyteWire API unreachable');
  }
}, 60000); // Every minute
```

---

## 🆘 Support Resources

| Resource | Link |
|----------|------|
| API Documentation | https://docs.lytewire.com/api |
| SDK Reference | https://docs.lytewire.com/sdk |
| Status Page | https://status.lytewire.com |
| Enterprise Support | enterprise@lytewire.com |
| Slack Channel | #lytewire-support |

---

## 📝 Common Issues & Solutions

### Issue: Feature Not Enabled Error

**Error:** `Feature 'social_twitter' is not enabled for this tenant`

**Solution:**
```javascript
// Check and upgrade tier
const tiers = await client.getFeatureTiers();
await client.applyFeatureTier('professional');

// Or enable specific feature
await client.updateFeatures({ social_twitter: true });
```

### Issue: Identifier Validation Failed

**Error:** `Invalid identifier format`

**Solution:** Ensure correct format:
- Phone: `+971501234567` (E.164)
- Twitter: `@twitter:handle` (not `@handle`)
- ENS: `name.eth` (not `name`)

### Issue: Webhook Signature Mismatch

**Solution:**
1. Verify webhook secret matches
2. Ensure JSON payload is not modified
3. Check for encoding issues

### Issue: Rate Limit Exceeded

**Solution:**
```javascript
// Implement exponential backoff
async function withRetry(fn, maxRetries = 3) {
  for (let i = 0; i < maxRetries; i++) {
    try {
      return await fn();
    } catch (error) {
      if (error.statusCode === 429 && i < maxRetries - 1) {
        await sleep(Math.pow(2, i) * 1000);
        continue;
      }
      throw error;
    }
  }
}
```

---

*Last updated: 2024 | LyteWire Enterprise Documentation*
