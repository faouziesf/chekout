<?php
/**
 * Gestionnaire des commandes draft SIMPLIFIÉ ET FONCTIONNEL
 */
class WC_OPC_Draft_Manager {

    private $draft_expiration = 86400; // 24 heures
    private $session;
    private $logger;

    public function __construct() {
        $this->session = new WC_OPC_Session();
        $this->logger = WC_OPC_Logger::get_instance();
        
        $this->load_config();
        $this->init_hooks();
    }

    private function load_config() {
        $this->draft_expiration = (int) get_option('wc_opc_draft_expiration', 86400);
    }

    private function init_hooks() {
        add_action('wp_ajax_wc_opc_create_draft_order', array($this, 'ajax_create_draft_order'));
        add_action('wp_ajax_nopriv_wc_opc_create_draft_order', array($this, 'ajax_create_draft_order'));
        
        add_action('wp_ajax_wc_opc_update_draft_order', array($this, 'ajax_update_draft_order'));
        add_action('wp_ajax_nopriv_wc_opc_update_draft_order', array($this, 'ajax_update_draft_order'));
        
        add_action('wp_ajax_wc_opc_verify_draft_order', array($this, 'ajax_verify_draft_order'));
        add_action('wp_ajax_nopriv_wc_opc_verify_draft_order', array($this, 'ajax_verify_draft_order'));
    }

    /**
     * AJAX - Créer une commande draft SIMPLIFIÉ
     */
    public function ajax_create_draft_order() {
        try {
            // Vérification nonce simplifiée
            
            
            // Récupération des données
            $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
            $customer_phone = isset($_POST['customer_phone']) ? sanitize_text_field($_POST['customer_phone']) : '';
            $quantity = isset($_POST['quantity']) ? absint($_POST['quantity']) : 1;
            $bundle_option = isset($_POST['bundle_option']) ? sanitize_text_field($_POST['bundle_option']) : '';
            
            // Validations de base
            if (!$product_id) {
                wp_send_json_error(array(
                    'message' => 'Produit manquant',
                    'code' => 'missing_product'
                ));
                return;
            }
            
            $product = wc_get_product($product_id);
            if (!$product) {
                wp_send_json_error(array(
                    'message' => 'Produit invalide',
                    'code' => 'invalid_product'
                ));
                return;
            }
            
            if (empty($customer_phone)) {
                wp_send_json_error(array(
                    'message' => 'Téléphone manquant',
                    'code' => 'missing_phone'
                ));
                return;
            }
            
            // Validation du téléphone
            $validator = new WC_OPC_Validation();
            if (!$validator->is_valid_phone($customer_phone)) {
                wp_send_json_error(array(
                    'message' => 'Téléphone invalide',
                    'code' => 'invalid_phone'
                ));
                return;
            }
            
            $session_id = $this->session->get_session_id();
            $client_ip = $this->get_client_ip();
            
            $this->logger->info("Création draft - Session: {$session_id}, Produit: {$product_id}");
            
            // Vérifier s'il existe déjà une draft
            $existing_draft_id = $this->find_existing_draft($product_id, $session_id, $client_ip);
            
            if ($existing_draft_id) {
                $this->logger->info("Draft existante trouvée: {$existing_draft_id}");
                
                $order = wc_get_order($existing_draft_id);
                if ($order && $order->get_meta('_wc_opc_draft_order') === 'yes') {
                    // Mettre à jour le téléphone
                    $order->set_billing_phone($customer_phone);
                    $order->update_meta_data('_wc_opc_expiration', time() + $this->draft_expiration);
                    $order->save();
                    
                    wp_send_json_success(array(
                        'draft_order_id' => $existing_draft_id,
                        'message' => 'Draft existante mise à jour',
                        'product_id' => $product_id,
                        'is_new' => false
                    ));
                    return;
                }
            }
            
            // Créer une nouvelle draft
            $draft_order_id = $this->create_draft_order($product, $customer_phone, $quantity, $bundle_option, $session_id, $client_ip);
            
            if (!$draft_order_id) {
                throw new Exception('Échec de la création de la draft');
            }
            
            $this->logger->info("Draft créée avec succès: {$draft_order_id}");
            
            // Déclencher l'événement pour le tracking
            do_action('wc_opc_draft_order_created', $draft_order_id, $product_id);
            
            wp_send_json_success(array(
                'draft_order_id' => $draft_order_id,
                'message' => 'Draft créée avec succès',
                'product_id' => $product_id,
                'is_new' => true
            ));
            
        } catch (Exception $e) {
            $this->logger->error("Erreur création draft: " . $e->getMessage());
            
            wp_send_json_error(array(
                'message' => 'Erreur de création: ' . $e->getMessage(),
                'code' => 'creation_error'
            ));
        }
    }

    /**
     * AJAX - Mettre à jour une commande draft
     */
    public function ajax_update_draft_order() {
        try {
            
            $draft_order_id = isset($_POST['draft_order_id']) ? absint($_POST['draft_order_id']) : 0;
            $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
            $field_changed = isset($_POST['field_changed']) ? sanitize_text_field($_POST['field_changed']) : '';
            
            if (!$draft_order_id || !$product_id) {
                wp_send_json_error(array(
                    'message' => 'Données manquantes',
                    'code' => 'missing_data'
                ));
                return;
            }
            
            $order = wc_get_order($draft_order_id);
            if (!$order || $order->get_meta('_wc_opc_draft_order') !== 'yes') {
                wp_send_json_error(array(
                    'message' => 'Draft invalide',
                    'code' => 'invalid_draft'
                ));
                return;
            }
            
            // Si c'est juste une vérification
            if ($field_changed === 'verify') {
                wp_send_json_success(array(
                    'message' => 'Draft valide',
                    'draft_order_id' => $draft_order_id,
                    'product_id' => $product_id
                ));
                return;
            }
            
            // Mettre à jour les champs
            $this->update_draft_order($order, $_POST);
            
            wp_send_json_success(array(
                'draft_order_id' => $draft_order_id,
                'message' => 'Draft mise à jour',
                'field_updated' => $field_changed,
                'product_id' => $product_id
            ));
            
        } catch (Exception $e) {
            $this->logger->error("Erreur mise à jour draft AJAX: " . $e->getMessage());
            
            wp_send_json_error(array(
                'message' => 'Erreur de mise à jour: ' . $e->getMessage(),
                'code' => 'update_error'
            ));
        }
    }

    /**
     * AJAX - Vérifier une commande draft
     */
    public function ajax_verify_draft_order() {
        try {
            
            $draft_order_id = isset($_POST['draft_order_id']) ? absint($_POST['draft_order_id']) : 0;
            $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
            
            if (!$draft_order_id || !$product_id) {
                wp_send_json_error(array(
                    'message' => 'Données manquantes',
                    'code' => 'missing_data'
                ));
                return;
            }
            
            $order = wc_get_order($draft_order_id);
            if (!$order || $order->get_meta('_wc_opc_draft_order') !== 'yes') {
                wp_send_json_error(array(
                    'message' => 'Draft invalide',
                    'code' => 'invalid_draft'
                ));
                return;
            }
            
            if ($this->is_draft_expired($order)) {
                wp_send_json_error(array(
                    'message' => 'Draft expirée',
                    'code' => 'expired_draft'
                ));
                return;
            }
            
            wp_send_json_success(array(
                'message' => 'Draft valide',
                'draft_order_id' => $draft_order_id,
                'product_id' => $product_id
            ));
            
        } catch (Exception $e) {
            $this->logger->error("Erreur vérification draft: " . $e->getMessage());
            
            wp_send_json_error(array(
                'message' => 'Erreur de vérification: ' . $e->getMessage(),
                'code' => 'verify_error'
            ));
        }
    }

    /**
     * Créer une commande draft
     */
    private function create_draft_order($product, $customer_phone, $quantity, $bundle_option, $session_id, $client_ip) {
        try {
            $order = wc_create_order(array(
                'status' => 'draft',
                'customer_id' => 0
            ));
            
            if (!$order || !$order->get_id()) {
                throw new Exception('Échec de la création de la commande draft');
            }
            
            $order->set_billing_phone($customer_phone);
            $order->set_billing_email('');
            
            if ($bundle_option) {
                $this->add_bundle_to_order($order, $product, $bundle_option);
            } else {
                $order->add_product($product, max(1, $quantity));
            }
            
            $order->add_meta_data('_wc_opc_draft_order', 'yes');
            $order->add_meta_data('_wc_opc_product_id', $product->get_id());
            $order->add_meta_data('_wc_opc_session_id', $session_id);
            $order->add_meta_data('_wc_opc_client_ip', $client_ip);
            $order->add_meta_data('_wc_opc_creation_time', time());
            $order->add_meta_data('_wc_opc_expiration', time() + $this->draft_expiration);
            
            $order->calculate_totals();
            $order->save();
            
            return $order->get_id();
            
        } catch (Exception $e) {
            $this->logger->error("Erreur création draft order: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Rechercher une draft existante
     */
    private function find_existing_draft($product_id, $session_id, $client_ip) {
        global $wpdb;
        
        try {
            // Recherche par session ID
            $query = $wpdb->prepare(
                "SELECT p.ID FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} pm1 ON p.ID = pm1.post_id AND pm1.meta_key = '_wc_opc_session_id' AND pm1.meta_value = %s
                INNER JOIN {$wpdb->postmeta} pm2 ON p.ID = pm2.post_id AND pm2.meta_key = '_wc_opc_product_id' AND pm2.meta_value = %d
                INNER JOIN {$wpdb->postmeta} pm3 ON p.ID = pm3.post_id AND pm3.meta_key = '_wc_opc_draft_order' AND pm3.meta_value = 'yes'
                WHERE p.post_type = 'shop_order' 
                AND p.post_status = 'draft'
                AND p.post_date > DATE_SUB(NOW(), INTERVAL 2 HOUR)
                ORDER BY p.ID DESC LIMIT 1",
                $session_id,
                $product_id
            );
            
            $draft_id = $wpdb->get_var($query);
            
            if ($draft_id) {
                $order = wc_get_order($draft_id);
                if ($order && !$this->is_draft_expired($order)) {
                    return $draft_id;
                }
            }
            
            return false;
            
        } catch (Exception $e) {
            $this->logger->error("Erreur recherche draft: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Mettre à jour une draft
     */
    private function update_draft_order($order, $post_data) {
        try {
            // Mettre à jour les informations client
            if (isset($post_data['customer_name']) && !empty($post_data['customer_name'])) {
                $order->set_billing_first_name(sanitize_text_field($post_data['customer_name']));
            }
            
            if (isset($post_data['customer_phone']) && !empty($post_data['customer_phone'])) {
                $clean_phone = sanitize_text_field($post_data['customer_phone']);
                $order->set_billing_phone($clean_phone);
            }
            
            if (isset($post_data['customer_address']) && !empty($post_data['customer_address'])) {
                $order->set_billing_address_1(sanitize_textarea_field($post_data['customer_address']));
            }
            
            // AJOUTER : Mettre à jour la taille si fournie
            if (isset($post_data['product_size']) && !empty($post_data['product_size'])) {
                $product_size = sanitize_text_field($post_data['product_size']);
                $order->update_meta_data('_wc_opc_product_size', $product_size);
            }
            
            // Mettre à jour la couleur si fournie
            if (isset($post_data['product_color']) && !empty($post_data['product_color'])) {
                $product_color = sanitize_text_field($post_data['product_color']);
                $order->update_meta_data('_wc_opc_product_color', $product_color);
            }
            
            // Mettre à jour le nom du produit dans la draft si taille/couleur sont définies
            $this->update_draft_product_name($order);
            
            // Mettre à jour l'expiration
            $order->update_meta_data('_wc_opc_expiration', time() + $this->draft_expiration);
            $order->update_meta_data('_wc_opc_last_update', time());
            
            $order->calculate_totals();
            $order->save();
            
            return true;
            
        } catch (Exception $e) {
            $this->logger->error("Erreur mise à jour draft: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Mettre à jour le nom du produit dans la draft
     */
    private function update_draft_product_name($order) {
        try {
            $product_size = $order->get_meta('_wc_opc_product_size');
            $product_color = $order->get_meta('_wc_opc_product_color');
            
            if (empty($product_size) && empty($product_color)) {
                return; // Rien à faire
            }
            
            foreach ($order->get_items() as $item_id => $item) {
                $original_name = $item->get_meta('_original_name');
                
                // Sauvegarder le nom original si pas déjà fait
                if (empty($original_name)) {
                    $original_name = $item->get_name();
                    wc_add_order_item_meta($item_id, '_original_name', $original_name);
                }
                
                // Construire le nouveau nom
                $name_additions = array();
                
                if (!empty($product_size)) {
                    $name_additions[] = 'Taille: ' . $product_size;
                }
                
                if (!empty($product_color)) {
                    $name_additions[] = 'Couleur: ' . $product_color;
                }
                
                $new_name = $original_name;
                if (!empty($name_additions)) {
                    $new_name .= ' (' . implode(', ', $name_additions) . ')';
                }
                
                $item->set_name($new_name);
                $item->save();
            }
            
        } catch (Exception $e) {
            if ($this->logger) {
                $this->logger->error("Erreur update_draft_product_name: " . $e->getMessage());
            }
        }
    }

    /**
     * Ajouter un bundle à la commande
     */
    private function add_bundle_to_order($order, $product, $bundle_option) {
        try {
            $bundle_manager = new WC_OPC_Bundle_Manager();
            $bundle_data = $bundle_manager->get_bundle_option($product->get_id(), $bundle_option);
            
            if ($bundle_data && is_array($bundle_data)) {
                $quantity = max(1, absint($bundle_data['quantity']));
                $price = max(0, floatval($bundle_data['price']));
                
                $item_id = $order->add_product($product, $quantity, array(
                    'subtotal' => $price,
                    'total' => $price
                ));
                
                if ($item_id) {
                    wc_add_order_item_meta($item_id, '_bundle_option', $bundle_option);
                    wc_add_order_item_meta($item_id, '_bundle_description', $bundle_data['description']);
                    wc_add_order_item_meta($item_id, '_bundle_price', $price);
                }
            } else {
                $order->add_product($product, 1);
            }
            
        } catch (Exception $e) {
            $this->logger->error("Erreur ajout bundle: " . $e->getMessage());
            $order->add_product($product, 1);
        }
    }

    /**
     * Vérifier si une draft est expirée
     */
    private function is_draft_expired($order) {
        try {
            $expiration = $order->get_meta('_wc_opc_expiration');
            
            if ($expiration && is_numeric($expiration)) {
                return (time() > $expiration);
            }
            
            // Fallback
            $creation_time = $order->get_meta('_wc_opc_creation_time');
            if ($creation_time && is_numeric($creation_time)) {
                return (time() > ($creation_time + $this->draft_expiration));
            }
            
            return false;
            
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Obtenir l'IP du client
     */
    private function get_client_ip() {
        $ip_keys = array(
            'HTTP_CF_CONNECTING_IP',
            'HTTP_X_FORWARDED_FOR',
            'REMOTE_ADDR'
        );
        
        foreach ($ip_keys as $key) {
            if (isset($_SERVER[$key]) && !empty($_SERVER[$key])) {
                $ips = explode(',', $_SERVER[$key]);
                $ip = trim($ips[0]);
                
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        
        return '0.0.0.0';
    }

    /**
     * Nettoyage des drafts expirées
     */
    public function cleanup_expired_drafts() {
        try {
            $this->logger->info("Début nettoyage drafts expirées");
            
            global $wpdb;
            $current_time = time();
            
            $query = $wpdb->prepare(
                "SELECT p.ID FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} pm1 ON p.ID = pm1.post_id AND pm1.meta_key = '_wc_opc_draft_order' AND pm1.meta_value = 'yes'
                LEFT JOIN {$wpdb->postmeta} pm2 ON p.ID = pm2.post_id AND pm2.meta_key = '_wc_opc_expiration'
                WHERE p.post_type = 'shop_order' 
                AND p.post_status = 'draft'
                AND (
                    (pm2.meta_value IS NOT NULL AND CAST(pm2.meta_value AS UNSIGNED) < %d)
                    OR 
                    (pm2.meta_value IS NULL AND p.post_date < DATE_SUB(FROM_UNIXTIME(%d), INTERVAL %d SECOND))
                )
                LIMIT 50",
                $current_time,
                $current_time,
                $this->draft_expiration
            );
            
            $expired_drafts = $wpdb->get_col($query);
            
            if (empty($expired_drafts)) {
                $this->logger->info("Aucune draft expirée");
                return;
            }
            
            $count = count($expired_drafts);
            
            foreach ($expired_drafts as $draft_id) {
                try {
                    $order = wc_get_order($draft_id);
                    if ($order) {
                        $order->update_status('trash', 'Draft expirée');
                    }
                } catch (Exception $e) {
                    $this->logger->error("Erreur nettoyage draft #{$draft_id}: " . $e->getMessage());
                }
            }
            
            $this->logger->info("Nettoyage terminé - {$count} drafts supprimées");
            
        } catch (Exception $e) {
            $this->logger->error("Erreur nettoyage général: " . $e->getMessage());
        }
    }
}