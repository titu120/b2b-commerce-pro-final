<?php
// If uninstall not called from WordPress, exit
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Remove plugin options
$options = [
    'b2b_general_settings',
    'b2b_email_templates',
    'b2b_dismissed_notifications',
    'b2b_catalog_mode',
    'b2b_vat_settings',
    'b2b_role_payment_methods',
    'b2b_role_shipping_methods',
];
foreach ( $options as $opt ) {
    delete_option( $opt );
}

// Remove user meta
global $wpdb;
$meta_keys = [
    'company_name', 'business_type', 'tax_id', 'b2b_approval_status',
    'b2b_credit_limit', 'b2b_payment_terms', 'b2b_tax_exempt', 'b2b_tax_exempt_number',
];

// Use $wpdb->delete() for better WordPress standards compliance
foreach ( $meta_keys as $key ) {
    $deleted = $wpdb->delete(
        $wpdb->usermeta,
        array( 'meta_key' => $key ),
        array( '%s' )
    );
    
}

// Remove term meta for groups and categories
$term_meta_keys = array( 'b2b_cat_roles', 'b2b_cat_groups' );
foreach ( $term_meta_keys as $meta_key ) {
    $deleted = $wpdb->delete(
        $wpdb->termmeta,
        array( 'meta_key' => $meta_key ),
        array( '%s' )
    );
    
}

// Drop custom pricing rules table
// Note: dbDelta() is for CREATE/ALTER operations, DROP TABLE is appropriate for uninstall
$table = $wpdb->prefix . 'b2b_pricing_rules';

// Check if table exists before attempting to drop it
$table_exists = $wpdb->get_var( $wpdb->prepare( 
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s", 
    DB_NAME, 
    $table 
) );

if ( $table_exists ) {
    $wpdb->query( "DROP TABLE IF EXISTS `" . esc_sql($table) . "`" );
    
}
