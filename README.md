# LyteWire Enterprise SDK Documentation

> **Version 2.0.0** | Enterprise Payment Gateway & Financial Services Platform

LyteWire provides enterprise-grade payment infrastructure built on opBNB Layer 2 blockchain, delivering sub-3-second settlement times with institutional-grade security and compliance.

---

## 📋 Table of Contents

1. [Quick Start](#quick-start)
2. [Available SDKs](#available-sdks)
3. [Enterprise Tenant Onboarding](#enterprise-tenant-onboarding)
4. [Feature Whitelist System](#feature-whitelist-system)
5. [Social Identity Payments](#social-identity-payments)
6. [E-Commerce Integrations](#e-commerce-integrations)
7. [API Reference](#api-reference)
8. [Webhooks](#webhooks)
9. [Security Best Practices](#security-best-practices)

---

## 🚀 Quick Start

### Prerequisites

- LyteWire Enterprise tenant account
- API credentials (tenant ID + API key)
- HTTPS-capable server for webhooks

### Installation

<details>
<summary><strong>JavaScript/Node.js</strong></summary>

```bash
npm install @lytewire/sdk
```

```javascript
import LyteWireAPI from '@lytewire/sdk';

const client = new LyteWireAPI({
  tenantId: 'your-tenant-id',
  apiKey: 'your-api-key',
  environment: 'production' // or 'sandbox'
});
```
</details>

<details>
<summary><strong>Python</strong></summary>

```bash
pip install lytewire-sdk
```

```python
from lytewire_sdk import LyteWireAPI

client = LyteWireAPI(
    tenant_id='your-tenant-id',
    api_key='your-api-key',
    environment='production'  # or 'sandbox'
)
```
</details>

<details>
<summary><strong>PHP</strong></summary>

```bash
composer require lytewire/enterprise-sdk
```

```php
use LyteWire\LyteWireAPI;

$client = new LyteWireAPI([
    'tenant_id' => 'your-tenant-id',
    'api_key' => 'your-api-key',
    'environment' => 'production' // or 'sandbox'
]);
```
</details>

---

## 📦 Available SDKs

| Platform | Package | Version | Documentation |
|----------|---------|---------|---------------|
| **JavaScript/Node.js** | `@lytewire/sdk` | 2.0.0 | [View](./javascript/) |
| **Python** | `lytewire-sdk` | 2.0.0 | [View](./python/) |
| **PHP** | `lytewire/enterprise-sdk` | 2.0.0 | [View](./php/) |
| **Shopify** | `@lytewire/shopify-gateway` | 1.0.0 | [View](./shopify/) |
| **WooCommerce** | `lytewire/woocommerce-gateway` | 1.0.0 | [View](./woocommerce/) |

---

## 🏢 Enterprise Tenant Onboarding

### Step 1: Create Your Tenant Account

Contact LyteWire sales to create your enterprise tenant account. You'll receive:

- **Tenant ID**: Unique identifier for your organization
- **API Key**: Authentication credential for API access
- **Sandbox Access**: Test environment credentials

### Step 2: Configure Feature Whitelist

Each tenant can enable specific features based on their subscription tier. Configure your features through the API or dashboard:

```javascript
// Get available feature tiers
const tiers = await client.getFeatureTiers();

// Apply a tier package
await client.applyFeatureTier('professional');

// Or enable specific features
await client.updateFeatures({
  social_twitter: true,
  social_telegram: true,
  merchants: true,
  business_accounts: true
});
```

### Step 3: Set Up Webhooks

Register webhooks to receive real-time notifications:

```javascript
const webhook = await client.createWebhook({
  url: 'https://lytewire.com/webhooks/lytewire',
  events: [
    'payment.completed',
    'payment.failed',
    'approval.pending',
    'user.created'
  ],
  secret: 'your-webhook-secret'
});
```

### Step 4: Test in Sandbox

Use sandbox environment for testing before going live:

```javascript
const sandboxClient = new LyteWireAPI({
  tenantId: 'your-tenant-id',
  apiKey: 'sandbox-api-key',
  environment: 'sandbox'
});
```

### Step 5: Go Live

Once testing is complete, switch to production credentials and begin processing real transactions.

---

## ⚙️ Feature Whitelist System

The feature whitelist system allows tenants to enable/disable specific platform capabilities. This provides:

- **Cost Control**: Only pay for features you use
- **Compliance**: Restrict features based on regulatory requirements
- **Customization**: Tailor the platform to your use case

### Feature Categories

#### Social Identity Features

| Feature Key | Description | Starter | Professional | Enterprise |
|-------------|-------------|---------|--------------|------------|
| `social_phone` | Phone number payments | ✅ | ✅ | ✅ |
| `social_email` | Email address payments | ✅ | ✅ | ✅ |
| `social_twitter` | Twitter handle payments | ❌ | ✅ | ✅ |
| `social_instagram` | Instagram handle payments | ❌ | ✅ | ✅ |
| `social_telegram` | Telegram handle payments | ❌ | ✅ | ✅ |
| `social_discord` | Discord handle payments | ❌ | ❌ | ✅ |
| `social_ens` | ENS domain payments | ❌ | ❌ | ✅ |
| `business_alias` | Business alias payments | ❌ | ✅ | ✅ |

#### Business Features

| Feature Key | Description | Starter | Professional | Enterprise |
|-------------|-------------|---------|--------------|------------|
| `merchants` | Merchant accounts | ❌ | ✅ | ✅ |
| `business_accounts` | Business multi-sig | ❌ | ❌ | ✅ |
| `approval_workflows` | Payment approvals | ❌ | ❌ | ✅ |
| `spending_controls` | Spending limits | ❌ | ✅ | ✅ |

#### Analytics Features

| Feature Key | Description | Starter | Professional | Enterprise |
|-------------|-------------|---------|--------------|------------|
| `analytics_basic` | Basic dashboard | ✅ | ✅ | ✅ |
| `analytics_advanced` | Advanced metrics | ❌ | ✅ | ✅ |
| `analytics_export` | Data export | ❌ | ❌ | ✅ |
| `analytics_api` | Analytics API | ❌ | ❌ | ✅ |

### Feature Tier Pricing

| Tier | Monthly Fee | API Calls | Features |
|------|-------------|-----------|----------|
| **Starter** | Free | 10,000/month | Basic social, payments |
| **Professional** | 500 AED/month | 100,000/month | Extended social, merchants |
| **Enterprise** | 2,000 AED/month | Unlimited | All features, priority support |

### Managing Features

```javascript
// Check if feature is enabled
const twitterEnabled = await client.isFeatureEnabled('social_twitter');

// Get all enabled features
const features = await client.getEnabledFeatures();
console.log(features);
// {
//   social_phone: true,
//   social_email: true,
//   social_twitter: true,
//   merchants: true,
//   ...
// }

// Update specific features
await client.updateFeatures({
  social_instagram: true,
  social_telegram: false
});
```

---

## 👤 Social Identity Payments

Send payments to users via their social identifiers instead of wallet addresses.

### Supported Identifier Types

| Type | Format | Example | Validation |
|------|--------|---------|------------|
| **Phone** | `+[country][number]` | `+971501234567` | E.164 format |
| **Email** | `email@domain.com` | `user@company.com` | RFC 5322 |
| **Twitter** | `@twitter:username` | `@twitter:lytewire` | 4-15 alphanumeric |
| **Instagram** | `@instagram:username` | `@instagram:lytewire` | 1-30 alphanumeric |
| **Telegram** | `@telegram:username` | `@telegram:lytewire` | 5-32 alphanumeric |
| **Discord** | `@discord:user#tag` | `@discord:user#1234` | Username + discriminator |
| **ENS** | `name.eth` | `lytewire.eth` | Valid ENS domain |
| **Business Alias** | `@biz:alias` | `@biz:acme-corp` | Registered alias |

### Sending Social Payments

```javascript
// Send payment to phone number
const result = await client.sendSocialPayment(
  '+971501234567',
  100.00,
  'FDUSD',
  'Payment for services'
);

// Send payment to Twitter handle
const result = await client.sendSocialPayment(
  '@twitter:recipient',
  50.00,
  'AE_COIN'
);

// Send payment to ENS domain
const result = await client.sendSocialPayment(
  'recipient.eth',
  25.00,
  'USDT'
);
```

### Validating Identifiers

```javascript
// Validate before sending
const validation = await client.validateIdentifier('@twitter:lytewire');

if (validation.valid && validation.enabled) {
  // Identifier is valid and enabled for this tenant
  console.log('Resolved wallet:', validation.wallet_address);
} else if (!validation.enabled) {
  // Identifier type not enabled
  console.log('Enable this feature:', validation.type);
}
```

### Linking Social Identities

Users can link social identities to their accounts:

```javascript
// Request verification (sends code via platform)
const linkRequest = await client.linkSocialIdentity(
  'twitter',
  'myhandle'
);

// Complete verification with code
const linkResult = await client.linkSocialIdentity(
  'twitter',
  'myhandle',
  '123456' // verification code
);
```

---

## 🛒 E-Commerce Integrations

### Shopify Integration

Install the LyteWire Shopify app for seamless payment processing:

```bash
npm install @lytewire/shopify-gateway
```

```javascript
import { LyteWireShopifyGateway } from '@lytewire/shopify-gateway';

const gateway = new LyteWireShopifyGateway({
  tenantId: process.env.LYTEWIRE_TENANT_ID,
  apiKey: process.env.LYTEWIRE_API_KEY,
  shopifyApiKey: process.env.SHOPIFY_API_KEY,
  shopifyApiSecret: process.env.SHOPIFY_API_SECRET,
  shopDomain: 'your-store.myshopify.com'
});

// Create payment session at checkout
const session = await gateway.createPaymentSession({
  orderId: 'shopify-order-123',
  amount: 150.00,
  currency: 'AED',
  customerEmail: 'customer@example.com'
});
```

**Features:**
- Automatic currency conversion
- Social identifier checkout
- Webhook synchronization
- Refund processing
- Multi-token support

### WooCommerce Integration

Install the LyteWire WooCommerce plugin:

```bash
composer require lytewire/woocommerce-gateway
```

Or download and install via WordPress admin.

**Configuration:**
1. Go to WooCommerce → Settings → Payments
2. Enable "LyteWire Gateway"
3. Enter your tenant ID and API key
4. Configure enabled tokens and identifiers
5. Save changes

**Features:**
- Native WooCommerce checkout integration
- Token selection at checkout
- Social identifier payments
- Automatic order status updates
- WooCommerce Blocks support
- REST API endpoints

---

## 📡 API Reference

### Supported Tokens

| Token | Symbol | Network | Fee Rate |
|-------|--------|---------|----------|
| **AE Coin** | AE_COIN | opBNB | 0.30% |
| **First Digital USD** | FDUSD | opBNB | 0.50% |
| **Tether USD** | USDT | opBNB | 0.50% |
| **BNB** | BNB | opBNB | 0.75% |
| **Circle Euro** | EURC | opBNB | 0.25% |
| **Tether Euro** | EURT | opBNB | 0.25% |

### Base URLs

| Environment | URL |
|-------------|-----|
| **Production** | `https://api.lytewire.com` |
| **Sandbox** | `https://sandbox-api.lytewire.com` |

### Authentication

All API requests require authentication via Bearer token:

```
Authorization: Bearer YOUR_API_KEY
```

### Rate Limits

| Tier | Rate Limit | Burst |
|------|------------|-------|
| Starter | 100/minute | 10/second |
| Professional | 500/minute | 50/second |
| Enterprise | 2000/minute | 200/second |

### Common Endpoints

#### Users
- `GET /api/v1/enterprise/{tenant_id}/users` - List users
- `POST /api/v1/enterprise/{tenant_id}/users` - Create user
- `GET /api/v1/enterprise/{tenant_id}/users/{id}` - Get user
- `PUT /api/v1/enterprise/{tenant_id}/users/{id}` - Update user

#### Transactions
- `GET /api/v1/enterprise/{tenant_id}/transactions` - List transactions
- `POST /api/v1/enterprise/{tenant_id}/transactions` - Create transaction
- `GET /api/v1/enterprise/{tenant_id}/transactions/{id}` - Get transaction

#### Features
- `GET /api/v1/enterprise/{tenant_id}/features/enabled` - Get enabled features
- `PUT /api/v1/enterprise/{tenant_id}/features/update` - Update features
- `GET /api/v1/enterprise/{tenant_id}/features/tiers` - Get tier packages

#### Social Payments
- `POST /api/v1/enterprise/{tenant_id}/payments/social` - Send social payment
- `POST /api/v1/enterprise/{tenant_id}/identifiers/validate` - Validate identifier
- `GET /api/v1/enterprise/{tenant_id}/identifiers/resolve/{id}` - Resolve identifier

#### Business Accounts
- `POST /api/v1/enterprise/{tenant_id}/business/accounts` - Create business account
- `GET /api/v1/enterprise/{tenant_id}/business/accounts` - List business accounts
- `POST /api/v1/enterprise/{tenant_id}/business/payments/initiate` - Initiate payment
- `POST /api/v1/enterprise/{tenant_id}/business/payments/{id}/approve` - Approve payment

---

## 🔔 Webhooks

### Event Types

| Event | Description | Payload |
|-------|-------------|---------|
| `payment.completed` | Payment successfully completed | Transaction details |
| `payment.failed` | Payment failed | Error details |
| `payment.pending` | Payment pending approval | Pending payment details |
| `approval.pending` | Approval required | Approval request |
| `approval.completed` | Approval completed | Approval result |
| `user.created` | New user created | User details |
| `user.verified` | User verified | Verification details |
| `identity.linked` | Social identity linked | Identity details |
| `refund.completed` | Refund processed | Refund details |

### Webhook Signature Verification

```javascript
import crypto from 'crypto';

function verifyWebhookSignature(payload, signature, secret) {
  const expectedSignature = crypto
    .createHmac('sha256', secret)
    .update(JSON.stringify(payload))
    .digest('hex');
  
  return crypto.timingSafeEqual(
    Buffer.from(signature),
    Buffer.from(expectedSignature)
  );
}

// In your webhook handler
app.post('/webhooks/lytewire', (req, res) => {
  const signature = req.headers['x-lytewire-signature'];
  
  if (!verifyWebhookSignature(req.body, signature, WEBHOOK_SECRET)) {
    return res.status(401).send('Invalid signature');
  }
  
  // Process event
  const { event, data, timestamp } = req.body;
  
  switch (event) {
    case 'payment.completed':
      handlePaymentCompleted(data);
      break;
    case 'approval.pending':
      handleApprovalPending(data);
      break;
    // ...
  }
  
  res.status(200).send('OK');
});
```

---

## 🔒 Security Best Practices

### API Key Management

1. **Never expose API keys in client-side code**
   - Use server-side SDK only
   - Store keys in environment variables

2. **Rotate keys periodically**
   ```javascript
   const newKey = await client.regenerateApiKey(keyId);
   ```

3. **Use separate keys per environment**
   - Sandbox key for development
   - Production key for live

### Webhook Security

1. **Always verify signatures**
2. **Use HTTPS endpoints only**
3. **Implement idempotency**
4. **Set reasonable timeouts**

### Data Protection

1. **Encrypt sensitive data at rest**
2. **Use TLS 1.3 for all communications**
3. **Implement rate limiting**
4. **Log and monitor all API access**

---

## 🆘 Support

- **Documentation**: [https://docs.lytewire.com](https://docs.lytewire.com)
- **API Status**: [https://status.lytewire.com](https://status.lytewire.com)
- **Email**: enterprise@lytewire.com
- **Slack**: #lytewire-support (for enterprise customers)

---

## 📜 License

Copyright © 2024 LyteWire. All rights reserved.

The LyteWire SDKs are provided under the MIT License.
