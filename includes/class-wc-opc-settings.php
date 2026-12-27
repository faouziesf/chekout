<?php
if (!defined('ABSPATH')) exit;

/**
 * Page de réglages complète — One Page Checkout
 */
class WC_OPC_Settings {

    public function __construct() {
        add_action('admin_menu',  array($this, 'add_settings_page'), 10);
        add_action('admin_init',  array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_settings_scripts'));
    }

    // -------------------------------------------------------------------------
    // Menu
    // -------------------------------------------------------------------------

    public function add_settings_page() {
        add_submenu_page(
            'woocommerce',
            __('One Page Checkout', 'wc-one-page-checkout'),
            __('One Page Checkout', 'wc-one-page-checkout'),
            'manage_woocommerce',
            'wc-one-page-checkout',
            array($this, 'render_settings_page')
        );
    }

    // -------------------------------------------------------------------------
    // Enregistrement des options
    // -------------------------------------------------------------------------

    public function register_settings() {
        $options = array(
            'wc_opc_enable_for_all'    => array('sanitize_callback' => 'sanitize_text_field'),
            'wc_opc_form_title'        => array('sanitize_callback' => 'sanitize_text_field'),
            'wc_opc_button_text'       => array('sanitize_callback' => 'sanitize_text_field'),
            'wc_opc_draft_expiration'  => array('sanitize_callback' => 'intval'),
            'wc_opc_min_phone_length'  => array('sanitize_callback' => 'intval'),
            'wc_opc_enable_tracking'   => array('sanitize_callback' => 'sanitize_text_field'),
            'wc_opc_pixel_id'          => array('sanitize_callback' => 'sanitize_text_field'),
            'wc_opc_access_token'      => array('sanitize_callback' => 'sanitize_text_field'),
            'wc_opc_price_percentage'  => array('sanitize_callback' => 'intval'),
            'wc_opc_debug_mode'        => array('sanitize_callback' => 'sanitize_text_field'),
        );

        foreach ($options as $option => $args) {
            register_setting('wc_opc_settings', $option, $args);
        }
    }

    // -------------------------------------------------------------------------
    // Scripts admin (uniquement sur notre page)
    // -------------------------------------------------------------------------

    public function enqueue_settings_scripts($hook) {
        if ('woocommerce_page_wc-one-page-checkout' !== $hook) return;

        wp_enqueue_style(
            'wc-opc-admin-style',
            WC_OPC_URL . 'assets/css/admin-style.css',
            array(),
            WC_OPC_VERSION
        );

        wp_enqueue_script(
            'wc-opc-admin-script',
            WC_OPC_URL . 'assets/js/admin-script.js',
            array('jquery'),
            WC_OPC_VERSION,
            true
        );

        wp_localize_script('wc-opc-admin-script', 'wc_opc_admin', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('wc-opc-admin-nonce'),
            'version'  => WC_OPC_VERSION,
        ));
    }

    // -------------------------------------------------------------------------
    // Rendu
    // -------------------------------------------------------------------------

    public function render_settings_page() {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Permissions insuffisantes.', 'wc-one-page-checkout'));
        }

        $saved = isset($_GET['settings-updated']) && $_GET['settings-updated'];

        // Lire les valeurs
        $vals = array(
            'enable_for_all'   => get_option('wc_opc_enable_for_all',   'yes'),
            'form_title'       => get_option('wc_opc_form_title',        __('Commander maintenant', 'wc-one-page-checkout')),
            'button_text'      => get_option('wc_opc_button_text',       __('Commander', 'wc-one-page-checkout')),
            'draft_expiration' => get_option('wc_opc_draft_expiration',  86400),
            'min_phone_length' => get_option('wc_opc_min_phone_length',  8),
            'enable_tracking'  => get_option('wc_opc_enable_tracking',   'yes'),
            'pixel_id'         => get_option('wc_opc_pixel_id',          ''),
            'access_token'     => get_option('wc_opc_access_token',      ''),
            'price_percentage' => get_option('wc_opc_price_percentage',  50),
            'debug_mode'       => get_option('wc_opc_debug_mode',        'no'),
        );

        $active_tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'general';
        $tabs = array(
            'general'  => array('icon' => '⚙️', 'label' => __('Général', 'wc-one-page-checkout')),
            'orders'   => array('icon' => '📦', 'label' => __('Commandes', 'wc-one-page-checkout')),
            'tracking' => array('icon' => '📊', 'label' => __('Tracking Facebook', 'wc-one-page-checkout')),
            'advanced' => array('icon' => '🔧', 'label' => __('Avancé', 'wc-one-page-checkout')),
        );

        $page_url = admin_url('admin.php?page=wc-one-page-checkout');
        ?>
        <div class="wrap wc-opc-settings-wrap">

            <!-- En-tête -->
            <div class="wc-opc-header">
                <div class="wc-opc-header-left">
                    <span class="wc-opc-logo">🛒</span>
                    <div>
                        <h1><?php esc_html_e('One Page Checkout', 'wc-one-page-checkout'); ?></h1>
                        <span class="wc-opc-version">v<?php echo esc_html(WC_OPC_VERSION); ?></span>
                    </div>
                </div>
                <?php if ($saved): ?>
                <div class="wc-opc-notice wc-opc-notice-success">
                    <span>✅</span> <?php esc_html_e('Réglages enregistrés avec succès.', 'wc-one-page-checkout'); ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- Navigation par onglets -->
            <nav class="wc-opc-tabs">
                <?php foreach ($tabs as $tab_id => $tab): ?>
                <a href="<?php echo esc_url($page_url . '&tab=' . $tab_id); ?>"
                   class="wc-opc-tab <?php echo $active_tab === $tab_id ? 'active' : ''; ?>">
                    <span class="tab-icon"><?php echo $tab['icon']; ?></span>
                    <span class="tab-label"><?php echo esc_html($tab['label']); ?></span>
                </a>
                <?php endforeach; ?>
            </nav>

            <!-- Formulaire -->
            <form method="post" action="options.php" class="wc-opc-form">
                <?php settings_fields('wc_opc_settings'); ?>

                <!-- ============================================================
                     ONGLET GÉNÉRAL
                ============================================================ -->
                <div class="wc-opc-panel <?php echo $active_tab === 'general' ? 'active' : ''; ?>">

                    <div class="wc-opc-section">
                        <h2><?php esc_html_e('Affichage du formulaire', 'wc-one-page-checkout'); ?></h2>
                        <p class="wc-opc-section-desc"><?php esc_html_e('Configurez comment le formulaire de commande est affiché sur les pages produit.', 'wc-one-page-checkout'); ?></p>

                        <div class="wc-opc-field">
                            <div class="wc-opc-field-label">
                                <label><?php esc_html_e('Activer pour tous les produits', 'wc-one-page-checkout'); ?></label>
                                <span class="wc-opc-field-desc"><?php esc_html_e('Si désactivé, activez le checkout produit par produit dans les métadonnées WooCommerce.', 'wc-one-page-checkout'); ?></span>
                            </div>
                            <div class="wc-opc-field-input">
                                <label class="wc-opc-toggle">
                                    <input type="checkbox" name="wc_opc_enable_for_all" value="yes" <?php checked($vals['enable_for_all'], 'yes'); ?>>
                                    <span class="wc-opc-toggle-slider"></span>
                                </label>
                            </div>
                        </div>

                        <div class="wc-opc-field">
                            <div class="wc-opc-field-label">
                                <label for="wc_opc_form_title"><?php esc_html_e('Titre du formulaire', 'wc-one-page-checkout'); ?></label>
                                <span class="wc-opc-field-desc"><?php esc_html_e('Texte affiché au-dessus du formulaire.', 'wc-one-page-checkout'); ?></span>
                            </div>
                            <div class="wc-opc-field-input">
                                <input type="text" id="wc_opc_form_title" name="wc_opc_form_title"
                                       value="<?php echo esc_attr($vals['form_title']); ?>"
                                       class="wc-opc-input" placeholder="Commander maintenant">
                            </div>
                        </div>

                        <div class="wc-opc-field">
                            <div class="wc-opc-field-label">
                                <label for="wc_opc_button_text"><?php esc_html_e('Texte du bouton', 'wc-one-page-checkout'); ?></label>
                                <span class="wc-opc-field-desc"><?php esc_html_e('Texte affiché sur le bouton de soumission.', 'wc-one-page-checkout'); ?></span>
                            </div>
                            <div class="wc-opc-field-input">
                                <input type="text" id="wc_opc_button_text" name="wc_opc_button_text"
                                       value="<?php echo esc_attr($vals['button_text']); ?>"
                                       class="wc-opc-input" placeholder="Commander">
                            </div>
                        </div>
                    </div>

                    <?php submit_button(__('Enregistrer les réglages', 'wc-one-page-checkout'), 'wc-opc-save-btn primary', 'submit', false); ?>
                </div>

                <!-- ============================================================
                     ONGLET COMMANDES
                ============================================================ -->
                <div class="wc-opc-panel <?php echo $active_tab === 'orders' ? 'active' : ''; ?>">

                    <div class="wc-opc-section">
                        <h2><?php esc_html_e('Commandes draft', 'wc-one-page-checkout'); ?></h2>
                        <p class="wc-opc-section-desc"><?php esc_html_e('Les commandes draft sont créées dès que le client saisit un numéro valide. Elles servent au tracking et sont converties en vraies commandes lors de la soumission.', 'wc-one-page-checkout'); ?></p>

                        <div class="wc-opc-field">
                            <div class="wc-opc-field-label">
                                <label for="wc_opc_draft_expiration"><?php esc_html_e('Expiration des drafts', 'wc-one-page-checkout'); ?></label>
                                <span class="wc-opc-field-desc"><?php esc_html_e('Durée avant suppression automatique des commandes draft non finalisées.', 'wc-one-page-checkout'); ?></span>
                            </div>
                            <div class="wc-opc-field-input">
                                <select id="wc_opc_draft_expiration" name="wc_opc_draft_expiration" class="wc-opc-select">
                                    <?php
                                    $durations = array(
                                        3600   => __('1 heure', 'wc-one-page-checkout'),
                                        7200   => __('2 heures', 'wc-one-page-checkout'),
                                        14400  => __('4 heures', 'wc-one-page-checkout'),
                                        28800  => __('8 heures', 'wc-one-page-checkout'),
                                        43200  => __('12 heures', 'wc-one-page-checkout'),
                                        86400  => __('24 heures (recommandé)', 'wc-one-page-checkout'),
                                        172800 => __('48 heures', 'wc-one-page-checkout'),
                                        259200 => __('3 jours', 'wc-one-page-checkout'),
                                        604800 => __('7 jours', 'wc-one-page-checkout'),
                                    );
                                    foreach ($durations as $val => $label):
                                    ?>
                                    <option value="<?php echo esc_attr($val); ?>" <?php selected($vals['draft_expiration'], $val); ?>>
                                        <?php echo esc_html($label); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="wc-opc-field">
                            <div class="wc-opc-field-label">
                                <label for="wc_opc_min_phone_length"><?php esc_html_e('Nombre minimum de chiffres (téléphone)', 'wc-one-page-checkout'); ?></label>
                                <span class="wc-opc-field-desc"><?php esc_html_e('Minimum de chiffres requis pour valider un numéro de téléphone.', 'wc-one-page-checkout'); ?></span>
                            </div>
                            <div class="wc-opc-field-input">
                                <input type="number" id="wc_opc_min_phone_length" name="wc_opc_min_phone_length"
                                       value="<?php echo esc_attr($vals['min_phone_length']); ?>"
                                       class="wc-opc-input wc-opc-input-sm" min="6" max="15">
                            </div>
                        </div>
                    </div>

                    <div class="wc-opc-section">
                        <h2><?php esc_html_e('Outils', 'wc-one-page-checkout'); ?></h2>
                        <div class="wc-opc-tools-row">
                            <a href="<?php echo esc_url(admin_url('edit.php?post_type=shop_order&post_status=draft')); ?>"
                               class="wc-opc-tool-btn">
                                🗑️ <?php esc_html_e('Voir les drafts actives', 'wc-one-page-checkout'); ?>
                            </a>
                            <a href="<?php echo esc_url(admin_url('edit.php?post_type=shop_order&one_page_checkout=yes')); ?>"
                               class="wc-opc-tool-btn">
                                📋 <?php esc_html_e('Commandes OPC', 'wc-one-page-checkout'); ?>
                            </a>
                        </div>
                    </div>

                    <?php submit_button(__('Enregistrer les réglages', 'wc-one-page-checkout'), 'wc-opc-save-btn primary', 'submit', false); ?>
                </div>

                <!-- ============================================================
                     ONGLET TRACKING FACEBOOK
                ============================================================ -->
                <div class="wc-opc-panel <?php echo $active_tab === 'tracking' ? 'active' : ''; ?>">

                    <div class="wc-opc-section">
                        <h2><?php esc_html_e('Activation du tracking', 'wc-one-page-checkout'); ?></h2>

                        <div class="wc-opc-field">
                            <div class="wc-opc-field-label">
                                <label><?php esc_html_e('Activer le tracking Facebook', 'wc-one-page-checkout'); ?></label>
                                <span class="wc-opc-field-desc"><?php esc_html_e('Active les événements AddToCart, InitiateCheckout et Purchase vers Facebook.', 'wc-one-page-checkout'); ?></span>
                            </div>
                            <div class="wc-opc-field-input">
                                <label class="wc-opc-toggle">
                                    <input type="checkbox" id="wc_opc_enable_tracking" name="wc_opc_enable_tracking" value="yes" <?php checked($vals['enable_tracking'], 'yes'); ?>>
                                    <span class="wc-opc-toggle-slider"></span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="wc-opc-section" id="wc-opc-tracking-fields">
                        <h2><?php esc_html_e('Identifiants Facebook', 'wc-one-page-checkout'); ?></h2>
                        <p class="wc-opc-section-desc">
                            <?php esc_html_e('Renseignez vos identifiants manuellement. Si laissés vides, le plugin tentera de les récupérer depuis le plugin "Facebook for WooCommerce".', 'wc-one-page-checkout'); ?>
                        </p>

                        <?php
                        // Statut détection automatique
                        $auto_pixel = '';
                        $auto_token = '';
                        if (function_exists('facebook_for_woocommerce')) {
                            try {
                                $fb = facebook_for_woocommerce();
                                if (method_exists($fb, 'get_connection_handler')) {
                                    $h = $fb->get_connection_handler();
                                    if ($h && method_exists($h, 'get_pixel_id')) $auto_pixel = $h->get_pixel_id();
                                    if ($h && method_exists($h, 'get_access_token')) $auto_token = $h->get_access_token();
                                } elseif (method_exists($fb, 'get_integration')) {
                                    $i = $fb->get_integration();
                                    if ($i) {
                                        if (method_exists($i, 'get_facebook_pixel_id')) $auto_pixel = $i->get_facebook_pixel_id();
                                        if (method_exists($i, 'get_access_token')) $auto_token = $i->get_access_token();
                                    }
                                }
                            } catch(Exception $e) {}
                        }
                        ?>

                        <?php if ($auto_pixel || $auto_token): ?>
                        <div class="wc-opc-notice wc-opc-notice-info">
                            <span>ℹ️</span>
                            <?php esc_html_e('Plugin Facebook for WooCommerce détecté :', 'wc-one-page-checkout'); ?>
                            <?php if ($auto_pixel): ?>
                            <strong><?php esc_html_e('Pixel ID détecté automatiquement.', 'wc-one-page-checkout'); ?></strong>
                            <?php endif; ?>
                            <?php if ($auto_token): ?>
                            <strong><?php esc_html_e('Access Token détecté automatiquement.', 'wc-one-page-checkout'); ?></strong>
                            <?php endif; ?>
                            <?php esc_html_e('Les champs manuels ci-dessous ont priorité sur la détection automatique.', 'wc-one-page-checkout'); ?>
                        </div>
                        <?php else: ?>
                        <div class="wc-opc-notice wc-opc-notice-warning">
                            <span>⚠️</span>
                            <?php esc_html_e('Plugin Facebook for WooCommerce non détecté. Renseignez votre Pixel ID et Access Token manuellement.', 'wc-one-page-checkout'); ?>
                        </div>
                        <?php endif; ?>

                        <div class="wc-opc-field">
                            <div class="wc-opc-field-label">
                                <label for="wc_opc_pixel_id"><?php esc_html_e('Pixel ID Facebook', 'wc-one-page-checkout'); ?></label>
                                <span class="wc-opc-field-desc">
                                    <?php esc_html_e('Votre Pixel ID (15-16 chiffres). Trouvez-le dans ', 'wc-one-page-checkout'); ?>
                                    <a href="https://business.facebook.com/events_manager" target="_blank">Events Manager</a>.
                                </span>
                                <?php if ($auto_pixel && empty($vals['pixel_id'])): ?>
                                <span class="wc-opc-auto-detected">✅ <?php echo esc_html__('Auto-détecté : ', 'wc-one-page-checkout') . substr($auto_pixel, 0, 6) . '…'; ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="wc-opc-field-input">
                                <input type="text" id="wc_opc_pixel_id" name="wc_opc_pixel_id"
                                       value="<?php echo esc_attr($vals['pixel_id']); ?>"
                                       class="wc-opc-input" placeholder="<?php echo $auto_pixel ? esc_attr($auto_pixel) : '1234567890123456'; ?>">
                            </div>
                        </div>

                        <div class="wc-opc-field">
                            <div class="wc-opc-field-label">
                                <label for="wc_opc_access_token"><?php esc_html_e('Access Token (Conversions API)', 'wc-one-page-checkout'); ?></label>
                                <span class="wc-opc-field-desc">
                                    <?php esc_html_e('Token pour la Conversions API côté serveur. Générez-le dans Events Manager → Paramètres → Conversions API.', 'wc-one-page-checkout'); ?>
                                </span>
                                <?php if ($auto_token && empty($vals['access_token'])): ?>
                                <span class="wc-opc-auto-detected">✅ <?php esc_html_e('Auto-détecté depuis le plugin Facebook.', 'wc-one-page-checkout'); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="wc-opc-field-input">
                                <div class="wc-opc-input-password-wrap">
                                    <input type="password" id="wc_opc_access_token" name="wc_opc_access_token"
                                           value="<?php echo esc_attr($vals['access_token']); ?>"
                                           class="wc-opc-input" autocomplete="new-password"
                                           placeholder="<?php esc_attr_e('Votre access token…', 'wc-one-page-checkout'); ?>">
                                    <button type="button" class="wc-opc-toggle-password" data-target="wc_opc_access_token">
                                        👁
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="wc-opc-section">
                        <h2><?php esc_html_e('Valeur des événements', 'wc-one-page-checkout'); ?></h2>
                        <p class="wc-opc-section-desc"><?php esc_html_e('Définissez le pourcentage du prix réel envoyé à Facebook pour chaque événement. Exemple : 50% d\'un article à 100 TND envoie une valeur de 50 TND.', 'wc-one-page-checkout'); ?></p>

                        <div class="wc-opc-field">
                            <div class="wc-opc-field-label">
                                <label for="wc_opc_price_percentage"><?php esc_html_e('Pourcentage du prix', 'wc-one-page-checkout'); ?></label>
                                <span class="wc-opc-field-desc"><?php esc_html_e('Valeur entre 1 et 100. Par défaut : 50%.', 'wc-one-page-checkout'); ?></span>
                            </div>
                            <div class="wc-opc-field-input">
                                <div class="wc-opc-percent-wrap">
                                    <input type="number" id="wc_opc_price_percentage" name="wc_opc_price_percentage"
                                           value="<?php echo esc_attr($vals['price_percentage']); ?>"
                                           class="wc-opc-input wc-opc-input-sm" min="1" max="100">
                                    <span class="wc-opc-percent-sign">%</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="wc-opc-section">
                        <h2><?php esc_html_e('Événements envoyés', 'wc-one-page-checkout'); ?></h2>
                        <div class="wc-opc-events-table">
                            <div class="wc-opc-event-row">
                                <span class="wc-opc-event-name">AddToCart</span>
                                <span class="wc-opc-event-desc"><?php esc_html_e('Déclenché quand un numéro de téléphone valide est saisi (draft créée).', 'wc-one-page-checkout'); ?></span>
                                <span class="wc-opc-event-where"><?php esc_html_e('Pixel JS + Conversions API', 'wc-one-page-checkout'); ?></span>
                            </div>
                            <div class="wc-opc-event-row">
                                <span class="wc-opc-event-name">InitiateCheckout</span>
                                <span class="wc-opc-event-desc"><?php esc_html_e('Déclenché à la soumission du formulaire.', 'wc-one-page-checkout'); ?></span>
                                <span class="wc-opc-event-where"><?php esc_html_e('Pixel JS + Conversions API', 'wc-one-page-checkout'); ?></span>
                            </div>
                            <div class="wc-opc-event-row">
                                <span class="wc-opc-event-name">Purchase</span>
                                <span class="wc-opc-event-desc"><?php esc_html_e('Déclenché quand la commande est confirmée.', 'wc-one-page-checkout'); ?></span>
                                <span class="wc-opc-event-where"><?php esc_html_e('Pixel JS + Conversions API', 'wc-one-page-checkout'); ?></span>
                            </div>
                        </div>
                    </div>

                    <?php submit_button(__('Enregistrer les réglages', 'wc-one-page-checkout'), 'wc-opc-save-btn primary', 'submit', false); ?>
                </div>

                <!-- ============================================================
                     ONGLET AVANCÉ
                ============================================================ -->
                <div class="wc-opc-panel <?php echo $active_tab === 'advanced' ? 'active' : ''; ?>">

                    <div class="wc-opc-section">
                        <h2><?php esc_html_e('Débogage', 'wc-one-page-checkout'); ?></h2>
                        <p class="wc-opc-section-desc"><?php esc_html_e('Activez uniquement pour diagnostiquer un problème. Désactivez en production.', 'wc-one-page-checkout'); ?></p>

                        <div class="wc-opc-field">
                            <div class="wc-opc-field-label">
                                <label><?php esc_html_e('Mode debug', 'wc-one-page-checkout'); ?></label>
                                <span class="wc-opc-field-desc"><?php esc_html_e('Écrit les logs dans wp-content/logs/wc-one-page-checkout.log et affiche un panneau debug en front-end.', 'wc-one-page-checkout'); ?></span>
                            </div>
                            <div class="wc-opc-field-input">
                                <label class="wc-opc-toggle">
                                    <input type="checkbox" name="wc_opc_debug_mode" value="yes" <?php checked($vals['debug_mode'], 'yes'); ?>>
                                    <span class="wc-opc-toggle-slider wc-opc-toggle-danger"></span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="wc-opc-section">
                        <h2><?php esc_html_e('Informations système', 'wc-one-page-checkout'); ?></h2>
                        <div class="wc-opc-sysinfo">
                            <div class="wc-opc-sysinfo-row">
                                <span><?php esc_html_e('Version du plugin', 'wc-one-page-checkout'); ?></span>
                                <span><?php echo esc_html(WC_OPC_VERSION); ?></span>
                            </div>
                            <div class="wc-opc-sysinfo-row">
                                <span><?php esc_html_e('Version WordPress', 'wc-one-page-checkout'); ?></span>
                                <span><?php echo esc_html(get_bloginfo('version')); ?></span>
                            </div>
                            <div class="wc-opc-sysinfo-row">
                                <span><?php esc_html_e('Version WooCommerce', 'wc-one-page-checkout'); ?></span>
                                <span><?php echo esc_html(defined('WC_VERSION') ? WC_VERSION : 'N/A'); ?></span>
                            </div>
                            <div class="wc-opc-sysinfo-row">
                                <span><?php esc_html_e('Version PHP', 'wc-one-page-checkout'); ?></span>
                                <span><?php echo esc_html(PHP_VERSION); ?></span>
                            </div>
                            <div class="wc-opc-sysinfo-row">
                                <span><?php esc_html_e('Facebook for WooCommerce', 'wc-one-page-checkout'); ?></span>
                                <span><?php echo function_exists('facebook_for_woocommerce') ? '✅ ' . esc_html__('Actif', 'wc-one-page-checkout') : '❌ ' . esc_html__('Non détecté', 'wc-one-page-checkout'); ?></span>
                            </div>
                            <div class="wc-opc-sysinfo-row">
                                <span><?php esc_html_e('Pixel ID (source)', 'wc-one-page-checkout'); ?></span>
                                <?php
                                $pid = get_option('wc_opc_pixel_id', '');
                                if (!empty($pid)) {
                                    echo '<span>✅ ' . esc_html__('Manuel : ', 'wc-one-page-checkout') . esc_html(substr($pid, 0, 4)) . '…</span>';
                                } elseif ($auto_pixel) {
                                    echo '<span>✅ ' . esc_html__('Auto : ', 'wc-one-page-checkout') . esc_html(substr($auto_pixel, 0, 4)) . '…</span>';
                                } else {
                                    echo '<span class="wc-opc-missing">❌ ' . esc_html__('Non configuré', 'wc-one-page-checkout') . '</span>';
                                }
                                ?>
                            </div>
                            <div class="wc-opc-sysinfo-row">
                                <span><?php esc_html_e('Access Token (source)', 'wc-one-page-checkout'); ?></span>
                                <?php
                                $tok = get_option('wc_opc_access_token', '');
                                if (!empty($tok)) {
                                    echo '<span>✅ ' . esc_html__('Manuel configuré', 'wc-one-page-checkout') . '</span>';
                                } elseif ($auto_token) {
                                    echo '<span>✅ ' . esc_html__('Auto depuis Facebook plugin', 'wc-one-page-checkout') . '</span>';
                                } else {
                                    echo '<span class="wc-opc-missing">❌ ' . esc_html__('Non configuré — Conversions API désactivée', 'wc-one-page-checkout') . '</span>';
                                }
                                ?>
                            </div>
                        </div>
                    </div>

                    <?php submit_button(__('Enregistrer les réglages', 'wc-one-page-checkout'), 'wc-opc-save-btn primary', 'submit', false); ?>
                </div>

            </form>
        </div>
        <?php
    }
}
