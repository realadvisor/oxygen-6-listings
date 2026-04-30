<?php
namespace RealAdvisor\Oxygen\RealEstate\Classes;

use RealAdvisor\Oxygen\RealEstate\Helpers;
use RealAdvisor\Oxygen\RealEstate\Classes\Development;
use WP_Query;

class Results
{
    private $listings_search;
    private $options;
    private $listing;
    private $data;
    private $search_params;

    public function __construct($options = [], $search_params = [])
    {
        $this->options = $options;

        // Override listing status based on oxygen element setting
        if (!empty($options['oxy_listings_query']) && $options['oxy_listings_query'] !== 'default') {
            // Remove any existing listing_status from search params
            if (isset($search_params['listing_status'])) {
                unset($search_params['listing_status']);
            }

            // Set the new listing status based on the oxygen option
            switch ($options['oxy_listings_query']) {
                case 'all':
                    $search_params['listing_status'] = 'available,sold,reserved';
                    break;
                case 'available':
                    $search_params['listing_status'] = 'available';
                    break;
                case 'sold':
                    $search_params['listing_status'] = 'sold';
                    break;
            }
        }

        $this->search_params = $search_params;
        $params = array_merge($_GET, $this->search_params);
        $params['listing_type'] = 'buy';
        $this->listings_search = new ListingsSearch($params);

        // Initialize listing only if we have a specific post ID
        if (in_the_loop()) {
            global $post;
            $post_id = $post->ID;  // Get the ID of the post in the current loop
        } else {
            $post_id = get_the_ID();  // Fallback to global post ID
        }
        $this->listing = new Listing($post_id);
    }

    public function getListingData($post_id)
    {
        // Determine if this is a development (by post type)
        $post_type = get_post_type($post_id);
        $is_development = ($post_type === 'development');
        if ($is_development) {
            $listing = new Development($post_id);
            $status = $listing->getStatus();
            $development_lots = get_field('development_lots', $post_id);
            $is_delivered = (strtolower($status) === 'delivered');
            $has_no_lots = (empty($development_lots) || !is_array($development_lots) || count($development_lots) === 0);
            $show_sold_instead_of_price = $is_delivered || $has_no_lots;
        } else {
            $listing = new Listing($post_id);
            $show_sold_instead_of_price = false;
        }
        return [
            'title' => $listing->getTitle() ?? '',
            'permalink' => $listing->getPermalink() ?? '',
            'thumbnail' => $listing->getThumbnail('listing-thumb') ?? '',
            'thumbnail_featured' => $listing->getThumbnail('hero-medium') ?? '',
            'price' => $this->price($listing),
            'from_price' => $listing->fromPrice($this->showPriceSuffix(), $this->getOnRequestText()) ?? '',
            'price_range' => $listing->getPriceRange() ?? '',
            'listing_type' => $listing->getListingType() ?? '',
            'status' => $listing->getStatus() ?? '',
            'features' => $listing->getFeatures($this->showFeatures()) ?? '',
            'locality' => $listing->getFormattedLocality($this->getLocalityTerms()) ?? '',
            'property_type' => $listing->getPropertyType() ?? '',
            'show_location' => $this->showLocation(),
            'status_translation' => $listing->getStatusTranslation() ?? '',
            'excerpt' => $listing->getExcerpt() ?? '',
            'show_sold_instead_of_price' => $show_sold_instead_of_price,
            'development_lots' => $is_development ? $development_lots : null,
        ];
    }

    public function getData()
    {
        return [
            'results' => $this->listings_search->results() ?? '',
            'pagination' => $this->listings_search->pagination() ?? '',
            'search_taxonomy_options' => $this->searchTaxonomyOptions(),
            'show_map' => $this->showMap(),
            'order_by' => $this->orderBy() ?: '',
            'order_by_choices' => $this->orderByObjectChoices(),
            'remaining_choices' => $this->remainingChoices(),
            'first_choice' => $this->firstChoice(),
            'listing_status_object' => $this->listingStatusObject(),
            'status_filter_val' => $this->statusFilterResults(),
            'show_filters' => $this->showFilters(),
            'disable_map' => $this->disableMap(),
            'grid_col' => $this->gridCol(),
            'max_width' => $this->maxWidth(),
            'grid_alignment' => $this->gridAlignment(),
            'show_total_text' => $this->showTotalText(),
            'map_alignment' => $this->mapAlignment(),
        ];
    }

    public function checkParamIsApplied($taxonomy, $term)
    {
      $search_param_taxonomy = $this->search_params[$taxonomy] ?? null;

      if (!empty($search_param_taxonomy)) {
          if (
              (is_array($search_param_taxonomy) && in_array($term, $search_param_taxonomy))
              || $search_param_taxonomy == $term
          ) {
              return true;
          }
      }

      return false;
    }

    public function statusFilterResults()
    {
        $status = [];
        $status_param = $_GET['listing_status'] ?? null;

        if ($status_param) {
            $status_param_array = explode(',', $status_param);
            $possible_statuses = ['available', 'sold', 'reserved'];
            foreach ($possible_statuses as $possible_status) {
                if (in_array($possible_status, $status_param_array)) {
                    $status[] = $possible_status;
                }
            }
        } else {
            $status[] = 'available';
            if (!empty(get_field('show_sold_listings', 'options'))) {
                $status[] = 'sold';
            }
            if (!empty(get_field('show_reserved_listings', 'options'))) {
                $status[] = 'reserved';
            }
        }
        return $status;
    }

    public function searchTaxonomyOptions()
    {
        $search_terms = [];
        $search_taxonomies = ['locality', 'property_type', 'no_of_rooms'];

        foreach ($search_taxonomies as $taxonomy) {
            $param_config = Helpers::SEARCH_PARAMS[$taxonomy];
            $search_terms[$taxonomy] = array_map(function ($term) use ($taxonomy) {
                $label = $taxonomy == 'no_of_rooms' ? $term->name : Helpers::get_term_label($term, $taxonomy);
                return [
                    'id' => "{$taxonomy}_{$term->slug}",
                    'name' => $taxonomy,
                    'value' => $term->slug,
                    'label' => $label,
                    'selected_filter_label' => Helpers::get_term_label($term, $taxonomy),
                    'checked' => $this->checkParamIsApplied($taxonomy, $term->slug),
                ];
            }, get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'parent' => 0]) ?? []);

            // Inject virtual "Building" option for property_type to map residential-building subtype
            // Only add it if building properties actually exist
            if ($taxonomy === 'property_type') {
                $has_building_term = array_reduce($search_terms[$taxonomy], function($carry, $item) {
                    return $carry || ($item['value'] === 'building');
                }, false);
                if (!$has_building_term && Helpers::hasBuildingProperties()) {
                    $search_terms[$taxonomy][] = [
                        'id' => 'property_type_building',
                        'name' => 'property_type',
                        'value' => 'building',
                        'label' => __('Building', 'brokersites-oxygen'),
                        'selected_filter_label' => __('Building', 'brokersites-oxygen'),
                        'checked' => $this->checkParamIsApplied('property_type', 'building'),
                    ];
                }
            }

            if (!empty($param_config['include_any_option'])) {
                array_unshift($search_terms[$taxonomy], [
                    'id' => "{$taxonomy}_any",
                    'name' => $taxonomy,
                    'value' => 'any',
                    'label' => __('Any', 'brokersites-oxygen'),
                    'selected_filter_label' => __('Any', 'brokersites-oxygen'),
                    'checked' => $this->checkParamIsApplied($taxonomy, 'any'),
                ]);
            }
        }

        return $search_terms;
    }

    public function showMap()
    {
        $oxy_show_map = $this->options['oxy_show_map'] ?? true;
        if ($oxy_show_map === 'false') {
            return false;
        }
        if (isset($_GET['show_map'])) {
            return filter_var($_GET['show_map'], FILTER_VALIDATE_BOOLEAN);
        }
        return true;
    }

    public function listingStatusObject()
    {
        $args = ['post_type' => 'listing', 'posts_per_page' => 1, 'fields' => 'ids'];
        $query = new WP_Query($args);

        if ($query->have_posts()) {
            $query->the_post();
            $post_id = get_the_ID();

            $show_sold_listings = get_field('show_sold_listings', 'option');
            $show_reserved_listings = get_field('show_reserved_listings', 'option');
            $status_field = get_field_object('status', $post_id);

            if (empty($show_sold_listings) && !empty($status_field['choices']['sold'])) {
                unset($status_field['choices']['sold']);
            }
            if (empty($show_reserved_listings) && !empty($status_field['choices']['reserved'])) {
                unset($status_field['choices']['reserved']);
            }

            wp_reset_postdata();
            return $status_field;
        }

        return null;
    }

   public function orderBy()
    {
        if (isset($_GET['order_by'])) {
            return sanitize_key($_GET['order_by']);
        }
        return get_field('listings_order', 'option') ?: 'latest';
    }

    public function orderByObject()
    {
        return get_field_object('listings_order', 'option') ?: false;
    }

    public function orderByObjectChoices()
    {
        $choices = get_field('listings_order', 'option');
        $default_choices = [
            'nearest' => __('Nearest', 'brokersites-oxygen'),
            'highest_price' => __('Highest Price', 'brokersites-oxygen'),
            'lowest_price' => __('Lowest Price', 'brokersites-oxygen'),
            'latest' => __('Latest', 'brokersites-oxygen'),
            'random' => __('Random', 'brokersites-oxygen')
        ];

        // If choices is not an array or is empty, return default choices
        if (!is_array($choices) || empty($choices)) {
            return $default_choices;
        }

        // If choices is an array, merge with 'highest_price' as first option
        return array_merge(['highest_price' => __('Highest Price', 'brokersites-oxygen')], $choices);
    }

    public function firstChoice()
    {
        $order_by = $this->orderBy();
        $choices = $this->orderByObjectChoices();
        return [$order_by => $choices[$order_by]];
    }

    public function remainingChoices()
    {
        return array_diff_key($this->orderByObjectChoices(), $this->firstChoice());
    }

    public function showFilters()
    {
        return $this->options['oxy_show_filters'] ?? true;
    }

    public function disableMap()
    {
        $oxy_disable_map = $this->options['oxy_disable_map'] ?? false;
        return $oxy_disable_map === 'true' || !$this->showMap();
    }

    public function gridCol()
    {
        $oxy_grid_col = $this->options['oxy_grid_col'] ?? 'none';
        return $this->disableMap() ? $oxy_grid_col : 'none';
    }

    public function maxWidth()
    {
        $oxy_max_width = $this->options['oxy_max_width'] ?? '100%';
        return $this->disableMap() ? $oxy_max_width : '100%';
    }

    public function gridAlignment()
    {
        $oxy_grid_alignment = $this->options['oxy_grid_alignment'] ?? 'left';
        return $this->disableMap() ? $oxy_grid_alignment : 'left';
    }

    public function showTotalText()
    {
        return $this->options['oxy_show_total_text'] ?? true;
    }

    public function mapAlignment()
    {
        $oxy_map_alignment = $this->options['oxy_map_alignment'] ?? 'right';
        return $this->disableMap() ? 'right' : $oxy_map_alignment;
    }

    public function price($listing)
    {
        $oxy_show_price = $this->options['oxy_show_price'] ?? true;
        if ($oxy_show_price === 'false') {
            return '';
        }
        
        // Check if this is a development (developments don't have getPrice method)
        if ($listing instanceof Development) {
            // For developments, we don't show individual prices, only from_price
            return '';
        }
        
        if (!empty(get_field('hide_sold_listings_price', 'option')) && $listing->getStatus() == 'sold') {
            return '';
        }

        $currency = method_exists($listing, 'getCurrency') ? $listing->getCurrency() : 'CHF';
        $show_suffix = $this->showPriceSuffix();

        $combine_rent_extra = isset($this->options['oxy_combine_rent_extra'])
            ? filter_var($this->options['oxy_combine_rent_extra'], FILTER_VALIDATE_BOOLEAN)
            : false;

        $on_request_text = $this->getOnRequestText();

        if ($combine_rent_extra && method_exists($listing, 'getListingType') && $listing->getListingType() === 'rent') {
            $rent_net = $listing->getRentNet(true, false, true);
            $rent_extra = $listing->getRentExtra(true, false, true);

            $rent_net_value = is_numeric($rent_net) ? (float) $rent_net : null;
            $rent_extra_value = is_numeric($rent_extra) ? (float) $rent_extra : null;

            if ($rent_net_value !== null || $rent_extra_value !== null) {
                $combined_rent = ($rent_net_value ?? 0) + ($rent_extra_value ?? 0);
                return Helpers::format_price($combined_rent, true, false, $show_suffix, $currency, $on_request_text);
            }
        }

        return $listing->getPrice(true, false, false, $show_suffix, $on_request_text);
    }

    public function showPriceSuffix()
    {
        return isset($this->options['oxy_show_price_suffix'])
            ? filter_var($this->options['oxy_show_price_suffix'], FILTER_VALIDATE_BOOLEAN)
            : true;
    }

    public function getOnRequestText()
    {
        return Helpers::get_on_request_text($this->options);
    }

    public function showFeatures()
    {
        $features = ['living_surface', 'rooms'];
        $oxy_show_rooms = $this->options['oxy_show_rooms'] ?? true;
        $oxy_show_floor_area = $this->options['oxy_show_floor_area'] ?? true;

        if ($oxy_show_rooms === 'false') {
            $features = array_diff($features, ['rooms']);
        }
        if ($oxy_show_floor_area === 'false') {
            $features = array_diff($features, ['living_surface']);
        }
        return $features;
    }

    public function showLocation()
    {
        return $this->options['oxy_show_location'] ?? true;
    }

    private function getLocalityTerms()
    {
        $address_type = $this->options['oxy_address_type'] ?? 'default';
        $separator = $this->options['oxy_locality_separator'] ?? 'space';

        $terms = $address_type === 'postcode_locality'
            ? ['postcode', 'locality']
            : ['locality', 'state'];

        $terms['locality_separator'] = $separator;

        return $terms;
    }

    public function getPriceRangeOptions() {
        $price_ranges = Helpers::ra_get_price_ranges();
        $options = [];

        foreach ($price_ranges as $range) {
            $value = $range['min_price'] . ',' . $range['max_price'];
            $options[$value] = $range['label'];
        }

        return $options;
    }
}
