<?php
/**
 * Classe de gestion du checkout SIMPLIFIÉE ET FONCTIONNELLE
 */
class WC_OPC_Checkout {
    
    private $logger;
    
    public function __construct() {
        $this->logger = WC_OPC_Logger::get_instance();
        
        // Ajouter les bundles avant le formulaire
        add_action('woocommerce_before_add_to_cart_form', array($this, 'add_bundle_options'), 5);
        
        // Ajouter le formulaire de checkout sur la page produit 
        add_action('woocommerce_before_add_to_cart_form', array($this, 'add_checkout_form'), 10);
        
        // Masquer le formulaire d'ajout au panier standard
        add_action('woocommerce_before_single_product', array($this, 'remove_add_to_cart_form'));
        
        // Traiter la soumission du formulaire
        add_action('wp_ajax_wc_opc_process_checkout', array($this, 'process_checkout'));
        add_action('wp_ajax_nopriv_wc_opc_process_checkout', array($this, 'process_checkout'));
    }
    
    /**
     * Supprimer le formulaire d'ajout au panier standard
     */
    public function remove_add_to_cart_form() {
        if (!is_product()) {
            return;
        }
        
        $product_id = get_the_ID();
        $enabled = apply_filters('wc_opc_enable_for_product', $this->is_enabled_for_product($product_id), $product_id);
        
        if (!$enabled) {
            return;
        }
        
        remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30);
    }
    
    /**
     * Vérifier si le checkout est activé pour un produit
     */
    private function is_enabled_for_product($product_id) {
        $global_enabled = get_option('wc_opc_enable_for_all') === 'yes';
        $product_enabled = get_post_meta($product_id, '_wc_opc_enabled', true) === 'yes';
        
        return $global_enabled || $product_enabled;
    }
    
    /**
     * Ajouter les options de bundle
     */
    public function add_bundle_options() {
        global $product;
        
        if (!$product) {
            return;
        }
        
        $enabled = apply_filters('wc_opc_enable_for_product', $this->is_enabled_for_product($product->get_id()), $product->get_id());
        if (!$enabled) {
            return;
        }
        
        $bundle_enabled = get_post_meta($product->get_id(), '_wc_opc_bundle_enabled', true) === 'yes';
        if (!$bundle_enabled) {
            return;
        }
        
        $bundle_manager = new WC_OPC_Bundle_Manager();
        $bundle_options = $bundle_manager->get_bundle_options($product->get_id());
        
        if (!empty($bundle_options)) {
            include WC_OPC_PATH . 'templates/front/bundle-options.php';
        }
    }
    
    /**
     * Ajouter le formulaire de checkout
     */
    public function add_checkout_form() {
        global $product;
        
        if (!$product) {
            return;
        }
        
        $enabled = apply_filters('wc_opc_enable_for_product', $this->is_enabled_for_product($product->get_id()), $product->get_id());
        if (!$enabled) {
            return;
        }
        
        include WC_OPC_PATH . 'templates/front/checkout-form.php';
    }
    
    /**
     * Traiter la soumission du formulaire SIMPLIFIÉ
     */
    public function process_checkout() {
        try {
            // Vérification nonce simple
            
            // Récupération et validation des données
            $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
            $quantity = isset($_POST['quantity']) ? absint($_POST['quantity']) : 1;
            $bundle_option = isset($_POST['bundle_option']) ? sanitize_text_field($_POST['bundle_option']) : '';
            $customer_name = isset($_POST['customer_name']) ? sanitize_text_field($_POST['customer_name']) : '';
            $customer_phone = isset($_POST['customer_phone']) ? sanitize_text_field($_POST['customer_phone']) : '';
            $customer_address = isset($_POST['customer_address']) ? sanitize_textarea_field($_POST['customer_address']) : '';
            $draft_order_id = isset($_POST['draft_order_id']) ? absint($_POST['draft_order_id']) : 0;
            
            // AJOUTER : Récupération des options de taille et couleur
            $product_size = isset($_POST['product_size']) ? sanitize_text_field($_POST['product_size']) : '';
            $product_color = isset($_POST['product_color']) ? sanitize_text_field($_POST['product_color']) : '';
            
            // Vérifier si les champs requis sont remplis
            $bundle_manager = new WC_OPC_Bundle_Manager();
            $size_options = $bundle_manager->get_size_options($product_id);
            $color_options = $bundle_manager->get_color_options($product_id);
            
            if (!empty($size_options) && empty($product_size)) {
                wp_send_json_error(array(
                    'message' => __('Veuillez choisir une taille.', 'wc-one-page-checkout'),
                    'code' => 'missing_size'
                ));
                return;
            }
            
            if (!empty($color_options) && empty($product_color)) {
                wp_send_json_error(array(
                    'message' => __('Veuillez choisir une couleur.', 'wc-one-page-checkout'),
                    'code' => 'missing_color'
                ));
                return;
            }
            
            // Validations essentielles
            if (!$product_id) {
                wp_send_json_error(array(
                    'message' => __('Produit manquant.', 'wc-one-page-checkout'),
                    'code' => 'missing_product'
                ));
                return;
            }
            
            if (empty($customer_name)) {
                wp_send_json_error(array(
                    'message' => __('Veuillez entrer votre nom.', 'wc-one-page-checkout'),
                    'code' => 'missing_name'
                ));
                return;
            }
            
            if (empty($customer_phone)) {
                wp_send_json_error(array(
                    'message' => __('Veuillez entrer votre numéro de téléphone.', 'wc-one-page-checkout'),
                    'code' => 'missing_phone'
                ));
                return;
            }
            
            if (empty($customer_address)) {
                wp_send_json_error(array(
                    'message' => __('Veuillez entrer votre adresse.', 'wc-one-page-checkout'),
                    'code' => 'missing_address'
                ));
                return;
            }
            
            // Vérification du produit
            $product = wc_get_product($product_id);
            if (!$product) {
                wp_send_json_error(array(
                    'message' => __('Produit invalide.', 'wc-one-page-checkout'),
                    'code' => 'invalid_product'
                ));
                return;
            }
            
            // Validation du téléphone
            $validator = new WC_OPC_Validation();
            if (!$validator->is_valid_phone($customer_phone)) {
                wp_send_json_error(array(
                    'message' => __('Veuillez entrer un numéro de téléphone valide (au moins 8 chiffres).', 'wc-one-page-checkout'),
                    'code' => 'invalid_phone'
                ));
                return;
            }
            
            // Vérifier les doublons récents
            if ($this->has_recent_order($customer_phone, $product_id)) {
                wp_send_json_error(array(
                    'message' => __('Une commande récente existe déjà avec ce numéro. Veuillez patienter avant de commander à nouveau.', 'wc-one-page-checkout'),
                    'code' => 'duplicate_order'
                ));
                return;
            }
            
            $this->logger->info("Démarrage checkout - Produit: {$product_id}, Draft: {$draft_order_id}");
            
            // Créer la commande finale
            $final_order = null;
            
            if ($draft_order_id) {
                // Essayer de convertir la draft existante
                $final_order = $this->convert_draft_to_final_order(
                    $draft_order_id, 
                    $customer_name, 
                    $customer_phone, 
                    $customer_address, 
                    $product_id
                );
                
                if (!$final_order) {
                    $this->logger->info("Conversion draft échouée, création directe");
                    $final_order = $this->create_new_final_order(
                        $product, 
                        $quantity, 
                        $bundle_option, 
                        $customer_name, 
                        $customer_phone, 
                        $customer_address
                    );
                }
            } else {
                // Créer directement une nouvelle commande
                $this->logger->info("Création directe d'une commande finale");
                $final_order = $this->create_new_final_order(
                    $product, 
                    $quantity, 
                    $bundle_option, 
                    $customer_name, 
                    $customer_phone, 
                    $customer_address
                );
            }
            
            if (!$final_order) {
                throw new Exception(__('Échec de la création de la commande finale.', 'wc-one-page-checkout'));
            }
            
            $this->logger->info("Commande finale créée avec succès: #{$final_order->get_id()}");
            
            // Actions post-création
            $this->handle_post_checkout($final_order, $product_id);
            
            // Réponse de succès
            wp_send_json_success(array(
                'order_id' => $final_order->get_id(),
                'message' => __('Commande créée avec succès!', 'wc-one-page-checkout'),
                'redirect' => $this->get_success_url($final_order),
                'product_id' => $product_id,
                'total_price' => $final_order->get_total(),
                'event' => 'checkout_success'
            ));
            
        } catch (Exception $e) {
            $this->logger->error("Erreur checkout: " . $e->getMessage());
            
            wp_send_json_error(array(
                'message' => $this->get_friendly_error($e->getMessage()),
                'code' => 'checkout_error'
            ));
        }
    }
    
    /**
     * Convertir une draft en commande finale
     */
    private function convert_draft_to_final_order($draft_order_id, $customer_name, $customer_phone, $customer_address, $product_id) {
        try {
            $order = wc_get_order($draft_order_id);
            
            // Vérifications de base
            if (!$order) {
                throw new Exception(__('Draft introuvable.', 'wc-one-page-checkout'));
            }
            
            if ($order->get_meta('_wc_opc_draft_order') !== 'yes') {
                throw new Exception(__('Cette commande n\'est pas une draft OPC.', 'wc-one-page-checkout'));
            }
            
            // Vérifier le produit
            $order_product_id = $order->get_meta('_wc_opc_product_id');
            if ($order_product_id != $product_id) {
                throw new Exception(__('La draft ne correspond pas au produit actuel.', 'wc-one-page-checkout'));
            }
            
            // Vérifier l'expiration
            if ($this->is_draft_expired($order)) {
                throw new Exception(__('Cette draft a expiré.', 'wc-one-page-checkout'));
            }
            
            // Mettre à jour les informations client
            $order->set_billing_first_name($customer_name);
            $order->set_billing_phone($customer_phone);
            $order->set_billing_address_1($customer_address);
            $order->set_billing_email(''); // Pas d'email requis
            
            // Copier vers livraison
            $order->set_shipping_first_name($customer_name);
            $order->set_shipping_address_1($customer_address);
            
            // Note de finalisation
            $order->add_order_note(
                sprintf(
                    __('Commande finalisée - Nom: %s, Téléphone: %s', 'wc-one-page-checkout'),
                    $customer_name,
                    $customer_phone
                ),
                false
            );
            
            // Changer le statut
            $order->set_status('processing', __('Commande finalisée via One Page Checkout', 'wc-one-page-checkout'));
            
            // Mettre à jour les métadonnées
            $order->delete_meta_data('_wc_opc_draft_order');
            $order->add_meta_data('_wc_opc_order', 'yes');
            $order->add_meta_data('_wc_opc_completed_time', time());
            
            // AJOUTER : Récupération des options de taille et couleur
            global $_POST;
            $product_size = isset($_POST['product_size']) ? sanitize_text_field($_POST['product_size']) : '';
            $product_color = isset($_POST['product_color']) ? sanitize_text_field($_POST['product_color']) : '';
            
            // Modifier le nom du produit avec les options
            $this->modify_product_name_with_options($order, $product_size, $product_color);
            
            // Sauvegarder
            $order->calculate_totals();
            $order->save();
            
            return $order;
            
        } catch (Exception $e) {
            $this->logger->error("Erreur conversion draft: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Créer une nouvelle commande finale
     */
    private function create_new_final_order($product, $quantity, $bundle_option, $customer_name, $customer_phone, $customer_address) {
        try {
            $order = wc_create_order();
            
            if (!$order || !$order->get_id()) {
                throw new Exception(__('Échec de la création de la commande.', 'wc-one-page-checkout'));
            }
            
            // Définir le statut
            $order->set_status('processing', __('Commande créée via One Page Checkout', 'wc-one-page-checkout'));
            
            // Informations client
            $order->set_billing_first_name($customer_name);
            $order->set_billing_phone($customer_phone);
            $order->set_billing_address_1($customer_address);
            $order->set_billing_email(''); // Pas d'email requis
            
            // Copier vers livraison
            $order->set_shipping_first_name($customer_name);
            $order->set_shipping_address_1($customer_address);
            
            // Ajouter le produit
            if ($bundle_option) {
                $this->add_bundle_to_order($order, $product, $bundle_option);
            } else {
                $order->add_product($product, max(1, $quantity));
            }
            
            // AJOUTER : Récupération des options de taille et couleur
            global $_POST;
            $product_size = isset($_POST['product_size']) ? sanitize_text_field($_POST['product_size']) : '';
            $product_color = isset($_POST['product_color']) ? sanitize_text_field($_POST['product_color']) : '';
            
            // Modifier le nom du produit avec les options
            $this->modify_product_name_with_options($order, $product_size, $product_color);
            
            // Note
            $order->add_order_note(
                sprintf(
                    __('Commande créée directement - Nom: %s, Téléphone: %s', 'wc-one-page-checkout'),
                    $customer_name,
                    $customer_phone
                ),
                false
            );
            
            // Métadonnées
            $order->add_meta_data('_wc_opc_order', 'yes');
            $order->add_meta_data('_wc_opc_completed_time', time());
            $order->add_meta_data('_wc_opc_product_id', $product->get_id());
            
            // Sauvegarder
            $order->calculate_totals();
            $order->save();
            
            return $order;
            
        } catch (Exception $e) {
            $this->logger->error("Erreur création commande directe: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Modifier le nom du produit avec taille et couleur
     */
    private function modify_product_name_with_options($order, $product_size, $product_color) {
        try {
            foreach ($order->get_items() as $item_id => $item) {
                $current_name = $item->get_name();
                $name_additions = array();
                
                if (!empty($product_size)) {
                    $name_additions[] = 'Taille: ' . $product_size;
                }
                
                if (!empty($product_color)) {
                    $name_additions[] = 'Couleur: ' . $product_color;
                }
                
                if (!empty($name_additions)) {
                    $new_name = $current_name . ' (' . implode(', ', $name_additions) . ')';
                    $item->set_name($new_name);
                    $item->save();
                    
                    // Ajouter aussi comme métadonnées
                    if (!empty($product_size)) {
                        wc_add_order_item_meta($item_id, 'Taille', $product_size);
                    }
                    
                    if (!empty($product_color)) {
                        wc_add_order_item_meta($item_id, 'Couleur', $product_color);
                    }
                }
            }
            
            return true;
            
        } catch (Exception $e) {
            if ($this->logger) {
                $this->logger->error("Erreur modification nom produit: " . $e->getMessage());
            }
            return false;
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
                // Fallback
                $order->add_product($product, 1);
            }
            
        } catch (Exception $e) {
            $this->logger->error("Erreur ajout bundle: " . $e->getMessage());
            $order->add_product($product, 1);
        }
    }
    
    /**
     * Vérifier s'il existe une commande récente
     */
    private function has_recent_order($customer_phone, $product_id) {
        global $wpdb;
        
        try {
            // Vérifier dans les 5 dernières minutes
            $recent_time = date('Y-m-d H:i:s', strtotime('-5 minutes'));
            
            $query = $wpdb->prepare(
                "SELECT p.ID FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} pm1 ON p.ID = pm1.post_id AND pm1.meta_key = '_billing_phone' AND pm1.meta_value = %s
                INNER JOIN {$wpdb->postmeta} pm2 ON p.ID = pm2.post_id AND pm2.meta_key = '_wc_opc_product_id' AND pm2.meta_value = %d
                WHERE p.post_type = 'shop_order' 
                AND p.post_status IN ('processing', 'completed', 'on-hold')
                AND p.post_date > %s
                LIMIT 1",
                $customer_phone,
                $product_id,
                $recent_time
            );
            
            $existing_order = $wpdb->get_var($query);
            
            return !empty($existing_order);
            
        } catch (Exception $e) {
            $this->logger->error("Erreur vérification doublons: " . $e->getMessage());
            return false;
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
                $draft_expiration = (int) get_option('wc_opc_draft_expiration', 86400);
                return (time() > ($creation_time + $draft_expiration));
            }
            
            return false;
            
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Actions post-checkout
     */
    private function handle_post_checkout($order, $product_id) {
        try {
            // Cookie de reset
            if (!headers_sent()) {
                setcookie('wc_opc_order_completed', '1', time() + 86400, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true);
            }
            
            // Événement de tracking
            do_action('wc_opc_checkout_success', $order->get_id(), $product_id, $order->get_total());
            
            // Hook personnalisé
            do_action('wc_opc_order_completed', $order, $product_id);
            
        } catch (Exception $e) {
            $this->logger->error("Erreur post-checkout: " . $e->getMessage());
        }
    }
    
    /**
     * Obtenir l'URL de succès
     */
    private function get_success_url($order) {
        try {
            $redirect_url = $order->get_checkout_order_received_url();
            $redirect_url = add_query_arg('reset_opc_session', '1', $redirect_url);
            return $redirect_url;
        } catch (Exception $e) {
            return home_url();
        }
    }
    
    /**
     * Message d'erreur convivial
     */
    private function get_friendly_error($technical_message) {
        $friendly_messages = array(
            'Draft introuvable' => __('Session expirée. Veuillez rafraîchir la page.', 'wc-one-page-checkout'),
            'Échec de la création' => __('Erreur technique. Veuillez réessayer.', 'wc-one-page-checkout'),
            'Draft expirée' => __('Session expirée. Veuillez rafraîchir la page.', 'wc-one-page-checkout'),
        );
        
        foreach ($friendly_messages as $technical => $friendly) {
            if (strpos($technical_message, $technical) !== false) {
                return $friendly;
            }
        }
        
        return __('Une erreur est survenue. Veuillez réessayer.', 'wc-one-page-checkout');
    }
}