<?php
namespace B2B;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Currency Helper Class for B2B Commerce
 * Provides secure and dynamic currency formatting functions
 */
class CurrencyHelper
{
    /**
     * Get formatted currency with proper symbol and escaping
     *
     * @param float $amount The amount to format
     * @param string $currency_code Optional currency code (defaults to WooCommerce currency)
     * @return string Formatted currency string with proper escaping
     */
    public static function format_currency($amount, $currency_code = null)
    {
        // Ensure amount is numeric
        $amount = floatval($amount);
        
        // Get currency code from WooCommerce if not provided
        if (!$currency_code && function_exists('get_woocommerce_currency')) {
            $currency_code = get_woocommerce_currency();
        }
        
        // Fallback to USD if no currency is set
        if (!$currency_code) {
            $currency_code = 'USD';
        }
        
        // Get currency symbol
        $symbol = self::get_currency_symbol($currency_code);
        
        // Format the amount with proper decimal places
        $formatted_amount = number_format($amount, 2);
        
        // Return unescaped currency string (will be escaped at point of use)
        return $symbol . $formatted_amount;
    }
    
    /**
     * Get currency symbol for a given currency code
     *
     * @param string $currency_code The currency code
     * @return string The currency symbol
     */
    public static function get_currency_symbol($currency_code = null)
    {
        // Get currency code from WooCommerce if not provided
        if (!$currency_code && function_exists('get_woocommerce_currency')) {
            $currency_code = get_woocommerce_currency();
        }
        
        // Fallback to USD if no currency is set
        if (!$currency_code) {
            $currency_code = 'USD';
        }
        
        // Use WooCommerce function if available
        if (function_exists('get_woocommerce_currency_symbol')) {
            return get_woocommerce_currency_symbol($currency_code);
        }
        
        // Fallback currency symbols
        $symbols = array(
            'USD' => '$',
            'EUR' => '€',
            'GBP' => '£',
            'JPY' => '¥',
            'AUD' => 'A$',
            'CAD' => 'C$',
            'CHF' => 'CHF',
            'CNY' => '¥',
            'SEK' => 'kr',
            'NOK' => 'kr',
            'DKK' => 'kr',
            'PLN' => 'zł',
            'CZK' => 'Kč',
            'HUF' => 'Ft',
            'RUB' => '₽',
            'BRL' => 'R$',
            'MXN' => '$',
            'INR' => '₹',
            'KRW' => '₩',
            'SGD' => 'S$',
            'HKD' => 'HK$',
            'NZD' => 'NZ$',
            'ZAR' => 'R',
            'TRY' => '₺',
            'BDT' => '৳', // Bangladeshi Taka
            'PKR' => '₨',
            'LKR' => '₨',
            'NPR' => '₨',
            'AFN' => '؋',
            'AED' => 'د.إ',
            'SAR' => 'ر.س',
            'QAR' => 'ر.ق',
            'KWD' => 'د.ك',
            'BHD' => 'د.ب',
            'OMR' => 'ر.ع.',
            'JOD' => 'د.ا',
            'LBP' => 'ل.ل',
            'EGP' => '£',
            'MAD' => 'د.م.',
            'TND' => 'د.ت',
            'DZD' => 'د.ج',
            'LYD' => 'ل.د',
            'SDG' => 'ج.س.',
            'ETB' => 'Br',
            'KES' => 'KSh',
            'UGX' => 'USh',
            'TZS' => 'TSh',
            'ZMW' => 'ZK',
            'BWP' => 'P',
            'NAD' => 'N$',
            'SZL' => 'L',
            'LSL' => 'L',
            'MUR' => '₨',
            'SCR' => '₨',
            'MVR' => 'ރ',
            'NPR' => '₨',
            'BTN' => 'Nu.',
            'MMK' => 'K',
            'THB' => '฿',
            'LAK' => '₭',
            'KHR' => '៛',
            'VND' => '₫',
            'IDR' => 'Rp',
            'MYR' => 'RM',
            'PHP' => '₱',
            'TWD' => 'NT$',
            'MOP' => 'MOP$',
            'BND' => 'B$',
            'FJD' => 'FJ$',
            'PGK' => 'K',
            'SBD' => 'SI$',
            'VUV' => 'Vt',
            'WST' => 'WS$',
            'TOP' => 'T$',
            'XPF' => '₣',
            'NZD' => 'NZ$',
            'AUD' => 'A$',
            'CAD' => 'C$',
            'USD' => '$'
        );
        
        return isset($symbols[$currency_code]) ? $symbols[$currency_code] : $currency_code;
    }
    
    /**
     * Get currency code from WooCommerce settings
     *
     * @return string The current currency code
     */
    public static function get_current_currency_code()
    {
        if (function_exists('get_woocommerce_currency')) {
            return get_woocommerce_currency();
        }
        
        return 'USD'; // Fallback
    }
    
    /**
     * Format currency for JavaScript (escaped for JS)
     *
     * @param float $amount The amount to format
     * @param string $currency_code Optional currency code
     * @return string JavaScript-safe currency string
     */
    public static function format_currency_for_js($amount, $currency_code = null)
    {
        $amount = floatval($amount);
        
        if (!$currency_code && function_exists('get_woocommerce_currency')) {
            $currency_code = get_woocommerce_currency();
        }
        
        if (!$currency_code) {
            $currency_code = 'USD';
        }
        
        $symbol = self::get_currency_symbol($currency_code);
        $formatted_amount = number_format($amount, 2);
        
        return esc_js($symbol . $formatted_amount);
    }
    
    /**
     * Get currency symbol for JavaScript
     *
     * @param string $currency_code Optional currency code
     * @return string JavaScript-safe currency symbol
     */
    public static function get_currency_symbol_for_js($currency_code = null)
    {
        $symbol = self::get_currency_symbol($currency_code);
        return esc_js($symbol);
    }
    
    /**
     * Format price with proper currency formatting
     * This is a wrapper around WooCommerce's wc_price function with fallback
     *
     * @param float $price The price to format
     * @param array $args Optional arguments for formatting
     * @return string Formatted price
     */
    public static function format_price($price, $args = array())
    {
        // Use WooCommerce's wc_price function if available
        if (function_exists('wc_price')) {
            return wc_price($price, $args);
        }
        
        // Fallback formatting
        $currency_code = self::get_current_currency_code();
        $symbol = self::get_currency_symbol($currency_code);
        $formatted_price = number_format($price, 2);
        
        return esc_html($symbol . $formatted_price);
    }
    
    /**
     * Get currency settings for admin display
     *
     * @return array Currency settings
     */
    public static function get_currency_settings()
    {
        return array(
            'code' => self::get_current_currency_code(),
            'symbol' => self::get_currency_symbol(),
            'position' => get_option('woocommerce_currency_pos', 'left'),
            'thousand_separator' => get_option('woocommerce_price_thousand_sep', ','),
            'decimal_separator' => get_option('woocommerce_price_decimal_sep', '.'),
            'decimals' => get_option('woocommerce_price_num_decimals', 2)
        );
    }
}
