<?php
/**
 * Plugin Name: LyteWire Payment Gateway for WooCommerce
 * Plugin URI: https://developers.lytewire.com/woocommerce
 * Description: Enterprise blockchain payment gateway with sub-3-second settlement, multi-token support, and social identity payments
 * Version: 2.0.0
 * Author: LyteWire
 * Author URI: https://lytewire.com
 * License: MIT
 * WC requires at least: 7.0
 * WC tested up to: 8.5
 * Requires PHP: 8.0
 * Text Domain: lytewire-woocommerce
 * Domain Path: /languages
 * 
 * @package LyteWire\WooCommerce
 */

namespace LyteWire\WooCommerce;

defined('ABSPATH') || exit;

// Plugin constants
define('LYTEWIRE_WC_VERSION', '2.0.0');
define('LYTEWIRE_WC_PLUGIN_FILE', __FILE__);
define('LYTEWIRE_WC_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('LYTEWIRE_WC_PLUGIN_URL', plugin_dir_url(__FILE__));

/**
 * Check if WooCommerce is active
 */
function lytewire_wc_check_dependencies() {
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', function() {
            echo '<div class="error"><p>';
            echo esc_html__('LyteWire Payment Gateway requires WooCommerce to be installed and active.', 'lytewire-woocommerce');
            echo '</p></div>';
        });
        return false;
    }
    return true;
}

/**
 * Initialize the plugin
 */
function lytewire_wc_init() {
    if (!lytewire_wc_check_dependencies()) {
        return;
    }

    // Load gateway class
    add_filter('woocommerce_payment_gateways', function($gateways) {
        $gateways[] = LyteWireGateway::class;
        return $gateways;
    });

    // Register blocks support
    add_action('woocommerce_blocks_loaded', function() {
        if (class_exists('Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType')) {
            add_action('woocommerce_blocks_payment_method_type_registration', function($registry) {
                $registry->register(new LyteWireBlocksSupport());
            });
        }
    });
}
add_action('plugins_loaded', __NAMESPACE__ . '\lytewire_wc_init');

/**
 * LyteWire Payment Gateway Class
 */
class LyteWireGateway extends \WC_Payment_Gateway {

    /** @var string */
    private $tenant_id;

    /** @var string */
    private $api_key;

    /** @var string */
    private $secret_key;

    /** @var string */
    private $environment;

    /** @var array */
    private $enabled_tokens;

    /** @var array */
    private $enabled_identifiers;

    /** @var LyteWireAPI */
    private $api;

    /**
     * Constructor
     */
    public function __construct() {
        $this->id = 'lytewire';
        $this->icon = LYTEWIRE_WC_PLUGIN_URL . 'assets/images/lytewire-logo.svg';
        $this->has_fields = true;
        $this->method_title = __('LyteWire', 'lytewire-woocommerce');
        $this->method_description = __('Accept blockchain payments with sub-3-second settlement. Supports AE Coin, FDUSD, USDT, and more.', 'lytewire-woocommerce');

        // Supported features
        $this->supports = [
            'products',
            'refunds',
            'tokenization',
            'subscriptions',
            'subscription_cancellation',
            'subscription_suspension',
            'subscription_reactivation',
            'subscription_amount_changes',
            'subscription_date_changes'
        ];

        // Load settings
        $this->init_form_fields();
        $this->init_settings();

        // Get settings
        $this->title = $this->get_option('title', __('Pay with Crypto', 'lytewire-woocommerce'));
        $this->description = $this->get_option('description', __('Pay securely with cryptocurrency. Instant settlement, low fees.', 'lytewire-woocommerce'));
        $this->tenant_id = $this->get_option('tenant_id');
        $this->api_key = $this->get_option('api_key');
        $this->secret_key = $this->get_option('secret_key');
        $this->environment = $this->get_option('environment', 'production');
        $this->enabled_tokens = $this->get_option('enabled_tokens', ['FDUSD', 'USDT']);
        $this->enabled_identifiers = $this->get_option('enabled_identifiers', ['phone', 'email']);

        // Initialize API
        if ($this->tenant_id && $this->api_key) {
            $this->api = new LyteWireAPI([
                'tenant_id' => $this->tenant_id,
                'api_key' => $this->api_key,
                'environment' => $this->environment
            ]);
        }

        // Hooks
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
        add_action('woocommerce_api_lytewire_webhook', [$this, 'handle_webhook']);
        add_action('woocommerce_thankyou_' . $this->id, [$this, 'thankyou_page']);
        add_action('wp_enqueue_scripts', [$this, 'payment_scripts']);
    }

    /**
     * Initialize form fields for settings
     */
    public function init_form_fields() {
        $this->form_fields = [
            'enabled' => [
                'title' => __('Enable/Disable', 'lytewire-woocommerce'),
                'type' => 'checkbox',
                'label' => __('Enable LyteWire Payment Gateway', 'lytewire-woocommerce'),
                'default' => 'no'
            ],
            'title' => [
                'title' => __('Title', 'lytewire-woocommerce'),
                'type' => 'text',
                'description' => __('Payment method title shown at checkout.', 'lytewire-woocommerce'),
                'default' => __('Pay with Crypto', 'lytewire-woocommerce'),
                'desc_tip' => true
            ],
            'description' => [
                'title' => __('Description', 'lytewire-woocommerce'),
                'type' => 'textarea',
                'description' => __('Payment method description shown at checkout.', 'lytewire-woocommerce'),
                'default' => __('Pay securely with cryptocurrency. Instant settlement, low fees.', 'lytewire-woocommerce'),
                'desc_tip' => true
            ],
            'api_settings' => [
                'title' => __('API Settings', 'lytewire-woocommerce'),
                'type' => 'title',
                'description' => __('Configure your LyteWire enterprise tenant credentials.', 'lytewire-woocommerce')
            ],
            'tenant_id' => [
                'title' => __('Tenant ID', 'lytewire-woocommerce'),
                'type' => 'text',
                'description' => __('Your enterprise tenant ID from the LyteWire dashboard.', 'lytewire-woocommerce'),
                'desc_tip' => true,
                'custom_attributes' => ['required' => 'required']
            ],
            'api_key' => [
                'title' => __('API Key', 'lytewire-woocommerce'),
                'type' => 'password',
                'description' => __('Your API key from the LyteWire dashboard.', 'lytewire-woocommerce'),
                'desc_tip' => true,
                'custom_attributes' => ['required' => 'required']
            ],
            'secret_key' => [
                'title' => __('Secret Key', 'lytewire-woocommerce'),
                'type' => 'password',
                'description' => __('Your secret key for webhook signature verification.', 'lytewire-woocommerce'),
                'desc_tip' => true,
                'custom_attributes' => ['required' => 'required']
            ],
            'environment' => [
                'title' => __('Environment', 'lytewire-woocommerce'),
                'type' => 'select',
                'description' => __('Select the API environment.', 'lytewire-woocommerce'),
                'default' => 'production',
                'options' => [
                    'production' => __('Production', 'lytewire-woocommerce'),
                    'sandbox' => __('Sandbox (Testing)', 'lytewire-woocommerce')
                ],
                'desc_tip' => true
            ],
            'feature_settings' => [
                'title' => __('Feature Settings', 'lytewire-woocommerce'),
                'type' => 'title',
                'description' => __('Configure enabled features based on your enterprise whitelist.', 'lytewire-woocommerce')
            ],
            'enabled_tokens' => [
                'title' => __('Enabled Payment Tokens', 'lytewire-woocommerce'),
                'type' => 'multiselect',
                'description' => __('Select which payment tokens to accept.', 'lytewire-woocommerce'),
                'options' => [
                    'AE_COIN' => 'AE Coin (0.30% fee)',
                    'FDUSD' => 'FDUSD (0.50% fee)',
                    'USDT' => 'USDT (0.50% fee)',
                    'BNB' => 'BNB (0.75% fee)',
                    'EURC' => 'EURC (0.25% fee)',
                    'EURT' => 'EURT (0.25% fee)'
                ],
                'default' => ['FDUSD', 'USDT'],
                'desc_tip' => true,
                'class' => 'wc-enhanced-select'
            ],
            'enabled_identifiers' => [
                'title' => __('Social Identity Options', 'lytewire-woocommerce'),
                'type' => 'multiselect',
                'description' => __('Enable social identity payment options for customers.', 'lytewire-woocommerce'),
                'options' => [
                    'phone' => 'Phone Number',
                    'email' => 'Email Address',
                    'twitter' => 'Twitter/X (@twitter:username)',
                    'instagram' => 'Instagram (@instagram:username)',
                    'telegram' => 'Telegram (@telegram:username)',
                    'discord' => 'Discord (@discord:username)',
                    'ens' => 'ENS Domain (name.eth)',
                    'business_alias' => 'Business Alias (business:name)'
                ],
                'default' => ['phone', 'email'],
                'desc_tip' => true,
                'class' => 'wc-enhanced-select'
            ],
            'advanced_settings' => [
                'title' => __('Advanced Settings', 'lytewire-woocommerce'),
                'type' => 'title',
                'description' => ''
            ],
            'debug_mode' => [
                'title' => __('Debug Mode', 'lytewire-woocommerce'),
                'type' => 'checkbox',
                'label' => __('Enable debug logging', 'lytewire-woocommerce'),
                'description' => __('Log payment events to WooCommerce logs.', 'lytewire-woocommerce'),
                'default' => 'no',
                'desc_tip' => true
            ],
            'webhook_url' => [
                'title' => __('Webhook URL', 'lytewire-woocommerce'),
                'type' => 'text',
                'description' => sprintf(
                    __('Add this URL to your LyteWire webhook settings: %s', 'lytewire-woocommerce'),
                    '<code>' . get_rest_url(null, 'lytewire/v1/webhook') . '</code>'
                ),
                'custom_attributes' => ['readonly' => 'readonly'],
                'default' => get_rest_url(null, 'lytewire/v1/webhook')
            ]
        ];
    }

    /**
     * Payment fields shown at checkout
     */
    public function payment_fields() {
        if ($this->description) {
            echo wpautop(wp_kses_post($this->description));
        }

        // Token selection
        echo '<div class="lytewire-payment-fields">';
        
        echo '<p class="form-row form-row-wide">';
        echo '<label for="lytewire_token">' . esc_html__('Payment Token', 'lytewire-woocommerce') . '</label>';
        echo '<select id="lytewire_token" name="lytewire_token" class="select">';
        
        $token_labels = [
            'AE_COIN' => 'AE Coin (0.30% fee)',
            'FDUSD' => 'FDUSD - USD Stablecoin (0.50% fee)',
            'USDT' => 'USDT - USD Stablecoin (0.50% fee)',
            'BNB' => 'BNB (0.75% fee)',
            'EURC' => 'EURC - EUR Stablecoin (0.25% fee)',
            'EURT' => 'EURT - EUR Stablecoin (0.25% fee)'
        ];

        foreach ($this->enabled_tokens as $token) {
            $label = $token_labels[$token] ?? $token;
            echo '<option value="' . esc_attr($token) . '">' . esc_html($label) . '</option>';
        }
        
        echo '</select>';
        echo '</p>';

        // Social identifier input
        if (!empty($this->enabled_identifiers)) {
            echo '<p class="form-row form-row-wide">';
            echo '<label for="lytewire_identifier">' . esc_html__('Pay from (optional)', 'lytewire-woocommerce') . '</label>';
            echo '<input type="text" id="lytewire_identifier" name="lytewire_identifier" class="input-text" placeholder="' . esc_attr__('Phone, email, or social handle', 'lytewire-woocommerce') . '" />';
            echo '<span class="description">' . esc_html__('Enter your LyteWire wallet identifier for automatic payment.', 'lytewire-woocommerce') . '</span>';
            echo '</p>';
            
            // Show available identifier types
            echo '<p class="lytewire-identifier-types"><small>';
            echo esc_html__('Supported formats: ', 'lytewire-woocommerce');
            $formats = [];
            foreach ($this->enabled_identifiers as $id_type) {
                switch ($id_type) {
                    case 'phone': $formats[] = '+971501234567'; break;
                    case 'email': $formats[] = 'email@domain.com'; break;
                    case 'twitter': $formats[] = '@twitter:username'; break;
                    case 'instagram': $formats[] = '@instagram:username'; break;
                    case 'telegram': $formats[] = '@telegram:username'; break;
                    case 'discord': $formats[] = '@discord:username'; break;
                    case 'ens': $formats[] = 'name.eth'; break;
                    case 'business_alias': $formats[] = 'business:name'; break;
                }
            }
            echo esc_html(implode(', ', $formats));
            echo '</small></p>';
        }

        echo '</div>';
    }

    /**
     * Validate payment fields
     */
    public function validate_fields() {
        $token = sanitize_text_field($_POST['lytewire_token'] ?? '');
        
        if (empty($token)) {
            wc_add_notice(__('Please select a payment token.', 'lytewire-woocommerce'), 'error');
            return false;
        }

        if (!in_array($token, $this->enabled_tokens)) {
            wc_add_notice(__('Invalid payment token selected.', 'lytewire-woocommerce'), 'error');
            return false;
        }

        return true;
    }

    /**
     * Process payment
     * 
     * @param int $order_id
     * @return array
     */
    public function process_payment($order_id) {
        $order = wc_get_order($order_id);
        
        if (!$order) {
            wc_add_notice(__('Order not found.', 'lytewire-woocommerce'), 'error');
            return ['result' => 'failure'];
        }

        $token = sanitize_text_field($_POST['lytewire_token'] ?? 'FDUSD');
        $identifier = sanitize_text_field($_POST['lytewire_identifier'] ?? '');

        try {
            // Create payment session
            $response = $this->api->createPaymentSession([
                'order_id' => (string) $order_id,
                'amount' => (float) $order->get_total(),
                'currency' => $order->get_currency(),
                'token' => $token,
                'customer' => [
                    'email' => $order->get_billing_email(),
                    'phone' => $order->get_billing_phone(),
                    'identifier' => $identifier
                ],
                'billing_address' => [
                    'first_name' => $order->get_billing_first_name(),
                    'last_name' => $order->get_billing_last_name(),
                    'address_1' => $order->get_billing_address_1(),
                    'address_2' => $order->get_billing_address_2(),
                    'city' => $order->get_billing_city(),
                    'state' => $order->get_billing_state(),
                    'postcode' => $order->get_billing_postcode(),
                    'country' => $order->get_billing_country()
                ],
                'line_items' => $this->get_line_items($order),
                'redirect_url' => $this->get_return_url($order),
                'cancel_url' => wc_get_checkout_url(),
                'webhook_url' => get_rest_url(null, 'lytewire/v1/webhook'),
                'metadata' => [
                    'platform' => 'woocommerce',
                    'version' => LYTEWIRE_WC_VERSION,
                    'site_url' => get_site_url()
                ]
            ]);

            if (isset($response['error'])) {
                throw new \Exception($response['error']);
            }

            // Store LyteWire payment ID
            $order->update_meta_data('_lytewire_payment_id', $response['payment_id']);
            $order->update_meta_data('_lytewire_token', $token);
            $order->add_order_note(sprintf(
                __('LyteWire payment initiated. Payment ID: %s, Token: %s', 'lytewire-woocommerce'),
                $response['payment_id'],
                $token
            ));
            $order->save();

            // Return redirect to LyteWire checkout
            return [
                'result' => 'success',
                'redirect' => $response['checkout_url']
            ];

        } catch (\Exception $e) {
            $this->log('Payment error: ' . $e->getMessage());
            wc_add_notice(
                __('Payment error: ', 'lytewire-woocommerce') . $e->getMessage(),
                'error'
            );
            return ['result' => 'failure'];
        }
    }

    /**
     * Process refund
     * 
     * @param int $order_id
     * @param float $amount
     * @param string $reason
     * @return bool|\WP_Error
     */
    public function process_refund($order_id, $amount = null, $reason = '') {
        $order = wc_get_order($order_id);
        
        if (!$order) {
            return new \WP_Error('invalid_order', __('Order not found.', 'lytewire-woocommerce'));
        }

        $payment_id = $order->get_meta('_lytewire_payment_id');
        
        if (empty($payment_id)) {
            return new \WP_Error('no_payment', __('No LyteWire payment found for this order.', 'lytewire-woocommerce'));
        }

        try {
            $response = $this->api->processRefund([
                'payment_id' => $payment_id,
                'amount' => $amount ?: $order->get_total(),
                'reason' => $reason
            ]);

            if (isset($response['error'])) {
                throw new \Exception($response['error']);
            }

            $order->add_order_note(sprintf(
                __('LyteWire refund processed. Refund ID: %s, Amount: %s', 'lytewire-woocommerce'),
                $response['refund_id'],
                wc_price($amount)
            ));

            return true;

        } catch (\Exception $e) {
            $this->log('Refund error: ' . $e->getMessage());
            return new \WP_Error('refund_failed', $e->getMessage());
        }
    }

    /**
     * Handle webhook
     */
    public function handle_webhook() {
        $payload = file_get_contents('php://input');
        $signature = $_SERVER['HTTP_X_LYTEWIRE_SIGNATURE'] ?? '';

        // Verify signature
        if (!$this->verify_webhook_signature($payload, $signature)) {
            status_header(401);
            wp_send_json_error(['message' => 'Invalid signature']);
            return;
        }

        $data = json_decode($payload, true);
        $event = $data['event'] ?? '';
        $payment_data = $data['data'] ?? [];

        $this->log('Webhook received: ' . $event);

        switch ($event) {
            case 'payment.completed':
                $this->handle_payment_completed($payment_data);
                break;
            case 'payment.failed':
                $this->handle_payment_failed($payment_data);
                break;
            case 'refund.completed':
                $this->handle_refund_completed($payment_data);
                break;
            default:
                $this->log('Unhandled webhook event: ' . $event);
        }

        wp_send_json_success(['received' => true]);
    }

    /**
     * Handle payment completed webhook
     */
    private function handle_payment_completed($data) {
        $order_id = $data['metadata']['order_id'] ?? null;
        $order = wc_get_order($order_id);

        if (!$order) {
            $this->log('Order not found for payment: ' . ($data['payment_id'] ?? 'unknown'));
            return;
        }

        $order->payment_complete($data['payment_id']);
        $order->add_order_note(sprintf(
            __('LyteWire payment completed. Transaction Hash: %s', 'lytewire-woocommerce'),
            $data['transaction_hash'] ?? 'N/A'
        ));
        
        // Store transaction details
        $order->update_meta_data('_lytewire_tx_hash', $data['transaction_hash'] ?? '');
        $order->update_meta_data('_lytewire_settlement_time', $data['settlement_time'] ?? '');
        $order->save();
    }

    /**
     * Handle payment failed webhook
     */
    private function handle_payment_failed($data) {
        $order_id = $data['metadata']['order_id'] ?? null;
        $order = wc_get_order($order_id);

        if (!$order) {
            return;
        }

        $order->update_status('failed', sprintf(
            __('LyteWire payment failed: %s', 'lytewire-woocommerce'),
            $data['error'] ?? 'Unknown error'
        ));
    }

    /**
     * Handle refund completed webhook
     */
    private function handle_refund_completed($data) {
        $order_id = $data['metadata']['order_id'] ?? null;
        $order = wc_get_order($order_id);

        if (!$order) {
            return;
        }

        $order->add_order_note(sprintf(
            __('LyteWire refund completed. Refund ID: %s', 'lytewire-woocommerce'),
            $data['refund_id'] ?? 'N/A'
        ));
    }

    /**
     * Verify webhook signature
     */
    private function verify_webhook_signature($payload, $signature) {
        $expected = 'sha256=' . hash_hmac('sha256', $payload, $this->secret_key);
        return hash_equals($expected, $signature);
    }

    /**
     * Get line items for order
     */
    private function get_line_items($order) {
        $items = [];
        
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            $items[] = [
                'name' => $item->get_name(),
                'quantity' => $item->get_quantity(),
                'price' => (float) $item->get_total(),
                'sku' => $product ? $product->get_sku() : ''
            ];
        }

        return $items;
    }

    /**
     * Thank you page content
     */
    public function thankyou_page($order_id) {
        $order = wc_get_order($order_id);
        
        if (!$order) {
            return;
        }

        $tx_hash = $order->get_meta('_lytewire_tx_hash');
        
        if ($tx_hash) {
            echo '<h2>' . esc_html__('LyteWire Payment Details', 'lytewire-woocommerce') . '</h2>';
            echo '<p>' . esc_html__('Your payment was processed on the opBNB blockchain.', 'lytewire-woocommerce') . '</p>';
            echo '<p><strong>' . esc_html__('Transaction Hash:', 'lytewire-woocommerce') . '</strong> ';
            echo '<a href="https://opbnbscan.com/tx/' . esc_attr($tx_hash) . '" target="_blank">';
            echo esc_html(substr($tx_hash, 0, 20) . '...');
            echo '</a></p>';
        }
    }

    /**
     * Enqueue payment scripts
     */
    public function payment_scripts() {
        if (!is_checkout()) {
            return;
        }

        wp_enqueue_style(
            'lytewire-checkout',
            LYTEWIRE_WC_PLUGIN_URL . 'assets/css/checkout.css',
            [],
            LYTEWIRE_WC_VERSION
        );

        wp_enqueue_script(
            'lytewire-checkout',
            LYTEWIRE_WC_PLUGIN_URL . 'assets/js/checkout.js',
            ['jquery'],
            LYTEWIRE_WC_VERSION,
            true
        );

        wp_localize_script('lytewire-checkout', 'lytewireParams', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('lytewire_nonce'),
            'enabledTokens' => $this->enabled_tokens,
            'enabledIdentifiers' => $this->enabled_identifiers
        ]);
    }

    /**
     * Log messages
     */
    private function log($message) {
        if ($this->get_option('debug_mode') === 'yes') {
            wc_get_logger()->debug($message, ['source' => 'lytewire']);
        }
    }
}

/**
 * LyteWire API Client
 */
class LyteWireAPI {
    private $tenant_id;
    private $api_key;
    private $base_url;

    public function __construct($config) {
        $this->tenant_id = $config['tenant_id'];
        $this->api_key = $config['api_key'];
        $this->base_url = $config['environment'] === 'sandbox'
            ? 'https://sandbox-api.lytewire.com'
            : 'https://api.lytewire.com';
    }

    private function request($endpoint, $method = 'GET', $data = null) {
        $url = "{$this->base_url}/api/v2/woocommerce/{$this->tenant_id}{$endpoint}";

        $args = [
            'method' => $method,
            'timeout' => 30,
            'headers' => [
                'Authorization' => 'Bearer ' . $this->api_key,
                'Content-Type' => 'application/json',
                'X-LyteWire-Version' => LYTEWIRE_WC_VERSION,
                'X-WooCommerce-Integration' => 'true'
            ]
        ];

        if ($data) {
            $args['body'] = json_encode($data);
        }

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            throw new \Exception($response->get_error_message());
        }

        return json_decode(wp_remote_retrieve_body($response), true);
    }

    public function createPaymentSession($data) {
        return $this->request('/payments/session', 'POST', $data);
    }

    public function getPaymentStatus($payment_id) {
        return $this->request("/payments/{$payment_id}");
    }

    public function processRefund($data) {
        return $this->request("/payments/{$data['payment_id']}/refund", 'POST', $data);
    }

    public function getEnabledFeatures() {
        return $this->request('/features/enabled');
    }
}

/**
 * WooCommerce Blocks Support
 */
class LyteWireBlocksSupport extends \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {
    protected $name = 'lytewire';

    public function initialize() {
        $this->settings = get_option('woocommerce_lytewire_settings', []);
    }

    public function is_active() {
        return !empty($this->settings['enabled']) && $this->settings['enabled'] === 'yes';
    }

    public function get_payment_method_script_handles() {
        wp_register_script(
            'lytewire-blocks',
            LYTEWIRE_WC_PLUGIN_URL . 'assets/js/blocks.js',
            ['wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities'],
            LYTEWIRE_WC_VERSION,
            true
        );
        return ['lytewire-blocks'];
    }

    public function get_payment_method_data() {
        return [
            'title' => $this->settings['title'] ?? __('Pay with Crypto', 'lytewire-woocommerce'),
            'description' => $this->settings['description'] ?? '',
            'supports' => ['products', 'refunds'],
            'enabledTokens' => $this->settings['enabled_tokens'] ?? ['FDUSD', 'USDT'],
            'enabledIdentifiers' => $this->settings['enabled_identifiers'] ?? ['phone', 'email']
        ];
    }
}

// Register REST API endpoints
add_action('rest_api_init', function() {
    register_rest_route('lytewire/v1', '/webhook', [
        'methods' => 'POST',
        'callback' => function($request) {
            $gateway = new LyteWireGateway();
            $gateway->handle_webhook();
        },
        'permission_callback' => '__return_true'
    ]);

    register_rest_route('lytewire/v1', '/validate-identifier', [
        'methods' => 'POST',
        'callback' => function($request) {
            $gateway = new LyteWireGateway();
            $identifier = sanitize_text_field($request->get_param('identifier'));
            
            if (empty($identifier)) {
                return new \WP_REST_Response(['valid' => false, 'error' => 'Identifier required'], 400);
            }

            // API call to validate identifier
            try {
                $result = $gateway->api->request('/identifiers/validate', 'POST', ['identifier' => $identifier]);
                return new \WP_REST_Response($result);
            } catch (\Exception $e) {
                return new \WP_REST_Response(['valid' => false, 'error' => $e->getMessage()], 400);
            }
        },
        'permission_callback' => function() {
            return is_checkout();
        }
    ]);
});
