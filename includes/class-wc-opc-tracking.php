<?php
if (!defined('ABSPATH')) exit;

/**
 * Classe de gestion du tracking Facebook
 * Architecture corrigée : Server-side API appelé directement pendant l'AJAX
 * Browser pixel (fbq) géré uniquement par tracking.js
 */
class WC_OPC_Tracking {

    private $logger;
    private $config = array();
    private $sent_events = array();

    public function __construct() {
        if (!class_exists('WooCommerce')) {
            return;
        }

        if (class_exists('WC_OPC_Logger')) {
            $this->logger = WC_OPC_Logger::get_instance();
        }

        if (get_option('wc_opc_enable_tracking', 'yes') !== 'yes') {
            return;
        }

        $this->load_config();
        $this->init_hooks();
        $this->restore_sent_events();
    }

    // -------------------------------------------------------------------------
    // Configuration
    // -------------------------------------------------------------------------

    private function load_config() {
        $percentage = max(1, min(100, (int) get_option('wc_opc_price_percentage', 50)));

        $this->config = array(
            'price_multiplier'  => $percentage / 100,
            'pixel_id'          => $this->get_pixel_id(),
            'access_token'      => $this->get_access_token(),
            'api_version'       => 'v21.0',
        );

        if ($this->logger) {
            $this->logger->info(
                "Tracking config — Pixel: " . ($this->config['pixel_id'] ? 'OK' : 'Manquant') .
                " | Token: "               . ($this->config['access_token'] ? 'OK' : 'Manquant') .
                " | Prix: "                . ($percentage . '%')
            );
        }
    }

    /**
     * Pixel ID : settings plugin d'abord, puis Facebook plugin en fallback
     */
    private function get_pixel_id() {
        // 1. Paramètre manuel dans les réglages du plugin (priorité absolue)
        $manual = trim(get_option('wc_opc_pixel_id', ''));
        if (!empty($manual) && preg_match('/^\d{10,20}$/', $manual)) {
            return $manual;
        }

        // 2. Plugin Facebook for WooCommerce (ancienne + nouvelle API)
        if (function_exists('facebook_for_woocommerce')) {
            try {
                $plugin = facebook_for_woocommerce();

                // Nouvelle API (3.x+)
                if (method_exists($plugin, 'get_connection_handler')) {
                    $handler = $plugin->get_connection_handler();
                    if ($handler && method_exists($handler, 'get_pixel_id')) {
                        $id = $handler->get_pixel_id();
                        if (!empty($id)) return $id;
                    }
                }

                // Ancienne API (2.x)
                if (method_exists($plugin, 'get_integration')) {
                    $integration = $plugin->get_integration();
                    if ($integration && method_exists($integration, 'get_facebook_pixel_id')) {
                        $id = $integration->get_facebook_pixel_id();
                        if (!empty($id)) return $id;
                    }
                }
            } catch (Exception $e) {
                // continuer
            }
        }

        // 3. Options WordPress directes (plusieurs noms selon la version)
        $option_keys = array(
            'wc_facebook_pixel_id',
            'facebook_for_woocommerce_pixel_id',
        );
        foreach ($option_keys as $key) {
            $val = get_option($key, '');
            if (!empty($val) && preg_match('/^\d{10,20}$/', $val)) {
                return $val;
            }
        }

        // 4. Chercher dans les options sérialisées du plugin Facebook
        foreach (array('wc_facebook_options', 'facebook_for_woocommerce') as $opt) {
            $data = get_option($opt, array());
            if (is_array($data)) {
                foreach (array('pixel_id', 'facebook_pixel_id', 'fb_pixel_id') as $k) {
                    if (!empty($data[$k]) && preg_match('/^\d{10,20}$/', $data[$k])) {
                        return $data[$k];
                    }
                }
            }
        }

        return false;
    }

    /**
     * Access Token : settings plugin d'abord, puis Facebook plugin en fallback
     */
    private function get_access_token() {
        // 1. Paramètre manuel
        $manual = trim(get_option('wc_opc_access_token', ''));
        if (!empty($manual) && strlen($manual) > 50) {
            return $manual;
        }

        // 2. Plugin Facebook for WooCommerce
        if (function_exists('facebook_for_woocommerce')) {
            try {
                $plugin = facebook_for_woocommerce();

                if (method_exists($plugin, 'get_connection_handler')) {
                    $handler = $plugin->get_connection_handler();
                    if ($handler && method_exists($handler, 'get_access_token')) {
                        $token = $handler->get_access_token();
                        if (!empty($token)) return $token;
                    }
                }

                if (method_exists($plugin, 'get_integration')) {
                    $integration = $plugin->get_integration();
                    if ($integration && method_exists($integration, 'get_access_token')) {
                        $token = $integration->get_access_token();
                        if (!empty($token)) return $token;
                    }
                }
            } catch (Exception $e) {
                // continuer
            }
        }

        // 3. Options directes
        foreach (array('wc_facebook_access_token', 'facebook_for_woocommerce_access_token') as $key) {
            $val = get_option($key, '');
            if (!empty($val) && strlen($val) > 50) return $val;
        }

        foreach (array('wc_facebook_options', 'facebook_for_woocommerce') as $opt) {
            $data = get_option($opt, array());
            if (is_array($data)) {
                foreach (array('access_token', 'facebook_access_token', 'fb_access_token') as $k) {
                    if (!empty($data[$k]) && strlen($data[$k]) > 50) {
                        return $data[$k];
                    }
                }
            }
        }

        return false;
    }

    // -------------------------------------------------------------------------
    // Hooks — uniquement les actions OPC (pas de wp_footer : ça ne fire pas en AJAX)
    // -------------------------------------------------------------------------

    private function init_hooks() {
        add_action('wc_opc_draft_order_created',  array($this, 'handle_draft_created'),   10, 2);
        add_action('wc_opc_checkout_success',     array($this, 'handle_checkout_success'), 10, 3);
    }

    // -------------------------------------------------------------------------
    // Gestionnaires d'événements
    // -------------------------------------------------------------------------

    public function handle_draft_created($draft_order_id, $product_id) {
        try {
            $event_key = 'addtocart_' . $draft_order_id . '_' . $product_id;
            if (isset($this->sent_events[$event_key])) return;
            if (!$draft_order_id || !$product_id) return;

            $order   = wc_get_order($draft_order_id);
            $product = wc_get_product($product_id);
            if (!$order || !$product) return;

            $event_id   = $this->generate_event_id('addtocart', $draft_order_id);
            $event_data = $this->prepare_event_data($order, $product, 'AddToCart', 0, $event_id);
            if (!$event_data) return;

            $this->send_server_event('AddToCart', $event_data);

            $this->sent_events[$event_key] = time();
            $this->save_sent_events();

            if ($this->logger) {
                $this->logger->info("AddToCart envoyé — valeur: {$event_data['value']}");
            }
        } catch (Exception $e) {
            if ($this->logger) $this->logger->error("handle_draft_created: " . $e->getMessage());
        }
    }

    public function handle_checkout_success($order_id, $product_id, $total_price = 0) {
        try {
            if (!$order_id || !$product_id) return;

            $order   = wc_get_order($order_id);
            $product = wc_get_product($product_id);
            if (!$order || !$product) return;

            if (!$total_price) {
                $total_price = $order->get_total();
            }

            // InitiateCheckout
            $initiate_key = 'initiate_' . $order_id . '_' . $product_id;
            if (!isset($this->sent_events[$initiate_key])) {
                $event_id   = $this->generate_event_id('initiatecheckout', $order_id);
                $event_data = $this->prepare_event_data($order, $product, 'InitiateCheckout', $total_price, $event_id);
                if ($event_data) {
                    $this->send_server_event('InitiateCheckout', $event_data);
                    $this->sent_events[$initiate_key] = time();
                    if ($this->logger) $this->logger->info("InitiateCheckout envoyé — valeur: {$event_data['value']}");
                }
            }

            // Purchase
            $purchase_key = 'purchase_' . $order_id . '_' . $product_id;
            if (!isset($this->sent_events[$purchase_key])) {
                $event_id   = $this->generate_event_id('purchase', $order_id);
                $event_data = $this->prepare_event_data($order, $product, 'Purchase', $total_price, $event_id);
                if ($event_data) {
                    $event_data['contents'] = array(
                        array('id' => 'wc_post_id_' . $product_id, 'quantity' => 1)
                    );
                    $this->send_server_event('Purchase', $event_data);
                    $this->sent_events[$purchase_key] = time();
                    if ($this->logger) $this->logger->info("Purchase envoyé — valeur: {$event_data['value']}");
                }
            }

            $this->save_sent_events();
        } catch (Exception $e) {
            if ($this->logger) $this->logger->error("handle_checkout_success: " . $e->getMessage());
        }
    }

    // -------------------------------------------------------------------------
    // Préparation des données
    // -------------------------------------------------------------------------

    private function prepare_event_data($order, $product, $event_type, $override_price = 0, $event_id = '') {
        try {
            if ($override_price > 0) {
                $total_price = floatval($override_price);
            } else {
                $total_price = floatval($order->get_total());

                if ($total_price <= 0) {
                    foreach ($order->get_items() as $item) {
                        $total_price += floatval($item->get_total());
                    }
                }
                if ($total_price <= 0) {
                    $total_price = floatval($product->get_price());
                }
            }

            if ($total_price <= 0) $total_price = 1;

            $value = round($total_price * $this->config['price_multiplier'], 2);

            $data = array(
                'event_id'         => $event_id ?: $this->generate_event_id(strtolower($event_type), $order->get_id()),
                'value'            => $value,
                'currency'         => get_woocommerce_currency(),
                'content_ids'      => array('wc_post_id_' . $product->get_id()),
                'content_type'     => 'product',
                'content_name'     => $product->get_name(),
                'content_category' => $this->get_product_categories($product),
                'event_source_url' => home_url(isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '/'),
                'action_source'    => 'website',
            );

            if (in_array($event_type, array('AddToCart', 'Purchase'), true)) {
                $data['contents'] = array(
                    array('id' => 'wc_post_id_' . $product->get_id(), 'quantity' => 1, 'item_price' => $value)
                );
            }

            return $data;
        } catch (Exception $e) {
            if ($this->logger) $this->logger->error("prepare_event_data: " . $e->getMessage());
            return null;
        }
    }

    // -------------------------------------------------------------------------
    // Envoi server-side (Conversions API)
    // -------------------------------------------------------------------------

    private function send_server_event($event_name, $event_data) {
        if (!$this->config['pixel_id'] || !$this->config['access_token']) {
            if ($this->logger) $this->logger->warning("Envoi annulé — pixel_id ou access_token manquant");
            return false;
        }

        try {
            $server_event = array(
                'event_name'       => $event_name,
                'event_time'       => time(),
                'event_id'         => $event_data['event_id'],
                'event_source_url' => $event_data['event_source_url'],
                'action_source'    => 'website',
                'user_data'        => $this->get_user_data(),
                'custom_data'      => array(
                    'value'            => $event_data['value'],
                    'currency'         => $event_data['currency'],
                    'content_ids'      => $event_data['content_ids'],
                    'content_type'     => $event_data['content_type'],
                    'content_name'     => $event_data['content_name'],
                    'content_category' => $event_data['content_category'],
                ),
            );

            if (!empty($event_data['contents'])) {
                $server_event['custom_data']['contents'] = $event_data['contents'];
            }

            $url = 'https://graph.facebook.com/' . $this->config['api_version'] . '/' . $this->config['pixel_id'] . '/events';

            $response = wp_remote_post($url, array(
                'timeout'  => 5,
                'blocking' => false,
                'headers'  => array('Content-Type' => 'application/json'),
                'body'     => wp_json_encode(array(
                    'data'          => array($server_event),
                    'access_token'  => $this->config['access_token'],
                    'partner_agent' => 'woocommerce-opc-2.0.1',
                )),
            ));

            if ($this->logger) {
                $this->logger->info("Server event {$event_name} envoyé — ID: {$event_data['event_id']}, Valeur: {$event_data['value']}");
            }

            return true;
        } catch (Exception $e) {
            if ($this->logger) $this->logger->error("send_server_event: " . $e->getMessage());
            return false;
        }
    }

    // -------------------------------------------------------------------------
    // Utilitaires
    // -------------------------------------------------------------------------

    /**
     * ID déterministe — même format que tracking.js pour la déduplication Facebook
     * Format : opc_{type}_{order_id}
     */
    private function generate_event_id($event_type, $order_id) {
        return 'opc_' . strtolower($event_type) . '_' . $order_id;
    }

    private function get_product_categories($product) {
        try {
            $terms = wp_get_post_terms($product->get_id(), 'product_cat', array('fields' => 'names'));
            if (empty($terms) || is_wp_error($terms)) return 'Tous les produits';
            return implode(', ', $terms);
        } catch (Exception $e) {
            return 'Tous les produits';
        }
    }

    private function get_user_data() {
        $data = array(
            'client_ip_address' => $this->get_client_ip(),
            'client_user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '',
        );

        if (!empty($_COOKIE['_fbp'])) $data['fbp'] = sanitize_text_field($_COOKIE['_fbp']);
        if (!empty($_COOKIE['_fbc'])) $data['fbc'] = sanitize_text_field($_COOKIE['_fbc']);

        return $data;
    }

    private function get_client_ip() {
        $keys = array('HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR');
        foreach ($keys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = trim(explode(',', $_SERVER[$key])[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
            }
        }
        return '';
    }

    private function save_sent_events() {
        if (count($this->sent_events) > 100) {
            $this->sent_events = array_slice($this->sent_events, -50, null, true);
        }
        set_transient('wc_opc_sent_events', $this->sent_events, DAY_IN_SECONDS);
    }

    private function restore_sent_events() {
        $saved = get_transient('wc_opc_sent_events');
        $this->sent_events = is_array($saved) ? $saved : array();
    }
}
