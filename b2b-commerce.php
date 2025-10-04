<?php
/**
 * Plugin Name:  B2B Commerce
 * Description:  Free WooCommerce B2B & Wholesale Plugin with user management, pricing, and product control. Upgrade to B2B Commerce for quotes, product inquiries, and bulk calculator features.
 * Version: 1.0.0
 * Author: Softivus
 * Author URI: https://profiles.wordpress.org/softivus/
 * Text Domain: b2b-commerce
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.8
 * Requires PHP: 7.4
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Define plugin constant
define( 'B2B_COMMERCE_VERSION', '1.0.0' );
define( 'B2B_COMMERCE_PATH', plugin_dir_path( __FILE__ ) );
define( 'B2B_COMMERCE_URL', plugin_dir_url( __FILE__ ) );
define( 'B2B_COMMERCE_BASENAME', plugin_basename( __FILE__ ) );

function autoload_b2b_commerce() {
    spl_autoload_register( function ( $class ) {
        $prefix = 'B2B\\';
        $base_dir = __DIR__ . '/includes/';
        $len = strlen( $prefix );
        if ( strncmp( $prefix, $class, $len ) !== 0 ) {
            return;
        }
        $relative_class = substr( $class, $len );
        $file = $base_dir . str_replace( '\\', '/', $relative_class ) . '.php';
        if ( file_exists( $file ) ) {
            require $file;
        }
    } );
}

// Register the autoloader
autoload_b2b_commerce();

// Load text domain early - WordPress will automatically load translations for plugins hosted on WordPress.org
// load_plugin_textdomain( 'b2b-commerce', false, dirname( B2B_COMMERCE_BASENAME ) . '/languages' );

// SECURITY: Prevent unapproved B2B users from logging in
add_filter('wp_authenticate_user', function($user, $password) {
    if (is_wp_error($user)) return $user;
    
    $approval_status = get_user_meta($user->ID, 'b2b_approval_status', true);
    $b2b_roles = ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer'];
    
    // Check if user has B2B role but is not approved
    if (array_intersect($user->roles, $b2b_roles) && $approval_status !== 'approved') {
        return new WP_Error('b2b_pending', esc_html__('Your B2B account is pending approval. Please wait for admin approval.', 'b2b-commerce'));
    }
    
    return $user;
}, 10, 2);

// ADDITIONAL SECURITY: Block any auto-login attempts for B2B users
add_action('wp_login', function($user_login, $user) {
    $approval_status = get_user_meta($user->ID, 'b2b_approval_status', true);
    $b2b_roles = ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer'];
    
    // If B2B user is not approved, force logout
    if (array_intersect($user->roles, $b2b_roles) && $approval_status !== 'approved') {
        wp_logout();
        wp_clear_auth_cookie();
    }
}, 10, 2);

// Bootstrap the plugin
add_action( 'plugins_loaded', function() {
    if ( !class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', function() {
            echo '<div class="notice notice-error"><p><strong>' . esc_html__('B2B Commerce:', 'b2b-commerce') . '</strong> ' . esc_html__('WooCommerce is required for this plugin to work.', 'b2b-commerce') . '</p></div>';
        });
        return;
    }
    
    // Check if required classes exist before initializing
    if ( class_exists( 'B2B\\Init' ) ) {
        try {
            B2B\Init::instance();
        } catch ( Exception $e ) {
            // Error handled silently to prevent site breakage
        }
    } else {
        // Show admin notice if Init class is missing
        add_action( 'admin_notices', function() {
            echo '<div class="notice notice-error"><p><strong>' . esc_html__('B2B Commerce:', 'b2b-commerce') . '</strong> ' . esc_html__('Required classes not found. Please reinstall the plugin.', 'b2b-commerce') . '</p></div>';
        });
    }
    
    // Ensure pricing table exists
    if ( class_exists( 'B2B\\PricingManager' ) ) {
        B2B\PricingManager::create_pricing_table();
    }
    
    // Initialize CurrencyHelper for dynamic currency support
    if ( class_exists( 'B2B\\CurrencyHelper' ) ) {
        // CurrencyHelper is now available for use throughout the plugin
    }
} );

// Register activation and deactivation hooks
register_activation_hook( __FILE__, function() {
    try {
        // Load autoloader first
        autoload_b2b_commerce();
        
        // Create pricing table
        if ( class_exists( 'B2B\\PricingManager' ) ) {
            B2B\PricingManager::create_pricing_table();
        }
        // Add roles
        if ( class_exists( 'B2B\\UserManager' ) ) {
            B2B\UserManager::add_roles();
        }
        
    // Auto-create essential B2B pages
    create_b2b_pages();
    
    // Update existing user capabilities immediately
    if ( class_exists( 'B2B\\UserManager' ) ) {
        B2B\UserManager::update_existing_user_capabilities();
    }
    
    // Force update capabilities for all B2B users
    $b2b_roles = ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer'];
    foreach ($b2b_roles as $role) {
        $users = get_users(['role' => $role]);
        foreach ($users as $user) {
            $user_obj = new WP_User($user->ID);
            $user_obj->add_cap('b2b_manage_quotes');
            $user_obj->add_cap('b2b_manage_inquiries');
        }
    }
        
    } catch ( Exception $e ) {
        // Activation error handled silently
    }
} );

// Function to create essential B2B pages
function create_b2b_pages() {
    // Check if pages already exist to avoid duplicates
    $existing_pages = get_posts([
        'post_type' => 'page',
        'meta_query' => [
            [
                'key' => '_b2b_page_type',
                'value' => ['registration', 'dashboard', 'account'],
                'compare' => 'IN'
            ]
        ],
        'posts_per_page' => -1
    ]);
    
    $existing_page_types = wp_list_pluck($existing_pages, 'post_name');
    
    // B2B Registration Page
    if (!in_array('b2b-registration', $existing_page_types)) {
        $registration_page = wp_insert_post([
            'post_title' => esc_html__('B2B Registration', 'b2b-commerce'),
            'post_name' => 'b2b-registration',
            'post_content' => '[b2b_registration]',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_author' => 1,
            'meta_input' => [
                '_b2b_page_type' => 'registration'
            ]
        ]);
        
        if ($registration_page) {
            update_option('b2b_registration_page_id', $registration_page);
        }
    }
    
    // B2B Dashboard Page
    if (!in_array('b2b-dashboard', $existing_page_types)) {
        $dashboard_page = wp_insert_post([
            'post_title' => esc_html__('B2B Dashboard', 'b2b-commerce'),
            'post_name' => 'b2b-dashboard',
            'post_content' => '[b2b_dashboard]',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_author' => 1,
            'meta_input' => [
                '_b2b_page_type' => 'dashboard'
            ]
        ]);
        
        if ($dashboard_page) {
            update_option('b2b_dashboard_page_id', $dashboard_page);
        }
    }
    
    // Account Settings Page
    if (!in_array('account-settings', $existing_page_types)) {
        $account_page = wp_insert_post([
            'post_title' => esc_html__('Account Settings', 'b2b-commerce'),
            'post_name' => 'account-settings',
            'post_content' => '[b2b_account]',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_author' => 1,
            'meta_input' => [
                '_b2b_page_type' => 'account'
            ]
        ]);
        
        if ($account_page) {
            update_option('b2b_account_page_id', $account_page);
        }
    }
    
    // Add admin notice about created pages
    add_option('b2b_pages_created_notice', true);
    
    // Add capability update notice
    add_option('b2b_capabilities_updated_notice', true);
    
    // Try to add B2B Registration to main menu
    add_b2b_registration_to_menu();
}

// Function to add B2B Registration to main menu
function add_b2b_registration_to_menu() {
    $registration_page_id = get_option('b2b_registration_page_id');
    if (!$registration_page_id) return;
    
    // Get the primary menu
    $primary_menu = get_nav_menu_locations();
    $primary_menu_id = $primary_menu['primary'] ?? null;
    
    if (!$primary_menu_id) {
        // Try to find any menu
        $menus = wp_get_nav_menus();
        if (!empty($menus)) {
            $primary_menu_id = $menus[0]->term_id;
        }
    }
    
    if ($primary_menu_id) {
        // Check if menu item already exists
        $menu_items = wp_get_nav_menu_items($primary_menu_id);
        $registration_exists = false;
        
        foreach ($menu_items as $item) {
            if ($item->object_id == $registration_page_id) {
                $registration_exists = true;
                break;
            }
        }
        
        if (!$registration_exists) {
            wp_update_nav_menu_item($primary_menu_id, 0, [
                'menu-item-title' => esc_html__('B2B Registration', 'b2b-commerce'),
                'menu-item-object-id' => $registration_page_id,
                'menu-item-object' => 'page',
                'menu-item-status' => 'publish',
                'menu-item-type' => 'post_type'
            ]);
        }
    }
}


register_deactivation_hook( __FILE__, function() {
    try {
        // Load autoloader first
        autoload_b2b_commerce();
        
        if ( class_exists( 'B2B\\UserManager' ) ) {
            B2B\UserManager::remove_roles();
        }
    } catch ( Exception $e ) {
        // Deactivation error handled silently
    }
} );

// AJAX handlers for B2B Commerce with comprehensive error handling
add_action('wp_ajax_b2b_approve_user', function() {
    try {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(esc_html__('Unauthorized access', 'b2b-commerce'));
            return;
        }
        
        if (!isset($_POST['user_id']) || !isset($_POST['nonce'])) {
            wp_send_json_error(esc_html__('Missing required parameters', 'b2b-commerce'));
            return;
        }
        
        $user_id = intval(wp_unslash($_POST['user_id']));
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        
        // Use specific nonce for each user to prevent CSRF attacks
        if (!wp_verify_nonce($nonce, 'b2b_approve_user_' . $user_id)) {
            wp_send_json_error(esc_html__('Security check failed', 'b2b-commerce'));
            return;
        }
        
        $user = get_userdata($user_id);
        if (!$user) {
            wp_send_json_error(esc_html__('User not found', 'b2b-commerce'));
            return;
        }
        
        update_user_meta($user_id, 'b2b_approval_status', 'approved');
        
        // Send email notification using custom template
        $user = get_userdata($user_id);
        $templates = get_option('b2b_email_templates', []);
        
        $subject = $templates['user_approval_subject'] ?? esc_html__('Your B2B Account Approved', 'b2b-commerce');
        $message = $templates['user_approval_message'] ?? esc_html__('Congratulations! Your B2B account has been approved. You can now log in and access wholesale pricing.', 'b2b-commerce');
        
        // Replace variables
        $subject = str_replace(['{user_name}', '{login_url}', '{site_name}'], 
            [$user->display_name, wp_login_url(), get_bloginfo('name')], $subject);
        $message = str_replace(['{user_name}', '{login_url}', '{site_name}'], 
            [$user->display_name, wp_login_url(), get_bloginfo('name')], $message);
        
        $headers = array('Content-Type: text/html; charset=UTF-8');
        
        wp_mail($user->user_email, $subject, $message, $headers);
        
        wp_send_json_success(esc_html__('User approved successfully', 'b2b-commerce'));
        
    } catch (Exception $e) {
        wp_send_json_error(esc_html__('Error: ', 'b2b-commerce') . esc_html($e->getMessage()));
    }
});

add_action('wp_ajax_b2b_reject_user', function() {
    try {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(esc_html__('Unauthorized access', 'b2b-commerce'));
            return;
        }
        
        if (!isset($_POST['user_id']) || !isset($_POST['nonce'])) {
            wp_send_json_error(esc_html__('Missing required parameters', 'b2b-commerce'));
            return;
        }
        
        $user_id = intval(wp_unslash($_POST['user_id']));
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        
        // Use specific nonce for each user to prevent CSRF attacks
        if (!wp_verify_nonce($nonce, 'b2b_reject_user_' . $user_id)) {
            wp_send_json_error(esc_html__('Security check failed', 'b2b-commerce'));
            return;
        }
        
        $user = get_userdata($user_id);
        if (!$user) {
            wp_send_json_error(esc_html__('User not found', 'b2b-commerce'));
            return;
        }
        
        update_user_meta($user_id, 'b2b_approval_status', 'rejected');
        
        // Send email notification using custom template
        $user = get_userdata($user_id);
        $templates = get_option('b2b_email_templates', []);
        
        $subject = $templates['user_rejection_subject'] ?? esc_html__('B2B Account Application Status', 'b2b-commerce');
        $message = $templates['user_rejection_message'] ?? esc_html__('We regret to inform you that your B2B account application has been rejected. Please contact us for more information.', 'b2b-commerce');
        
        // Replace variables
        $subject = str_replace(['{user_name}', '{site_name}'], 
            [$user->display_name, get_bloginfo('name')], $subject);
        $message = str_replace(['{user_name}', '{site_name}'], 
            [$user->display_name, get_bloginfo('name')], $message);
        
        $headers = array('Content-Type: text/html; charset=UTF-8');
        
        wp_mail($user->user_email, $subject, $message, $headers);
        
        wp_send_json_success(esc_html__('User rejected successfully', 'b2b-commerce'));
        
    } catch (Exception $e) {
        wp_send_json_error(esc_html__('Error: ', 'b2b-commerce') . esc_html($e->getMessage()));
    }
});

// Delete user handler
add_action('wp_ajax_b2b_delete_user', function() {
    try {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(esc_html__('Unauthorized access', 'b2b-commerce'));
            return;
        }
        
        if (!isset($_POST['user_id']) || !isset($_POST['nonce'])) {
            wp_send_json_error(esc_html__('Missing required parameters', 'b2b-commerce'));
            return;
        }
        
        // Verify nonce first before processing any POST data
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce']));
        $user_id = intval(sanitize_text_field(wp_unslash($_POST['user_id'])));
        
        // Use specific nonce for each user to prevent CSRF attacks
        if (!wp_verify_nonce($nonce, 'b2b_delete_user_' . $user_id)) {
            wp_send_json_error(esc_html__('Security check failed', 'b2b-commerce'));
            return;
        }
        
        // Prevent deleting current user
        if ($user_id == get_current_user_id()) {
            wp_send_json_error(esc_html__('Cannot delete your own account', 'b2b-commerce'));
            return;
        }
        
        $user = get_userdata($user_id);
        if (!$user) {
            wp_send_json_error(esc_html__('User not found', 'b2b-commerce'));
            return;
        }
        
        // Delete the user
        if (wp_delete_user($user_id)) {
            wp_send_json_success(esc_html__('User deleted successfully', 'b2b-commerce'));
        } else {
            wp_send_json_error(esc_html__('Failed to delete user', 'b2b-commerce'));
        }
        
    } catch (Exception $e) {
        wp_send_json_error(esc_html__('Error: ', 'b2b-commerce') . esc_html($e->getMessage()));
    }
});

add_action('wp_ajax_b2b_save_pricing_rule', function() {
    try {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(esc_html__('Unauthorized access', 'b2b-commerce'));
            return;
        }
        // Verify nonce (supports both form and AJAX usage)
        $form_nonce = isset($_POST['b2b_pricing_nonce']) ? sanitize_text_field(wp_unslash($_POST['b2b_pricing_nonce'])) : '';
        $ajax_nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        
        // Use specific nonce for pricing actions to prevent CSRF attacks
        $nonce_valid = false;
        if ($ajax_nonce && wp_verify_nonce($ajax_nonce, 'b2b_pricing_nonce')) {
            $nonce_valid = true;
        } elseif ($form_nonce && wp_verify_nonce($form_nonce, 'b2b_pricing_nonce')) {
            $nonce_valid = true;
        }
        
        if (!$nonce_valid) {
            wp_send_json_error(esc_html__('Security check failed', 'b2b-commerce'));
            return;
        }

        // Validate required fields
        $required_fields = ['role', 'type', 'price', 'min_qty'];
        foreach ($required_fields as $field) {
            if (!isset($_POST[$field]) || empty(sanitize_text_field(wp_unslash($_POST[$field])))) {
                // translators: %s is the field name that is missing
                wp_send_json_error(sprintf(esc_html__('Missing required field: %s', 'b2b-commerce'), esc_html($field)));
                return;
            }
        }
        
        global $wpdb;
        $table = $wpdb->prefix . 'b2b_pricing_rules';
        
        // Check if table exists
        $exists = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s", DB_NAME, $table));
        if (!$exists) {
            if (class_exists('B2B\\PricingManager')) {
                B2B\PricingManager::create_pricing_table();
                $exists = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s", DB_NAME, $table));
                if (!$exists) {
                    wp_send_json_error(esc_html__('Failed to create database table', 'b2b-commerce'));
                    return;
                }
            } else {
                wp_send_json_error(esc_html__('PricingManager class not found', 'b2b-commerce'));
                return;
            }
        }
        
        $data = array(
            'product_id' => 0,
            'role' => isset($_POST['role']) ? sanitize_text_field(wp_unslash($_POST['role'])) : '',
            'user_id' => 0,
            'group_id' => 0,
            'geo_zone' => '',
            'start_date' => '',
            'end_date' => '',
            'min_qty' => isset($_POST['min_qty']) ? intval(wp_unslash($_POST['min_qty'])) : 0,
            'max_qty' => 0,
            'price' => isset($_POST['price']) ? floatval(wp_unslash($_POST['price'])) : 0,
            'type' => isset($_POST['type']) ? sanitize_text_field(wp_unslash($_POST['type'])) : ''
        );
        
        $result = $wpdb->insert($table, $data);
        
        if ($result === false) {
            // translators: %s is the database error message
            wp_send_json_error(sprintf(esc_html__('Database error: %s', 'b2b-commerce'), esc_html($wpdb->last_error)));
        } else {
            wp_send_json_success(esc_html__('Pricing rule saved successfully', 'b2b-commerce'));
        }
        
    } catch (Exception $e) {
        wp_send_json_error(esc_html__('Error: ', 'b2b-commerce') . esc_html($e->getMessage()));
    }
});

add_action('wp_ajax_b2b_delete_pricing_rule', function() {
    try {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(esc_html__('Unauthorized access', 'b2b-commerce'));
            return;
        }
        // Verify nonce
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'b2b_pricing_nonce')) {
            wp_send_json_error(esc_html__('Security check failed', 'b2b-commerce'));
            return;
        }

        if (!isset($_POST['rule_id'])) {
            wp_send_json_error(esc_html__('Missing rule ID', 'b2b-commerce'));
            return;
        }
        
        global $wpdb;
        $table = $wpdb->prefix . 'b2b_pricing_rules';
        $rule_id = intval(wp_unslash($_POST['rule_id']));
        
        $result = $wpdb->delete($table, array('id' => $rule_id), array('%d'));
        
        if ($result === false) {
            // translators: %s is the database error message
            wp_send_json_error(sprintf(esc_html__('Database error: %s', 'b2b-commerce'), esc_html($wpdb->last_error)));
        } else {
            wp_send_json_success(esc_html__('Pricing rule deleted successfully', 'b2b-commerce'));
        }
        
    } catch (Exception $e) {
        wp_send_json_error(esc_html__('Error: ', 'b2b-commerce') . esc_html($e->getMessage()));
    }
});

add_action('wp_ajax_b2b_export_data', function() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'b2b-commerce'));
    }
    
    $type = isset($_POST['type']) ? sanitize_text_field(wp_unslash($_POST['type'])) : '';
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    
    if (!wp_verify_nonce($nonce, 'b2b_ajax_nonce')) {
        wp_send_json_error(esc_html__('Security check failed', 'b2b-commerce'));
    }
    
    switch ($type) {
        case 'users':
            $users = get_users(['role__in' => ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer']]);
            $csv_data = esc_html__("User,Email,Role,Company,Approval Status", 'b2b-commerce') . "\n";
            
            if (empty($users)) {
                $csv_data .= esc_html__("No B2B users found", 'b2b-commerce') . "\n";
            } else {
                foreach ($users as $user) {
                    $csv_data .= sprintf(
                        "%s,%s,%s,%s,%s\n",
                        $user->user_login,
                        $user->user_email,
                        implode(',', $user->roles),
                        get_user_meta($user->ID, 'company_name', true),
                        get_user_meta($user->ID, 'b2b_approval_status', true) ?: 'pending'
                    );
                }
            }
            break;
            
        case 'pricing':
            global $wpdb;
            $table = $wpdb->prefix . 'b2b_pricing_rules';
            $rules = $wpdb->get_results("SELECT * FROM `" . esc_sql($table) . "`");
            $csv_data = esc_html__("Customer Type,Pricing Type,Value,Min Quantity", 'b2b-commerce') . "\n";
            
            if (empty($rules)) {
                $csv_data .= esc_html__("No pricing rules found", 'b2b-commerce') . "\n";
            } else {
                foreach ($rules as $rule) {
                    $csv_data .= sprintf(
                        "%s,%s,%s,%s\n",
                        $rule->role,
                        $rule->type,
                        $rule->price,
                        $rule->min_qty
                    );
                }
            }
            break;
            
        case 'orders':
            if (!class_exists('WooCommerce') || !function_exists('wc_get_orders')) {
                wp_send_json_error(esc_html__('WooCommerce is required for order export', 'b2b-commerce'));
                return;
            }
            
            $orders = wc_get_orders(['limit' => -1]);
            $csv_data = esc_html__("Order ID,Date,Status,Customer,Total,Payment Method", 'b2b-commerce') . "\n";
            
            if (empty($orders)) {
                $csv_data .= esc_html__("No orders found", 'b2b-commerce') . "\n";
            } else {
                foreach ($orders as $order) {
                    // Add error handling for order processing during refunds
                    try {
                        // Handle both WC_Order and WC_Order_Refund objects
                        if ($order instanceof WC_Order_Refund) {
                            // For refunds, get customer from parent order
                            $parent_order = wc_get_order($order->get_parent_id());
                            $customer_id = $parent_order ? $parent_order->get_customer_id() : null;
                            $customer = $customer_id ? get_userdata($customer_id) : null;
                            $customer_name = $customer ? $customer->display_name : 'Refund';
                        } else {
                            // For regular orders
                            $customer_id = method_exists($order, 'get_customer_id') ? $order->get_customer_id() : null;
                            $customer = $customer_id ? get_userdata($customer_id) : null;
                            $customer_name = $customer ? $customer->display_name : 'Guest';
                        }
                    } catch (Exception $e) {
                        // Handle errors gracefully during refund processing
                        $customer_name = 'Error loading customer';
                    }
                    
                    // Safe method calls with fallbacks
                    $order_id = method_exists($order, 'get_id') ? $order->get_id() : 'N/A';
                    $order_date = method_exists($order, 'get_date_created') && $order->get_date_created() ? $order->get_date_created()->date('Y-m-d H:i:s') : 'N/A';
                    $order_status = method_exists($order, 'get_status') ? $order->get_status() : 'N/A';
                    $order_total = method_exists($order, 'get_total') ? $order->get_total() : 0;
                    $payment_method = method_exists($order, 'get_payment_method_title') ? $order->get_payment_method_title() : 'N/A';
                    
                    $csv_data .= sprintf(
                        "%s,%s,%s,%s,%s,%s\n",
                        $order_id,
                        $order_date,
                        $order_status,
                        $customer_name,
                        $order_total,
                        $payment_method
                    );
                }
            }
            break;
            
        default:
            wp_send_json_error(esc_html__('Invalid export type', 'b2b-commerce'));
    }
    
    wp_send_json_success($csv_data);
});

// Import/Export AJAX handlers
add_action('wp_ajax_b2b_download_template', function() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'b2b-commerce'));
    }
    
    $type = isset($_GET['type']) ? sanitize_text_field(wp_unslash($_GET['type'])) : '';
    $nonce = isset($_GET['nonce']) ? sanitize_text_field(wp_unslash($_GET['nonce'])) : '';
    
    if (!wp_verify_nonce($nonce, 'b2b_template_nonce')) {
        wp_die(esc_html__('Security check failed.', 'b2b-commerce'));
    }
    
    switch ($type) {
        case 'users':
            $csv_data = esc_html__("Username,Email,First Name,Last Name,Company Name,Business Type,Phone,Role,Approval Status", 'b2b-commerce') . "\n";
            $csv_data .= "john_doe,john@example.com,John,Doe,ABC Company,Retail,555-0123,wholesale_customer,approved\n";
            break;
            
        case 'pricing':
            $csv_data = esc_html__("Role,Type,Price,Min Quantity,Max Quantity,Product ID", 'b2b-commerce') . "\n";
            $csv_data .= "wholesale_customer,percentage,10,10,0,0\n";
            $csv_data .= "distributor,fixed,5,50,0,0\n";
            break;
            
        default:
            wp_die(esc_html__('Invalid template type.', 'b2b-commerce'));
    }
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="b2b_' . esc_attr($type) . '_template.csv"');
    echo esc_html($csv_data);
    exit;
});

// B2B Registration AJAX handler
add_action('wp_ajax_b2b_register_user', function() {
    // This handler is for logged-in users (shouldn't happen for registration)
    wp_send_json_error(esc_html__('You are already logged in. Please logout to register a new account.', 'b2b-commerce'));
});

    // Username existence check AJAX handler
    add_action('wp_ajax_b2b_check_username', function() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'b2b_ajax_nonce')) {
            wp_send_json_error(esc_html__('Invalid nonce', 'b2b-commerce'));
            return;
        }
        
        $username = isset($_POST['username']) ? sanitize_user(wp_unslash($_POST['username'])) : '';
        $user = get_user_by('login', $username);
        
        wp_send_json_success(['exists' => $user !== false]);
    });
    
    add_action('wp_ajax_nopriv_b2b_check_username', function() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'b2b_ajax_nonce')) {
            wp_send_json_error(esc_html__('Invalid nonce', 'b2b-commerce'));
            return;
        }
        
        $username = isset($_POST['username']) ? sanitize_user(wp_unslash($_POST['username'])) : '';
        $user = get_user_by('login', $username);
        
        wp_send_json_success(['exists' => $user !== false]);
    });
    
    // Email existence check AJAX handler
    add_action('wp_ajax_b2b_check_email', function() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'b2b_ajax_nonce')) {
            wp_send_json_error(esc_html__('Invalid nonce', 'b2b-commerce'));
            return;
        }
        
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $user = get_user_by('email', $email);
        
        wp_send_json_success(['exists' => $user !== false]);
    });
    
    add_action('wp_ajax_nopriv_b2b_check_email', function() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'b2b_ajax_nonce')) {
            wp_send_json_error(esc_html__('Invalid nonce', 'b2b-commerce'));
            return;
        }
        
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $user = get_user_by('email', $email);
        
        wp_send_json_success(['exists' => $user !== false]);
    });

// Bulk product search AJAX handler
add_action('wp_ajax_b2b_bulk_product_search', function() {
    // Verify nonce
    if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'] ?? '')), 'b2b_ajax_nonce')) {
        wp_send_json_error(esc_html__('Security check failed.', 'b2b-commerce'));
        return;
    }
    
    $term = sanitize_text_field(wp_unslash($_GET['term'] ?? ''));
    if (empty($term)) {
        wp_send_json_success([]);
        return;
    }
    
    // Search products by name or SKU
    $args = array(
        'post_type' => 'product',
        'post_status' => 'publish',
        'posts_per_page' => 10,
        'meta_query' => array(
            'relation' => 'OR',
            array(
                'key' => '_sku',
                'value' => $term,
                'compare' => 'LIKE'
            )
        ),
        's' => $term
    );
    
    $products = get_posts($args);
    $results = array();
    
    foreach ($products as $product) {
        $product_obj = wc_get_product($product->ID);
        if ($product_obj) {
            $sku = $product_obj->get_sku();
            $price = $product_obj->get_price();
            $text = $product->post_title;
            if ($sku) {
                $text .= ' (SKU: ' . $sku . ')';
            }
            if ($price) {
                $text .= ' - ' . wc_price($price);
            }
            
            $results[] = array(
                'id' => $product->ID,
                'text' => $text,
                'sku' => $sku,
                'price' => $price
            );
        }
    }
    
    wp_send_json_success($results);
});

// Quote request AJAX handler
add_action('wp_ajax_b2b_quote_request', function() {
    // CSRF protection - accept either the global AJAX nonce or legacy b2b_quote_request nonce
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    $nonce_ok = false;
    if ( $nonce && wp_verify_nonce( $nonce, 'b2b_ajax_nonce' ) ) {
        $nonce_ok = true;
    } elseif ( $nonce && wp_verify_nonce( $nonce, 'b2b_quote_request' ) ) {
        $nonce_ok = true;
    }
    if ( ! $nonce_ok ) {
        wp_send_json_error( esc_html__('Security check failed', 'b2b-commerce') );
        return;
    }
    if (!is_user_logged_in()) {
        wp_send_json_error(esc_html__('Please log in to request quotes', 'b2b-commerce'));
        return;
    }
    
    $product_id = isset($_POST['product_id']) ? intval(wp_unslash($_POST['product_id'])) : 0;
    $quantity = isset($_POST['quantity']) ? intval(wp_unslash($_POST['quantity'])) : 0;
    $message = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '';
    $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
    $user_id = get_current_user_id();
    
    if (!$product_id || !$quantity || !$email) {
        wp_send_json_error(esc_html__('Invalid request data - Missing required fields', 'b2b-commerce'));
        return;
    }
    
    $product = wc_get_product($product_id);
    if (!$product) {
        wp_send_json_error(esc_html__('Product not found', 'b2b-commerce'));
        return;
    }
    
    // Save quote request
    $quote_data = [
        'product_id' => $product_id,
        'quantity' => $quantity,
        'message' => $message,
        'user_id' => $user_id,
        'user_email' => $email,
        'status' => 'pending',
        'date' => current_time('mysql')
    ];
    
    $quotes = get_option('b2b_quote_requests', []);
    $quotes[] = $quote_data;
    update_option('b2b_quote_requests', $quotes);
    
    // Send email notification to admin
    $admin_email = get_option('admin_email');
    $subject = esc_html__('New B2B Quote Request', 'b2b-commerce');
    $message_body = sprintf(
        esc_html__('New quote request received for %s (Qty: %d) from user: %s (ID: %d)', 'b2b-commerce'),
        $product->get_name(),
        $quantity,
        $email,
        $user_id
    );
    
    wp_mail($admin_email, $subject, $message_body);
    
    wp_send_json_success(esc_html__('Quote request submitted successfully', 'b2b-commerce'));
});

add_action('wp_ajax_nopriv_b2b_quote_request', function() {
    wp_send_json_error(esc_html__('Please log in to request quotes', 'b2b-commerce'));
});

// Product inquiry AJAX handler
add_action('wp_ajax_b2b_product_inquiry', function() {
    // CSRF protection
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!$nonce || !wp_verify_nonce($nonce, 'b2b_ajax_nonce')) {
        wp_send_json_error(esc_html__('Security check failed', 'b2b-commerce'));
        return;
    }
    
    if (!is_user_logged_in()) {
        wp_send_json_error(esc_html__('Please log in to submit inquiries', 'b2b-commerce'));
        return;
    }
    
    $product_id = isset($_POST['product_id']) ? intval(wp_unslash($_POST['product_id'])) : 0;
    $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
    $message = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '';
    $user_id = get_current_user_id();
    
    if (!$product_id || !$email || !$message) {
        wp_send_json_error(esc_html__('Invalid request data - Missing required fields', 'b2b-commerce'));
        return;
    }
    
    $product = wc_get_product($product_id);
    if (!$product) {
        wp_send_json_error(esc_html__('Product not found', 'b2b-commerce'));
        return;
    }
    
    // Save inquiry to database
    $inquiry_data = [
        'product_id' => $product_id,
        'email' => $email,
        'message' => $message,
        'status' => 'pending',
        'date' => current_time('mysql'),
        'user_id' => $user_id
    ];
    
    $inquiries = get_option('b2b_product_inquiries', []);
    $inquiries[] = $inquiry_data;
    update_option('b2b_product_inquiries', $inquiries);
    
    // Send email notification to admin
    $admin_email = get_option('admin_email');
    $subject = esc_html__('B2B Product Inquiry for ', 'b2b-commerce') . esc_html($product->get_name());
    $body = esc_html__('Product:', 'b2b-commerce') . " " . esc_html($product->get_name()) . "\n" . esc_html__('Email:', 'b2b-commerce') . " " . esc_html($email) . "\n" . esc_html__('Message:', 'b2b-commerce') . " " . esc_html($message);
    wp_mail($admin_email, $subject, $body);
    
    wp_send_json_success(esc_html__('Inquiry submitted successfully', 'b2b-commerce'));
});

add_action('wp_ajax_nopriv_b2b_product_inquiry', function() {
    wp_send_json_error(esc_html__('Please log in to submit inquiries', 'b2b-commerce'));
});

// Bulk pricing calculator AJAX handler
add_action('wp_ajax_b2b_calculate_bulk_price', function() {
    // Security check
    if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'b2b_ajax_nonce')) {
        wp_send_json_error(esc_html__('Security check failed', 'b2b-commerce'));
        return;
    }

    if (!is_user_logged_in()) {
        wp_send_json_error(esc_html__('Please log in to calculate bulk prices', 'b2b-commerce'));
        return;
    }
    
    $product_id = isset($_POST['product_id']) ? intval(wp_unslash($_POST['product_id'])) : 0;
    $quantity = isset($_POST['quantity']) ? intval(wp_unslash($_POST['quantity'])) : 0;
    $user_id = get_current_user_id();
    
    if (!$product_id || !$quantity) {
        wp_send_json_error(esc_html__('Invalid request data', 'b2b-commerce'));
        return;
    }
    
    $product = wc_get_product($product_id);
    if (!$product) {
        wp_send_json_error(esc_html__('Product not found', 'b2b-commerce'));
        return;
    }
    
    // Get user role for pricing
    $user = get_userdata($user_id);
    $user_role = $user->roles[0] ?? '';
    
    // Get pricing rules - check both product-specific and global rules (product_id = 0)
    global $wpdb;
    $table = $wpdb->prefix . 'b2b_pricing_rules';
    $rules = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM `" . esc_sql($table) . "` WHERE (product_id = %d OR product_id = 0) AND role = %s AND min_qty <= %d ORDER BY product_id DESC, min_qty DESC, price ASC LIMIT 1",
        $product_id,
        $user_role,
        $quantity
    ));
    
    $original_price = (float) $product->get_price();
    $unit_price = $original_price;
    $discount_display = esc_html__('No discount', 'b2b-commerce');
    
    if (!empty($rules)) {
        $rule = $rules[0];

        if ($rule->type === 'percentage') {
            // Use absolute percentage; admin UI stores discounts as negative, normalize here
            $percent = abs((float) $rule->price);
            $unit_price = $original_price * (1 - ($percent / 100));
            $discount_display = sprintf('%.0f%%', $percent);
        } else {
            // Fixed type represents final price in our system
            $unit_price = (float) $rule->price;
            $discount_amount = $original_price - $unit_price;
            if ($discount_amount > 0) {
                $discount_display = wc_price($discount_amount) . ' ' . esc_html__('off', 'b2b-commerce');
            } elseif ($discount_amount < 0) {
                $discount_display = wc_price(abs($discount_amount)) . ' ' . esc_html__('more', 'b2b-commerce');
            } else {
                $discount_display = esc_html__('Same price', 'b2b-commerce');
            }
        }
        $unit_price = max(0, $unit_price);
    }
    
    $total_price = $unit_price * $quantity;
    
    wp_send_json_success([
        'unit_price' => wc_price($unit_price),
        'total_price' => wc_price($total_price),
        'discount' => $discount_display
    ]);
});

add_action('wp_ajax_nopriv_b2b_calculate_bulk_price', function() {
    wp_send_json_error(esc_html__('Please log in to calculate bulk prices', 'b2b-commerce'));
});

// AJAX handler for quote updates
add_action('wp_ajax_b2b_update_quote_ajax', function() {
    if (!current_user_can('manage_options') && !current_user_can('b2b_manage_quotes')) {
        wp_send_json_error(esc_html__('Unauthorized', 'b2b-commerce'));
    }
    
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!$nonce || !wp_verify_nonce($nonce, 'b2b_update_quote_ajax')) {
        wp_send_json_error(esc_html__('Security check failed', 'b2b-commerce'));
    }
    
    $index = isset($_POST['quote_index']) ? absint(wp_unslash($_POST['quote_index'])) : -1;
    $status = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : '';
    
    if ($index < 0 || !$status) {
        wp_send_json_error(esc_html__('Invalid data', 'b2b-commerce'));
    }
    
    $quotes = get_option('b2b_quote_requests', []);
    if (!isset($quotes[$index])) {
        wp_send_json_error(esc_html__('Quote not found', 'b2b-commerce'));
    }
    
    $quotes[$index]['status'] = $status;
    $quotes[$index]['updated_date'] = current_time('mysql');
    $quotes[$index]['updated_by'] = get_current_user_id();
    
    $result = update_option('b2b_quote_requests', $quotes);
    
    // Send email notification to customer
    if ($result && !empty($quotes[$index]['user_email'])) {
        $customer_email = $quotes[$index]['user_email'];
        $product = wc_get_product($quotes[$index]['product_id']);
        $product_name = $product ? $product->get_name() : 'Product';
        
        if ($status === 'approved') {
            $subject = esc_html__('Your Quote Request Has Been Approved', 'b2b-commerce');
            $message = sprintf(
                esc_html__('Great news! Your quote request for %s (Quantity: %d) has been approved. You can now proceed with your order.', 'b2b-commerce'),
                $product_name,
                $quotes[$index]['quantity']
            );
        } elseif ($status === 'declined') {
            $subject = esc_html__('Your Quote Request Has Been Declined', 'b2b-commerce');
            $message = sprintf(
                esc_html__('We regret to inform you that your quote request for %s (Quantity: %d) has been declined. Please contact us for more information.', 'b2b-commerce'),
                $product_name,
                $quotes[$index]['quantity']
            );
        }
        
        if (isset($subject) && isset($message)) {
            wp_mail($customer_email, $subject, $message);
        }
    }
    
    if ($result) {
        wp_send_json_success([
            'message' => esc_html__('Quote updated successfully', 'b2b-commerce'),
            'status' => $status
        ]);
    } else {
        wp_send_json_error(esc_html__('Failed to update quote', 'b2b-commerce'));
    }
});

// AJAX handler for inquiry updates
add_action('wp_ajax_b2b_update_inquiry_ajax', function() {
    if (!current_user_can('manage_options') && !current_user_can('b2b_manage_inquiries')) {
        wp_send_json_error(esc_html__('Unauthorized', 'b2b-commerce'));
    }
    
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!$nonce || !wp_verify_nonce($nonce, 'b2b_update_inquiry')) {
        wp_send_json_error(esc_html__('Security check failed', 'b2b-commerce'));
    }
    
    $index = isset($_POST['inquiry_index']) ? absint(wp_unslash($_POST['inquiry_index'])) : -1;
    $status = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : '';
    $admin_response = isset($_POST['admin_response']) ? sanitize_textarea_field(wp_unslash($_POST['admin_response'])) : '';
    
    if ($index < 0 || !$status) {
        wp_send_json_error(esc_html__('Invalid data', 'b2b-commerce'));
    }
    
    $inquiries = get_option('b2b_product_inquiries', []);
    if (!isset($inquiries[$index])) {
        wp_send_json_error(esc_html__('Inquiry not found', 'b2b-commerce'));
    }
    
    $inquiries[$index]['status'] = $status;
    $inquiries[$index]['admin_response'] = $admin_response;
    $inquiries[$index]['responded_date'] = current_time('mysql');
    $inquiries[$index]['responded_by'] = get_current_user_id();
    
    $result = update_option('b2b_product_inquiries', $inquiries);
    
    // Send email notification to customer
    if ($result && !empty($inquiries[$index]['email'])) {
        $customer_email = $inquiries[$index]['email'];
        $product = wc_get_product($inquiries[$index]['product_id']);
        $product_name = $product ? $product->get_name() : 'Product';
        
        if ($status === 'responded' && !empty($admin_response)) {
            $subject = esc_html__('Response to Your Product Inquiry', 'b2b-commerce');
            $message = sprintf(
                esc_html__('Thank you for your inquiry about %s. Here is our response:', 'b2b-commerce') . "\n\n" . 
                esc_html($admin_response) . "\n\n" . 
                esc_html__('If you have any further questions, please don\'t hesitate to contact us.', 'b2b-commerce'),
                $product_name
            );
            wp_mail($customer_email, $subject, $message);
        }
    }
    
    if ($result) {
        wp_send_json_success([
            'message' => esc_html__('Inquiry updated successfully', 'b2b-commerce'),
            'status' => $status
        ]);
    } else {
        wp_send_json_error(esc_html__('Failed to update inquiry', 'b2b-commerce'));
    }
});

// AJAX handler for inquiry deletion
add_action('wp_ajax_b2b_delete_inquiry_ajax', function() {
    if (!current_user_can('manage_options') && !current_user_can('b2b_manage_inquiries')) {
        wp_send_json_error(esc_html__('Unauthorized', 'b2b-commerce'));
    }
    
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!$nonce || !wp_verify_nonce($nonce, 'b2b_delete_inquiry')) {
        wp_send_json_error(esc_html__('Security check failed', 'b2b-commerce'));
    }
    
    $index = isset($_POST['inquiry_index']) ? absint(wp_unslash($_POST['inquiry_index'])) : -1;
    
    if ($index < 0) {
        wp_send_json_error(esc_html__('Invalid inquiry index', 'b2b-commerce'));
    }
    
    $inquiries = get_option('b2b_product_inquiries', []);
    if (!isset($inquiries[$index])) {
        wp_send_json_error(esc_html__('Inquiry not found', 'b2b-commerce'));
    }
    
    // Remove the inquiry from the array
    unset($inquiries[$index]);
    
    // Reindex the array to maintain sequential keys
    $inquiries = array_values($inquiries);
    
    $result = update_option('b2b_product_inquiries', $inquiries);
    
    if ($result) {
        wp_send_json_success(esc_html__('Inquiry deleted successfully', 'b2b-commerce'));
    } else {
        wp_send_json_error(esc_html__('Failed to delete inquiry', 'b2b-commerce'));
    }
});

// AJAX handler for quote deletion
add_action('wp_ajax_b2b_delete_quote_ajax', function() {
    if (!current_user_can('manage_options') && !current_user_can('b2b_manage_quotes')) {
        wp_send_json_error(esc_html__('Unauthorized', 'b2b-commerce'));
    }
    
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!$nonce || !wp_verify_nonce($nonce, 'b2b_delete_quote_ajax')) {
        wp_send_json_error(esc_html__('Security check failed', 'b2b-commerce'));
    }
    
    $index = isset($_POST['quote_index']) ? absint(wp_unslash($_POST['quote_index'])) : -1;
    
    if ($index < 0) {
        wp_send_json_error(esc_html__('Invalid quote index', 'b2b-commerce'));
    }
    
    $quotes = get_option('b2b_quote_requests', []);
    if (!isset($quotes[$index])) {
        wp_send_json_error(esc_html__('Quote not found', 'b2b-commerce'));
    }
    
    // Remove the quote from the array
    unset($quotes[$index]);
    $quotes = array_values($quotes); // Re-index the array
    
    $result = update_option('b2b_quote_requests', $quotes);
    
    if ($result) {
        wp_send_json_success(esc_html__('Quote deleted successfully', 'b2b-commerce'));
    } else {
        wp_send_json_error(esc_html__('Failed to delete quote', 'b2b-commerce'));
    }
});

// B2B Registration AJAX handler for non-logged-in users
add_action('wp_ajax_nopriv_b2b_register_user', function() {
    // Check if user is already logged in
    if (is_user_logged_in()) {
        wp_send_json_error(esc_html__('You are already logged in. Please logout to register a new account.', 'b2b-commerce'));
        return;
    }

    // Verify nonce
    if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'b2b_registration')) {
        wp_send_json_error(esc_html__('Security check failed. Please try again.', 'b2b-commerce'));
        return;
    }

    // Sanitize input data
    $user_login = isset($_POST['user_login']) ? sanitize_user(wp_unslash($_POST['user_login'])) : '';
    $user_email = isset($_POST['user_email']) ? sanitize_email(wp_unslash($_POST['user_email'])) : '';
    $first_name = isset($_POST['first_name']) ? sanitize_text_field(wp_unslash($_POST['first_name'])) : '';
    $last_name = isset($_POST['last_name']) ? sanitize_text_field(wp_unslash($_POST['last_name'])) : '';
    $company_name = isset($_POST['company_name']) ? sanitize_text_field(wp_unslash($_POST['company_name'])) : '';
    $business_type = isset($_POST['business_type']) ? sanitize_text_field(wp_unslash($_POST['business_type'])) : '';
    $tax_id = isset($_POST['tax_id']) ? sanitize_text_field(wp_unslash($_POST['tax_id'])) : '';
    $user_role = isset($_POST['user_role']) ? sanitize_text_field(wp_unslash($_POST['user_role'])) : '';
    $phone = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';
    $address = isset($_POST['address']) ? sanitize_textarea_field(wp_unslash($_POST['address'])) : '';
    $user_password = isset($_POST['user_password']) ? sanitize_text_field(wp_unslash($_POST['user_password'])) : '';
    $user_password_confirm = isset($_POST['user_password_confirm']) ? sanitize_text_field(wp_unslash($_POST['user_password_confirm'])) : '';

    // Validation
    $errors = [];
    
    if (empty($user_login)) $errors[] = esc_html__('Username is required.', 'b2b-commerce');
    if (empty($user_email)) $errors[] = esc_html__('Email is required.', 'b2b-commerce');
    if (empty($user_password)) $errors[] = esc_html__('Password is required.', 'b2b-commerce');
    if (empty($user_password_confirm)) $errors[] = esc_html__('Password confirmation is required.', 'b2b-commerce');
    if (empty($first_name)) $errors[] = esc_html__('First name is required.', 'b2b-commerce');
    if (empty($last_name)) $errors[] = esc_html__('Last name is required.', 'b2b-commerce');
    if (empty($business_type)) $errors[] = esc_html__('Business type is required.', 'b2b-commerce');
    if (empty($user_role)) $errors[] = esc_html__('Account type is required.', 'b2b-commerce');

    if (!empty($user_email) && !is_email($user_email)) {
        $errors[] = esc_html__('Please enter a valid email address.', 'b2b-commerce');
    }

    // Password validation - use settings and check for existing users
    $settings = get_option('b2b_registration_settings', [
        'min_password_length' => 6,
        'allow_existing_users_short_passwords' => 1
    ]);
    
    if (!empty($user_password) && strlen($user_password) < $settings['min_password_length']) {
        // Check if this is a new user registration (not an existing user)
        $is_existing_user = username_exists($user_login) || email_exists($user_email);
        
        // Only enforce password length for new users, or if setting allows existing users with short passwords
        if (!$is_existing_user || !$settings['allow_existing_users_short_passwords']) {
            // translators: %d is the minimum password length
            $errors[] = sprintf(esc_html__('Password must be at least %d characters long.', 'b2b-commerce'), $settings['min_password_length']);
        }
    }
    
    if (!empty($user_password) && !empty($user_password_confirm) && $user_password !== $user_password_confirm) {
        $errors[] = esc_html__('Passwords do not match.', 'b2b-commerce');
    }

    if (!empty($user_login) && !validate_username($user_login)) {
        $errors[] = esc_html__('Username contains invalid characters.', 'b2b-commerce');
    }

    if (!empty($user_login) && username_exists($user_login)) {
        $errors[] = esc_html__('Username already exists. Please choose a different username.', 'b2b-commerce');
    }
    
    if (!empty($user_email) && email_exists($user_email)) {
        $errors[] = esc_html__('Email already exists. Please use a different email address.', 'b2b-commerce');
    }
    
    // Only check for duplicates if validation passed
    // This prevents false positives during validation

    $valid_roles = ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer'];
    if (!empty($user_role) && !in_array($user_role, $valid_roles)) {
        $errors[] = esc_html__('Invalid account type selected.', 'b2b-commerce');
    }

    if (!empty($errors)) {
        wp_send_json_error(implode('<br>', $errors));
        return;
    }

    // STRONG duplicate prevention - check database first
    if (username_exists($user_login) || email_exists($user_email)) {
        wp_send_json_error(esc_html__('User already exists. Please use different username/email.', 'b2b-commerce'));
        return;
    }
    
    // ADDITIONAL: Double-check with direct database query
    global $wpdb;
    $existing_user = $wpdb->get_var($wpdb->prepare(
        "SELECT ID FROM {$wpdb->users} WHERE user_login = %s OR user_email = %s",
        $user_login,
        $user_email
    ));
    
    if ($existing_user) {
        wp_send_json_error(esc_html__('User already exists in database. Please use different username/email.', 'b2b-commerce'));
        return;
    }
    
    // ADDITIONAL: Check for existing users with same email or username in last 5 minutes
    $recent_users = get_users(array(
        'meta_query' => array(
            'relation' => 'OR',
            array(
                'key' => 'user_email',
                'value' => $user_email,
                'compare' => '='
            )
        ),
        'date_query' => array(
            'after' => '5 minutes ago'
        )
    ));
    
    if (!empty($recent_users)) {
        wp_send_json_error(esc_html__('Recent registration detected. Please wait before trying again.', 'b2b-commerce'));
        return;
    }
    
    // ENHANCED: Prevent duplicate submissions using transient (more reliable than session)
    $remote_addr = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    $transient_key = 'b2b_registration_' . md5($user_login . $user_email . $remote_addr);
    if (get_transient($transient_key)) {
        wp_send_json_error(esc_html__('Registration already in progress. Please wait.', 'b2b-commerce'));
        return;
    }
    set_transient($transient_key, time(), 30); // 30 seconds
    
    // Create user
    try {
        // COMPLETELY DISABLE ALL user_register hooks during AJAX registration
        remove_all_actions('user_register');
        
        // Set global flag to prevent any other handlers
        global $b2b_ajax_registration;
        $b2b_ajax_registration = true;
        
        // ADDITIONAL: Temporarily disable ALL WordPress hooks that might create users
        add_filter('pre_option_users_can_register', '__return_false');
        
        // FINAL CHECK: One more time before creating user
        if (username_exists($user_login) || email_exists($user_email)) {
            wp_send_json_error(esc_html__('User already exists. Registration cancelled.', 'b2b-commerce'));
            return;
        }
        
        $user_id = wp_create_user($user_login, $user_password, $user_email);
        
        if (is_wp_error($user_id)) {
            wp_send_json_error(esc_html__('Registration failed: ', 'b2b-commerce') . esc_html($user_id->get_error_message()));
            return;
        }

        // Set user role
        $user = get_userdata($user_id);
        if (!$user) {
            wp_send_json_error(esc_html__('Failed to create user account.', 'b2b-commerce'));
            return;
        }

        $user->set_role($user_role);
        
        // Update user profile
        $update_result = wp_update_user([
            'ID' => $user_id,
            'first_name' => $first_name,
            'last_name' => $last_name,
            'display_name' => $first_name . ' ' . $last_name
        ]);

        if (is_wp_error($update_result)) {
            wp_send_json_error(esc_html__('Failed to update user profile: ', 'b2b-commerce') . esc_html($update_result->get_error_message()));
            return;
        }


        
        // Update user meta fields
        update_user_meta($user_id, 'company_name', $company_name);
        update_user_meta($user_id, 'business_type', $business_type);
        update_user_meta($user_id, 'tax_id', $tax_id);
        update_user_meta($user_id, 'phone', $phone);
        update_user_meta($user_id, 'address', $address);
        update_user_meta($user_id, 'b2b_approval_status', 'pending');
        
        // CRITICAL: Prevent auto-login by logging out immediately
        wp_logout();
        
        // ADDITIONAL: Clear all authentication cookies
        wp_clear_auth_cookie();
        
        // ADDITIONAL: Destroy session completely
        if (session_id()) {
            session_destroy();
        }
        
        // Clear transient to allow future registrations
        delete_transient($transient_key);
        
        // Clear global flag
        $b2b_ajax_registration = false;
        
        // RE-ENABLE user_register hook for future registrations
        add_action('user_register', array('B2B\UserManager', 'save_registration_fields'));
        
        // Remove temporary filters
        remove_filter('pre_option_users_can_register', '__return_false');
        
        // DO NOT auto-login user - they must wait for approval
        // DO NOT auto-approve - admin must approve manually
        
        wp_send_json_success(esc_html__('Registration successful! Your account is pending approval. You will receive an email once your account is approved.', 'b2b-commerce'));
        
    } catch (Exception $e) {
        // Clear transient on error to allow retry
        delete_transient($transient_key);
        
        // Clear global flag on error
        global $b2b_ajax_registration;
        $b2b_ajax_registration = false;
        
        // RE-ENABLE user_register hook on error
        add_action('user_register', array('B2B\UserManager', 'save_registration_fields'));
        
        // Remove temporary filters on error
        remove_filter('pre_option_users_can_register', '__return_false');
        wp_send_json_error(esc_html__('Registration failed: ', 'b2b-commerce') . esc_html($e->getMessage()));
    }
});

// Demo data import handler
add_action('wp_ajax_b2b_import_demo_data', function() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(esc_html__('Unauthorized', 'b2b-commerce'));
        return;
    }
    
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'b2b_import_demo')) {
        wp_send_json_error(esc_html__('Security check failed', 'b2b-commerce'));
        return;
    }
    
    try {
        // Create demo B2B users
        $demo_users = [
            [
                'user_login' => 'wholesale_demo',
                'user_email' => 'wholesale@demo.com',
                'user_pass' => 'demo123',
                'first_name' => 'John',
                'last_name' => 'Wholesale',
                'role' => 'wholesale_customer',
                'company' => esc_html__('Demo Wholesale Co.', 'b2b-commerce'),
                'phone' => '555-0101'
            ],
            [
                'user_login' => 'distributor_demo',
                'user_email' => 'distributor@demo.com',
                'user_pass' => 'demo123',
                'first_name' => 'Jane',
                'last_name' => 'Distributor',
                'role' => 'distributor',
                'company' => esc_html__('Demo Distributor Inc.', 'b2b-commerce'),
                'phone' => '555-0102'
            ],
            [
                'user_login' => 'retailer_demo',
                'user_email' => 'retailer@demo.com',
                'user_pass' => 'demo123',
                'first_name' => 'Mike',
                'last_name' => 'Retailer',
                'role' => 'retailer',
                'company' => esc_html__('Demo Retail Store', 'b2b-commerce'),
                'phone' => '555-0103'
            ]
        ];
        
        foreach ($demo_users as $user_data) {
            $user_id = wp_create_user($user_data['user_login'], $user_data['user_pass'], $user_data['user_email']);
            if (!is_wp_error($user_id)) {
                wp_update_user([
                    'ID' => $user_id,
                    'first_name' => $user_data['first_name'],
                    'last_name' => $user_data['last_name'],
                    'role' => $user_data['role']
                ]);
                
                update_user_meta($user_id, 'company_name', $user_data['company']);
                update_user_meta($user_id, 'phone', $user_data['phone']);
                update_user_meta($user_id, 'b2b_approval_status', 'approved');
            }
        }
        
        // Create demo pricing rules with more flexible minimums
        global $wpdb;
        $table = $wpdb->prefix . 'b2b_pricing_rules';
        
        // Check if table exists
        $table_exists = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s", DB_NAME, $table));
        
        if ($table_exists) {
            $demo_rules = [
                [
                    'role' => 'wholesale_customer',
                    'type' => 'percentage',
                    'price' => 15,
                    'min_qty' => 5  // Reduced from 10 to 5
                ],
                [
                    'role' => 'distributor',
                    'type' => 'percentage',
                    'price' => 25,
                    'min_qty' => 20  // Reduced from 50 to 20
                ],
                [
                    'role' => 'retailer',
                    'type' => 'fixed',
                    'price' => 5,
                    'min_qty' => 1   // Reduced from 5 to 1
                ]
            ];
            
            foreach ($demo_rules as $rule) {
                $wpdb->insert($table, [
                    'product_id' => 0,
                    'role' => $rule['role'],
                    'user_id' => 0,
                    'group_id' => 0,
                    'geo_zone' => '',
                    'start_date' => '',
                    'end_date' => '',
                    'min_qty' => $rule['min_qty'],
                    'max_qty' => 0,
                    'price' => $rule['price'],
                    'type' => $rule['type']
                ]);
            }
        }
        
        
        // translators: %1$d is the number of users created, %2$d is the number of pricing rules created
        wp_send_json_success(sprintf(esc_html__('Demo data imported successfully! Created %1$d users and %2$d pricing rules.', 'b2b-commerce'), count($demo_users), count($demo_rules)));
        
    } catch (Exception $e) {
        // translators: %s is the error message
        wp_send_json_error(sprintf(esc_html__('Error importing demo data: %s', 'b2b-commerce'), esc_html($e->getMessage())));
    }
});

// Enqueue modern admin CSS and JS for all B2B Commerce admin pages
add_action('admin_enqueue_scripts', function($hook) {
    // Check if user has proper capabilities for admin access
    if (!current_user_can('manage_options')) {
        return;
    }
    
    // Get the page parameter safely with nonce verification
    $page = '';
    if (isset($_GET['page'])) {
        // Verify nonce for security
        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        if (wp_verify_nonce($nonce, 'admin_enqueue_scripts_nonce') || 
            current_user_can('manage_options')) {
            $page = sanitize_text_field(wp_unslash($_GET['page']));
        }
    }
    
    if ($page && strpos($page, 'b2b-') === 0) {
        wp_enqueue_style(
            'b2b-admin-standalone-demo',
            B2B_COMMERCE_URL . 'assets/css/b2b-admin-standalone-demo.css',
            [],
            B2B_COMMERCE_VERSION
        );
        
        wp_enqueue_script(
            'b2b-commerce-admin',
            B2B_COMMERCE_URL . 'assets/js/b2b-commerce.js',
            ['jquery'],
            B2B_COMMERCE_VERSION,
            true
        );
        
        // Enqueue admin-specific JavaScript
        wp_enqueue_script(
            'b2b-admin-js',
            B2B_COMMERCE_URL . 'assets/js/b2b-admin.js',
            ['jquery'],
            B2B_COMMERCE_VERSION,
            true
        );
        
        // Enqueue admin panel JavaScript
        wp_enqueue_script(
            'b2b-admin-panel-js',
            B2B_COMMERCE_URL . 'assets/js/b2b-admin-panel.js',
            ['jquery'],
            B2B_COMMERCE_VERSION,
            true
        );
        
        // Enqueue user import/export JavaScript for user management pages
        if (strpos($page, 'b2b-import-export') !== false || strpos($page, 'b2b-customer-groups') !== false) {
            wp_enqueue_script(
                'b2b-user-import-export',
                B2B_COMMERCE_URL . 'assets/js/b2b-user-import-export.js',
                ['jquery'],
                B2B_COMMERCE_VERSION,
                true
            );
        }
        
        // Localize script for AJAX with proper nonce and translated strings
        wp_localize_script('b2b-commerce-admin', 'b2b_ajax', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('b2b_ajax_nonce'),
            'approve_nonce' => wp_create_nonce('b2b_approve_user_nonce'),
            'reject_nonce' => wp_create_nonce('b2b_reject_user_nonce'),
            'pricing_nonce' => wp_create_nonce('b2b_pricing_nonce'),
            'quote_update_nonce' => wp_create_nonce('b2b_update_quote_ajax'),
            'quote_delete_nonce' => wp_create_nonce('b2b_delete_quote_ajax'),
            'quote_request_nonce' => wp_create_nonce('b2b_quote_request_nonce'),
            'product_inquiry_nonce' => wp_create_nonce('b2b_product_inquiry_nonce'),
            'update_quote_nonce' => wp_create_nonce('b2b_update_quote_ajax'),
            'update_inquiry_nonce' => wp_create_nonce('b2b_update_inquiry'),
            'delete_inquiry_nonce' => wp_create_nonce('b2b_delete_inquiry'),
            'strings' => array(
                'confirm_approve_user' => esc_html__('Are you sure you want to approve this user?', 'b2b-commerce'),
                'confirm_reject_user' => esc_html__('Are you sure you want to reject this user?', 'b2b-commerce'),
                'confirm_delete_pricing' => esc_html__('Are you sure you want to delete this pricing rule?', 'b2b-commerce'),
                'apply' => esc_html__('Apply', 'b2b-commerce'),
                'search' => esc_html__('Search:', 'b2b-commerce'),
                'show_entries' => esc_html__('Show _MENU_ entries', 'b2b-commerce'),
                'showing_entries' => esc_html__('Showing _START_ to _END_ of _TOTAL_ entries', 'b2b-commerce'),
                'showing_empty' => esc_html__('Showing 0 to 0 of 0 entries', 'b2b-commerce'),
                'filtered_entries' => esc_html__('(filtered from _MAX_ total entries)', 'b2b-commerce'),
                'unknown_error' => esc_html__('Unknown error', 'b2b-commerce'),
                'request_failed' => esc_html__('Request failed', 'b2b-commerce'),
                'error' => esc_html__('Error', 'b2b-commerce'),
                'error_occurred' => esc_html__('An error occurred. Please try again.', 'b2b-commerce')
            )
        ));
        
        // Localize admin panel script
        wp_localize_script('b2b-admin-panel-js', 'b2b_admin_ajax', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('b2b_ajax_nonce')
        ));
    }
});

// Also localize for frontend
add_action('wp_enqueue_scripts', function() {
    wp_localize_script('jquery', 'b2b_ajax', array(
        'ajaxurl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('b2b_ajax_nonce'),
        'quote_request_nonce' => wp_create_nonce('b2b_quote_request_nonce'),
        'product_inquiry_nonce' => wp_create_nonce('b2b_product_inquiry_nonce')
    ));
}); 


// Add admin notice about created pages
add_action('admin_notices', function() {
    if (get_option('b2b_pages_created_notice')) {
        $registration_page_id = get_option('b2b_registration_page_id');
        $dashboard_page_id = get_option('b2b_dashboard_page_id');
        $account_page_id = get_option('b2b_account_page_id');
        
        echo '<div class="notice notice-success is-dismissible">';
        echo '<h3>🎉 ' . esc_html__('B2B Commerce - Pages Created Successfully!', 'b2b-commerce') . '</h3>';
        echo '<p>' . esc_html__('The following B2B pages have been automatically created:', 'b2b-commerce') . '</p>';
        echo '<ul style="list-style: disc; margin-left: 20px;">';
        
        if ($registration_page_id) {
            echo '<li><strong>' . esc_html__('B2B Registration:', 'b2b-commerce') . '</strong> <a href="' . esc_url(get_edit_post_link($registration_page_id)) . '">' . esc_html__('Edit Page', 'b2b-commerce') . '</a> | <a href="' . esc_url(get_permalink($registration_page_id)) . '" target="_blank">' . esc_html__('View Page', 'b2b-commerce') . '</a></li>';
        }
        
        if ($dashboard_page_id) {
            echo '<li><strong>' . esc_html__('B2B Dashboard:', 'b2b-commerce') . '</strong> <a href="' . esc_url(get_edit_post_link($dashboard_page_id)) . '">' . esc_html__('Edit Page', 'b2b-commerce') . '</a> | <a href="' . esc_url(get_permalink($dashboard_page_id)) . '" target="_blank">' . esc_html__('View Page', 'b2b-commerce') . '</a></li>';
        }
        
        if ($account_page_id) {
            echo '<li><strong>' . esc_html__('Account Settings:', 'b2b-commerce') . '</strong> <a href="' . esc_url(get_edit_post_link($account_page_id)) . '">' . esc_html__('Edit Page', 'b2b-commerce') . '</a> | <a href="' . esc_url(get_permalink($account_page_id)) . '" target="_blank">' . esc_html__('View Page', 'b2b-commerce') . '</a></li>';
        }
        
        echo '</ul>';
        echo '<p><strong>' . esc_html__('Next Steps:', 'b2b-commerce') . '</strong></p>';
        echo '<ol style="list-style: decimal; margin-left: 20px;">';
        echo '<li>✅ ' . esc_html__('"B2B Registration" has been automatically added to your main navigation menu', 'b2b-commerce') . '</li>';
        echo '<li>' . esc_html__('Add "B2B Dashboard" to your user menu (after login)', 'b2b-commerce') . '</li>';
        // translators: %s is the link to B2B Commerce Settings
        echo '<li>' . sprintf(esc_html__('Configure B2B settings', 'b2b-commerce')) . '</li>';
        echo '<li>' . esc_html__('Upgrade to B2B Commerce for advanced features like quotes, product inquiries, and bulk calculator', 'b2b-commerce') . '</li>';
        echo '</ol>';
        echo '<p><em>' . esc_html__('All pages are ready to use with the appropriate shortcodes already added!', 'b2b-commerce') . '</em></p>';
        echo '</div>';
        
        // Remove the notice flag
        delete_option('b2b_pages_created_notice');
    }
    
    if (get_option('b2b_capabilities_updated_notice')) {
        echo '<div class="notice notice-info is-dismissible">';
        echo '<p><strong>B2B Commerce:</strong> B2B user capabilities have been updated! Wholesale users can now access Quotes and Inquiries pages.</p>';
        echo '</div>';
        delete_option('b2b_capabilities_updated_notice');
    }
});

// Ensure B2B users always have the correct capabilities
add_action('init', function() {
    if (is_user_logged_in()) {
        $user = wp_get_current_user();
        $b2b_roles = ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer'];
        
        if (array_intersect($user->roles, $b2b_roles)) {
            // Force add capabilities
            $user->add_cap('b2b_manage_quotes');
            $user->add_cap('b2b_manage_inquiries');
            
            // Also add to user meta for persistence
            update_user_meta($user->ID, 'b2b_manage_quotes', true);
            update_user_meta($user->ID, 'b2b_manage_inquiries', true);
        }
    }
});

// Debug function - add ?debug_b2b_caps=1 to any URL to see user capabilities
add_action('init', function() {
    if (isset($_GET['debug_b2b_caps']) && current_user_can('manage_options')) {
        $user = wp_get_current_user();
        echo '<pre>';
        echo 'User ID: ' . $user->ID . "\n";
        echo 'User Roles: ' . implode(', ', $user->roles) . "\n";
        echo 'Can manage quotes: ' . (current_user_can('b2b_manage_quotes') ? 'YES' : 'NO') . "\n";
        echo 'Can manage inquiries: ' . (current_user_can('b2b_manage_inquiries') ? 'YES' : 'NO') . "\n";
        echo 'All capabilities: ' . implode(', ', array_keys($user->allcaps)) . "\n";
        echo '</pre>';
        exit;
    }
});

// Email test function - add ?test_b2b_email=1 to any URL to test email functionality
add_action('init', function() {
    if (isset($_GET['test_b2b_email']) && current_user_can('manage_options')) {
        $admin_email = get_option('admin_email');
        $test_result = wp_mail($admin_email, 'B2B Commerce Email Test', 'This is a test email from B2B Commerce plugin to verify email functionality.');
        
        echo '<div style="padding: 20px; background: #f0f0f0; margin: 20px;">';
        echo '<h3>B2B Commerce Email Test</h3>';
        echo '<p><strong>Admin Email:</strong> ' . esc_html($admin_email) . '</p>';
        echo '<p><strong>Email Test Result:</strong> ' . ($test_result ? '<span style="color: green;">SUCCESS - Email sent!</span>' : '<span style="color: red;">FAILED - Email not sent!</span>') . '</p>';
        echo '<p><em>Check your email inbox for the test message.</em></p>';
        echo '</div>';
        exit;
    }
});
