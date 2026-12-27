<?php
/**
 * Classe d'administration du plugin
 */
class WC_OPC_Admin {

    /**
     * Constructeur
     */
    public function __construct() {
        // Ajouter une colonne dans la liste des commandes
        add_filter('manage_edit-shop_order_columns', array($this, 'add_order_columns'));
        add_action('manage_shop_order_posts_custom_column', array($this, 'render_order_columns'), 10, 2);
        
        // Ajouter un filtre dans la liste des commandes
        add_action('restrict_manage_posts', array($this, 'add_order_filters'));
        add_filter('request', array($this, 'filter_orders'));
    }

    /**
     * Ajouter des colonnes dans la liste des commandes
     */
    public function add_order_columns($columns) {
        $new_columns = array();
        
        // Insérer la colonne après la colonne "Order"
        foreach ($columns as $column_name => $column_info) {
            $new_columns[$column_name] = $column_info;
            
            if ('order_number' === $column_name) {
                $new_columns['one_page_checkout'] = __('One Page Checkout', 'wc-one-page-checkout');
            }
        }
        
        return $new_columns;
    }

    /**
     * Afficher le contenu des colonnes personnalisées
     */
    public function render_order_columns($column, $post_id) {
        if ('one_page_checkout' === $column) {
            // Vérifier si la commande a été créée via le One Page Checkout
            $is_opc = get_post_meta($post_id, '_wc_opc_order', true);
            
            if ($is_opc) {
                echo '<span class="dashicons dashicons-yes" style="color: green;"></span>';
                
                // Afficher l'historique des numéros de téléphone
                $order = wc_get_order($post_id);
                if ($order) {
                    $notes = wc_get_order_notes(array(
                        'order_id' => $post_id,
                        'type' => 'internal'
                    ));
                    
                    $phone_notes = array();
                    foreach ($notes as $note) {
                        if (strpos($note->content, 'Numéro de téléphone saisi') !== false) {
                            $phone_notes[] = $note->content;
                        }
                    }
                    
                    if (!empty($phone_notes)) {
                        echo '<div class="wc-opc-phone-history">';
                        echo '<p><strong>' . __('Historique des numéros:', 'wc-one-page-checkout') . '</strong></p>';
                        echo '<ul>';
                        foreach ($phone_notes as $note) {
                            echo '<li>' . esc_html($note) . '</li>';
                        }
                        echo '</ul>';
                        echo '</div>';
                    }
                }
            } else {
                echo '<span class="dashicons dashicons-no" style="color: gray;"></span>';
            }
        }
    }

    /**
     * Ajouter des filtres dans la liste des commandes
     */
    public function add_order_filters() {
        global $typenow;
        
        if ('shop_order' === $typenow) {
            $current = isset($_GET['one_page_checkout']) ? $_GET['one_page_checkout'] : '';
            ?>
            <select name="one_page_checkout">
                <option value=""><?php _e('Tous les types de commande', 'wc-one-page-checkout'); ?></option>
                <option value="yes" <?php selected($current, 'yes'); ?>><?php _e('One Page Checkout uniquement', 'wc-one-page-checkout'); ?></option>
                <option value="no" <?php selected($current, 'no'); ?>><?php _e('Commandes standard uniquement', 'wc-one-page-checkout'); ?></option>
            </select>
            <?php
        }
    }

    /**
     * Filtrer les commandes
     */
    public function filter_orders($vars) {
        global $typenow;
        
        if ('shop_order' === $typenow && isset($_GET['one_page_checkout']) && $_GET['one_page_checkout']) {
            $meta_query = isset($vars['meta_query']) ? $vars['meta_query'] : array();
            
            if ('yes' === $_GET['one_page_checkout']) {
                $meta_query[] = array(
                    'key' => '_wc_opc_order',
                    'value' => 'yes',
                    'compare' => '='
                );
            } elseif ('no' === $_GET['one_page_checkout']) {
                $meta_query[] = array(
                    'key' => '_wc_opc_order',
                    'compare' => 'NOT EXISTS'
                );
            }
            
            $vars['meta_query'] = $meta_query;
        }
        
        return $vars;
    }
}