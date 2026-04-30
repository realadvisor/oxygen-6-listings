<?php
namespace RealAdvisor\Oxygen\RealEstate;

// Block direct access to file
defined( 'ABSPATH' ) or die( 'Not Authorized!' );

class Helpers {

    /**
     * Search params
     */
    const SEARCH_PARAMS = [
        'locality' => [
            'slug' => 'locality',
            'type' => 'taxonomy',
            'default' => [],
        ],
        'listing_type' => [
            'slug' => 'listing_type',
            'type' => 'taxonomy',
            'default' => 'buy',
        ],
        'price' => [
            'slug' => 'price',
            'type' => 'meta_range',
            'default' => [0, -1],
            'range' => [0, 5000000],
        ],
        'property_type' => [
            'slug' => 'property_type',
            'type' => 'taxonomy',
            'default' => 'any',
            'include_any_option' => true,
        ],
        'no_of_rooms' => [
            'slug' => 'no_of_rooms',
            'type' => 'taxonomy',
            'default' => 'any',
            'include_any_option' => true,
        ],
        'order_by' => [
            'slug' => 'order_by',
            'type' => 'field',
            'default' => 'latest',
            'include_any_option' => false,
        ],
        'listing_status' => [
            'slug' => 'listing_status',
            'type' => 'field',
            'default' => 'available',
            'include_any_option' => false,
        ],
        'living_surface' => [
            'slug' => 'living_surface',
            'type' => 'meta_range',
            'default' => [0, -1],
            'range' => [0, 500],
        ],
        'feature' => [
            'slug' => 'feature',
            'type' => 'taxonomy',
            'must_have_all_terms' => true,
            'default' => [],
        ],
    ];

    /**
     * Search params
     */
    const SEARCH_PARAMS_DEVELOPMENTS = [
        'locality' => [
            'slug' => 'locality',
            'type' => 'taxonomy',
            'default' => [],
        ],
        'order_by' => [
            'slug' => 'order_by',
            'type' => 'field',
            'default' => 'latest',
            'include_any_option' => false,
        ],
    ];

    /**
     * Get the 'On request' text, using override + WPML translation if available.
     * Call this once per request from the element render and pass the result down.
     *
     * @param array $options  Oxygen element options array.
     * @return string
     */
    public static function get_on_request_text($options = []) {
        $override_enabled = isset($options['oxy_override_on_request'])
            ? filter_var($options['oxy_override_on_request'], FILTER_VALIDATE_BOOLEAN)
            : false;

        if ($override_enabled && !empty($options['oxy_on_request_text'])) {
            $text = $options['oxy_on_request_text'];

            // Register with WPML String Translation so it appears in the ST admin.
            do_action('wpml_register_single_string', 'brokersites-oxygen', 'On Request Text Override', $text);

            // Return the translation for the current language (falls back to $text).
            return apply_filters('wpml_translate_single_string', $text, 'brokersites-oxygen', 'On Request Text Override');
        }

        // Default: use the standard translatable string.
        return __('On request', 'brokersites-oxygen');
    }

    /**
     * Format price and optionally show currency symbol.
     * @param $price
     * @param bool $show_currency_symbol
     * @return string
     */
    public static function format_price($price, $show_currency_symbol = false, $abbreviate = false, $rounded_suffix = false, $currency = 'CHF', $on_request_text = '') {
        if (empty($price) || !is_numeric($price)) {
            return !empty($on_request_text) ? $on_request_text : __('On request', 'brokersites-oxygen');
        }

        $normalized_currency = self::normalize_currency($currency);
        $currency_symbol = self::get_currency_symbol($normalized_currency);

        if ($abbreviate) {
            if ($price > 999 && $price < 1000000) {
                $formatted_price = round(($price/1000)) . 'k'; // convert to K for number from > 1000 < 1 million
            } else if($price > 1000000) {
                $formatted_price = round(($price/1000000), 2) . 'm'; // convert to M for number from > 1 million
            } else if($price < 900) {
                $formatted_price = $price; // if value < 1000, nothing to do
            }
        } else {
            $formatted_price = number_format($price, 0, '.', '\'');
        }

        if ($show_currency_symbol) {
            $formatted_price = sprintf('%s <span>%s</span>', $currency_symbol, $formatted_price);
        } else {
            $formatted_price = sprintf('<span>%s</span>', $formatted_price);
        }

        if ($rounded_suffix) {
            $formatted_price = preg_replace('/<span>(.*?)<\/span>/', '<span>$1.-</span>', $formatted_price);
        }

        return $formatted_price;
    }

    /**
     * Normalize currency string to a supported code.
     */
    private static function normalize_currency($currency) {
        $normalized = is_string($currency) ? strtoupper(trim($currency)) : '';

        return !empty($normalized) ? $normalized : 'CHF';
    }

    /**
     * Return currency symbol for supported currencies.
     */
    private static function get_currency_symbol($currency) {
        $symbols = [
            'CHF' => 'CHF',
            'EUR' => '€',
            'GBP' => '£',
            'USD' => '$',
        ];

        return $symbols[$currency] ?? 'CHF';
    }

    /**
     * Format Floor number and optionally show unit.
     * @param $area
     * @param bool $show_unit
     * @return string
     */
    public static function floor_ordinal_text($floor) {
      switch ($floor) {
          case 0:
              return __('Ground', 'brokersites-oxygen');
          case 1:
              return __('1st', 'brokersites-oxygen');
          case 2:
              return __('2nd', 'brokersites-oxygen');
          case 3:
              return __('3rd', 'brokersites-oxygen');
      }
      return sprintf(__('%sth', 'brokersites-oxygen'), $floor);
    }

    /**
     * get_wpml_rest_url
     */
    public static function get_wpml_rest_url() {
        if (!function_exists('icl_object_id')) {
            return get_rest_url();
        }

        return home_url() . '/wp-json/';
    }


    /**
     * Get the label for a term.
     * @return string
     */
    public static function get_term_label($term, $taxonomy) {
        if ($taxonomy === 'no_of_rooms') {
            if ($term->name == 1) {
                return sprintf(__('%s room', 'brokersites-oxygen' ), $term->name);
            } else {
                return sprintf(__('%s rooms', 'brokersites-oxygen' ), $term->name);
            }
        }
        switch ($term->slug) {
            case 'apartment':
                return __('Apartment', 'brokersites-oxygen');
            case 'house':
                return __('House', 'brokersites-oxygen');
            case 'building':
                return __('Building', 'brokersites-oxygen');
            case 'commercial':
                return __('Commercial', 'brokersites-oxygen');
            case 'plot':
                return __('Plot', 'brokersites-oxygen');
            case 'parking':
                return __('Parking', 'brokersites-oxygen');
            case 'child-friendly':
                return __('Child Friendly', 'brokersites-oxygen');
            case 'elevator':
                return __('Elevator', 'brokersites-oxygen');
            case 'fireplace':
                return __('Fireplace', 'brokersites-oxygen');
            case 'lake-view':
                return __('Lake View', 'brokersites-oxygen');
            case 'swimming-pool':
                return __('Swimming Pool', 'brokersites-oxygen');
            case 'view':
                return __('View', 'brokersites-oxygen');
            case 'wheelchair-accessible':
                return __('Wheelchair Accessible', 'brokersites-oxygen');
            case 'luxury':
                return __('Luxury', 'brokersites-oxygen');
            case 'minergie-certified':
                return __('Minergie Certified', 'brokersites-oxygen');
        }

        return $term->name;
    }

    /**
     * Check if any listings exist with residential-building subtype
     * @return bool
     */
    public static function hasBuildingProperties() {
        $allowed_listing_statues = ['available'];
        $show_sold_listings = get_field('show_sold_listings', 'option');
        $show_reserved_listings = get_field('show_reserved_listings', 'option');

        if ($show_sold_listings) {
            $allowed_listing_statues[] = 'sold';
        }
        if ($show_reserved_listings) {
            $allowed_listing_statues[] = 'reserved';
        }

        $args = [
            'post_type' => 'listing',
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'fields' => 'ids',
            'tax_query' => [
                'relation' => 'AND',
                [
                    'taxonomy' => 'property_type',
                    'terms' => ['residential-building', 'residential_building'],
                    'field' => 'slug',
                ],
                [
                    'taxonomy' => 'listing_status',
                    'terms' => $allowed_listing_statues,
                    'field' => 'slug',
                ],
                [
                    'taxonomy' => 'ra_feature',
                    'terms' => 'published-on-ra',
                    'field' => 'slug',
                ]
            ]
        ];

        $query = new \WP_Query($args);
        return $query->found_posts > 0;
    }

    public static function getPropertyTypes() {
        $property_types = get_terms([
            'taxonomy' => 'property_type',
            'hide_empty' => true,
        ]);

        $property_types = array_map(function($property_type) {
            return [
                'label' => $property_type->name,
                'value' => $property_type->slug,
            ];
        }, $property_types);

        // Append virtual Building option for search dropdowns only if building properties exist
        $has_building = false;
        foreach ($property_types as $pt) {
            if ($pt['value'] === 'building') {
                $has_building = true;
                break;
            }
        }
        if (!$has_building && self::hasBuildingProperties()) {
            $property_types[] = [
                'label' => __('Building', 'brokersites-oxygen'),
                'value' => 'building',
            ];
        }

        return $property_types;
    }

    public static function getPriceRanges() {
        $price_ranges = get_field('price_ranges', 'option');

        if (empty($price_ranges)) {
            // Default price ranges if none are set
            return array(
                array('min_price' => 0, 'max_price' => 500000, 'label' => __('Up to 500,000', 'brokersites-oxygen')),
                array('min_price' => 500000, 'max_price' => 1000000, 'label' => __('500,000 - 1,000,000', 'brokersites-oxygen')),
                array('min_price' => 1000000, 'max_price' => 2000000, 'label' => __('1,000,000 - 2,000,000', 'brokersites-oxygen')),
                array('min_price' => 2000000, 'max_price' => 5000000, 'label' => __('2,000,000 - 5,000,000', 'brokersites-oxygen')),
                array('min_price' => 5000000, 'max_price' => -1, 'label' => __('5,000,000+', 'brokersites-oxygen')),
            );
        }

        return $price_ranges;
    }

}

new Helpers;
