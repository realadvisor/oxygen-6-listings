<?php
namespace RealAdvisor\Oxygen\RealEstate\Classes;
use RealAdvisor\Oxygen\RealEstate\Helpers;

use stdClass;

abstract class ListingDevelopmentBase
{
    protected $post_id;
    protected $ra_development_id;
    protected $ra_broker_id;
    protected $broker_post_id;
    protected $is_ra_tenant;
    protected $title;
    protected $permalink;
    protected $status;
    protected $street_number;
    protected $route;
    protected $locality;
    protected $state;
    protected $postcode;
    protected $country;
    protected $longitude;
    protected $latitude;
    protected $excerpt;
    protected $description;
    protected $cdn_images;
    protected $post_thumbnail;
    protected $currency;


    public function __construct($post_id)
    {
        $this->post_id = $post_id;
    }

    public function getRADevelopmentID()
    {
        if (!isset($this->ra_development_id)) {
            $this->ra_development_id = get_field('ra_development_id', $this->post_id);
        }

        return $this->ra_development_id;
    }

    public function getRABrokerID()
    {
        if (!isset($this->ra_broker_id)) {
            $this->ra_broker_id = get_field('ra_broker_id', $this->post_id);
        }

        return $this->ra_broker_id;
    }

    public function getBrokerPostID()
    {
        if (!isset($this->broker_post_id)) {
            $broker = get_posts([
                'post_type' => 'staff',
                'posts_per_page' => 1,
                'meta_query' => [
                    'relation' => 'OR',
                    [
                        'key' => 'ra_broker_id',
                        'value' => $this->getRABrokerID(),
                    ],
                    [
                        'key' => 'ra_tenant_broker_id',
                        'value' => $this->getRABrokerID(),
                    ]
                ],
                'no_found_rows' => true
            ]);

            if (empty($broker)) {
                return null;
            }

            $this->broker_post_id = wp_list_pluck($broker, 'ID')[0];
        }

        return $this->broker_post_id;
    }

    public function getIsRATenant()
    {
        if (!isset($this->is_ra_tenant)) {
            $this->is_ra_tenant = get_field('is_ra_tenant', $this->post_id);
        }

        return $this->is_ra_tenant;
    }

    public function getTitle()
    {
        if (!isset($this->title)) {
            $this->title = get_the_title($this->post_id);
        }

        return $this->title;
    }

    public function getPermalink()
    {
        if (!isset($this->permalink)) {
            $this->permalink = get_the_permalink($this->post_id);
        }

        return $this->permalink;
    }

    public function getStreetNumber()
    {
        if (!isset($this->street_number)) {
            $this->street_number = get_field('street_number', $this->post_id);
        }

        return $this->street_number;
    }
    public function getRoute()
    {
        if (!isset($this->route)) {
            $this->route = get_field('route', $this->post_id);
        }

        return $this->route;
    }

    public function getLocality()
    {
        if (!isset($this->locality)) {
            $this->locality = get_field('locality', $this->post_id);
        }

        return $this->locality;
    }

    public function getState()
    {
        if (!isset($this->state)) {
            $this->state = get_field('state', $this->post_id);
        }

        return $this->state;
    }

    public function getPostcode()
    {
        if (!isset($this->postcode)) {
            $this->postcode = get_field('postcode', $this->post_id);
        }

        return $this->postcode;
    }

    public function getCountry()
    {
        if (!isset($this->country)) {
            $this->country = get_field('country', $this->post_id);
        }

        return $this->country;
    }

    /**
     * Return the listing/development currency code. Default CHF.
     */
    public function getCurrency()
    {
        if (!isset($this->currency)) {
            $currency_field = get_field('currency', $this->post_id);
            $currency = is_string($currency_field) ? strtoupper(trim($currency_field)) : '';

            $this->currency = !empty($currency) ? $currency : 'CHF';
        }

        return $this->currency;
    }

    public function getFormattedLocality(array $options)
    {
        $result = [];
        $separator = isset($options['locality_separator']) ? $options['locality_separator'] : 'space';
        $processed_states = []; // Keep track of processed states to avoid duplicates

        // Extract the terms from the options array, excluding the separator option
        $terms = array_filter($options, function($key) {
            return !is_string($key) || $key !== 'locality_separator';
        }, ARRAY_FILTER_USE_KEY);

        foreach ($terms as $term) {
            if ($term == 'locality') {
                $term_object = $this->getLocality();
            } else if ($term == 'state') {
                $term_object = $this->getState();
                // Skip if we've already processed this state
                if (isset($term_object->name) && in_array($term_object->name, $processed_states)) {
                    continue;
                }
                $processed_states[] = $term_object->name;
            } else if ($term == 'postcode') {
                $term_object = $this->getPostcode();
            } else if ($term == 'route') {
                $term_object = new stdClass();
                // Set to `name` directly as it's not a taxonomy array.
                $term_object->name = !empty($this->getRoute()) ? $this->getRoute() : '';
            } else if ($term == 'street_number') {
                $term_object = new stdClass();
                // Set to `name` directly as it's not a taxonomy array.
                $term_object->name = !empty($this->getStreetNumber()) ? $this->getStreetNumber() : '';
            }

            if (!empty($term_object)) {
                if ($term === 'state') {
                    $result[] = sprintf('<span>%s</span>', $term_object->name);
                } else {
                    $result[] = $term_object->name;
                }
            }
        }

        if (!empty($result)) {
            // Set the appropriate separator character
            $separatorChar = ' '; // Default separator
            switch ($separator) {
                case 'comma':
                    $separatorChar = ', ';
                    break;
                case 'dot':
                    $separatorChar = ' • ';
                    break;
                case 'slash':
                    $separatorChar = ' / ';
                    break;
                case 'hyphen':
                    $separatorChar = ' - ';
                    break;
                case 'space':
                default:
                    $separatorChar = ' ';
                    break;
            }
            return implode($separatorChar, $result);
        }

        return '';
    }

    public function getCdnImages()
    {
        if (!isset($this->cdn_images)) {
            $this->cdn_images = get_field('cdn_images', $this->post_id) ?? [];
        }

        return $this->cdn_images;
    }

    public function getThumbnail($size = 'listing-thumb', $use_post_thumbnail = false)
    {
        if ( !empty(get_field('cdn_images', $this->post_id)) ) {
            $images = get_field('cdn_images', $this->post_id);
            
            // Find the image with the lowest order_nr (only for developments)
            $lowest_order_image = null;
            $lowest_order = PHP_INT_MAX;
            $has_order_nr = false;
            
            // Check if any image has order_nr field (indicates this is a development)
            foreach ($images as $image) {
                if (isset($image['order_nr'])) {
                    $has_order_nr = true;
                    break;
                }
            }
            
            if ($has_order_nr) {
                // For developments: find image with lowest order_nr
                foreach ($images as $image) {
                    if (isset($image['order_nr'])) {
                        $order_nr = intval($image['order_nr']);
                        if ($order_nr < $lowest_order) {
                            $lowest_order = $order_nr;
                            $lowest_order_image = $image;
                        }
                    }
                }
            } else {
                // For listings: use first image (original behavior)
                $lowest_order_image = $images[0];
            }
            
            // Fetch the appropriate image based on the size parameter
            if($size == 'listing-thumb') {
              $image = $lowest_order_image['thumb_url'];
              // Replace image sizes (for old API).
              $search = [
                'rs:fill:480:349:1:0/q:80',
                'rs:fill:1200:0:1:0/q:80',
                'rs:fit:1024:0/q:80',
                'rs:fill:300:300:1:0/q:80',
              ];
              $replace = 'rs:fill:1040:924:1:0/q:100';
              $image = str_replace($search, $replace, $image);

            } else {
              // Replace image sizes (for old API).
              $image = $lowest_order_image['optimized_url'];
              $search = [
                'rs:fit:1024:0',
                'rs:fill:300:300:1:0',
              ];
              $replace = 'rs:fill:1200:0:1:0';
            }
            $image = str_replace($search, $replace, $image);
            return $this->post_thumbnail = $image;
        } else if ( has_post_thumbnail( $this->post_id ) ) {
            $image = get_the_post_thumbnail( $this->post_id, 'full' );
            return $this->post_thumbnail = $image;
        }

        return null;
    }

    public function getExcerpt( $limit = 225 )
    {
        if (!isset($this->excerpt)) {
          $content = wp_strip_all_tags(get_the_content(null, false, $this->post_id));
          if(!empty($content)) {
            $this->excerpt = mb_substr($content, 0, $limit);
          }
        }
        return $this->excerpt;
    }

    public function getDescription()
    {
        if (!isset($this->description)) {
            $this->description = apply_filters('the_content', get_the_content(null, false, $this->post_id));
        }

        return $this->description;
    }

    public function getLongitude()
    {
        if (!isset($this->longitude)) {
            $this->longitude = get_field('longitude', $this->post_id);
        }

        return $this->longitude;
    }

    public function getLatitude()
    {
        if (!isset($this->latitude)) {
            $this->latitude = get_field('latitude', $this->post_id);
        }

        return $this->latitude;
    }

    public function getStatus()
    {
        if (!isset($this->status)) {
            $this->status = get_field('status', $this->post_id);
        }

        return $this->status;
    }

    public function getPriceRange()
    {
        $price = get_field('price', $this->post_id);
        if (!$price || !is_numeric($price)) return null;

        $price_ranges = Helpers::getPriceRanges();
        if (empty($price_ranges) || !is_array($price_ranges)) return null;

        foreach ($price_ranges as $range) {
            // Ensure we have the required fields with proper defaults
            $min_price = isset($range['min_price']) && is_numeric($range['min_price']) ? $range['min_price'] : 0;
            $max_price = isset($range['max_price']) && is_numeric($range['max_price']) ? $range['max_price'] : -1;
            $price_indicator = isset($range['price_indicator']) ? intval($range['price_indicator']) : 1;
            $label = isset($range['label']) ? $range['label'] : '';

            if ($price >= $min_price && ($max_price == -1 || $price <= $max_price)) {
                return [
                    'min_price' => $min_price,
                    'max_price' => $max_price,
                    'label' => $label,
                    'price_indicator' => $price_indicator,
                    'price_indicator_html' => str_repeat('$', $price_indicator)
                ];
            }
        }

        return null;
    }

    private function getPriceRangeQuery($min_val, $max_val) {
        $price_ranges = Helpers::getPriceRanges();
        $selected_range = null;

        foreach ($price_ranges as $range) {
            if ($range['min_price'] == $min_val && $range['max_price'] == $max_val) {
                $selected_range = $range;
                break;
            }
        }

        if (!$selected_range) {
            return null;
        }

        if ($selected_range['max_price'] == -1) {
            // Handle "above X" price range
            return [
                'key' => 'price',
                'value' => $selected_range['min_price'],
                'compare' => '>=',
                'type' => 'NUMERIC'
            ];
        }

        return [
            'key' => 'price',
            'value' => [$selected_range['min_price'], $selected_range['max_price']],
            'compare' => 'BETWEEN',
            'type' => 'NUMERIC'
        ];
    }

}
