<?php

namespace RealAdvisor\Oxygen\RealEstate\Classes;

use RealAdvisor\Oxygen\RealEstate\Helpers;
use WP_REST_Request;
use WP_REST_Response;

class ListingsSearchRestEndpoint
{
  protected $namespace = 'ra/v1';
  protected $options = [];
  protected $transient_key = 'ra_listings_search_options';

  public function __construct($options = [])
  {
    $this->options = $options;
    
    // Store options in transient
    if (!empty($options)) {
      set_transient($this->transient_key, $options, HOUR_IN_SECONDS);
    }
  }

  public function updateOptions($options)
  {
    $this->options = $options;
    
    // Update transient with new options
    set_transient($this->transient_key, $options, HOUR_IN_SECONDS);
  }

  public function registerEndpoints()
  {
    register_rest_route($this->namespace, '/listings', [
      'methods' => 'GET',
      'callback' => [$this, 'getListings'],
    ]);

    register_rest_route($this->namespace, '/markers', [
      'methods' => 'GET',
      'callback' => [$this, 'getMarkers'],
      'permission_callback' => '__return_true',
      'args' => [
        'post_type' => [
          'required' => false,
          'type' => 'string'
        ]
      ]
    ]);

    register_rest_route($this->namespace, '/marker-listings', [
      'methods' => 'GET',
      'callback' => [$this, 'getMarkerListings'],
    ]);

    register_rest_route($this->namespace, '/developments', [
      'methods' => 'GET',
      'callback' => [$this, 'getDevelopments'],
    ]);
  }

  public function getListings(WP_REST_Request $request)
  {
    // Get options from transient first, fallback to instance property
    $current_options = get_transient($this->transient_key) ?: $this->options;
    
    $current_page = isset($_GET['paged']) ? (int)$_GET['paged'] : 1;
    $listings_search = new ListingsSearch($request->get_query_params());
    $query_results = $listings_search->results();
    $listings_results = [];
    $total_listings = $query_results ? $query_results->found_posts : 0;

    if ($query_results && $query_results->have_posts()) {
      foreach ($query_results->posts as $post) {
        $listing = new Listing($post->ID);
        $listing_data = [
          'id' => $post->ID,
          'title' => $post->post_title,
          'url' => get_the_permalink($post->ID),
          'property_type' => $listing->getPropertyType(),
          'thumbnail' => $listing->getThumbnail(),
          'status' => $listing->getStatus(),
          'status_translation' => $listing->getStatusTranslation(),
          'listing_type' => $listing->getListingType(),
        ];

        if ($current_options['oxy_show_excerpt'] ?? true) {
          $listing_data['excerpt'] = $listing->getExcerpt();
        }

        if ($current_options['oxy_show_location'] ?? true) {
          $listing_data['locality'] = $listing->getFormattedLocality($this->getLocalityTerms($current_options));
        }

        if ($current_options['oxy_show_price'] ?? true) {
          $on_request_text = $this->getOnRequestText($current_options);
          $listing_data['price'] = $listing->getPrice(true, false, false, $this->showPriceSuffix($current_options), $on_request_text);
          $listing_data['price_abbreviated'] = $listing->getPrice(true, true, false, false, $on_request_text);
        }

        $features = [];
        $feature_fields = [];
        if ($current_options['oxy_show_rooms'] ?? true) {
          $feature_fields[] = 'rooms';
        }
        if ($current_options['oxy_show_floor_area'] ?? true) {
          $feature_fields[] = 'living_surface';
        }

        if (!empty($feature_fields)) {
          $features = $listing->getFeatures($feature_fields);
        }
        $listing_data['features'] = $features;

        $listings_results[] = $listing_data;
      }

      $totals_text = sprintf(
        __('%s listings found', 'brokersites-oxygen'),
        $total_listings
      );
    } else {
      $totals_text = __('No listings were found with your search criteria.', 'brokersites-oxygen');
    }

    $result = [
      'total_listings' => $total_listings,
      'totals_text' => $totals_text,
      'results' => $listings_results,
      'pagination' => $listings_search->pagination(),
      'current_page' => $current_page,
      'max_pages' => $query_results->max_num_pages
    ];

    return new WP_REST_Response($result, 200);
  }

  public function getMarkers(WP_REST_Request $request)
  {
    // Force JSON response and disable any output buffering
    if (defined('WP_ENV') && WP_ENV === 'development') {
      // Clear any previous output
      if (ob_get_level()) ob_end_clean();
      header('Content-Type: application/json; charset=utf-8');
    }

    try {
      $listings_search = new ListingsSearch($request->get_query_params(), true);
      $markers = [];
      $current_language = apply_filters('wpml_current_language', null);

      if ($listings_search->results()->have_posts()) {
        foreach ($listings_search->results()->posts as $post) {
          // Skip if not in current language
          $post_language = apply_filters('wpml_post_language_details', null, $post->ID);
          if ($post_language && isset($post_language['language_code']) && $post_language['language_code'] !== $current_language) {
            continue;
          }

          $listing = new Listing($post->ID);

          if (!$listing->getLatitude() || !$listing->getLongitude()) {
            continue;
          }

          $lat_lng = $listing->getLatitude() . ',' . $listing->getLongitude();
          $formatted_listing = $this->formatListingData($post, $listing);

          if (isset($markers[$lat_lng])) {
            $markers[$lat_lng]['listings'][] = $formatted_listing;
            $markers[$lat_lng]['title'] = sprintf(
              __('%s properties', 'brokersites-oxygen'),
              count($markers[$lat_lng]['listings'])
            );
          } else {
            $markers[$lat_lng] = [
              'latitude' => $listing->getLatitude(),
              'longitude' => $listing->getLongitude(),
              'listings' => [$formatted_listing],
              'title' => $listing->getPrice(true, false, false, $this->showPriceSuffix()),
            ];
          }
        }
      }

      return new WP_REST_Response(array_values($markers));

    } catch (Exception $e) {
      return new WP_REST_Response(
        ['error' => $e->getMessage()],
        500
      );
    }
  }

  public function getMarkerListings(WP_REST_Request $request)
  {
    $listings_search = new ListingsSearch($request->get_query_params(), true);
    $listings_results = [];

    if ($listings_search->results()->have_posts()) {
      $listings_results = array_map(function ($post) {
        $listing = new Listing($post->ID);
        return $this->formatListingData($post, $listing);
      }, $listings_search->results()->posts);
    }

    return new WP_REST_Response($listings_results, 200);
  }

  public function getDevelopments(WP_REST_Request $request)
  {
    try {
      $current_page = isset($_GET['paged']) ? (int)$_GET['paged'] : 1;
      $params = $request->get_query_params();

      $developments_search = new DevelopmentsSearch($params);
      $query_results = $developments_search->results();
      $developments_results = [];
      $total_developments = $query_results ? $query_results->found_posts : 0;

      if ($query_results && $query_results->have_posts()) {
        foreach ($query_results->posts as $post) {
          $development = new Development($post->ID);
          $development_lots = get_field('development_lots', $post->ID);
          $is_delivered = (strtolower($development->getStatus()) === 'delivered');
          $has_no_lots = (empty($development_lots) || !is_array($development_lots) || count($development_lots) === 0);
          $show_sold_instead_of_price = $is_delivered && ($has_no_lots || (is_array($development_lots) && count($development_lots) > 0 && !array_filter($development_lots, function($lot) { return strtolower($lot['status'] ?? '') !== 'sold'; })));

          $development_data = [
            'id' => $post->ID,
            'title' => $post->post_title,
            'url' => get_the_permalink($post->ID),
            'thumbnail' => $development->getThumbnail(),
            'status' => $development->getStatus(),
            'status_translation' => $development->getStatusTranslation(),
            'show_sold_instead_of_price' => $show_sold_instead_of_price,
            'from_price' => $development->fromPrice($this->showPriceSuffix(), $this->getOnRequestText()),
            'features' => $development->getFeatures(['rooms', 'living_surface']),
            'property_type' => $development->getPropertyType(),
            'listing_type' => $development->getListingType(),
            'locality' => $development->getFormattedLocality($this->getLocalityTerms()),
            'excerpt' => $development->getExcerpt(),
          ];
          $developments_results[] = $development_data;
        }
      }

      $result = [
        'total_listings' => $total_developments,
        'totals_text' => $total_developments > 0
          ? sprintf(__('%s developments found', 'brokersites-oxygen'), $total_developments)
          : __('No developments were found with your search criteria.', 'brokersites-oxygen'),
        'results' => $developments_results,
        'pagination' => $developments_search->pagination(),
        'current_page' => $current_page,
        'max_pages' => $query_results->max_num_pages
      ];

      return new WP_REST_Response($result, 200);
    } catch (Exception $e) {
      return new WP_REST_Response(['error' => $e->getMessage()], 500);
    }
  }

  private function showPriceSuffix($options = null) {
    $opts = $options ?? $this->options;
    return isset($opts['oxy_show_price_suffix'])
        ? filter_var($opts['oxy_show_price_suffix'], FILTER_VALIDATE_BOOLEAN)
        : true;
  }

  private function getOnRequestText($options = null) {
    $opts = $options ?? $this->options;
    return Helpers::get_on_request_text($opts);
  }

  private function getLocalityTerms($options = null) {
    $opts = $options ?? $this->options;
    $address_type = $opts['oxy_address_type'] ?? 'default';
    $separator = $opts['oxy_locality_separator'] ?? 'space';

    $terms = $address_type === 'postcode_locality'
        ? ['postcode', 'locality']
        : ['locality', 'state'];

    $terms['locality_separator'] = $separator;

    return $terms;
  }

  private function formatListingData($post, $listing) {
    $on_request_text = $this->getOnRequestText();
    return [
      'id' => $post->ID,
      'title' => $post->post_title,
      'url' => get_permalink($post->ID),
      'thumbnail' => $listing->getThumbnail('listing-thumb'),
      'status' => $listing->getStatus(),
      'status_translation' => $listing->getStatusTranslation(),
      'locality' => $listing->getFormattedLocality($this->getLocalityTerms()),
      'price' => $listing->getPrice(true, false, false, $this->showPriceSuffix(), $on_request_text),
      'from_price' => $listing->fromPrice($this->showPriceSuffix(), $on_request_text),
      'features' => [
        'rooms' => $listing->getRooms(),
        'living_surface' => $listing->getLivingSurface()
      ],
      'property_type' => $listing->getPropertyType(),
      'excerpt' => $listing->getExcerpt(),
      'listing_type' => $listing->getListingType(),
    ];
  }
}
