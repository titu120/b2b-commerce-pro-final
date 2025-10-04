<?php
namespace B2B;

if ( ! defined( 'ABSPATH' ) ) exit;

class PricingManager {
    // Note: Direct database queries are used here because this is a custom table
    // that doesn't exist in WordPress core. This is the recommended approach
    // for custom tables and is acceptable according to WordPress coding standards.
    const PRICING_TABLE_NAME = 'b2b_pricing_rules';
    const B2B_META_PREFIX = '_b2b_';
    const QUANTITY_SETTINGS_OPTION = 'b2b_quantity_settings';
    const PRICING_TABLE_ERROR_OPTION = 'b2b_pricing_table_error';
    const ADMIN_PAGE_SLUG = 'b2b-pricing';
    const B2B_USER_GROUP_TAXONOMY = 'b2b_user_group';
    const SAVE_PRICING_RULE_NONCE = 'b2b_save_pricing_rule';
    const DELETE_PRICING_RULE_NONCE = 'b2b_delete_pricing_rule';
    const PRICE_REQUEST_NONCE = 'b2b_price_request';
    const AJAX_NONCE = 'b2b_ajax_nonce';
    
    public function __construct() {
        // Create pricing table on activation
        register_activation_hook( B2B_COMMERCE_BASENAME, [ __CLASS__, 'create_pricing_table' ] );
        // Self-healing: check and create table if missing
        add_action( 'init', [ $this, 'maybe_create_pricing_table' ] );
        add_action( 'init', [ $this, 'check_pricing_table' ] );
        add_action( 'admin_notices', [ $this, 'admin_notice_table_error' ] );
        // Commented out to avoid duplicate menu - using AdminPanel.php instead

        add_filter( 'woocommerce_product_get_price', [ $this, 'apply_pricing_rules' ], 5, 2 );
        add_filter( 'woocommerce_product_get_sale_price', [ $this, 'apply_pricing_rules' ], 5, 2 );
        add_filter( 'woocommerce_get_price_html', [ $this, 'apply_pricing_to_price_html' ], 5, 2 );
        add_action( 'woocommerce_before_calculate_totals', [ $this, 'enforce_min_max_quantity' ] );
        add_filter( 'woocommerce_cart_item_price', [ $this, 'apply_cart_item_pricing' ], 10, 3 );
        add_filter( 'woocommerce_cart_item_subtotal', [ $this, 'apply_cart_item_subtotal_pricing' ], 10, 3 );
        add_action( 'woocommerce_after_calculate_totals', [ $this, 'fix_cart_totals' ] );
        
        // Apply pricing to checkout page as well
        add_filter( 'woocommerce_checkout_cart_item_quantity', [ $this, 'apply_checkout_item_pricing' ], 10, 3 );
        add_filter( 'woocommerce_checkout_cart_item_subtotal', [ $this, 'apply_checkout_item_subtotal_pricing' ], 10, 3 );
        
        // Apply pricing to order items to ensure correct totals
        add_action( 'woocommerce_checkout_create_order_line_item', [ $this, 'apply_order_item_pricing' ], 10, 4 );
        add_action( 'woocommerce_cart_updated', [ $this, 'clear_notice_flag' ] );
        add_action( 'woocommerce_add_to_cart', [ $this, 'clear_notice_flag' ] );
        add_action( 'woocommerce_remove_cart_item', [ $this, 'clear_notice_flag' ] );
        add_action( 'admin_post_' . self::SAVE_PRICING_RULE_NONCE, [ $this, 'save_pricing_rule' ] );
        add_action( 'admin_post_' . self::DELETE_PRICING_RULE_NONCE, [ $this, 'delete_pricing_rule' ] );
        
        // Hide coupon section for B2B users on products with B2B pricing
        add_action( 'wp_head', [ $this, 'hide_coupon_section_for_b2b' ] );
        
        // COMPLETELY DISABLE coupons for B2B users
        add_filter( 'woocommerce_coupon_is_valid', [ $this, 'disable_coupons_for_b2b' ], 10, 3 );
        add_filter( 'woocommerce_coupon_get_discount_amount', [ $this, 'block_coupon_discounts_for_b2b' ], 10, 5 );
        add_action( 'woocommerce_cart_calculate_fees', [ $this, 'remove_coupon_fees_for_b2b' ] );
        // Scripts are now handled by the main plugin file
        // Enqueue B2B assets
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_b2b_assets' ] );
        // Price request system - REMOVED: Duplicate of AdvancedFeatures quote_request_button

        // Display pricing widgets on product page
        add_action( 'woocommerce_single_product_summary', [ $this, 'render_pricing_widgets' ], 28 );
    }

    // Create custom table for pricing rules
    public static function create_pricing_table() {
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
        
        // Get charset collate with fallback
        if (method_exists($wpdb, 'get_charset_collate')) {
            $charset_collate = $wpdb->get_charset_collate();
        } else {
            $charset_collate = 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
        }
        $sql = "CREATE TABLE IF NOT EXISTS `" . esc_sql($table) . "` (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            product_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            role VARCHAR(64) DEFAULT '',
            user_id BIGINT UNSIGNED DEFAULT 0,
            group_id BIGINT UNSIGNED DEFAULT 0,
            geo_zone VARCHAR(64) DEFAULT '',
            start_date DATE NULL,
            end_date DATE NULL,
            min_qty INT DEFAULT 1,
            max_qty INT DEFAULT 0,
            price DECIMAL(20,6) NOT NULL,
            type VARCHAR(32) DEFAULT 'percentage',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY product_id (product_id),
            KEY role (role),
            KEY user_id (user_id),
            KEY min_qty (min_qty)
        ) " . $charset_collate;
        
        // Include upgrade.php if available, otherwise use fallback
        if (file_exists(ABSPATH . 'wp-admin/includes/upgrade.php')) {
            require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
            dbDelta( $sql );
        } else {
            // Fallback: try direct execution
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is a CREATE TABLE statement
            $wpdb->query( $sql );
        }
        

        $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
        if ($exists !== $table) {
            return false;
        }
        
        return true;
    }

    // Self-healing: check and create table if missing
    public function maybe_create_pricing_table() {
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
        $exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) );
        if ( $exists != $table ) {
            $result = self::create_pricing_table();
            if ( !$result ) {
                update_option( self::PRICING_TABLE_ERROR_OPTION, 1 );
            } else {
                delete_option( self::PRICING_TABLE_ERROR_OPTION );
            }
        } else {
                delete_option( self::PRICING_TABLE_ERROR_OPTION );
        }
    }

    // Check if pricing table exists and has data
    public function check_pricing_table() {
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
        
        $exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) );
        
        if ($exists != $table) {
            return false;
        }
        
        $count = $wpdb->get_var("SELECT COUNT(*) FROM `" . esc_sql($table) . "`");
        
        return true;
    }

    public function admin_notice_table_error() {
        if ( get_option( self::PRICING_TABLE_ERROR_OPTION ) ) {
            echo '<div class="notice notice-error"><p><strong>' . esc_html__('B2B Commerce:', 'b2b-commerce') . '</strong> ' . esc_html__('Could not create the pricing rules table. Please check your database permissions or contact your host.', 'b2b-commerce') . '</p></div>';
        }
    }

    // Check for product-level B2B pricing (set in product edit page)
    public function get_product_level_b2b_price($product_id, $user_roles) {
        $b2b_roles = apply_filters('b2b_commerce_pro_roles', ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer']);
        
        foreach ($user_roles as $role) {
            if (in_array($role, $b2b_roles)) {
                // Check for sale price first
                $sale_price = get_post_meta($product_id, self::B2B_META_PREFIX . $role . '_sale_price', true);
                if (!empty($sale_price) && $sale_price > 0) {
                    return floatval($sale_price);
                }
                
                // Check for regular price
                $regular_price = get_post_meta($product_id, self::B2B_META_PREFIX . $role . '_regular_price', true);
                if (!empty($regular_price) && $regular_price > 0) {
                    return floatval($regular_price);
                }
            }
        }
        
        return false; // No product-level pricing found
    }
    
    // Get B2B regular price for display purposes
    public function get_b2b_regular_price($product_id, $user_roles) {
        $b2b_roles = apply_filters('b2b_commerce_pro_roles', ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer']);
        
        foreach ($user_roles as $role) {
            if (in_array($role, $b2b_roles)) {
                // Get regular price for this role
                $regular_price = get_post_meta($product_id, self::B2B_META_PREFIX . $role . '_regular_price', true);
                if (!empty($regular_price) && $regular_price > 0) {
                    return floatval($regular_price);
                }
            }
        }
        
        return false; // No B2B regular price found
    }
    
    // Get B2B sale price for display purposes
    public function get_b2b_sale_price($product_id, $user_roles) {
        $b2b_roles = apply_filters('b2b_commerce_pro_roles', ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer']);
        
        foreach ($user_roles as $role) {
            if (in_array($role, $b2b_roles)) {
                // Get sale price for this role
                $sale_price = get_post_meta($product_id, self::B2B_META_PREFIX . $role . '_sale_price', true);
                if (!empty($sale_price) && $sale_price > 0) {
                    return floatval($sale_price);
                }
            }
        }
        
        return false; // No B2B sale price found
    }

    // Helper function to get the correct tiered price for a quantity
    private function get_tiered_price_for_quantity( $rules, $quantity, $original_price, $roles, $user_id, $product_id = 0 ) {
        $best_price = $original_price;
        $applicable_rules = [];

        // Find all applicable rules for this quantity
        foreach ( $rules as $rule ) {
            // Check matching conditions
            $matches = true;
            if ( $rule->role && !in_array( $rule->role, $roles, true ) ) {
                $matches = false;
            }
            if ( $rule->user_id && (int)$rule->user_id !== $user_id ) {
                $matches = false;
            }
            
            // Check if quantity meets minimum requirement
            if ( $rule->min_qty && $quantity < (int)$rule->min_qty ) {
                $matches = false;
            }
            
            // Check date validity
            $now = gmdate('Y-m-d');
            if ( $rule->start_date && $now < $rule->start_date ) { $matches = false; }
            if ( $rule->end_date && $now > $rule->end_date ) { $matches = false; }
            if ( ! $matches ) { continue; }
            
            // Calculate price based on rule
            $candidate = (float)$rule->price;
            if ( $rule->type === 'percentage' ) {
                $discount_percentage = abs( $candidate );
                
                // Use the original price as base for percentage calculations
                // This ensures the discount is applied to the actual product price
                $candidate = $original_price * ( 1 - ( $discount_percentage / 100 ) );
            }
            
            // Store applicable rules with their minimum quantity
            $applicable_rules[] = [
                'min_qty' => (int)$rule->min_qty,
                'price' => max( 0, $candidate )
            ];
        }

        // Sort rules by minimum quantity (lowest first) to find the best applicable tier
        usort($applicable_rules, function($a, $b) {
            return $a['min_qty'] - $b['min_qty'];
        });

        // Find the best applicable tier for this quantity (highest tier that applies)
        $best_rule = null;
        foreach ( $applicable_rules as $rule ) {
            if ( $quantity >= $rule['min_qty'] ) {
                $best_rule = $rule; // Keep the highest applicable tier
            }
        }
        
        if ( $best_rule ) {
            return $best_rule['price'];
        }

        return $best_price;
    }

    // Apply pricing rules to WooCommerce product price
    public function apply_pricing_rules( $price, $product ) {
        if ( ! is_user_logged_in() ) return $price;
        
        // SECURITY: Only approved B2B users get pricing discounts
        $user_id = get_current_user_id();
        $approval_status = get_user_meta($user_id, 'b2b_approval_status', true);
        
        if ($approval_status !== 'approved') {
            return $price; // No discount for unapproved users
        }
        
        // Check if this product has B2B pricing rules
        $product_id = $product->get_id();
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
        
        // COMPLETELY DISABLE COUPONS for B2B users to avoid conflicts
        $user = wp_get_current_user();
        $b2b_roles = ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer'];
        
        // Check if user has B2B role
        if (array_intersect($user->roles, $b2b_roles)) {
            // Remove any applied coupons for B2B users
            if (WC()->cart && !WC()->cart->is_empty()) {
                $applied_coupons = WC()->cart->get_applied_coupons();
                foreach ($applied_coupons as $coupon_code) {
                    WC()->cart->remove_coupon($coupon_code);
                }
            }
            
            // Block coupon processing for B2B users
            if (doing_action('woocommerce_cart_calculate_fees') || 
                doing_action('woocommerce_cart_calculate_totals') ||
                doing_action('woocommerce_coupon_get_discount_amount') ||
                doing_action('woocommerce_cart_totals_calculate_shipping')) {
                return $price; // Let B2B pricing handle everything, no coupons
            }
        }
        
        // Ensure price is a float
        $price = (float) $price;
        
        $user = wp_get_current_user();
        $user_id = $user->ID;
        $roles = $user->roles;
        $product_id = $product->get_id();
        
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
        
        // Query ONLY product-specific rules (no global rules)
        // This ensures each product only uses its own pricing rules
        $rules = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM `" . esc_sql($table) . "` WHERE product_id = %d",
                $product_id
            )
        );
        
        // Check for tiered pricing first (takes precedence over product-level pricing)
        if (!empty($rules)) {
            $best_price = $this->get_tiered_price_for_quantity($rules, 1, $price, $roles, $user_id, $product_id);
            if ($best_price !== $price) {
                return $best_price;
            }
        }
        
        // If no tiered pricing found, check for product-level B2B pricing (set in product edit page)
        $product_level_price = $this->get_product_level_b2b_price($product_id, $roles);
        if ($product_level_price !== false) {
            return $product_level_price;
        }
        
        if (empty($rules)) {
            return $price; // No rules found, return original price
        }
        
        $best_price = $price;
        $matched_rule = null;
        
        foreach ( $rules as $rule ) {
            $rule_matches = true;
            
            // Check role
            if ( $rule->role && ! empty($rule->role) && ! in_array( $rule->role, $roles ) ) {
                $rule_matches = false;
            }
            
            // Check user
            if ( $rule->user_id && $rule->user_id != $user_id ) {
                $rule_matches = false;
            }
            
            // Check group
            if ( $rule->group_id ) {
                $user_groups = wp_get_object_terms( $user_id, self::B2B_USER_GROUP_TAXONOMY, [ 'fields' => 'ids' ] );
                if ( ! in_array( $rule->group_id, $user_groups ) ) {
                    $rule_matches = false;
                }
            }
            
            // Check time
            $now = gmdate( 'Y-m-d' );
            if ( $rule->start_date && $now < $rule->start_date ) {
                $rule_matches = false;
            }
            if ( $rule->end_date && $now > $rule->end_date ) {
                $rule_matches = false;
            }
            
            // If rule matches, apply it
            if ( $rule_matches ) {
                $rule_price = floatval($rule->price);

                // Respect minimum quantity: on price display we only know quantity = 1
                // So ignore rules that require a higher minimum
                if ( isset($rule->min_qty) && intval($rule->min_qty) > 1 ) {
                    continue;
                }

                // Handle percentage discounts (treat stored value as discount percent regardless of sign)
                if ($rule->type === 'percentage') {
                    $discount_percentage = abs((float)$rule_price);
                    
                    // FIX: Use B2B regular price as base for percentage calculations
                    $base_price = (float)$price;
                    
                    // Check if there's a B2B regular price for this role
                    $b2b_regular_price = $this->get_b2b_regular_price($product_id, $roles);
                    if ($b2b_regular_price !== false) {
                        $base_price = $b2b_regular_price; // Use B2B price as base for percentage
                    }
                    
                    // ADDITIONAL: Direct check for wholesale customer price
                    if ($base_price == (float)$price) {
                        $wholesale_price = get_post_meta($product_id, '_b2b_wholesale_customer_regular_price', true);
                        if (!empty($wholesale_price) && $wholesale_price > 0) {
                            $base_price = floatval($wholesale_price);
                        }
                    }
                    
                    $rule_price = $base_price * (1 - ($discount_percentage / 100));
                }
                
                // Use this rule if it's better than current best
                if ( $rule_price < $best_price ) {
                    $best_price = $rule_price;
                    $matched_rule = $rule;
                }
            }
        }
        
        
        return $best_price;
    }

    // Apply pricing rules to price HTML display
    public function apply_pricing_to_price_html( $price_html, $product ) {
        if ( ! is_user_logged_in() ) return $price_html;
        
        // SECURITY: Only approved B2B users see pricing discounts
        $user_id = get_current_user_id();
        $approval_status = get_user_meta($user_id, 'b2b_approval_status', true);
        
        if ($approval_status !== 'approved') {
            return $price_html; // No discount display for unapproved users
        }
        
        $user = wp_get_current_user();
        $user_id = $user->ID;
        $roles = $user->roles;
        $product_id = $product->get_id();
        
        // First check for product-level B2B pricing (set in product edit page)
        $product_level_price = $this->get_product_level_b2b_price($product_id, $roles);
        if ($product_level_price !== false) {
            // Get the B2B regular price for this role to show as strikethrough
            $b2b_regular_price = $this->get_b2b_regular_price($product_id, $roles);
            
            // Check if there's a B2B sale price (different from regular price)
            $b2b_sale_price = $this->get_b2b_sale_price($product_id, $roles);
            
            $new_price_html = '<span class="price">';
            
            if ($b2b_sale_price && $b2b_sale_price < $b2b_regular_price) {
                // There's a sale price - show regular price as strikethrough, sale price as active
                $new_price_html .= '<del><span class="woocommerce-Price-amount amount">' . wc_price($b2b_regular_price) . '</span></del> ';
                $new_price_html .= '<ins><span class="woocommerce-Price-amount amount">' . wc_price($b2b_sale_price) . '</span></ins>';
            } else {
                // No sale price - just show the B2B price without strikethrough
                $new_price_html .= '<span class="woocommerce-Price-amount amount">' . wc_price($product_level_price) . '</span>';
            }
            
            $new_price_html .= '</span>';
            return $new_price_html;
        }
        
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
        
        // Query product-specific rules AND global rules (product_id = 0)
        $rules = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM `" . esc_sql($table) . "` WHERE product_id = %d",
                $product_id
            )
        );
        
        if (empty($rules)) {
            return $price_html; // No rules found, return original price
        }
        
        $original_price = (float) $product->get_price();
        $best_price = $original_price;
        $matched_rule = null;
        
        foreach ( $rules as $rule ) {
            $rule_matches = true;
            
            // Check role
            if ( $rule->role && ! empty($rule->role) && ! in_array( $rule->role, $roles ) ) {
                $rule_matches = false;
            }
            
            // Check user
            if ( $rule->user_id && $rule->user_id != $user_id ) {
                $rule_matches = false;
            }
            
            // Check group
            if ( $rule->group_id ) {
                $user_groups = wp_get_object_terms( $user_id, self::B2B_USER_GROUP_TAXONOMY, [ 'fields' => 'ids' ] );
                if ( ! in_array( $rule->group_id, $user_groups ) ) {
                    $rule_matches = false;
                }
            }
            
            // Check time
            $now = gmdate( 'Y-m-d' );
            if ( $rule->start_date && $now < $rule->start_date ) {
                $rule_matches = false;
            }
            if ( $rule->end_date && $now > $rule->end_date ) {
                $rule_matches = false;
            }
            
    
            // Higher quantity discounts will be shown in bulk calculator
            if ( isset($rule->min_qty) && intval($rule->min_qty) > 1 ) {
                continue;
            }
            
            // If rule matches, apply it
            if ( $rule_matches ) {
                $rule_price = floatval($rule->price);

                // Handle percentage discounts
                if ($rule->type === 'percentage') {
                    $discount_percentage = abs($rule_price);
                    
                    // FIX: Use B2B regular price as base for percentage calculations
                    $base_price = $original_price;
                    
                    // Check if there's a B2B regular price for this role
                    $b2b_regular_price = $this->get_b2b_regular_price($product_id, $roles);
                    if ($b2b_regular_price !== false) {
                        $base_price = $b2b_regular_price; // Use B2B price as base for percentage
                    }
                    
                    // ADDITIONAL: Direct check for wholesale customer price
                    if ($base_price == $original_price) {
                        $wholesale_price = get_post_meta($product_id, '_b2b_wholesale_customer_regular_price', true);
                        if (!empty($wholesale_price) && $wholesale_price > 0) {
                            $base_price = floatval($wholesale_price);
                        }
                    }
                    
                    $rule_price = $base_price * (1 - ($discount_percentage / 100));
                }
                
                // Use this rule if it's better than current best
                if ( $rule_price < $best_price ) {
                    $best_price = $rule_price;
                    $matched_rule = $rule;
                }
            }
        }
        

        

        if ( $matched_rule && $best_price < $original_price ) {
            $discount_percentage = 0;
            if ( $matched_rule->type === 'percentage' ) {
                $discount_percentage = abs((float) $matched_rule->price);
            }
            
            // Create new price HTML with discount
            $new_price_html = '<span class="price">';
            $new_price_html .= '<del><span class="woocommerce-Price-amount amount">' . wc_price($original_price) . '</span></del> ';
            $new_price_html .= '<ins><span class="woocommerce-Price-amount amount">' . wc_price($best_price) . '</span></ins>';
            if ( $discount_percentage > 0 ) {
                $new_price_html .= ' <span class="b2b-discount-badge">(' . $discount_percentage . '% ' . esc_html__('off', 'b2b-commerce') . ')</span>';
            }
            $new_price_html .= '</span>';
            
            return $new_price_html;
        }
        
        return $price_html;
    }

    // Enforce min/max quantity in cart and apply correct pricing
    public function enforce_min_max_quantity( $cart ) {
        if ( is_admin() ) return;
        
        // Prevent infinite loops
        if ( WC()->session && WC()->session->get('b2b_pricing_processed') ) {
            return;
        }
        
        // Set flag to prevent infinite loops
        if ( WC()->session ) {
            WC()->session->set('b2b_pricing_processed', true);
        }
        
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;

        $user = wp_get_current_user();
        $roles = (array) ($user->roles ?? []);
        $user_id = (int) ($user->ID ?? 0);

        foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
            $product    = $cart_item['data'];
            $product_id = $cart_item['product_id'];
            $quantity   = (int) $cart_item['quantity'];

            // Get pricing rules for this product
            $rules = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM `" . esc_sql($table) . "` WHERE product_id = %d",
                    $product_id
                )
            );

            // Get original price
            $original_price = $product->get_regular_price();
            if ($original_price === '') {
                $original_price = $product->get_price();
            }
        $original_price = (float) $original_price;
        $best_price = $this->get_tiered_price_for_quantity( $rules, $quantity, $original_price, $roles, $user_id, $product_id );

            // Check for product-level B2B pricing and use the better price
            $product_level_price = $this->get_product_level_b2b_price($product_id, $roles);
            if ($product_level_price !== false) {
                // Only use product-level pricing if no tiered pricing was found
                if ($best_price == $original_price) {
                    $best_price = $product_level_price;
                }
                // If tiered pricing was found, use it regardless of product-level pricing
            }

            // Apply best price for this cart item and quantity
            if ( $best_price !== $original_price ) {
                $product->set_price( $best_price );
            }
        }
        
        // Note: No notices are displayed - user doesn't want quantity notices
    }
    
    // Apply tiered pricing to cart item prices
    public function apply_cart_item_pricing( $price, $cart_item, $cart_item_key ) {
        if ( is_admin() ) return $price;
        if ( ! is_user_logged_in() ) return $price;
        
        // SECURITY: Only approved B2B users get pricing discounts
        $user_id = get_current_user_id();
        $approval_status = get_user_meta($user_id, 'b2b_approval_status', true);
        
        if ($approval_status !== 'approved') {
            return $price; // No discount for unapproved users
        }
        
        $product = $cart_item['data'];
        $product_id = $cart_item['product_id'];
        $quantity = (int) $cart_item['quantity'];
        
        $user = wp_get_current_user();
        $roles = (array) ($user->roles ?? []);
        $user_id = (int) ($user->ID ?? 0);
        
        // Get original price - use the actual displayed price for calculations
        $original_price = (float) $product->get_price();
        if ($original_price === '') {
            $original_price = (float) $product->get_regular_price();
        }
        
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
        
        // Get pricing rules for this product
        $rules = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM `" . esc_sql($table) . "` WHERE product_id = %d",
                $product_id
            )
        );
        
        // Find the best applicable rule for this quantity
        $best_price = $original_price;
        $applicable_rules = [];
        
        foreach ($rules as $rule) {
            // Check if rule applies to user's role
            if (in_array($rule->role, $roles) && $quantity >= $rule->min_qty) {
                $candidate = (float)$rule->price;
                
                if ($rule->type === 'percentage') {
                    $discount_percentage = abs($candidate);
                    // Use the actual product price as base for percentage calculations
                    $candidate = $original_price * (1 - ($discount_percentage / 100));
                }
                
                $applicable_rules[] = [
                    'min_qty' => (int)$rule->min_qty,
                    'price' => max(0, $candidate)
                ];
            }
        }
        
        // Sort by min_qty descending to get the highest applicable tier
        usort($applicable_rules, function($a, $b) {
            return $b['min_qty'] - $a['min_qty'];
        });
        
        // Get the best rule (highest applicable tier)
        if (!empty($applicable_rules)) {
            $best_price = $applicable_rules[0]['price'];
        }
        
        // Return the best price
        return $best_price;
    }
    
    // Apply tiered pricing to cart item subtotals
    public function apply_cart_item_subtotal_pricing( $subtotal, $cart_item, $cart_item_key ) {
        if ( is_admin() ) return $subtotal;
        if ( ! is_user_logged_in() ) return $subtotal;
        
        // SECURITY: Only approved B2B users get pricing discounts
        $user_id = get_current_user_id();
        $approval_status = get_user_meta($user_id, 'b2b_approval_status', true);
        
        if ($approval_status !== 'approved') {
            return $subtotal; // No discount for unapproved users
        }
        
        $product = $cart_item['data'];
        $product_id = $cart_item['product_id'];
        $quantity = (int) $cart_item['quantity'];
        
        $user = wp_get_current_user();
        $roles = (array) ($user->roles ?? []);
        
        // Get original price - use the actual displayed price for calculations
        $original_price = (float) $product->get_price();
        if ($original_price === '') {
            $original_price = (float) $product->get_regular_price();
        }
        
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
        
        // Get pricing rules for this product
        $rules = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM `" . esc_sql($table) . "` WHERE product_id = %d",
                $product_id
            )
        );
        
        // Find the best applicable rule for this quantity
        $best_price = $original_price;
        $applicable_rules = [];
        
        foreach ($rules as $rule) {
            // Check if rule applies to user's role
            if (in_array($rule->role, $roles) && $quantity >= $rule->min_qty) {
                $candidate = (float)$rule->price;
                
                if ($rule->type === 'percentage') {
                    $discount_percentage = abs($candidate);
                    // Use the actual product price as base for percentage calculations
                    $candidate = $original_price * (1 - ($discount_percentage / 100));
                }
                
                $applicable_rules[] = [
                    'min_qty' => (int)$rule->min_qty,
                    'price' => max(0, $candidate)
                ];
            }
        }
        
        // Sort by min_qty descending to get the highest applicable tier
        usort($applicable_rules, function($a, $b) {
            return $b['min_qty'] - $a['min_qty'];
        });
        
        // Get the best rule (highest applicable tier)
        if (!empty($applicable_rules)) {
            $best_price = $applicable_rules[0]['price'];
        }
        
        // Calculate and return the correct subtotal
        if ($best_price !== $original_price) {
            return wc_price($best_price * $quantity);
        }
        
        return $subtotal;
    }
    
    // Apply pricing to order items to ensure correct totals
    public function apply_order_item_pricing( $item, $cart_item_key, $values, $order ) {
        if ( is_admin() ) return;
        if ( ! is_user_logged_in() ) return;
        
        // SECURITY: Only approved B2B users get pricing discounts
        $user_id = get_current_user_id();
        $approval_status = get_user_meta($user_id, 'b2b_approval_status', true);
        
        if ($approval_status !== 'approved') {
            return; // No discount for unapproved users
        }
        
        $product = $values['data'];
        $product_id = $product->get_id();
        $quantity = (int) $values['quantity'];
        
        $user = wp_get_current_user();
        $roles = (array) ($user->roles ?? []);
        $user_id = (int) ($user->ID ?? 0);
        
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
        
        // Get pricing rules for this product
        $rules = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM `" . esc_sql($table) . "` WHERE product_id = %d",
                $product_id
            )
        );
        
        // Get original price - use the actual displayed price for calculations
        $original_price = $product->get_price();
        if ($original_price === '') {
            $original_price = $product->get_regular_price();
        }
        $original_price = (float) $original_price;
        
        // Calculate the best price using tiered pricing rules
        $best_price = $this->get_tiered_price_for_quantity( $rules, $quantity, $original_price, $roles, $user_id, $product_id );
        
        // Apply the tiered pricing to the order item
        if ( $best_price !== $original_price ) {
            $item->set_subtotal( $best_price * $quantity );
            $item->set_total( $best_price * $quantity );
        }
    }
    
    // Apply pricing to checkout item display
    public function apply_checkout_item_pricing( $quantity, $cart_item, $cart_item_key ) {
        // This function ensures the quantity display is correct on checkout
        return $quantity;
    }
    
    // Apply pricing to checkout item subtotal display
    public function apply_checkout_item_subtotal_pricing( $subtotal, $cart_item, $cart_item_key ) {
        if ( is_admin() ) return $subtotal;
        
        $product = $cart_item['data'];
        $product_id = $cart_item['product_id'];
        $quantity = (int) $cart_item['quantity'];
        
        $user = wp_get_current_user();
        $roles = (array) ($user->roles ?? []);
        $user_id = (int) ($user->ID ?? 0);
        
        // Check for product-level B2B pricing (set in product edit page)
        $product_level_price = $this->get_product_level_b2b_price($product_id, $roles);
        
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
        
        // Get pricing rules for this product
        $rules = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM `" . esc_sql($table) . "` WHERE product_id = %d",
                $product_id
            )
        );
        
        // Get original price - use the actual displayed price for calculations
        $original_price = $product->get_price();
        if ($original_price === '') {
            $original_price = $product->get_regular_price();
        }
        $original_price = (float) $original_price;
        
        // Calculate the best price using tiered pricing rules
        $best_price = $this->get_tiered_price_for_quantity( $rules, $quantity, $original_price, $roles, $user_id, $product_id );
        
        // Check for product-level B2B pricing and use the better price
        if ($product_level_price !== false) {
            // Only use product-level pricing if no tiered pricing was found
            if ($best_price == $original_price) {
                $best_price = $product_level_price;
            }
            // If tiered pricing was found, use it regardless of product-level pricing
            // This ensures tiered pricing takes precedence over product-level pricing
        }
        
        // Calculate the correct subtotal
        if ( $best_price !== $original_price ) {
            // For tiered pricing, multiply per-unit price by quantity
            return wc_price( $best_price * $quantity );
        }
        
        return $subtotal;
    }
    
    // Fix cart totals to ensure correct pricing (only for B2B users)
    public function fix_cart_totals( $cart ) {
        if ( is_admin() ) return;
        if ( ! is_user_logged_in() ) return;
        
        // Only run for approved B2B users
        $user_id = get_current_user_id();
        $approval_status = get_user_meta($user_id, 'b2b_approval_status', true);
        
        if ($approval_status !== 'approved') {
            return; // Don't interfere with normal users or unapproved B2B users
        }
        
        // Prevent infinite loops
        if ( WC()->session && WC()->session->get('b2b_totals_processed') ) {
            return;
        }
        
        // Set flag to prevent infinite loops
        if ( WC()->session ) {
            WC()->session->set('b2b_totals_processed', true);
        }
        
        $user = wp_get_current_user();
        $roles = (array) ($user->roles ?? []);
        $b2b_roles = ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer'];
        
        // Only run for users with B2B roles
        if (!array_intersect($user->roles, $b2b_roles)) {
            return; // Not a B2B user, don't interfere
        }
        
        $correct_subtotal = 0;
        
        foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
            $product = $cart_item['data'];
            $product_id = $cart_item['product_id'];
            $quantity = (int) $cart_item['quantity'];
            
            // Get the correct price for this item
            $product_level_price = $this->get_product_level_b2b_price($product_id, $roles);
            
            global $wpdb;
            $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
            
            // Get pricing rules for this product
            $rules = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM `" . esc_sql($table) . "` WHERE product_id = %d",
                    $product_id
                )
            );
            
            // Get original price - use the actual displayed price for calculations
            $original_price = $product->get_price();
            if ($original_price === '') {
                $original_price = $product->get_regular_price();
            }
            $original_price = (float) $original_price;
            
            // Calculate the best price using tiered pricing rules
            $best_price = $this->get_tiered_price_for_quantity( $rules, $quantity, $original_price, $roles, $user->ID, $product_id );
            
            // Compare tiered pricing with product-level B2B pricing
            if ($product_level_price !== false) {
                // Only use product-level pricing if no tiered pricing was found
                if ($best_price == $original_price) {
                    $best_price = $product_level_price;
                }
                // If tiered pricing was found, use it regardless of product-level pricing
            }
            
            // Add to correct subtotal
            $correct_subtotal += $best_price * $quantity;
        }
        
        // Only override totals if we have B2B pricing that's different from original
        if ($correct_subtotal > 0 && $correct_subtotal != $cart->get_subtotal()) {
            $cart->set_subtotal( $correct_subtotal );
            $cart->set_total( $correct_subtotal );
        }
    }
    
    // Clear notice flag when cart is updated
    public function clear_notice_flag() {
        if (WC()->session) {
            WC()->session->__unset('b2b_quantity_notices_processed');
            WC()->session->__unset('b2b_pricing_processed');
            WC()->session->__unset('b2b_totals_processed');
        }
    }

    // Save pricing rule (add/edit)
    public function save_pricing_rule() {
        if (!current_user_can('manage_woocommerce') || !isset($_POST['b2b_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['b2b_nonce'])), self::SAVE_PRICING_RULE_NONCE)) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'b2b-commerce'));
        }
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
        // Sanitize and validate input data
        $data = [
            'product_id' => isset($_POST['product_id']) ? max(0, intval(wp_unslash($_POST['product_id']))) : 0,
            'role' => isset($_POST['role']) ? sanitize_text_field(wp_unslash($_POST['role'])) : '',
            'user_id' => isset($_POST['user_id']) ? max(0, intval(wp_unslash($_POST['user_id']))) : 0,
            'group_id' => isset($_POST['group_id']) ? max(0, intval(wp_unslash($_POST['group_id']))) : 0,
            'geo_zone' => isset($_POST['geo_zone']) ? sanitize_text_field(wp_unslash($_POST['geo_zone'])) : '',
            'start_date' => isset($_POST['start_date']) ? sanitize_text_field(wp_unslash($_POST['start_date'])) : '',
            'end_date' => isset($_POST['end_date']) ? sanitize_text_field(wp_unslash($_POST['end_date'])) : '',
            'min_qty' => isset($_POST['min_qty']) ? max(1, intval(wp_unslash($_POST['min_qty']))) : 1,
            'max_qty' => isset($_POST['max_qty']) ? max(0, intval(wp_unslash($_POST['max_qty']))) : 0,
            'price' => isset($_POST['price']) ? floatval(wp_unslash($_POST['price'])) : 0,
            'type' => isset($_POST['type']) && in_array($_POST['type'], ['percentage', 'fixed']) ? sanitize_text_field(wp_unslash($_POST['type'])) : 'percentage',
        ];
        if (!empty(sanitize_text_field(wp_unslash($_POST['id'])))) {
            $rule_id = max(0, intval(wp_unslash($_POST['id'])));
            if ($rule_id > 0) {
                $wpdb->update($table, $data, ['id' => $rule_id], null, ['%d']);
            }
        } else {
            $wpdb->insert($table, $data);
        }
        
        
        wp_redirect(admin_url('admin.php?page=' . self::ADMIN_PAGE_SLUG));
        exit;
    }

    // Delete pricing rule
    public function delete_pricing_rule() {
        if (!current_user_can('manage_woocommerce') || !isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), self::DELETE_PRICING_RULE_NONCE)) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'b2b-commerce'));
        }
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
        $rule_id = isset($_GET['id']) ? max(0, intval(wp_unslash($_GET['id']))) : 0;
        if ($rule_id > 0) {
            $wpdb->delete($table, ['id' => $rule_id], ['%d']);
        }
        
        
        wp_redirect(admin_url('admin.php?page=' . self::ADMIN_PAGE_SLUG));
        exit;
    }

    
    // Scripts are now handled by the main plugin file
    
    // Enqueue B2B styles and scripts
    public function enqueue_b2b_assets() {
        wp_enqueue_style('b2b-commerce', B2B_COMMERCE_URL . 'assets/css/b2b-commerce.css', [], B2B_COMMERCE_VERSION);
        wp_enqueue_script('b2b-commerce', B2B_COMMERCE_URL . 'assets/js/b2b-commerce.js', ['jquery'], B2B_COMMERCE_VERSION, true);
        wp_localize_script('b2b-commerce', 'b2b_ajax', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce(self::AJAX_NONCE)
        ]);
    }

    // Advanced pricing features implementation
    public function tiered_pricing() {
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
        $product_id = get_the_ID();
        $user_id = get_current_user_id();
        $user_roles = is_user_logged_in() ? (array) wp_get_current_user()->roles : [];
        
        // Check if user is logged in and has B2B role
        if (!is_user_logged_in()) {
            return ''; // Don't show tiered pricing to non-logged-in users
        }
        
        $user = wp_get_current_user();
        $user_roles = $user->roles;
        $b2b_roles = apply_filters('b2b_customer_roles', ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer']);
        
        // Always show tiered pricing to administrators for management purposes
        if (current_user_can('manage_options') || current_user_can('manage_woocommerce') || current_user_can('edit_products')) {
            // Administrators can always see tiered pricing
        } else {
            // For non-admins, check B2B role and product visibility
            if (!array_intersect($user_roles, $b2b_roles)) {
                return ''; // Don't show tiered pricing to non-B2B users
            }
            
            // Check if user is allowed to see this product (respects B2B visibility settings)
            if (class_exists('B2B\\ProductManager')) {
                $product_manager = new \B2B\ProductManager();
                if (!$product_manager->is_user_allowed_for_product($product_id)) {
                    return ''; // Don't show tiered pricing if user can't access this product
                }
            }
        }
        
        // Get tiered pricing rules for this product
        // Show only rules relevant to the current user's role
        if (current_user_can('manage_options') || current_user_can('manage_woocommerce') || current_user_can('edit_products')) {
            // Administrators see all rules for management purposes
            $rules = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM `" . esc_sql($table) . "` WHERE product_id = %d ORDER BY role, min_qty ASC",
                    $product_id
                )
            );
            
            // Only show tiered pricing if this specific product has its own rules
            // Don't fall back to global rules to avoid showing other products' pricing
        } else {
            // For non-admins, only show rules for their specific role
            $placeholders = implode(',', array_fill(0, count($user_roles), '%s'));
            $query = "SELECT * FROM `" . esc_sql($table) . "` WHERE product_id = %d AND role IN ($placeholders) ORDER BY role, min_qty ASC";
            // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- Table name is properly escaped
            $rules = $wpdb->get_results(
                $wpdb->prepare($query, array_merge([$product_id], $user_roles))
            );
            // phpcs:enable
            
            // Only show tiered pricing if this specific product has its own rules
            // Don't fall back to global rules to avoid showing other products' pricing
        }
        
        if (empty($rules)) return '';
        
        $output = '<div class="b2b-tiered-pricing">';
        $output .= '<h4>' . esc_html__('Tiered Pricing', 'b2b-commerce') . '</h4>';
        $output .= '<table class="tiered-pricing-table">';
        $output .= '<thead><tr><th>' . esc_html__('Quantity', 'b2b-commerce') . '</th><th>' . esc_html__('Price', 'b2b-commerce') . '</th><th>' . esc_html__('Savings', 'b2b-commerce') . '</th></tr></thead><tbody>';
        
        foreach ($rules as $rule) {
            // Use the actual displayed price (sale price if applicable) for calculations
            $product = wc_get_product($product_id);
            $original_price = (float) $product->get_price();
            if ($original_price === '') {
                $original_price = (float) $product->get_regular_price();
            }
            
            // Use the actual product price as base for percentage calculations
            $base_price = $original_price;
            
            if ($rule->type === 'percentage') {
                $display_price = $base_price * (1 - (abs($rule->price)/100));
                $savings = max(0, $base_price - $display_price);
                $savings_percent = $base_price > 0 ? ($savings / $base_price) * 100 : 0;
                $savings_display = sprintf('%.1f%%', $savings_percent);
            } else {
                // Fixed pricing
                $display_price = (float) $rule->price;
                $savings = $base_price - $display_price;
                if ($savings > 0) {
                    $savings_display = wc_price($savings) . ' ' . esc_html__('off', 'b2b-commerce');
                } elseif ($savings < 0) {
                    $savings_display = wc_price(abs($savings)) . ' ' . esc_html__('more', 'b2b-commerce');
                } else {
                    $savings_display = esc_html__('Same price', 'b2b-commerce');
                }
            }
            
            $output .= '<tr>';
            $output .= '<td>' . esc_html($rule->min_qty) . '+' . '</td>';
            $output .= '<td>' . wc_price($display_price) . '</td>';
            $output .= '<td>' . $savings_display . '</td>';
            $output .= '</tr>';
        }
        
        $output .= '</tbody></table></div>';
        return $output;
    }

    public function role_based_pricing() {
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
        $product_id = get_the_ID();
        $user_roles = wp_get_current_user()->roles;
        
        // Check if user is logged in and has B2B role
        if (!is_user_logged_in()) {
            return ''; // Don't show role-based pricing to non-logged-in users
        }
        
        $user = wp_get_current_user();
        $user_roles = $user->roles;
        $b2b_roles = apply_filters('b2b_customer_roles', ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer']);
        
        // Always show role-based pricing to administrators for management purposes
        if (current_user_can('manage_options') || current_user_can('manage_woocommerce') || current_user_can('edit_products')) {
            // Administrators can always see role-based pricing
        } else {
            // For non-admins, check B2B role and product visibility
            if (!array_intersect($user_roles, $b2b_roles)) {
                return ''; // Don't show role-based pricing to non-B2B users
            }
            
            // Check if user is allowed to see this product (respects B2B visibility settings)
            if (class_exists('B2B\\ProductManager')) {
                $product_manager = new \B2B\ProductManager();
                if (!$product_manager->is_user_allowed_for_product($product_id)) {
                    return ''; // Don't show role-based pricing if user can't access this product
                }
            }
        }
        
        $placeholders = implode(',', array_fill(0, count($user_roles), '%s'));
        $query = "SELECT * FROM `" . esc_sql($table) . "` WHERE (product_id = %d OR product_id = 0) AND role IN ($placeholders) ORDER BY product_id DESC";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is properly escaped
        $rules = $wpdb->get_results($wpdb->prepare($query, array_merge([$product_id], $user_roles)));
        
        if (empty($rules)) return '';
        
        $output = '<div class="b2b-role-pricing">';
        $output .= '<h4>' . esc_html__('Your Pricing', 'b2b-commerce') . '</h4>';
        $output .= '<ul>';
        
        foreach ($rules as $rule) {
            if ($rule->type === 'percentage') {
                $label = abs($rule->price) . '% ' . esc_html__('discount','b2b-commerce');
            } else {
                $label = wc_price($rule->price) . ' ' . esc_html__('per unit', 'b2b-commerce');
            }
            $output .= '<li>' . esc_html(ucfirst(str_replace('_', ' ', $rule->role))) . ': ' . $label . '</li>';
        }
        
        $output .= '</ul></div>';
        return $output;
    }

    public function customer_specific_pricing() {
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
        $product_id = get_the_ID();
        $user_id = get_current_user_id();
        
        if (!$user_id) return '';
        
        $rule = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM `" . esc_sql($table) . "` WHERE (product_id = %d OR product_id = 0) AND user_id = %d ORDER BY product_id DESC LIMIT 1",
            $product_id, $user_id
        ));
        
        if (!$rule) return '';
        
        $output = '<div class="b2b-customer-pricing">';
        $output .= '<h4>' . esc_html__('Your Special Price', 'b2b-commerce') . '</h4>';
        $output .= '<p class="special-price">' . wc_price($rule->price) . '</p>';
        $output .= '</div>';
        
        return $output;
    }

    public function geographic_pricing() {
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
        $product_id = get_the_ID();
        
        // Get user's location (simplified - in production, use geolocation)
        $user_country = WC()->customer ? sanitize_text_field(WC()->customer->get_billing_country()) : '';
        if (!$user_country) return '';
        
        $rule = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM `" . esc_sql($table) . "` WHERE (product_id = %d OR product_id = 0) AND geo_zone = %s ORDER BY product_id DESC LIMIT 1",
            $product_id, $user_country
        ));
        
        if (!$rule) return '';
        
        $output = '<div class="b2b-geo-pricing">';
        $output .= '<h4>' . __('Regional Pricing', 'b2b-commerce') . '</h4>';
        // translators: %1$s is the country/region name, %2$s is the formatted price
        $output .= '<p>' . sprintf(__('Price for %1$s: %2$s', 'b2b-commerce'), esc_html($user_country), wc_price($rule->price)) . '</p>';
        $output .= '</div>';
        
        return $output;
    }

    public function time_based_pricing() {
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
        $product_id = get_the_ID();
        $current_date = sanitize_text_field(current_time('Y-m-d'));
        
        $rule = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM `" . esc_sql($table) . "` WHERE (product_id = %d OR product_id = 0) AND start_date <= %s AND end_date >= %s ORDER BY product_id DESC LIMIT 1",
            $product_id, $current_date, $current_date
        ));
        
        if (!$rule) return '';
        
        $output = '<div class="b2b-time-pricing">';
        $output .= '<h4>' . esc_html__('Limited Time Offer', 'b2b-commerce') . '</h4>';
        // translators: %s is the formatted special price
        $output .= '<p>' . sprintf(esc_html__('Special price: %s', 'b2b-commerce'), wc_price($rule->price)) . '</p>';
        // translators: %s is the end date for the offer
        $output .= '<p>' . sprintf(esc_html__('Valid until: %s', 'b2b-commerce'), esc_html($rule->end_date)) . '</p>';
        $output .= '</div>';
        
        return $output;
    }

    // Render pricing-related widgets on product page
    public function render_pricing_widgets() {
        echo wp_kses_post($this->tiered_pricing());
        // Removed role_based_pricing() - user only wants tiered pricing table
        echo wp_kses_post($this->min_max_quantity());
    }

    public function min_max_quantity() {
        // Completely disable all quantity notices - user doesn't want any notices showing
        return '';
    }
    
    // Debug function to test tiered pricing
    public function debug_tiered_pricing($product_id, $quantity = 10) {
        if (!current_user_can('manage_options')) {
            return 'Access denied';
        }
        
        global $wpdb;
        $table = $wpdb->prefix . self::PRICING_TABLE_NAME;
        
        // Get rules for this product
        $rules = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM `" . esc_sql($table) . "` WHERE product_id = %d",
                $product_id
            )
        );
        
        $user = wp_get_current_user();
        $roles = $user->roles;
        $user_id = $user->ID;
        
        // Get product
        $product = wc_get_product($product_id);
        if (!$product) {
            return 'Product not found';
        }
        
        $original_price = $product->get_regular_price();
        if ($original_price === '') {
            $original_price = get_post_meta($product_id, '_regular_price', true);
        }
        if ($original_price === '') {
            $original_price = $product->get_price();
        }
        $original_price = (float) $original_price;
        
        // Check for product-level B2B pricing
        $product_level_price = $this->get_product_level_b2b_price($product_id, $roles);
        
        $debug_info = "=== B2B Tiered Pricing Debug ===\n";
        $debug_info .= "Product ID: {$product_id}\n";
        $debug_info .= "Quantity: {$quantity}\n";
        $debug_info .= "Original Price: {$original_price}\n";
        $debug_info .= "Product Level B2B Price: " . ($product_level_price !== false ? $product_level_price : 'None') . "\n";
        $debug_info .= "User Roles: " . implode(', ', $roles) . "\n";
        $debug_info .= "Found Rules: " . count($rules) . "\n\n";
        
        foreach ($rules as $rule) {
            $debug_info .= "Rule: Role={$rule->role}, MinQty={$rule->min_qty}, Price={$rule->price}, Type={$rule->type}\n";
        }
        
        $best_price = $this->get_tiered_price_for_quantity($rules, $quantity, $original_price, $roles, $user_id, $product_id);
        $debug_info .= "\nBest Price: {$best_price}\n";
        $debug_info .= "Total for {$quantity} items: " . ($best_price * $quantity) . "\n";
        
        // Test 90% discount calculation
        $test_90_percent = $original_price * 0.1;
        $debug_info .= "\n90% Discount Test: {$original_price} * 0.1 = {$test_90_percent}\n";
        
        return $debug_info;
    }

    public function price_request() {
        // Quote functionality is disabled in the free version
        // This feature is available in the Pro version
        return '';
    }
    
    // Simple test function to check if tiered pricing is working
    public function test_tiered_pricing() {
        if (!current_user_can('manage_options')) {
            return 'Access denied - Admin only';
        }
        
        // Get the current user's cart
        if (!WC()->cart || WC()->cart->is_empty()) {
            return 'Cart is empty. Please add some items first.';
        }
        
        $cart_items = WC()->cart->get_cart();
        $test_results = "=== B2B Tiered Pricing Test ===\n\n";
        
        foreach ($cart_items as $cart_item_key => $cart_item) {
            $product = $cart_item['data'];
            $product_id = $cart_item['product_id'];
            $quantity = $cart_item['quantity'];
            
            $test_results .= "Product: " . $product->get_name() . "\n";
            $test_results .= "Product ID: {$product_id}\n";
            $test_results .= "Quantity: {$quantity}\n";
            $test_results .= "Current Price: " . $product->get_price() . "\n";
            $test_results .= "Subtotal: " . ($product->get_price() * $quantity) . "\n";
            $test_results .= "---\n";
        }
        
        $test_results .= "\nCart Total: " . WC()->cart->get_total() . "\n";
        $test_results .= "Cart Subtotal: " . WC()->cart->get_subtotal() . "\n";
        
        return $test_results;
    }
    
    // Hide coupon section for approved B2B users only
    public function hide_coupon_section_for_b2b() {
        if (!is_user_logged_in()) return;
        
        $user = wp_get_current_user();
        $b2b_roles = ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer'];
        
        // Check if user has B2B role
        if (!array_intersect($user->roles, $b2b_roles)) {
            return; // Not a B2B user
        }
        
        // Only hide coupons for approved B2B users
        $approval_status = get_user_meta($user->ID, 'b2b_approval_status', true);
        if ($approval_status !== 'approved') {
            return; // Not approved, allow coupons
        }
        
        // Hide coupon section for approved B2B users only
        ?>
        <style>
        .woocommerce-coupon-form,
        .woocommerce-cart-coupon,
        .coupon,
        .checkout_coupon,
        .woocommerce-form-coupon-toggle,
        .woocommerce-coupon,
        .woocommerce-cart-coupon-form,
        .woocommerce-checkout-coupon-form {
            display: none !important;
        }
        </style>
        <?php
    }
    
    // Disable coupon validation for B2B users
    public function disable_coupons_for_b2b($is_valid, $coupon, $discount_obj) {
        if (!is_user_logged_in()) return $is_valid;
        
        $user = wp_get_current_user();
        $b2b_roles = ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer'];
        
        // Only disable coupons for users with B2B roles AND approved status
        if (array_intersect($user->roles, $b2b_roles)) {
            $approval_status = get_user_meta($user->ID, 'b2b_approval_status', true);
            if ($approval_status === 'approved') {
                return false; // Coupon is not valid for approved B2B users
            }
        }
        
        return $is_valid;
    }
    
    // Block coupon discount amounts for B2B users
    public function block_coupon_discounts_for_b2b($discount, $discounting_amount, $cart_item, $single, $coupon) {
        if (!is_user_logged_in()) return $discount;
        
        $user = wp_get_current_user();
        $b2b_roles = ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer'];
        
        // Only block discounts for users with B2B roles AND approved status
        if (array_intersect($user->roles, $b2b_roles)) {
            $approval_status = get_user_meta($user->ID, 'b2b_approval_status', true);
            if ($approval_status === 'approved') {
                return 0; // No discount for approved B2B users
            }
        }
        
        return $discount;
    }
    
    // Remove coupon fees for B2B users
    public function remove_coupon_fees_for_b2b() {
        if (!is_user_logged_in()) return;
        
        $user = wp_get_current_user();
        $b2b_roles = ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer'];
        
        // Only remove coupons for users with B2B roles AND approved status
        if (array_intersect($user->roles, $b2b_roles)) {
            $approval_status = get_user_meta($user->ID, 'b2b_approval_status', true);
            if ($approval_status === 'approved') {
                if (WC()->cart && !WC()->cart->is_empty()) {
                    $applied_coupons = WC()->cart->get_applied_coupons();
                    foreach ($applied_coupons as $coupon_code) {
                        WC()->cart->remove_coupon($coupon_code);
                    }
                }
            }
        }
    }
    
} 