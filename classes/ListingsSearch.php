<?php
namespace RealAdvisor\Oxygen\RealEstate\Classes;

use RealAdvisor\Oxygen\RealEstate\Helpers;
use WP_Query;

class ListingsSearch
{
    private $params;
    private $load_all;
    private $paged = 1;
    private $query;
    private $order_by;
    private $listing_status;
    private $posts_per_page;
    private $search_params = [];
    private $viewport_ne_lat;
    private $viewport_ne_lng;
    private $viewport_sw_lat;
    private $viewport_sw_lng;
    private $seed;
    private $listing_type;
    private $broker_id;
    private $allowed_listing_statues = ['available'];

    public function __construct($params = [], $load_all = false)
    {
        $this->load_all = $load_all;
        $this->params = $params;

        // Ensure spatial indexes exist
        $this->ensureSpatialIndexes();

        // Set default values
        $this->setDefaultParams();

        if (isset($this->params['paged']) && is_numeric($this->params['paged'])) {
            $this->paged = sanitize_key($this->params['paged']);
        } elseif (get_query_var('paged')) {
            $this->paged = get_query_var('paged');
        }

        if (isset($this->params['seed'])) {
            $this->seed = sanitize_key($this->params['seed']);
        } else {
            $this->seed = rand();
        }

        if (isset($this->params['order_by'])) {
            $this->order_by = sanitize_key($this->params['order_by']);
        } else if (!empty(get_field('listings_order', 'option'))) {
            $this->order_by = get_field('listings_order', 'option');
        }

        if (isset($this->params['posts_per_page'])) {
            $this->posts_per_page = sanitize_key($this->params['posts_per_page']);
        }

        if (isset($this->params['listing_type'])) {
            $listing_type = sanitize_text_field($this->params['listing_type']);
            // Convert comma-separated string to array for tax query
            if (strpos($listing_type, ',') !== false) {
                $this->listing_type = array_map('trim', explode(',', $listing_type));
            } else {
                $this->listing_type = $listing_type;
            }
        }

        if (isset($this->params['broker_id'])) {
          $this->broker_id = sanitize_text_field($this->params['broker_id']);
        }

        $show_sold_listings = get_field('show_sold_listings', 'option');
        $show_reserved_listings = get_field('show_reserved_listings', 'option');

        if ($show_sold_listings) {
          $this->allowed_listing_statues[] = 'sold';
        }
        if ($show_reserved_listings) {
          $this->allowed_listing_statues[] = 'reserved';
        }

        if (isset($this->params['listing_status'])) {
          $listing_statuses = explode(',', urldecode($this->params['listing_status']));

          // Reset statuses
          if(!empty($listing_statuses)) {
            $this->allowed_listing_statues = [];
            // Loop through each status and sanitize it
            foreach ($listing_statuses as $status) {
                $sanitized_status = sanitize_text_field($status);
                $this->allowed_listing_statues[] = $sanitized_status;
            }
          }
        }

        // Add viewport parameters
        if (isset($this->params['viewport_ne_lat']) && isset($this->params['viewport_ne_lng']) &&
            isset($this->params['viewport_sw_lat']) && isset($this->params['viewport_sw_lng'])) {
            $this->viewport_ne_lat = sanitize_text_field($this->params['viewport_ne_lat']);
            $this->viewport_ne_lng = sanitize_text_field($this->params['viewport_ne_lng']);
            $this->viewport_sw_lat = sanitize_text_field($this->params['viewport_sw_lat']);
            $this->viewport_sw_lng = sanitize_text_field($this->params['viewport_sw_lng']);
        }

        foreach (Helpers::SEARCH_PARAMS as $key => $value) {
            $this->searchParamValues($key);
        }

    }

    private function setDefaultParams()
    {
        // Set default listing type if not provided
        if (!isset($this->params['listing_type'])) {
            // Check if this is a rental listing based on content type
            if (isset($this->params['content_type']) && $this->params['content_type'] === 'rent') {
                $this->params['listing_type'] = 'rent';
            } else if (isset($this->params['content_type']) && $this->params['content_type'] === 'both') {
                $this->params['listing_type'] = 'rent, buy';
            } else {
                $this->params['listing_type'] = 'buy'; // default for buy/sell listings
            }
        }

        // Override listing type if content type is set in Oxygen options
        if (isset($this->params['oxy_content_type']) && $this->params['oxy_content_type'] === 'rent') {
            $this->params['listing_type'] = 'rent';
        }

        if (isset($this->params['oxy_content_type']) && $this->params['oxy_content_type'] === 'both') {
            $this->params['listing_type'] = 'rent, buy';
        }

        // Set default order_by if not provided
        if (!isset($this->params['order_by'])) {
            $this->params['order_by'] = get_field('listings_order', 'option') ?: 'latest';
        }

        // Set default posts_per_page if not provided
        if (!isset($this->params['posts_per_page'])) {
            $this->params['posts_per_page'] = 40; // or whatever your default should be
        }

    }

    private function ensureSpatialIndexes()
    {
        global $wpdb;

        // First check if the columns exist
        $lat_col_exists = $wpdb->get_var("
            SELECT COUNT(*)
            FROM information_schema.columns
            WHERE table_schema = DATABASE()
            AND table_name = '{$wpdb->postmeta}'
            AND column_name = 'listing_lat'
        ");

        $lng_col_exists = $wpdb->get_var("
            SELECT COUNT(*)
            FROM information_schema.columns
            WHERE table_schema = DATABASE()
            AND table_name = '{$wpdb->postmeta}'
            AND column_name = 'listing_lng'
        ");

        if (!$lat_col_exists || !$lng_col_exists) {
            try {
                // Create the columns if they don't exist
                if (!$lat_col_exists) {
                    $wpdb->query("
                        ALTER TABLE {$wpdb->postmeta}
                        ADD COLUMN listing_lat DECIMAL(10,6)
                    ");
                }
                if (!$lng_col_exists) {
                    $wpdb->query("
                        ALTER TABLE {$wpdb->postmeta}
                        ADD COLUMN listing_lng DECIMAL(10,6)
                    ");
                }

                // Create indexes for better performance
                $wpdb->query("
                    ALTER TABLE {$wpdb->postmeta}
                    ADD INDEX idx_listing_coords (listing_lat, listing_lng)
                ");

                // Update coordinates from existing meta
                $wpdb->query("
                    UPDATE {$wpdb->postmeta} pm1
                    JOIN (
                        SELECT post_id,
                               MAX(CASE WHEN meta_key = 'latitude' THEN CAST(meta_value AS DECIMAL(10,6)) END) as lat,
                               MAX(CASE WHEN meta_key = 'longitude' THEN CAST(meta_value AS DECIMAL(10,6)) END) as lng
                        FROM {$wpdb->postmeta}
                        WHERE meta_key IN ('latitude', 'longitude')
                        GROUP BY post_id
                    ) pm2 ON pm1.post_id = pm2.post_id
                    SET pm1.listing_lat = pm2.lat,
                        pm1.listing_lng = pm2.lng
                    WHERE pm2.lat IS NOT NULL
                    AND pm2.lng IS NOT NULL
                ");

            } catch (Exception $e) {
                error_log('Error creating coordinate columns: ' . $e->getMessage());
            }
        }

        // Keep coordinates updated
        $wpdb->query("
            UPDATE {$wpdb->postmeta} pm1
            JOIN (
                SELECT post_id,
                       MAX(CASE WHEN meta_key = 'latitude' THEN CAST(meta_value AS DECIMAL(10,6)) END) as lat,
                       MAX(CASE WHEN meta_key = 'longitude' THEN CAST(meta_value AS DECIMAL(10,6)) END) as lng
                FROM {$wpdb->postmeta}
                WHERE meta_key IN ('latitude', 'longitude')
                GROUP BY post_id
            ) pm2 ON pm1.post_id = pm2.post_id
            SET pm1.listing_lat = pm2.lat,
                pm1.listing_lng = pm2.lng
            WHERE pm2.lat IS NOT NULL
            AND pm2.lng IS NOT NULL
            AND (pm1.listing_lat IS NULL OR pm1.listing_lng IS NULL)
        ");
    }

    private function searchParamValues($param)
    {
        $params = Helpers::SEARCH_PARAMS;

        if (!empty(get_field('listings_order', 'option'))) {
            $params['order_by']['default'] = get_field('listings_order', 'option');
        }

        $param_config = $params[$param];

        if ($param_config['type'] == 'meta_range') {
            $min_param = $this->params["min_$param"] ?? null;
            $max_param = $this->params["max_$param"] ?? null;
            $min_val = $param_config['default'][0] ?? null;
            $max_val = $param_config['default'][1] ?? null;

            if (isset($min_param) && is_numeric($min_param)) {
                $min_val = sanitize_key($min_param);
            }

            if (isset($max_param) && is_numeric($max_param)) {
                $max_val = sanitize_key($max_param);
            }

            $this->search_params[$param] = [$min_val, $max_val];
        } elseif (isset($this->params[$param])) {
            if ($param_config['type'] == 'taxonomy') {
                $param_values = explode(',', $this->params[$param]);

                foreach ($param_values as &$value) {
                    $value = sanitize_key($value);
                }

                // Map virtual property_type "building" to the residential building subtype slugs
                if ($param === 'property_type') {
                    $expanded_values = [];
                    foreach ($param_values as $val) {
                        if ($val === 'building') {
                            // Support both dash and underscore variants
                            $expanded_values[] = 'residential-building';
                            $expanded_values[] = 'residential_building';
                        } else {
                            $expanded_values[] = $val;
                        }
                    }
                    $param_values = array_values(array_unique($expanded_values));
                }
            } else {
                $param_values = sanitize_key($this->params[$param]);
            }

            $this->search_params[$param] = $param_values;
        } else {
            $this->search_params[$param] = $param_config['default'] ?? null;
        }
    }

    public function results()
    {
        $tax_query = [
            'relation' => 'AND',
            [
                'taxonomy' => 'listing_type',
                'terms' => $this->listing_type,
                'field' => 'slug',
            ],
            [
                'taxonomy' => 'listing_status',
                'terms' => $this->allowed_listing_statues,
                'field' => 'slug',
            ],
            [
                'taxonomy' => 'ra_feature',
                'terms' => 'published-on-ra',
                'field' => 'slug',
            ]
        ];

        $meta_query = ['relation' => 'AND'];

        $args = [
            'post_type' => 'listing',
            'post_status' => 'publish',
            'paged' => $this->paged,
            'posts_per_page' => $this->load_all ? -1 : ($this->posts_per_page ?? 40),
            'orderby' => 'date',
            'order' => 'DESC'
        ];

        // Handle nearest sorting
        if ($this->order_by === 'nearest' &&
            $this->viewport_ne_lat && $this->viewport_ne_lng &&
            $this->viewport_sw_lat && $this->viewport_sw_lng) {

            // Calculate center point
            $center_lat = ($this->viewport_ne_lat + $this->viewport_sw_lat) / 2;
            $center_lng = ($this->viewport_ne_lng + $this->viewport_sw_lng) / 2;

            // Add joins for the latitude and longitude meta
            add_filter('posts_join', function($join) {
                global $wpdb;
                $join .= " LEFT JOIN {$wpdb->postmeta} lat_meta ON ({$wpdb->posts}.ID = lat_meta.post_id AND lat_meta.meta_key = 'latitude')";
                $join .= " LEFT JOIN {$wpdb->postmeta} lng_meta ON ({$wpdb->posts}.ID = lng_meta.post_id AND lng_meta.meta_key = 'longitude')";
                return $join;
            });

            // Add distance calculation using Haversine formula
            add_filter('posts_fields', function($fields) use ($center_lat, $center_lng) {
                return $fields . ", (
                    6371 * acos(
                        cos(radians({$center_lat})) *
                        cos(radians(CAST(lat_meta.meta_value AS DECIMAL(10,6)))) *
                        cos(radians(CAST(lng_meta.meta_value AS DECIMAL(10,6))) - radians({$center_lng})) +
                        sin(radians({$center_lat})) *
                        sin(radians(CAST(lat_meta.meta_value AS DECIMAL(10,6))))
                    )
                ) as distance";
            });

            // Add where clause to ensure we have coordinates
            add_filter('posts_where', function($where) {
                return $where . " AND lat_meta.meta_value IS NOT NULL AND lng_meta.meta_value IS NOT NULL";
            });

            add_filter('posts_orderby', function($orderby) {
                return "distance ASC";
            });

            // Remove filters after query
            add_action('posts_selection', function() {
                remove_all_filters('posts_join');
                remove_all_filters('posts_fields');
                remove_all_filters('posts_where');
                remove_all_filters('posts_orderby');
            });
        } else {
            switch ($this->order_by) {
                case 'lowest_price':
                    $args['meta_key'] = 'price';
                    $args['orderby'] = 'meta_value_num';
                    $args['order'] = 'ASC';
                    break;
                case 'highest_price':
                    $args['meta_key'] = 'price';
                    $args['orderby'] = 'meta_value_num';
                    $args['order'] = 'DESC';
                    break;
                case 'random':
                    $args['orderby'] = 'RAND('.$this->seed.')';
                    $args['order'] = 'ASC';
                    break;
                case 'availability':
                    $meta_query[] = [
                        'key' => 'status',
                        'value' => ['available', 'reserved', 'sold'],
                        'compare' => 'IN',
                        'type' => 'CHAR'
                    ];
                    $args['meta_key'] = 'status';
                    $args['orderby'] = 'meta_value'; // Needed for join
                    // Add custom orderby filter
                    add_filter('posts_orderby', [$this, 'orderby_availability_then_date']);
                    break;
                case 'sold_then_rented':
                    // Hard segregation: all buy/sold first (most recent), then all rent/rented (most recent)
                    add_filter('posts_join', [$this, 'join_listing_type_taxonomy']);
                    add_filter('posts_orderby', [$this, 'orderby_sold_then_rented']);
                    break;
                default:
                    $args['orderby'] = 'date';
                    $args['order'] = 'DESC';
            }
        }

        $allowed_posts_per_page = [12, 24, 40, 42, 60];
        $posts_per_page = intval($this->posts_per_page);
        $args['posts_per_page'] = in_array($posts_per_page, $allowed_posts_per_page, true) ? $posts_per_page : 40;

        if ($this->broker_id) {
            $meta_query[] = [
                'key' => 'ra_broker_id',
                'value' => $this->broker_id,
                'compare' => 'LIKE',
            ];
        }

        if ($this->load_all) {
            $args['posts_per_page'] = -1;
            $args['no_found_rows'] = true;
        }

        foreach ($this->search_params as $param_name => $param_value) {
            $param_config = Helpers::SEARCH_PARAMS[$param_name];

            // Skip if 'any' is selected or parameter is empty
            // Handle both string and array cases (arrays can contain ['any'])
            if ($param_value == 'any' || 
                $param_value == [] || 
                (is_array($param_value) && count($param_value) === 1 && $param_value[0] === 'any')) {
                continue;
            }

            // Add this special case for no_of_rooms
            if ($param_name === 'no_of_rooms') {
                $meta_query[] = [
                    'key' => 'rooms',
                    'value' => $param_value,
                    'compare' => '>=',
                    'type' => 'NUMERIC'
                ];
                continue;
            }

            if ($param_config['type'] == 'taxonomy') {
                if (!empty($param_config['must_have_all_terms'])) {
                    foreach ($param_value as $value) {
                        $tax_query[] = [
                            'taxonomy' => $param_name,
                            'terms' => $value,
                            'field' => 'slug',
                        ];
                    }
                } else {
                    $tax_query[] = [
                        'taxonomy' => $param_name,
                        'terms' => $param_value,
                        'field' => 'slug',
                    ];
                }

                // Special case: When filtering by "house", exclude properties with residential-building subtype
                // (unless "building" was also selected, which explicitly includes them)
                if ($param_name === 'property_type') {
                    $param_values_to_check = is_array($param_value) ? $param_value : [$param_value];
                    $original_param_value = isset($this->params[$param_name]) ? $this->params[$param_name] : '';
                    $original_values = !empty($original_param_value) ? explode(',', $original_param_value) : [];
                    $original_values = array_map('sanitize_key', $original_values);
                    
                    // Only exclude residential-building if "house" is selected but "building" was not originally selected
                    if (in_array('house', $param_values_to_check) && !in_array('building', $original_values)) {
                        // Exclude residential-building and residential_building child terms
                        $tax_query[] = [
                            'taxonomy' => $param_name,
                            'terms' => ['residential-building', 'residential_building'],
                            'field' => 'slug',
                            'operator' => 'NOT IN',
                        ];
                    }
                }
            } elseif ($param_config['type'] == 'meta') {
                $meta_query[] = [
                    'key' => $param_name,
                    'value' => $param_value,
                ];
            } elseif ($param_config['type'] == 'meta_range') {
                if (!is_array($param_value)) {
                    continue;
                }

                $min_range = $param_config['range'][0];
                $max_range = $param_config['range'][1];
                $min_val = $param_value[0];
                $max_val = $param_value[1];

                if ($min_val > $min_range && $max_val < $max_range && $max_val != -1) {
                    $meta_query[] = [
                        'key' => $param_name,
                        'value'   => [$min_val, $max_val],
                        'compare' => 'BETWEEN',
                        'type' => 'numeric'
                    ];
                } elseif ($min_val > $min_range) {
                    $meta_query[] = [
                        'key' => $param_name,
                        'value'   => $min_val,
                        'compare' => '>=',
                        'type' => 'numeric'
                    ];
                } elseif ($max_val < $max_range && $max_val != -1) {
                    $meta_query[] = [
                        'key' => $param_name,
                        'value'   => $max_val,
                        'compare' => '<=',
                        'type' => 'numeric'
                    ];
                }
            }
        }

        // Spatial search with viewport
        if (!empty($this->viewport_ne_lat) && !empty($this->viewport_ne_lng) &&
            !empty($this->viewport_sw_lat) && !empty($this->viewport_sw_lng)) {

            global $wpdb;

            // Get current language
            $current_language = apply_filters('wpml_current_language', null);

            // Check if we're in list view (passed as a parameter)
            $is_list_view = isset($this->params['is_list_view']) && $this->params['is_list_view'] === 'true';

            if ($is_list_view) {
                // For list view, use center point and radius-based search
                $center_lat = ($this->viewport_ne_lat + $this->viewport_sw_lat) / 2;
                $center_lng = ($this->viewport_ne_lng + $this->viewport_sw_lng) / 2;

                // Use Haversine formula directly in MySQL for 15km radius
                $radius_km = 15;
                $spatial_query = $wpdb->prepare(
                    "SELECT DISTINCT p.ID
                    FROM {$wpdb->posts} p
                    INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                    INNER JOIN {$wpdb->prefix}icl_translations wpml
                        ON p.ID = wpml.element_id
                        AND wpml.element_type = 'post_listing'
                    WHERE p.post_type = 'listing'
                    AND p.post_status = 'publish'
                    AND pm.listing_lat IS NOT NULL
                    AND pm.listing_lng IS NOT NULL
                    AND wpml.language_code = %s
                    AND (
                        6371 * acos(
                            cos(radians(%f)) * cos(radians(pm.listing_lat)) *
                            cos(radians(pm.listing_lng) - radians(%f)) +
                            sin(radians(%f)) * sin(radians(pm.listing_lat))
                        )
                    ) <= %f",
                    $current_language,
                    $center_lat,
                    $center_lng,
                    $center_lat,
                    $radius_km
                );
            } else {
                // For map view, keep existing viewport-based search
                $padding = 0.000001; // About 100m padding
                $viewport_polygon = $wpdb->prepare(
                    "ST_GeomFromText('POLYGON((%f %f, %f %f, %f %f, %f %f, %f %f))')",
                    $this->viewport_sw_lng - $padding, $this->viewport_sw_lat - $padding,
                    $this->viewport_ne_lng + $padding, $this->viewport_sw_lat - $padding,
                    $this->viewport_ne_lng + $padding, $this->viewport_ne_lat + $padding,
                    $this->viewport_sw_lng - $padding, $this->viewport_ne_lat + $padding,
                    $this->viewport_sw_lng - $padding, $this->viewport_sw_lat - $padding
                );

                $spatial_query = $wpdb->prepare("
                    SELECT DISTINCT p.ID
                    FROM {$wpdb->posts} p
                    INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                    INNER JOIN {$wpdb->prefix}icl_translations wpml
                        ON p.ID = wpml.element_id
                        AND wpml.element_type = 'post_listing'
                    WHERE p.post_type = 'listing'
                    AND p.post_status = 'publish'
                    AND pm.listing_lat IS NOT NULL
                    AND pm.listing_lng IS NOT NULL
                    AND wpml.language_code = %s
                    AND ST_Contains(
                        {$viewport_polygon},
                        POINT(pm.listing_lng, pm.listing_lat)
                    )",
                    $current_language
                );
            }

            $post_ids = $wpdb->get_col($spatial_query);

            if (!empty($post_ids)) {
                $args['post__in'] = $post_ids;
            } else {
                $args['post__in'] = [0]; // No results found
            }
        }

        $args['tax_query'] = $tax_query;

        // Only add meta_query if we have any conditions
        if (count($meta_query) > 1) { // More than just the relation
            $args['meta_query'] = $meta_query;
        }

        $this->query = new WP_Query($args);

        if ($this->order_by === 'availability') {
            remove_filter('posts_orderby', [$this, 'orderby_availability_then_date']);
        }
        
        if ($this->order_by === 'sold_then_rented') {
            remove_filter('posts_join', [$this, 'join_listing_type_taxonomy']);
            remove_filter('posts_orderby', [$this, 'orderby_sold_then_rented']);
        }

        return $this->query;
    }

    public function paged()
    {
        return $this->paged;
    }

    public function query()
    {
        return $this->query;
    }

    public function pagination()
    {
        if (!$this->query) {
            return '';
        }

        // Get the current page from the URL parameters first, then fallback to query var
        $current_page = isset($_GET['paged']) ? (int)$_GET['paged'] : get_query_var('paged');
        $current_page = max(1, $current_page);

        // Get the current URL without the paged parameter
        $current_url = remove_query_arg('paged');

        // Build pagination args
        $args = array(
            'base' => add_query_arg('paged', '%#%', $current_url),
            'format' => '',
            'current' => $current_page,
            'total' => $this->query->max_num_pages,
            'prev_text' => __('Previous', 'brokersites-oxygen'),
            'next_text' => __('Next', 'brokersites-oxygen'),
            'type' => 'plain',
            'add_args' => false // We don't need add_args since we're using the full URL in base
        );

        // Generate and return the pagination links
        return paginate_links($args);
    }

    // Custom orderby for availability then date
    public function orderby_availability_then_date($orderby)
    {
        global $wpdb;
        // Order by status (available, reserved, sold), then by post_date DESC
        return "FIELD({$wpdb->postmeta}.meta_value, 'available', 'reserved', 'sold'), {$wpdb->posts}.post_date DESC";
    }

    // Join with a subquery that returns exactly one listing_type slug per post
    // This avoids duplicate rows that corrupt pagination when joining taxonomy tables directly
    public function join_listing_type_taxonomy($join)
    {
        global $wpdb;
        $join .= " LEFT JOIN (
            SELECT tr.object_id, t.slug AS listing_type_slug
            FROM {$wpdb->term_relationships} tr
            INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id AND tt.taxonomy = 'listing_type'
            INNER JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
        ) lt_sub ON {$wpdb->posts}.ID = lt_sub.object_id";
        // Join price meta for secondary ordering by highest price
        $join .= " LEFT JOIN {$wpdb->postmeta} pm_sort_price ON {$wpdb->posts}.ID = pm_sort_price.post_id AND pm_sort_price.meta_key = 'price'";
        return $join;
    }

    // Custom orderby for sold then rented — hard segregation by listing_type, then highest price
    public function orderby_sold_then_rented($orderby)
    {
        global $wpdb;
        // FIELD('buy','rent','buy') = 2, FIELD('rent','rent','buy') = 1, NULL = 0
        // DESC puts 'buy' (sold) first, then 'rent' (rented), then any without a type
        // Within each group, highest price first
        return "FIELD(lt_sub.listing_type_slug, 'rent', 'buy') DESC, CAST(pm_sort_price.meta_value AS DECIMAL(20,2)) DESC";
    }
}
