<?php
namespace RealAdvisor\Oxygen\RealEstate\Classes;
use RealAdvisor\Oxygen\RealEstate\Helpers;

class Listing extends ListingDevelopmentBase
{
    protected $development;
    protected $price;
    protected $rent_net;
    protected $rent_extra;
    protected $from_price;
    protected $listing_type;
    protected $lot_reference;
    protected $property_type;
    protected $property_sub_type;
    protected $rooms;
    protected $bedrooms;
    protected $elevators;
    protected $floors;
    protected $floor;
    protected $bathrooms;
    protected $toilets;
    protected $parking_spaces;
    protected $indoor_parking_spaces;
    protected $outdoor_parking_spaces;
    protected $living_surface;
    protected $usable_surface;
    protected $land_surface;
    protected $garden_surface;
    protected $balcony_surface;
    protected $terrace_surface;
    protected $basement_surface;
    protected $gross_floor_surface;
    protected $weighted_floor_surface;
    protected $construction_year;
    protected $renovation_year;
    protected $svg_path;
    protected $order_number;
    protected $status;
    protected $ra_lot_id;
    protected $ra_property_id;

    public function __construct($post_id)
    {
        parent::__construct($post_id);
    }

    public function getDevelopment()
    {
        if (empty($this->getRADevelopmentID())) {
            return null;
        }

        $development = get_posts([
            'post_type' => 'development',
            'posts_per_page' => 1,
            'meta_query' => [
                [
                    'key' => 'ra_development_id',
                    'value' => $this->getRADevelopmentID(),
                ]
            ],
            'no_found_rows' => true
        ]);

        if (empty($development)) {
            $this->development = null;
        } else {
            $this->development = $development[0];
        }

        return $this->development;
    }

    public function getListingType()
    {
        if (!isset($this->listing_type)) {
            $this->listing_type = get_field('listing_type', $this->post_id);
        }

        if(!empty($this->listing_type) && is_object($this->listing_type)) {
            return $this->listing_type->slug;
        } else {
            return null;
        }
    }

    public function getLotReference()
    {
        if (!isset($this->lot_reference)) {
            $this->lot_reference = get_field('lot_reference', $this->post_id);
        }

        return $this->lot_reference;
    }

    public function getPropertySubType($show_raw_value = false)
    {
        if (!isset($this->property_sub_type)) {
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
                    $this->property_sub_type = $child_terms[0]; // Get the first child term
                } else {
                    $this->property_sub_type = null;
                }
            } else {
                $this->property_sub_type = null;
            }
        }

        if (!is_object($this->property_sub_type)) {
            return null;
        }

        if ($show_raw_value) {
            return $this->property_sub_type->slug;
        }

        return $this->property_sub_type->name;
    }

    public function getPropertyType($show_raw_value = false)
    {
        if (!isset($this->property_type)) {
            $this->property_type = get_field('property_type', $this->post_id);
        }

        if (!is_object($this->property_type)) {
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
            return $this->property_type->slug;
        }

        switch ($this->property_type->slug) {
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

    public function getRooms()
    {
        if (!isset($this->rooms)) {
            $this->rooms = get_field('rooms', $this->post_id);
        }

        return $this->rooms;
    }

    public function getBedrooms()
    {
        if (!isset($this->bedrooms)) {
            $this->bedrooms = get_field('bedrooms', $this->post_id);
        }

        return $this->bedrooms;
    }

    public function getElevators()
    {
        if (!isset($this->elevators)) {
            $this->elevators = get_field('elevators', $this->post_id);
        }

        return $this->elevators;
    }

    public function getFloors()
    {
        if (!isset($this->floors)) {
            $this->floors = get_field('floors', $this->post_id);
        }

        return $this->floors;
    }

    public function getFloor()
    {
        if (!isset($this->floor)) {
            $this->floor = get_field('floor', $this->post_id);
        }

        return $this->floor;
    }

    public function getBathrooms()
    {
        if (!isset($this->bathrooms)) {
            $this->bathrooms = get_field('bathrooms', $this->post_id);
        }

        return $this->bathrooms;
    }

    public function getToilets()
    {
        if (!isset($this->toilets)) {
            $this->toilets = get_field('toilets', $this->post_id);
        }

        return $this->toilets;
    }

    public function getParkingSpaces()
    {
        if (!isset($this->parking_spaces)) {
            $this->parking_spaces = get_field('parking_spaces', $this->post_id);
        }

        return $this->parking_spaces;
    }

    public function getIndoorParkingSpaces()
    {
        if (!isset($this->indoor_parking_spaces)) {
            $this->indoor_parking_spaces = get_field('indoor_parking_spaces', $this->post_id);
        }

        return $this->indoor_parking_spaces;
    }

    public function getOutdoorParkingSpaces()
    {
        if (!isset($this->outdoor_parking_spaces)) {
            $this->outdoor_parking_spaces = get_field('outdoor_parking_spaces', $this->post_id);
        }

        return $this->outdoor_parking_spaces;
    }

    public function getLivingSurface()
    {
        if (!isset($this->living_surface)) {
            $this->living_surface = get_field('living_surface', $this->post_id);
        }

        return $this->living_surface;
    }

    public function getUsableSurface()
    {
        if (!isset($this->usable_surface)) {
            $this->usable_surface = get_field('usable_surface', $this->post_id);
        }

        return $this->usable_surface;
    }

    public function getLandSurface()
    {
        if (!isset($this->land_surface)) {
            $this->land_surface = get_field('land_surface', $this->post_id);
        }

        return $this->land_surface;
    }

    public function getGardenSurface()
    {
        if (!isset($this->garden_surface)) {
            $this->garden_surface = get_field('garden_surface', $this->post_id);
        }

        return $this->garden_surface;
    }

    public function getBalconySurface()
    {
        if (!isset($this->balcony_surface)) {
            $this->balcony_surface = get_field('balcony_surface', $this->post_id);
        }

        return $this->balcony_surface;
    }

    public function getTerraceSurface()
    {
        if (!isset($this->terrace_surface)) {
            $this->terrace_surface = get_field('terrace_surface', $this->post_id);
        }

        return $this->terrace_surface;
    }

    public function getBasementSurface()
    {
        if (!isset($this->basement_surface)) {
            $this->basement_surface = get_field('basement_surface', $this->post_id);
        }

        return $this->basement_surface;
    }

    public function getGrossFloorSurface()
    {
        if (!isset($this->gross_floor_surface)) {
            $this->gross_floor_surface = get_field('gross_floor_surface', $this->post_id);
        }

        return $this->gross_floor_surface;
    }

    public function getWeightedFloorSurface()
    {
        if (!isset($this->weighted_floor_surface)) {
            $this->weighted_floor_surface = get_field('weighted_floor_surface', $this->post_id);
        }

        return $this->weighted_floor_surface;
    }

    public function getConstructionYear()
    {
        if (!isset($this->construction_year)) {
            $this->construction_year = get_field('construction_year', $this->post_id);
        }

        return $this->construction_year;
    }

    public function getRenovationYear()
    {
        if (!isset($this->renovation_year)) {
            $this->renovation_year = get_field('renovation_year', $this->post_id);
        }

        return $this->renovation_year;
    }

    public function getSVGPath()
    {
        if (!isset($this->svg_path)) {
            $this->svg_path = get_field('svg_path', $this->post_id);
        }

        return $this->svg_path;
    }

    public function getOrderNumber()
    {
        if (!isset($this->order_number)) {
            $this->order_number = get_field('order_number', $this->post_id);
        }

        return $this->order_number;
    }

    public function getRALotID()
    {
        if (!isset($this->ra_lot_id)) {
            $this->ra_lot_id = get_field('ra_lot_id', $this->post_id);
        }

        return $this->ra_lot_id;
    }

    public function getRAPropertyID()
    {
        if (!isset($this->ra_property_id)) {
            $this->ra_property_id = get_field('ra_property_id', $this->post_id);
        }

        return $this->ra_property_id;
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

    public function getStatus()
    {
        if (!isset($this->status)) {
            $this->status = get_field('status', $this->post_id);
        }

        return $this->status;
    }

    public function getStatusTranslation()
    {
        $status = $this->getStatus();
        if ($status == 'available') {
            return '';
        }
        if ($status == 'sold') {
            if ($this->getListingType() == 'buy') {
                return __('Sold', 'brokersites-oxygen');
            } else {
                return __('Rented', 'brokersites-oxygen');
            }
        }
        if ($status == 'reserved') {
            return __('Reserved', 'brokersites-oxygen');
        }
        return '';
    }

    public function getPrice($show_currency_symbol = true, $abbreviate = false, $show_raw_value = false, $show_suffix = false, $on_request_text = '')
    {
        $status = '';
        if( !empty( get_field('status', get_the_id()) ) ) {
            $status = get_field('status', get_the_id());
        }

        // Hide sold/reserved price if hide option is selected.
        if( ($status == 'sold' && !empty(get_field('hide_sold_listings_price', 'option'))) || ($status == 'reserved' && !empty(get_field('hide_reserved_listings_price', 'option')))) {
            return;
        }

        if (!isset($this->price)) {
            $this->price = get_field('price', $this->post_id);
        }

        if ($show_raw_value) {
            return $this->price;
        }

        return Helpers::format_price($this->price, $show_currency_symbol, $abbreviate, $show_suffix, $this->getCurrency(), $on_request_text);
    }

    public function fromPrice($show_suffix = true, $on_request_text = '')
    {
        // Get the repeater field 'development_lots' for this post
        $development_lots = get_field('development_lots', $this->post_id);

        // Initialize the lowest price variable
        $lowest_price = null;

        if ($development_lots && is_array($development_lots)) {
            foreach ($development_lots as $lot) {
                // Check if 'price' subfield exists and is not empty
                if (!empty($lot['price'])) {
                    $lot_price = $lot['price'];

                    // Compare and set the lowest price
                    if (!empty($lot_price) && $lot['status'] == 'available' && ( $lowest_price === null || $lot_price < $lowest_price )) {
                        $lowest_price = $lot_price;
                    }
                }
            }
        }

        // Return 'On request' if no valid price is found
        if (empty($lowest_price)) {
            return !empty($on_request_text) ? $on_request_text : __('On request', 'brokersites-oxygen');
        }

        // Format the price and return the formatted string
        $formatted_price = Helpers::format_price($lowest_price, true, false, $show_suffix, $this->getCurrency(), $on_request_text);
        return sprintf(__('From %s', 'brokersites-oxygen'), $formatted_price);
    }

    public function getRentExtra($show_currency_symbol = true, $abbreviate = false, $show_raw_value = false)
    {
        if (!isset($this->rent_extra)) {
            $this->rent_extra = get_field('rent_extra', $this->post_id);
        }

        if ($show_raw_value) {
            return $this->rent_extra;
        }

        return Helpers::format_price($this->rent_extra, $show_currency_symbol, false, false, $this->getCurrency());
    }

    public function getRentNet($show_currency_symbol = true, $abbreviate = false, $show_raw_value = false)
    {
        if (!isset($this->rent_net)) {
            $this->rent_net = get_field('rent_net', $this->post_id);
        }

        if ($show_raw_value) {
            return $this->rent_net;
        }

        return Helpers::format_price($this->rent_net, $show_currency_symbol, false, false, $this->getCurrency());
    }

    public function getPricePerM2($show_currency_symbol = true, $abbreviate = false, $show_raw_value = false)
    {
        if (empty($this->getLivingSurface()) || empty($this->getPrice(null, null, true))) {
            return null;
        }

        $price_per_m2 = round($this->price / $this->living_surface);

        if ($show_raw_value) {
            return $price_per_m2;
        }

        return Helpers::format_price($price_per_m2, $show_currency_symbol, false, false, $this->getCurrency());
    }

}
