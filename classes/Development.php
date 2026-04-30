<?php

namespace RealAdvisor\Oxygen\RealEstate\Classes;
use RealAdvisor\Oxygen\RealEstate\Helpers;

use WP_Query;

class Development extends ListingDevelopmentBase
{
    protected $total_lots_count;
    protected $lots;
    protected $available_lots;
    protected $available_lots_count;
    protected $price_min;
    protected $price_max;
    protected $rooms_min;
    protected $rooms_max;
    protected $delivery_date;
    protected $year;
    protected $mapping_image;
    protected $short_description;

    public function __construct($post_id)
    {
        parent::__construct($post_id);
    }

    public function getTotalLotsCount()
    {
        if (!isset($this->total_lots_count)) {
            $this->total_lots_count = get_field('total_lots', $this->post_id);
        }

        return $this->total_lots_count;
    }

    public function getLots()
    {
        if (!isset($this->lots)) {
            $args = [
                'post_type' => 'listing',
                'posts_per_page' => 500,
                'meta_query' => [
                    [
                        'key' => 'ra_development_id',
                        'value' => $this->getRADevelopmentID(),
                    ]
                ],
            ];

            $this->lots = new WP_Query($args);
        }

        return $this->lots;
    }

    public function getAvailableLots()
    {
        if (!isset($this->available_lots)) {
            $args = [
                'post_type' => 'listing',
                'posts_per_page' => 500,
                'meta_query' => [
                    [
                        'key' => 'ra_development_id',
                        'value' => $this->getRADevelopmentID(),
                    ]
                ],
                'tax_query' => [
                    [
                        'taxonomy' => 'listing_status',
                        'terms' => 'available',
                        'field' => 'slug',
                    ]
                ]
            ];

            $this->available_lots = new WP_Query($args);
        }

        return $this->available_lots;
    }

    public function getAvailableLotsCount()
    {
        if (!isset($this->available_lots_count)) {
            $this->available_lots_count = $this->getAvailableLots()->found_posts;
        }

        return $this->available_lots_count;
    }

    public function getRoomsMin()
    {
        if (!isset($this->rooms_min)) {
            $this->rooms_min = get_field('rooms_min', $this->post_id);
        }

        return $this->rooms_min;
    }

    public function getRoomsMax()
    {
        if (!isset($this->rooms_max)) {
            $this->rooms_max = get_field('rooms_max', $this->post_id);
        }

        return $this->rooms_max;
    }

    public function getDeliveryDate()
    {
        if (!isset($this->delivery_date)) {
            $this->delivery_date = get_field('delivery_date', $this->post_id);
        }

        return $this->delivery_date;
    }

    public function getYear()
    {
        if (!isset($this->year)) {
            $this->year = get_field('year', $this->post_id);
        }

        return $this->year;
    }

    public function getMappingImage()
    {
        if (!isset($this->mapping_image)) {
          if(!empty(get_field('mapping_image_cdn', $this->post_id))) {
            $mapping_image_cdn = get_field('mapping_image_cdn', $this->post_id);
            $mapping_image_size = getimagesize($mapping_image_cdn);
            return [
              'src' => $mapping_image_cdn,
              'height' => $mapping_image_size[0],
              'width' => $mapping_image_size[1]
            ];
          } else if(!empty(get_field('mapping_image', $this->post_id))) {
            $mapping_image = get_field('mapping_image', $this->post_id);
            return [
              'src' => $mapping_image['sizes']['hero-medium'],
              'height' => $mapping_image['sizes']['hero-medium-height'],
              'width' => $mapping_image['sizes']['hero-medium-width']
            ];
          }
        }

        return null;
    }

    public function getShortDescription()
    {
        if (!isset($this->short_description)) {
            $this->short_description = get_field('lots_details', $this->post_id);
        }

        return $this->short_description;
    }

    public function fromPrice($show_suffix = true, $on_request_text = '')
    {
        $price_min = get_field('price_min', $this->post_id);
        if (!$price_min || !is_numeric($price_min)) {
            return '';
        }
        
        return Helpers::format_price($price_min, true, false, $show_suffix, $this->getCurrency(), $on_request_text);
    }

    public function getPrice($show_currency_symbol = true, $abbreviate = false, $show_raw_value = false, $show_suffix = false, $on_request_text = '')
    {
        // For developments, we don't have individual prices, only from_price
        return $this->fromPrice($show_suffix, $on_request_text);
    }

    public function getStatusTranslation()
    {
        $status = $this->getStatus();
        if ($status == 'available') {
            return '';
        }
        if ($status == 'delivered') {
            $development_lots = get_field('development_lots', $this->post_id);
            $has_no_lots = empty($development_lots) || !is_array($development_lots) || count($development_lots) === 0;
            $all_lots_sold = false;
            if (!$has_no_lots) {
                $all_lots_sold = true;
                foreach ($development_lots as $lot) {
                    if (empty($lot['status']) || strtolower($lot['status']) !== 'sold') {
                        $all_lots_sold = false;
                        break;
                    }
                }
            }
            if ($has_no_lots || $all_lots_sold) {
                return __('Sold', 'brokersites-oxygen');
            } else {
                return __('Delivered', 'brokersites-oxygen');
            }
        }
        if ($status == 'sold') {
            return __('Sold', 'brokersites-oxygen');
        }
        if ($status == 'reserved') {
            return __('Reserved', 'brokersites-oxygen');
        }
        return '';
    }

    public function getFeatures($fields)
    {
        if (!is_array($fields)) {
            return [];
        }

        $features = [];

        foreach ($fields as $field) {
            $feature = get_field($field, $this->post_id);

            if (!empty($feature)) {
                if ($field == 'property_type') {
                    $feature = Helpers::get_term_label($feature, 'property_type');
                }

                if ($field == 'living_surface') {
                    $feature .= 'm<sup>2</sup>';
                }

                if ($field == 'rooms') {
                    $feature .= ' ' . __('Rooms', 'brokersites-oxygen');
                }

                $features[$field] = $feature;
            }
        }

        return $features;
    }

    public function getPropertySubType($show_raw_value = false)
    {
        // Get child terms of the property_type taxonomy for this post
        $property_type_terms = wp_get_post_terms($this->post_id, 'property_type', [
            'parent' => 0, // Get only parent terms first
            'fields' => 'ids'
        ]);
        
        if (!empty($property_type_terms)) {
            $parent_id = $property_type_terms[0];
            // Get child terms of the parent property type
            $child_terms = wp_get_post_terms($this->post_id, 'property_type', [
                'parent' => $parent_id,
                'fields' => 'all'
            ]);
            
            if (!empty($child_terms)) {
                $property_sub_type = $child_terms[0]; // Get the first child term
            } else {
                $property_sub_type = null;
            }
        } else {
            $property_sub_type = null;
        }

        if (!is_object($property_sub_type)) {
            return null;
        }

        if ($show_raw_value) {
            return $property_sub_type->slug;
        }

        return $property_sub_type->name;
    }

    public function getPropertyType($show_raw_value = false)
    {
        $property_type = get_field('property_type', $this->post_id);

        if (!is_object($property_type)) {
            return null;
        }

        // Check if there's a sub_type and if it's "Residential building"
        $sub_type = $this->getPropertySubType(true);
        if ($sub_type === 'residential-building' || $sub_type === 'residential_building') {
            // Map "Residential building" sub_type to "Building" or "Immeuble" in French
            if ($show_raw_value) {
                return 'building';
            }
            return __('Building', 'brokersites-oxygen');
        }

        // Default behavior - return main property type
        if ($show_raw_value) {
            return $property_type->slug;
        }

        switch ($property_type->slug) {
            case 'apartment':
                return __('Apartment', 'brokersites-oxygen');
            case 'house':
                return __('House', 'brokersites-oxygen');
            case 'commercial':
                return __('Commercial', 'brokersites-oxygen');
            case 'plot':
                return __('Plot', 'brokersites-oxygen');
            case 'parking':
                return __('Parking', 'brokersites-oxygen');
        }

        return null;
    }

    public function getListingType()
    {
        // Developments are typically for sale, not rent
        return 'buy';
    }
}
