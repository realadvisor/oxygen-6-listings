<?php
namespace RealAdvisor\Oxygen\RealEstate\Classes;

use RealAdvisor\Oxygen\RealEstate\Helpers;
use WP_Query;

class DevelopmentsSearch
{
    private $params;
    private $load_all;
    private $paged = 1;
    private $query;
    private $order_by;
    private $posts_per_page;
    private $search_params = [];
    private $seed;
    private $broker_id;

    public function __construct($params = [], $load_all = false)
    {
        $this->load_all = $load_all;
        $this->params = $params;

        // Set default values
        $this->setDefaultParams();

        if (isset($this->params['paged']) && is_numeric($this->params['paged'])) {
            $this->paged = sanitize_key($this->params['paged']);
        } elseif (get_query_var('paged')) {
            $this->paged = get_query_var('paged');
        }

        if (isset($this->params['order_by'])) {
            $this->order_by = sanitize_key($this->params['order_by']);
        } else if (!empty(get_field('listings_order', 'option'))) {
            $this->order_by = get_field('listings_order', 'option');
        }

        if (isset($this->params['posts_per_page'])) {
            $this->posts_per_page = sanitize_key($this->params['posts_per_page']);
        }

        if (isset($this->params['broker_id'])) {
          $this->broker_id = sanitize_text_field($this->params['broker_id']);
        }

        foreach (Helpers::SEARCH_PARAMS_DEVELOPMENTS as $key => $value) {
            $this->searchParamValues($key);
        }

    }

    private function setDefaultParams()
    {

        // Set default order_by if not provided
        if (!isset($this->params['order_by'])) {
            $this->params['order_by'] = get_field('listings_order', 'option') ?: 'latest';
        }

        // Set default posts_per_page if not provided
        if (!isset($this->params['posts_per_page'])) {
            $this->params['posts_per_page'] = 40; // or whatever your default should be
        }

    }


    private function searchParamValues($param)
    {
        $params = Helpers::SEARCH_PARAMS_DEVELOPMENTS;

        if (!empty(get_field('listings_order', 'option'))) {
            $params['order_by']['default'] = get_field('listings_order', 'option');
        }

        $param_config = $params[$param];

        if (isset($this->params[$param])) {
            if ($param_config['type'] == 'taxonomy') {
                // Handle both string and array inputs
                $param_values = is_array($this->params[$param])
                    ? $this->params[$param]
                    : explode(',', $this->params[$param]);

                // Sanitize each value
                foreach ($param_values as &$value) {
                    $value = sanitize_key($value);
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
        $meta_query = [
            'relation' => 'AND',
        ];

        $tax_query = []; // Initialize tax_query array

        $args = array(
            'post_type' => 'development',
            'post_status' => 'publish',
            'posts_per_page' => $this->posts_per_page,
            'paged' => $this->paged,
            'meta_query' => array(),
            'tax_query' => array(),
        );

        // Handle search_type parameter
        if (isset($this->params['search_type']) && $this->params['search_type'] === 'development') {
            $args['post_type'] = 'development';
        }

        // Handle order_by parameter
        switch ($this->order_by) {
            case 'random':
                $args['orderby'] = 'RAND('.$this->seed.')';
                $args['order'] = 'ASC';
                break;
            case 'price_low':
                $args['meta_key'] = 'price_min';
                $args['orderby'] = 'meta_value_num';
                $args['order'] = 'ASC';
                break;
            case 'price_high':
                $args['meta_key'] = 'price_max';
                $args['orderby'] = 'meta_value_num';
                $args['order'] = 'DESC';
                break;
            case 'availability':
                $meta_query[] = [
                    'key' => 'status',
                    'value' => ['available', 'reserved', 'draft', 'marketing', 'construction', 'delivered', 'sold'],
                    'compare' => 'IN',
                    'type' => 'CHAR'
                ];
                $args['meta_key'] = 'status';
                $args['orderby'] = 'meta_value'; // Needed for join
                // Add custom orderby filter
                add_filter('posts_orderby', [$this, 'orderby_availability_then_date']);
                break;
            default:
                $args['orderby'] = 'date';
                $args['order'] = 'DESC';
        }

        // Handle posts per page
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

        // Handle locality filter
        if (!empty($this->search_params['locality'])) {
            // Check if locality is an array or string and handle accordingly
            $locality_values = is_array($this->search_params['locality'])
                ? $this->search_params['locality']
                : explode(',', $this->search_params['locality']);

            // Filter out any empty values
            $locality_values = array_filter($locality_values);

            if (!empty($locality_values)) {
                $tax_query[] = [
                    'taxonomy' => 'locality',
                    'terms' => $locality_values,
                    'field' => 'slug',
                ];
            }
        }

        if ($this->load_all) {
            $args['posts_per_page'] = -1;
            $args['no_found_rows'] = true;
        }

        if (!empty($tax_query)) {
            $args['tax_query'] = $tax_query;
        }

        if (count($meta_query) > 1) {
            $args['meta_query'] = $meta_query;
        }

        $this->query = new WP_Query($args);

        if ($this->order_by === 'availability') {
            remove_filter('posts_orderby', [$this, 'orderby_availability_then_date']);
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

        return paginate_links(array(
            'base' => add_query_arg('paged', '%#%'),
            'format' => '?paged=%#%',
            'current' => $current_page,
            'total' => $this->query->max_num_pages,
            'prev_text' => __('Previous', 'brokersites-oxygen'),
            'next_text' => __('Next', 'brokersites-oxygen'),
            'type' => 'plain',
            'add_args' => array_map(function($value) {
                return urlencode($value);
            }, array_diff_key($_GET, ['paged' => ''])) // Exclude 'paged' from additional args
        ));
    }

    // Custom orderby for availability then date
    public function orderby_availability_then_date($orderby)
    {
        global $wpdb;
        // Order by status considering the translated display values
        // available (empty) -> reserved -> delivered -> sold, then by post_date DESC
        return "FIELD({$wpdb->postmeta}.meta_value, 'available', 'reserved', 'delivered', 'sold'), {$wpdb->posts}.post_date DESC";
    }
}
