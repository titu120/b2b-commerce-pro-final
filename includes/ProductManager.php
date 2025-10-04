<?php
namespace B2B;

if ( ! defined( 'ABSPATH' ) ) exit;

class ProductManager {
    public function __construct() {
        // Product meta for visibility and wholesale-only
        add_action( 'woocommerce_product_options_general_product_data', [ $this, 'add_product_visibility_fields' ] );
        add_action( 'woocommerce_process_product_meta', [ $this, 'save_product_visibility_fields' ] );
        add_filter( 'woocommerce_product_is_visible', [ $this, 'filter_product_visibility' ], 10, 2 );
        add_filter( 'woocommerce_is_purchasable', [ $this, 'filter_is_purchasable' ], 10, 2 );
        add_action( 'template_redirect', [ $this, 'maybe_block_product_page' ] );
        // Admin assets for nicer UI (Select2/SelectWoo if available)
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
        // Prevent adding restricted products to cart
        add_filter( 'woocommerce_add_to_cart_validation', [ $this, 'validate_add_to_cart_visibility' ], 10, 5 );
        // De-duplicate noisy removal notices across the site (after cart session loads and on cart checks)
        add_action( 'woocommerce_check_cart_items', [ $this, 'dedupe_removed_notices' ], 1000 );
        add_action( 'woocommerce_cart_loaded_from_session', [ $this, 'dedupe_removed_notices' ], 1000 );
        add_filter( 'woocommerce_product_query_meta_query', [ $this, 'filter_product_query_visibility' ] );
        // Category restrictions
        add_action( 'product_cat_add_form_fields', [ $this, 'add_category_restriction_fields' ] );
        add_action( 'product_cat_edit_form_fields', [ $this, 'edit_category_restriction_fields' ], 10, 2 );
        add_action( 'edited_product_cat', [ $this, 'save_category_restriction_fields' ] );
        add_action( 'create_product_cat', [ $this, 'save_category_restriction_fields' ] );
        add_filter( 'woocommerce_product_query_tax_query', [ $this, 'filter_category_restrictions' ] );
        // Note: b2b_bulk_order shortcode is handled by Frontend.php
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_bulk_order_scripts' ] );
        // Admin-post handler for bulk order processing
        add_action( 'admin_post_b2b_process_bulk_order', [ $this, 'process_bulk_order' ] );
        add_action( 'admin_post_nopriv_b2b_process_bulk_order', [ $this, 'process_bulk_order' ] );
        // Note: b2b_bulk_product_search AJAX handlers are in main plugin file
        add_action( 'wp_loaded', [ $this, 'handle_bulk_order_form' ] );

        // Suppress WooCommerce's per-item removal message for non-purchasable items;
        // we show a single consolidated notice instead.
        add_filter( 'woocommerce_cart_item_removed_message', [ $this, 'suppress_wc_removed_message' ], 10, 2 );
    }

    // Add product B2B fields (no fields needed - all removed as requested)
    public function add_product_visibility_fields() {
        global $post;
        
        echo '<div class="options_group">';
        echo '<h4>' . esc_html__('B2B Features', 'b2b-commerce') . '</h4>';
        
        // Quote buttons control
        $show_quote_buttons = get_post_meta($post->ID, '_b2b_show_quote_buttons', true);
        if ($show_quote_buttons === '') $show_quote_buttons = 'yes'; // Default to yes
        woocommerce_wp_checkbox([
            'id' => '_b2b_show_quote_buttons',
            'label' => __('Show Quote & Inquiry Buttons', 'b2b-commerce'),
            'description' => __('Show quote request and product inquiry buttons for B2B customers.', 'b2b-commerce'),
            'value' => $show_quote_buttons
        ]);

        // Bulk Pricing Calculator control
        $show_bulk_calculator = get_post_meta($post->ID, '_b2b_show_bulk_calculator', true);
        if ($show_bulk_calculator === '') $show_bulk_calculator = 'yes'; // Default to yes
        woocommerce_wp_checkbox([
            'id' => '_b2b_show_bulk_calculator',
            'label' => __('Show Bulk Pricing Calculator', 'b2b-commerce'),
            'description' => __('Show bulk pricing calculator for B2B customers to calculate prices for different quantities.', 'b2b-commerce'),
            'value' => $show_bulk_calculator
        ]);

        echo '</div>';
    }

    // Save product B2B fields
    public function save_product_visibility_fields( $post_id ) {
        // Save quote buttons setting
        update_post_meta( $post_id, '_b2b_show_quote_buttons', isset( $_POST['_b2b_show_quote_buttons'] ) ? 'yes' : 'no' );
        
        // Save bulk calculator setting
        update_post_meta( $post_id, '_b2b_show_bulk_calculator', isset( $_POST['_b2b_show_bulk_calculator'] ) ? 'yes' : 'no' );
    }

    // Filter product visibility on frontend (no restrictions now)
    public function filter_product_visibility( $visible, $product_id ) {
        // All products are now visible to all users (no restrictions)
        return $visible;
    }

    // Helper function to check if B2B buttons should be shown for a product
    public function should_show_b2b_buttons($product_id) {
        // Check if user is logged in and has B2B role
        if (!is_user_logged_in()) {
            return false;
        }
        
        $user = wp_get_current_user();
        $user_roles = $user->roles;
        $b2b_roles = ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer'];
        
        if (!array_intersect($user_roles, $b2b_roles)) {
            return false;
        }
        
        // Check if product has specific button settings
        $show_buttons = get_post_meta($product_id, '_b2b_show_quote_buttons', true);
        if ($show_buttons === 'no') {
            return false;
        }
        
        return true;
    }

    // Helper function to check if bulk calculator should be shown for a product
    public function should_show_bulk_calculator($product_id) {
        // Check if user is logged in and has B2B role
        if (!is_user_logged_in()) {
            return false;
        }
        
        $user = wp_get_current_user();
        $user_roles = $user->roles;
        $b2b_roles = ['b2b_customer', 'wholesale_customer', 'distributor', 'retailer'];
        
        if (!array_intersect($user_roles, $b2b_roles)) {
            return false;
        }
        
        // Check if product has specific bulk calculator settings
        $show_calculator = get_post_meta($product_id, '_b2b_show_bulk_calculator', true);
        if ($show_calculator === 'no') {
            return false;
        }
        
        return true;
    }

    // Prevent purchase if not allowed (no restrictions now)
    public function filter_is_purchasable( $purchasable, $product ) {
        // All products are now purchasable by all users (no restrictions)
        return $purchasable;
    }

    // Block direct access to single product page when not allowed (no longer needed)
    public function maybe_block_product_page() {
        // All products are now accessible to all users (no restrictions)
        return;
    }

    public function is_user_allowed_for_product( $product_id ) {
        // All products are now visible to all users (no restrictions)
        return true;
    }

    public function enqueue_admin_assets( $hook ) {
        // No longer needed since visibility restrictions are removed
        // Keeping function for potential future use
    }

    // Block adding restricted products to cart (no longer needed)
    public function validate_add_to_cart_visibility( $passed, $product_id, $quantity, $variation_id = 0, $variations = [] ) {
        // All products are now available to all users (no restrictions)
        return $passed;
    }

    // Reduce repeated cart removal notices to a single line
    public function dedupe_removed_notices() {
        if ( ! function_exists( 'wc_get_notices' ) ) return;
        $all = wc_get_notices();
        if ( empty( $all ) || empty( $all['error'] ) ) return;
        $error_notices = $all['error'];
        $pattern = esc_html__('has been removed from your cart because it can no longer be purchased', 'b2b-commerce');
        $kept = [];
        $removed_count = 0;
        foreach ( $error_notices as $item ) {
            $text = is_array( $item ) && isset( $item['notice'] ) ? (string) $item['notice'] : (string) $item;
            if ( strpos( $text, $pattern ) !== false ) {
                $removed_count++;
                continue;
            }
            $kept[] = $item;
        }
        if ( $removed_count > 0 ) {
            // Rebuild notices without the spammy ones
            wc_clear_notices();
            // Re-add kept errors
            foreach ( $kept as $item ) {
                $text = is_array( $item ) && isset( $item['notice'] ) ? (string) $item['notice'] : (string) $item;
                wc_add_notice( $text, 'error' );
            }
            // Add a single summary message
            wc_add_notice( esc_html__( 'Some items were removed from your cart because they are not purchasable for your account.', 'b2b-commerce' ), 'notice' );
        }
    }

    // Only suppress the stock WC message that matches the non-purchasable pattern
    public function suppress_wc_removed_message( $message, $product ) {
        $pattern = esc_html__('has been removed from your cart because it can no longer be purchased', 'b2b-commerce');
        if ( is_string( $message ) && strpos( $message, $pattern ) !== false ) {
            return '';
        }
        return $message;
    }

    // Filter product queries for visibility (no restrictions now)
    public function filter_product_query_visibility( $meta_query ) {
        // All products are now visible to all users (no restrictions)
        return $meta_query;
    }

    // Add category restriction fields
    public function add_category_restriction_fields() {
        ?>
        <div class="form-field">
            <label for="b2b_cat_roles"><?php echo esc_html__('Allowed Roles (comma separated)', 'b2b-commerce'); ?></label>
            <input type="text" name="b2b_cat_roles" id="b2b_cat_roles">
        </div>
        <div class="form-field">
            <label for="b2b_cat_groups"><?php echo esc_html__('Allowed Groups (comma separated IDs)', 'b2b-commerce'); ?></label>
            <input type="text" name="b2b_cat_groups" id="b2b_cat_groups">
        </div>
        <?php
        // Add nonce field for security
        wp_nonce_field( 'add-tag', '_wpnonce' );
    }
    public function edit_category_restriction_fields( $term, $taxonomy ) {
        $roles = get_term_meta( $term->term_id, 'b2b_cat_roles', true );
        $groups = get_term_meta( $term->term_id, 'b2b_cat_groups', true );
        ?>
        <tr class="form-field">
            <th scope="row"><label for="b2b_cat_roles"><?php echo esc_html__('Allowed Roles', 'b2b-commerce'); ?></label></th>
            <td><input type="text" name="b2b_cat_roles" id="b2b_cat_roles" value="<?php echo esc_attr( $roles ); ?>"></td>
        </tr>
        <tr class="form-field">
            <th scope="row"><label for="b2b_cat_groups"><?php echo esc_html__('Allowed Groups', 'b2b-commerce'); ?></label></th>
            <td><input type="text" name="b2b_cat_groups" id="b2b_cat_groups" value="<?php echo esc_attr( $groups ); ?>"></td>
        </tr>
        <?php
        // Add nonce field for security
        wp_nonce_field( 'update-tag_' . $term->term_id, '_wpnonce' );
    }
    public function save_category_restriction_fields( $term_id ) {
        // Verify nonce for security
        if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'update-tag_' . $term_id ) ) {
            return;
        }
        
        update_term_meta( $term_id, 'b2b_cat_roles', sanitize_text_field( wp_unslash( $_POST['b2b_cat_roles'] ?? '' ) ) );
        update_term_meta( $term_id, 'b2b_cat_groups', sanitize_text_field( wp_unslash( $_POST['b2b_cat_groups'] ?? '' ) ) );
    }
    public function filter_category_restrictions( $tax_query ) {
        if ( is_admin() ) return $tax_query;
        // Placeholder: could add logic to restrict categories by user role/group
        return $tax_query;
    }

    // Bulk order shortcode
    public function bulk_order_shortcode() {
        ob_start();
        ?>
        <form id="b2b-bulk-order-form" method="post" enctype="multipart/form-data">
            <?php wp_nonce_field( 'b2b_bulk_order', 'b2b_bulk_order_nonce' ); ?>
            <h3><?php echo esc_html__('Bulk Order', 'b2b-commerce'); ?></h3>
            <div id="b2b-bulk-products">
                <div class="b2b-bulk-row">
                    <input type="text" class="b2b-product-search" name="product_search[]" placeholder="<?php echo esc_attr__('Search product by name or SKU', 'b2b-commerce'); ?>" autocomplete="off">
                    <input type="number" name="product_qty[]" min="1" value="1" placeholder="<?php echo esc_attr__('Quantity', 'b2b-commerce'); ?>">
                </div>
            </div>
            <button type="button" id="b2b-add-row" class="button"><?php echo esc_html__('Add Another Product', 'b2b-commerce'); ?></button>
            <hr>
            <h4><?php echo esc_html__('Or Import from CSV', 'b2b-commerce'); ?></h4>
            <input type="file" name="b2b_bulk_csv" accept=".csv">
            <hr>
            <button type="submit" class="button button-primary"><?php echo esc_html__('Add to Cart', 'b2b-commerce'); ?></button>
            <div class="b2b-bulk-order-response"></div>
        </form>
        <?php
        return ob_get_clean();
    }

    // Enqueue scripts for bulk order
    public function enqueue_bulk_order_scripts() {
        wp_enqueue_script('b2b-quote-request', B2B_COMMERCE_URL . 'assets/js/b2b-commerce.js', ['jquery'], B2B_COMMERCE_VERSION, true);
        wp_enqueue_script('b2b-bulk-order-form', B2B_COMMERCE_URL . 'assets/js/b2b-bulk-order-form.js', ['jquery'], B2B_COMMERCE_VERSION, true);
        wp_localize_script('b2b-quote-request', 'b2b_ajax', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('b2b_ajax_nonce'),
        ]);
        wp_localize_script('b2b-bulk-order-form', 'b2b_bulk_order', [
            'strings' => [
                'search_placeholder' => esc_html__('Search product by name or SKU', 'b2b-commerce'),
                'qty_placeholder' => esc_html__('Quantity', 'b2b-commerce')
            ]
        ]);
        wp_enqueue_style('b2b-quote-style', B2B_COMMERCE_URL . 'assets/css/b2b-commerce.css', [], B2B_COMMERCE_VERSION);
    }

    // AJAX product search
    public function ajax_product_search() {
        // Verify nonce for security
        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'b2b_quote_request' ) ) {
            wp_send_json_error( esc_html__('Security check failed', 'b2b-commerce') );
        }
        
        $term = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';
        if ( empty( $term ) ) {
            wp_send_json_success( [] );
        }
        
        $args = [
            'post_type' => 'product',
            'posts_per_page' => 10,
            's' => $term,
            'post_status' => 'publish',
        ];
        $query = new \WP_Query($args);
        $results = [];
        foreach ($query->posts as $p) {
            $results[] = [ 'id' => $p->ID, 'text' => $p->post_title ];
        }
        wp_send_json_success($results);
    }

    // Handle bulk order form submission
    public function handle_bulk_order_form() {
        if ( isset($_POST['b2b_bulk_order_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['b2b_bulk_order_nonce'])), 'b2b_bulk_order') ) {
            $product_ids = array_map( 'intval', wp_unslash( $_POST['product_id'] ?? [] ) );
            $qtys = array_map( 'intval', wp_unslash( $_POST['product_qty'] ?? [] ) );
            foreach ($product_ids as $i => $pid) {
                $pid = intval($pid);
                $qty = intval($qtys[$i] ?? 1);
                if ($pid && $qty > 0) {
                    \WC()->cart->add_to_cart($pid, $qty);
                }
            }
            // Handle CSV import
            if ( isset($_FILES['b2b_bulk_csv']) && !empty($_FILES['b2b_bulk_csv']['tmp_name']) ) {
                // Validate file type and security
                $allowed_types = apply_filters('b2b_allowed_import_file_types', ['csv', 'txt']);
                $file_name = isset($_FILES['b2b_bulk_csv']['name']) ? sanitize_file_name($_FILES['b2b_bulk_csv']['name']) : '';
                $file_extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                if (!in_array($file_extension, $allowed_types)) {
                    wp_die(esc_html__('Invalid file type. Only CSV and TXT files are allowed.', 'b2b-commerce'));
                }
                
                // Additional security: Check file size (max 2MB)
                if (!isset($_FILES['b2b_bulk_csv']['size']) || $_FILES['b2b_bulk_csv']['size'] > 2 * 1024 * 1024) {
                    wp_die(esc_html__('File too large. Maximum size is 2MB.', 'b2b-commerce'));
                }
                
                // Validate MIME type
                $tmp_name = isset($_FILES['b2b_bulk_csv']['tmp_name']) ? sanitize_text_field($_FILES['b2b_bulk_csv']['tmp_name']) : '';
                if (empty($tmp_name) || !file_exists($tmp_name)) {
                    wp_die(esc_html__('Invalid file upload.', 'b2b-commerce'));
                }
                
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime_type = finfo_file($finfo, $tmp_name);
                finfo_close($finfo);
                $allowed_mimes = ['text/csv', 'text/plain', 'application/csv'];
                if (!in_array($mime_type, $allowed_mimes)) {
                    wp_die(esc_html__('Invalid file MIME type. Only CSV and TXT files are allowed.', 'b2b-commerce'));
                }
        
        // Use WP_Filesystem for file operations
        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        
        WP_Filesystem();
        global $wp_filesystem;
        
        $file_content = $wp_filesystem->get_contents( $tmp_name );
        if ( $file_content === false ) {
            wp_die( esc_html__( 'Cannot read CSV file.', 'b2b-commerce' ) );
        }
        
        $lines = explode( "\n", $file_content );
        foreach ( $lines as $line ) {
            if ( empty( trim( $line ) ) ) continue;
            $row = str_getcsv( $line );
            $pid = wc_get_product_id_by_sku( $row[0] );
            if ( ! $pid ) $pid = intval( $row[0] );
            $qty = intval( $row[1] ?? 1 );
            if ( $pid && $qty > 0 ) {
                \WC()->cart->add_to_cart( $pid, $qty );
            }
        }
            }
            wp_safe_redirect( wc_get_cart_url() );
            exit;
        }
    }

    // Advanced product management features
    public function bulk_order() {
        if (!is_user_logged_in()) return '';
        
        $output = '<div class="b2b-bulk-order">';
        $output .= '<h3>' . esc_html__('Bulk Order System', 'b2b-commerce') . '</h3>';
        $output .= '<form method="post" action="' . admin_url('admin-post.php') . '">';
        $output .= '<input type="hidden" name="action" value="b2b_process_bulk_order">';
        $output .= wp_nonce_field('b2b_bulk_order', 'b2b_bulk_nonce', true, false);
        
        $output .= '<div class="bulk-order-container">';
        $output .= '<div class="bulk-order-header">';
        $output .= '<h4>' . esc_html__('Add Products to Order', 'b2b-commerce') . '</h4>';
        $output .= '<button type="button" id="b2b-add-row" class="button">' . esc_html__('Add Product', 'b2b-commerce') . '</button>';
        $output .= '</div>';
        
        $output .= '<table class="bulk-order-table">';
        $output .= '<thead><tr><th>' . esc_html__('Product', 'b2b-commerce') . '</th><th>' . esc_html__('SKU', 'b2b-commerce') . '</th><th>' . esc_html__('Quantity', 'b2b-commerce') . '</th><th>' . esc_html__('Price', 'b2b-commerce') . '</th><th>' . esc_html__('Total', 'b2b-commerce') . '</th><th>' . esc_html__('Action', 'b2b-commerce') . '</th></tr></thead>';
        $output .= '<tbody id="b2b-order-rows">';
        $output .= '<tr class="order-row">';
        $output .= '<td><input type="text" class="b2b-product-search" name="product_search[]" placeholder="' . esc_attr__('Search product by name or SKU', 'b2b-commerce') . '" autocomplete="off"></td>';
        $output .= '<td><input type="text" name="product_sku[]" readonly></td>';
        $output .= '<td><input type="number" name="product_qty[]" min="1" value="1" placeholder="' . esc_attr__('Quantity', 'b2b-commerce') . '"></td>';
        $output .= '<td><input type="text" name="product_price[]" readonly></td>';
        $output .= '<td><input type="text" name="product_total[]" readonly></td>';
        $output .= '<td><button type="button" class="button remove-row">' . esc_html__('Remove', 'b2b-commerce') . '</button></td>';
        $output .= '</tr>';
        $output .= '</tbody>';
        $output .= '</table>';
        
        $output .= '<div class="bulk-order-summary">';
        $output .= '<h4>' . esc_html__('Order Summary', 'b2b-commerce') . '</h4>';
        $output .= '<p><strong>' . esc_html__('Total Items:', 'b2b-commerce') . '</strong> <span id="total-items">0</span></p>';
        $output .= '<p><strong>' . esc_html__('Total Amount:', 'b2b-commerce') . '</strong> <span id="total-amount">$0.00</span></p>';
        $output .= '</div>';
        
        $output .= '<div class="bulk-order-actions">';
        $output .= '<button type="submit" class="button button-primary">' . esc_html__('Add to Cart', 'b2b-commerce') . '</button>';
        $output .= '<button type="button" class="button" onclick="window.print()">' . esc_html__('Print Order', 'b2b-commerce') . '</button>';
        $output .= '</div>';
        
        $output .= '</div></form></div>';
        
        return $output;
    }

    public function csv_import() {
        if (!current_user_can('manage_options')) return '';
        
        // Enqueue CSV import scripts
        wp_enqueue_script('b2b-csv-import', B2B_COMMERCE_URL . 'assets/js/b2b-csv-import.js', ['jquery'], B2B_COMMERCE_VERSION, true);
        wp_localize_script('b2b-csv-import', 'b2b_csv_import', [
            'strings' => [
                'sample_product' => esc_html__('Sample Product', 'b2b-commerce'),
                'product_description' => esc_html__('Product description', 'b2b-commerce'),
                'short_description' => esc_html__('Short description', 'b2b-commerce'),
                'template_filename' => esc_html__('products_template.csv', 'b2b-commerce'),
                'invalid_file_type' => esc_html__('Invalid file type. Only CSV and TXT files are allowed.', 'b2b-commerce'),
                'file_too_large' => esc_html__('File too large. Maximum size is 5MB.', 'b2b-commerce'),
                'file_selected' => esc_html__('File selected', 'b2b-commerce')
            ]
        ]);
        
        // Verify nonce for security
        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'b2b_csv_import' ) ) {
            wp_die( esc_html__('Security check failed.', 'b2b-commerce') );
        }
        
        $action = sanitize_text_field(wp_unslash($_GET['action'] ?? 'import'));
        
        if ($action === 'process' && isset($_POST['b2b_csv_nonce'])) {
            // Verify nonce for security
            if ( ! wp_verify_nonce( sanitize_text_field(wp_unslash($_POST['b2b_csv_nonce'])), 'b2b_csv_import' ) ) {
                wp_die( esc_html__('Security check failed.', 'b2b-commerce') );
            }
            $this->handle_csv_import();
        } else {
            $this->render_csv_import_interface();
        }
    }

    private function render_csv_import_interface() {
        echo '<div class="b2b-admin-card">';
        echo '<h2>' . esc_html__('CSV Product Import', 'b2b-commerce') . '</h2>';
        
        echo '<h3>' . esc_html__('Import Products', 'b2b-commerce') . '</h3>';
        echo '<p>' . esc_html__('Import products from CSV file.', 'b2b-commerce') . ' <a href="#" onclick="downloadProductTemplate()">' . esc_html__('Download template', 'b2b-commerce') . '</a></p>';
        echo '<form method="post" enctype="multipart/form-data">';
        wp_nonce_field('b2b_csv_import', 'b2b_csv_nonce');
        echo '<input type="hidden" name="action" value="process">';
        echo '<p><input type="file" name="csv_file" accept=".csv" required></p>';
        echo '<p><label><input type="checkbox" name="update_existing" value="1"> ' . esc_html__('Update existing products', 'b2b-commerce') . '</label></p>';
        echo '<p><label><input type="checkbox" name="publish_products" value="1"> ' . esc_html__('Publish products immediately', 'b2b-commerce') . '</label></p>';
        echo '<p><button type="submit" class="button button-primary">' . esc_html__('Import Products', 'b2b-commerce') . '</button></p>';
        echo '</form>';
        
        echo '<h3>' . esc_html__('Export Products', 'b2b-commerce') . '</h3>';
        echo '<p>' . esc_html__('Export all products to CSV format.', 'b2b-commerce') . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="b2b_export_products">';
        wp_nonce_field('b2b_export_products', 'b2b_export_nonce');
        echo '<p><button type="submit" class="button">' . esc_html__('Export Products', 'b2b-commerce') . '</button></p>';
        echo '</form></div>';
        
    }

    private function handle_csv_import() {
        if (!isset($_POST['b2b_csv_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['b2b_csv_nonce'])), 'b2b_csv_import')) {
            wp_die(esc_html__('Security check failed.', 'b2b-commerce'));
        }
        
        if (!isset($_FILES['csv_file']) || !isset($_FILES['csv_file']['error']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            wp_die(esc_html__('File upload failed.', 'b2b-commerce'));
        }
        
        // Validate file type and security
        $allowed_types = ['csv', 'txt'];
        $file_name = isset($_FILES['csv_file']['name']) ? sanitize_file_name($_FILES['csv_file']['name']) : '';
        $file_extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        if (!in_array($file_extension, $allowed_types)) {
            wp_die(esc_html__('Invalid file type. Only CSV and TXT files are allowed.', 'b2b-commerce'));
        }
        
        // Check file size (max 5MB for product import)
        if (!isset($_FILES['csv_file']['size']) || $_FILES['csv_file']['size'] > 5 * 1024 * 1024) {
            wp_die(esc_html__('File too large. Maximum size is 5MB.', 'b2b-commerce'));
        }
        
        // Validate MIME type
        $tmp_name = isset($_FILES['csv_file']['tmp_name']) ? sanitize_text_field($_FILES['csv_file']['tmp_name']) : '';
        if (empty($tmp_name) || !file_exists($tmp_name)) {
            wp_die(esc_html__('Invalid file upload.', 'b2b-commerce'));
        }
        
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = finfo_file($finfo, $tmp_name);
        finfo_close($finfo);
        $allowed_mimes = ['text/csv', 'text/plain', 'application/csv'];
        if (!in_array($mime_type, $allowed_mimes)) {
            wp_die(esc_html__('Invalid file MIME type. Only CSV and TXT files are allowed.', 'b2b-commerce'));
        }
        
        // Use WP_Filesystem for file operations
        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        
        WP_Filesystem();
        global $wp_filesystem;
        
        $file_content = $wp_filesystem->get_contents( $tmp_name );
        if ( $file_content === false ) {
            wp_die( esc_html__( 'Cannot read CSV file.', 'b2b-commerce' ) );
        }
        
        $lines = explode( "\n", $file_content );
        $headers = str_getcsv( array_shift( $lines ) );
        $imported = 0;
        $updated = 0;
        $errors = [];
        
        foreach ( $lines as $line ) {
            if ( empty( trim( $line ) ) ) continue;
            $data = str_getcsv( $line );
            $product_data = array_combine( $headers, $data );
            
            try {
                $update_existing = isset($_POST['update_existing']) && sanitize_text_field(wp_unslash($_POST['update_existing']));
                $publish_products = isset($_POST['publish_products']) && sanitize_text_field(wp_unslash($_POST['publish_products']));
                $result = $this->create_product_from_import( $product_data, $update_existing, $publish_products );
                if ( $result['action'] === 'created' ) {
                    $imported++;
                } elseif ( $result['action'] === 'updated' ) {
                    $updated++;
                }
            } catch ( Exception $e ) {
                // translators: %1$d is the row number, %2$s is the error message
                $errors[] = sprintf( esc_html__( 'Row %1$d: %2$s', 'b2b-commerce' ), ( $imported + $updated + 1 ), esc_html($e->getMessage()) );
            }
        }
        
        // translators: %1$d is the number of imported products, %2$d is the number of updated products
        $message = sprintf(esc_html__('Imported %1$d new products and updated %2$d existing products.', 'b2b-commerce'), $imported, $updated);
        if (!empty($errors)) {
            $message .= ' ' . esc_html__('Errors:', 'b2b-commerce') . ' ' . implode(', ', $errors);
        }
        
        wp_redirect(admin_url('admin.php?page=b2b-products&imported=' . $imported . '&updated=' . $updated . '&errors=' . count($errors)));
        exit;
    }

    private function create_product_from_import($product_data, $update_existing = false, $publish_products = false) {
        $sku = sanitize_text_field($product_data['sku']);
        $name = sanitize_text_field($product_data['name']);
        
        // Check if product exists
        $existing_product_id = wc_get_product_id_by_sku($sku);
        
        if ($existing_product_id && !$update_existing) {
            // translators: %s is the product SKU
            throw new Exception(sprintf(esc_html__('Product with SKU %s already exists', 'b2b-commerce'), esc_html($sku)));
        }
        
        $product_args = [
            'name' => $name,
            'type' => 'simple',
            'status' => $publish_products ? 'publish' : 'draft',
            'catalog_visibility' => 'visible',
            'description' => sanitize_textarea_field($product_data['description']),
            'short_description' => sanitize_textarea_field($product_data['short_description']),
            'sku' => $sku,
            'regular_price' => sanitize_text_field($product_data['regular_price']),
            'sale_price' => sanitize_text_field($product_data['sale_price']),
            'manage_stock' => true,
            'stock_quantity' => intval($product_data['stock_quantity']),
            'weight' => floatval($product_data['weight']),
            'dimensions' => [
                'length' => floatval($product_data['length']),
                'width' => floatval($product_data['width']),
                'height' => floatval($product_data['height'])
            ]
        ];
        
        if ($existing_product_id) {
            // Update existing product
            $product = wc_get_product($existing_product_id);
            $product->set_props($product_args);
            $product->save();
            $product_id = $existing_product_id;
            $action = 'updated';
        } else {
            // Create new product
            $product = new WC_Product_Simple();
            $product->set_props($product_args);
            $product_id = $product->save();
            $action = 'created';
        }
        
        // Set categories
        if (!empty($product_data['categories'])) {
            $categories = array_map('trim', explode(',', $product_data['categories']));
            wp_set_object_terms($product_id, $categories, 'product_cat');
        }
        
        // Set tags
        if (!empty($product_data['tags'])) {
            $tags = array_map('trim', explode(',', $product_data['tags']));
            wp_set_object_terms($product_id, $tags, 'product_tag');
        }
        
        // B2B specific fields (visibility restrictions removed)
        // Only save quote button settings if provided
        if (!empty($product_data['show_quote_buttons'])) {
            update_post_meta($product_id, '_b2b_show_quote_buttons', sanitize_text_field($product_data['show_quote_buttons']) === 'yes' ? 'yes' : 'no');
        }
        
        // Set featured image
        if (!empty($product_data['image_url'])) {
            $this->set_product_image($product_id, $product_data['image_url']);
        }
        
        return ['product_id' => $product_id, 'action' => $action];
    }

    private function set_product_image($product_id, $image_url) {
        $upload = media_sideload_image(esc_url_raw($image_url), $product_id, '', 'id');
        
        if (!is_wp_error($upload)) {
            set_post_thumbnail($product_id, $upload);
        }
    }

    // Enhanced bulk order functionality
    public function process_bulk_order() {
        if (!isset($_POST['b2b_bulk_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['b2b_bulk_nonce'])), 'b2b_bulk_order')) {
            wp_die(esc_html__('Security check failed.', 'b2b-commerce'));
        }
        
        $product_searches = array_map( 'sanitize_text_field', wp_unslash( $_POST['product_search'] ?? [] ) );
        $product_skus = array_map( 'sanitize_text_field', wp_unslash( $_POST['product_sku'] ?? [] ) );
        $product_qtys = array_map( 'intval', wp_unslash( $_POST['product_qty'] ?? [] ) );
        
        $added_to_cart = 0;
        $errors = [];
        
        foreach ($product_searches as $index => $search) {
            if (empty($search)) continue;
            
            $sku = $product_skus[$index] ?? '';
            $qty = intval($product_qtys[$index] ?? 1);
            
            if (empty($sku)) {
                // translators: %s is the product search term
                $errors[] = sprintf(esc_html__('Product not found: %s', 'b2b-commerce'), esc_html($search));
                continue;
            }
            
            $product_id = wc_get_product_id_by_sku($sku);
            if (!$product_id) {
                // translators: %s is the product SKU
                $errors[] = sprintf(esc_html__('Product with SKU %s not found', 'b2b-commerce'), esc_html($sku));
                continue;
            }
            
            $product = wc_get_product($product_id);
            if (!$product) {
                // translators: %s is the product SKU
                $errors[] = sprintf(esc_html__('Cannot load product: %s', 'b2b-commerce'), esc_html($sku));
                continue;
            }
            
            // Check if user can see this product
            if (!$this->can_user_see_product($product_id)) {
                // translators: %s is the product name
                $errors[] = sprintf(esc_html__("You don't have permission to order: %s", 'b2b-commerce'), esc_html($product->get_name()));
                continue;
            }
            
            // Add to cart
            $cart_item_key = WC()->cart->add_to_cart($product_id, $qty);
            if ($cart_item_key) {
                $added_to_cart++;
            } else {
                // translators: %s is the product name
                $errors[] = sprintf(esc_html__('Failed to add to cart: %s', 'b2b-commerce'), esc_html($product->get_name()));
            }
        }
        
        if ($added_to_cart > 0) {
            // translators: %d is the number of products added to cart
            wc_add_notice(sprintf(esc_html__('Added %d products to cart successfully.', 'b2b-commerce'), $added_to_cart), 'success');
        }
        
        if (!empty($errors)) {
            foreach ($errors as $error) {
                wc_add_notice($error, 'error');
            }
        }
        
        wp_redirect(wc_get_cart_url());
        exit;
    }

    private function can_user_see_product($product_id) {
        // All products are now visible to all users (no restrictions)
        return true;
    }

    
    // Helper function to check if bulk calculator should be shown for a product - REMOVED (Pro feature)
    
    /**
     * Clear product access cache for a specific product
     * 
     * @param int $product_id The product ID to clear cache for
     */
    private function clear_product_access_cache( $product_id ) {
        // Clear cache for all users for this product
        // Since we can't delete by group, we'll clear the cache when product settings change
        // The cache will naturally expire after 5 minutes anyway
        // For immediate cache clearing, we could implement a more sophisticated approach
        // but for now, the 5-minute expiration is sufficient for most use cases
        
        // Alternative: Clear cache for current user if they're the one making changes
        $user_id = get_current_user_id();
    }
} 