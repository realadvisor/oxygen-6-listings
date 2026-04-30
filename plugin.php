<?php

/**
 * Plugin Name: Brokersites Oxygen 6
 * Plugin URI: https://realadvisor.com
 * Description: Oxygen 6 plugin for Brokersites for building with Oxygen 6s' Element Studio.
 * Author: RealAdvisor
 * Author URI: https://realadvisor.com
 * License: GPLv2
 * Text Domain: breakdance
 * Domain Path: /languages/
 * Version: 0.0.1
 */

namespace RealAdvisorBrokersites;

use function Breakdance\Util\getDirectoryPathRelativeToPluginFolder;

defined('ABSPATH') || exit;

if (!defined('RAOXY6_FILE')) {
    define('RAOXY6_FILE', __FILE__);
    define('RAOXY6_DIRECTORY', __DIR__);
    define('RAOXY6_DIRECTORY_BASENAME', plugin_basename(RAOXY6_FILE));
    define('RAOXY6_DIRECTORY_PATH', plugin_dir_path(RAOXY6_FILE));
    define('RAOXY6_DIRECTORY_URL', plugins_url(null, RAOXY6_FILE));
}

/**
 * Bootstraps legacy brokersites-oxygen internals inside Oxygen 6 plugin only.
 */
function bootstrapLegacyCore(): void
{
    require_once RAOXY6_DIRECTORY . '/include/functions.php';
    require_once RAOXY6_DIRECTORY . '/include/helpers.php';
    require_once RAOXY6_DIRECTORY . '/include/options-page.php';

    require_once RAOXY6_DIRECTORY . '/classes/DevelopmentsSearch.php';
    require_once RAOXY6_DIRECTORY . '/classes/ListingDevelopmentBase.php';
    require_once RAOXY6_DIRECTORY . '/classes/Listing.php';
    require_once RAOXY6_DIRECTORY . '/classes/ListingsSearch.php';
    require_once RAOXY6_DIRECTORY . '/classes/ListingsSearchRestEndpoint.php';
    require_once RAOXY6_DIRECTORY . '/classes/Results.php';
    require_once RAOXY6_DIRECTORY . '/classes/Development.php';
    require_once RAOXY6_DIRECTORY . '/classes/LocalitySearch.php';
    require_once RAOXY6_DIRECTORY . '/classes/WPAllImportIntegration.php';
}

function initOxygen6OptionsPage(): void
{
    $optionsPage = new \RealAdvisor\Oxygen\RealEstate\OptionsPage();
    $optionsPage->add_options_page();
    $optionsPage->add_acf_fields();
}

function loadPluginTextdomain(): void
{
    load_plugin_textdomain('brokersites-oxygen', false, dirname(plugin_basename(__FILE__)) . '/languages');
}

function registerLegacyRestEndpoints(): void
{
    $options = get_transient('ra_listings_search_options');
    if (!is_array($options)) {
        $options = [];
    }

    $endpoint = new \RealAdvisor\Oxygen\RealEstate\Classes\ListingsSearchRestEndpoint($options);
    $endpoint->registerEndpoints();
}

function enqueueLegacyFrontendAssets(): void
{
    if (is_admin()) {
        return;
    }

    $currentOptions = get_transient('ra_listings_search_options');
    if (!is_array($currentOptions)) {
        $currentOptions = [];
    }

    $localitySeparator = $currentOptions['oxy_locality_separator']
        ?? $currentOptions['locality_separator']
        ?? 'space';
    $addressType = $currentOptions['oxy_address_type']
        ?? $currentOptions['address_type']
        ?? 'default';
    $showPriceSuffixRaw = $currentOptions['oxy_show_price_suffix']
        ?? $currentOptions['show_price_suffix']
        ?? true;
    $showPriceSuffix = filter_var($showPriceSuffixRaw, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
    $onRequestText = \RealAdvisor\Oxygen\RealEstate\Helpers::get_on_request_text($currentOptions);

    $googleMapsApiKey = get_field('google_api_key', 'option');
    wp_enqueue_script(
        'google-maps',
        "https://maps.googleapis.com/maps/api/js?key={$googleMapsApiKey}&libraries=places",
        [],
        null,
        true
    );

    wp_enqueue_script('markerclustererplus', 'https://cdn.jsdelivr.net/npm/@googlemaps/markerclustererplus/dist/index.min.js', ['google-maps'], null, true);
    wp_enqueue_script('axios', 'https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js', [], null, true);
    wp_enqueue_script('nouislider', 'https://cdn.jsdelivr.net/npm/nouislider@15.7.1/dist/nouislider.min.js', [], '15.7.1', true);
    wp_enqueue_style('nouislider-css', 'https://cdn.jsdelivr.net/npm/nouislider@15.7.1/dist/nouislider.min.css', [], '15.7.1');
    wp_enqueue_script('choices', 'https://cdn.jsdelivr.net/npm/choices.js/public/assets/scripts/choices.min.js', [], null, true);
    wp_enqueue_style('choices-css', 'https://cdn.jsdelivr.net/npm/choices.js/public/assets/styles/choices.min.css', [], null);

    wp_enqueue_script(
        'custom-places-autocomplete',
        RAOXY6_DIRECTORY_URL . '/legacy/js/custom-places-autocomplete.js',
        ['jquery', 'google-maps'],
        '1.1.3',
        true
    );
    wp_enqueue_style(
        'custom-places-autocomplete-css',
        RAOXY6_DIRECTORY_URL . '/legacy/css/custom-places-autocomplete.css',
        [],
        '1.1.3'
    );

    wp_enqueue_script(
        'listing-results-map',
        RAOXY6_DIRECTORY_URL . '/legacy/js/listing-results-map.js',
        ['jquery', 'google-maps', 'markerclustererplus', 'custom-places-autocomplete'],
        '1.1.24',
        true
    );
    wp_enqueue_script(
        'listing-results',
        RAOXY6_DIRECTORY_URL . '/legacy/js/listing-results.js',
        ['jquery', 'axios', 'choices', 'listing-results-map', 'nouislider'],
        '1.1.24',
        true
    );
    wp_enqueue_script(
        'price-range-tooltip',
        RAOXY6_DIRECTORY_URL . '/legacy/js/price-range-tooltip.js',
        [],
        '1.0.0',
        true
    );
    wp_enqueue_style(
        'listing-results-css',
        RAOXY6_DIRECTORY_URL . '/legacy/css/listing-results.css',
        [],
        '1.1.24'
    );
    $placeholder = get_field('placeholder_image', 'option');
    $showReservedListings = (bool) get_field('show_reserved_listings', 'option');
    $showSoldListings = (bool) get_field('show_sold_listings', 'option');

    wp_localize_script('listing-results', 'listingsSearch', [
        'listings_rest_url' => \RealAdvisor\Oxygen\RealEstate\Helpers::get_wpml_rest_url() . 'ra/v1/listings',
        'developments_rest_url' => \RealAdvisor\Oxygen\RealEstate\Helpers::get_wpml_rest_url() . 'ra/v1/developments',
        'markers_rest_url' => \RealAdvisor\Oxygen\RealEstate\Helpers::get_wpml_rest_url() . 'ra/v1/markers',
        'marker_listings_rest_url' => \RealAdvisor\Oxygen\RealEstate\Helpers::get_wpml_rest_url() . 'ra/v1/marker-listings',
        'noResultsFound' => __('No results found', 'brokersites-oxygen'),
        'pressToSelect' => __('Press to select', 'brokersites-oxygen'),
        'listings_found_text' => __('%s listings found', 'brokersites-oxygen'),
        'no_listings_found_text' => __('No listings were found with your search criteria.', 'brokersites-oxygen'),
        'placeholder_text' => get_field('placeholder_text', 'option') ?: __('Off Market', 'brokersites-oxygen'),
        'placeholder_image' => is_array($placeholder) ? ($placeholder['url'] ?? '') : '',
        'read_more' => __('Read more', 'brokersites-oxygen'),
        'reset' => __('Reset', 'brokersites-oxygen'),
        'accept' => __('Accept', 'brokersites-oxygen'),
        'min_price_label' => __('Min Price', 'brokersites-oxygen'),
        'max_price_label' => __('Max Price', 'brokersites-oxygen'),
        'locality_separator' => $localitySeparator,
        'address_type' => $addressType,
        'show_price_suffix' => $showPriceSuffix,
        'price_per_month' => __('/ month', 'brokersites-oxygen'),
        'on_request_text' => $onRequestText,
        'show_reserved_listings' => $showReservedListings ? 'true' : 'false',
        'show_sold_listings' => $showSoldListings ? 'true' : 'false',
        'ui' => [
            'advanced_filters' => __('Advanced Filters', 'brokersites-oxygen'),
            'list' => __('List', 'brokersites-oxygen'),
            'map' => __('Map', 'brokersites-oxygen'),
            'available' => __('Available', 'brokersites-oxygen'),
            'reserved' => __('Reserved', 'brokersites-oxygen'),
            'sold' => __('Sold', 'brokersites-oxygen'),
            'buy' => __('Buy', 'brokersites-oxygen'),
            'rent' => __('Rent', 'brokersites-oxygen'),
            'read_more' => __('Read more', 'brokersites-oxygen'),
        ],
        'filterPlaceholders' => [
            'locality' => __('Search location', 'brokersites-oxygen'),
            'property_type' => __('Property Type', 'brokersites-oxygen'),
            'no_of_rooms' => __('Rooms', 'brokersites-oxygen'),
            'price_range' => __('Price', 'brokersites-oxygen'),
            'living_surface' => __('Surface', 'brokersites-oxygen'),
            'order_by' => __('Sort By', 'brokersites-oxygen'),
            'listing_status' => __('Status', 'brokersites-oxygen'),
            'listing_type' => __('Listing Type', 'brokersites-oxygen'),
        ],
    ]);
}

bootstrapLegacyCore();
add_action('init', __NAMESPACE__ . '\\loadPluginTextdomain');
add_action('acf/init', __NAMESPACE__ . '\\initOxygen6OptionsPage');
add_action('rest_api_init', __NAMESPACE__ . '\\registerLegacyRestEndpoints');
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\enqueueLegacyFrontendAssets');
add_action('init', function () {
    if (class_exists('\\PMXI_Plugin')) {
        new \RealAdvisor\Oxygen\RealEstate\Classes\WPAllImportIntegration();
    }
});

add_action('breakdance_loaded', function () {
    \Breakdance\ElementStudio\registerSaveLocation(
        getDirectoryPathRelativeToPluginFolder(__DIR__) . '/elements',
        'RealAdvisorBrokersites',
        'element',
        'Realadvisor Elements',
        false
    );

    \Breakdance\ElementStudio\registerSaveLocation(
        getDirectoryPathRelativeToPluginFolder(__DIR__) . '/macros',
        'RealAdvisorBrokersites',
        'macro',
        'Realadvisor Macros',
        false,
    );

    \Breakdance\ElementStudio\registerSaveLocation(
        getDirectoryPathRelativeToPluginFolder(__DIR__) . '/presets',
        'RealAdvisorBrokersites',
        'preset',
        'Realadvisor Presets',
        false,
    );
},
    // register elements before loading them
    9
);
