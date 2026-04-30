<?php
use RealAdvisor\Oxygen\RealEstate\Helpers;
use RealAdvisor\Oxygen\RealEstate\Classes\LocalitySearch;

// Pre-compute classes for better performance
$container_classes = array_filter([
    'listings-container',
    isset($_GET['show_map']) && $_GET['show_map'] === 'false' ? 'map-hidden' : '',
    $disable_map ? 'map-disabled' : '',
    $disable_map_mobile ? 'mobile-map-disabled' : ''
]);

$listing_results_classes = array_filter([
    !empty($grid_alignment) ? 'grid-align-' . esc_attr($grid_alignment) : '',
    $full_width_map && $content_type !== 'developments' ? 'full-width-map' : '',
    !$disable_map && $content_type !== 'developments' ? 'map-' . esc_attr($map_alignment) : ''
]);

// Pre-compute data attributes
$data_attributes = array_filter([
    'data-content-type' => esc_attr($content_type),
    'data-search-type' => esc_attr($search_type),
    'data-show-room' => $show_rooms ? 'true' : 'false',
    'data-show-floor-area' => $show_floor_area ? 'true' : 'false',
    'data-show-location' => $show_location ? 'true' : 'false',
    'data-show-price' => $show_price ? 'true' : 'false',
    'data-show-excerpt' => $show_excerpt ? 'true' : 'false',
    'data-show-title' => $show_title ? 'true' : 'false',
    'data-features-separator' => esc_attr($features_separator),
    'data-default-listing-status' => !empty($default_listing_status) ? esc_attr($default_listing_status) : '',
    'data-default-order-by' => !empty($default_order_by) ? esc_attr($default_order_by) : '',
    'data-posts-per-page' => intval($posts_per_page),
    'data-initial-show-map' => $show_map ? 'true' : 'false'
]);

// Prepare template data for filters
$filters_template_data = [
    'show_filters' => $show_filters,
    'broker_id' => $broker_id,
    'disable_map' => $disable_map,
    'disable_map_mobile' => $disable_map_mobile,
    'content_type' => $content_type,
    'show_filter_locality' => $show_filter_locality,
    'search_type' => $search_type,
    'data' => $data,
    'show_filter_property_type' => $show_filter_property_type,
    'show_filter_rooms' => $show_filter_rooms,
    'show_filter_price_range' => $show_filter_price_range,
    'show_filter_living_surface' => $show_filter_living_surface,
    'show_filter_listing_status' => $show_filter_listing_status,
    'show_total_text' => $show_total_text,
    'total_listings' => $total_listings,
    'show_filter_order_by' => $show_filter_order_by,
    'max_width' => $max_width,
    'show_breadcrumbs' => $show_breadcrumbs,
    'show_map' => $show_map
];
?>

<div id="listing-results" class="<?php echo esc_attr(implode(' ', $listing_results_classes)); ?>"
    <?php foreach ($data_attributes as $key => $value): ?>
        <?php echo $key ?>="<?php echo $value ?>"
    <?php endforeach; ?>>
    <?php if(empty($full_height_map) || $full_height_map === false) {
      extract($filters_template_data);
      include __DIR__ . '/partials/listing-results-filters.php';
    }
    ?>
    <div>
        <section class="<?php echo esc_attr(implode(' ', $container_classes)); ?>">

            <div class="results-container"<?php if(!empty($max_width)): ?> style="max-width: <?php echo esc_attr($max_width); ?>px; margin-left: auto; margin-right: auto;"<?php endif; ?>>
                <?php
                if ($full_height_map === true) {
                    extract($filters_template_data);
                    include __DIR__ . '/partials/listing-results-filters.php';
                  }
                  ?>

                <div id="results" class="grid-col-<?php echo esc_attr($grid_columns); ?>">
                    <?php
                    $initial_listings = $data['initial_listings'] ?? [];
                    foreach ($initial_listings as $listing):
                        $has_thumbnail = !empty($listing['thumbnail']);
                        $has_placeholder = !empty($placeholder_image);
                        $status_class = $listing['status'] ? strtolower($listing['status']) : '';
                        $hide_price = ($listing['status'] === 'reserved' && $listing['hide_reserved_price']) ||
                                     ($listing['status'] === 'sold' && $listing['hide_sold_price']);
                        $show_sold_instead_of_price = !empty($listing['show_sold_instead_of_price']);
                        $is_development = ($content_type === 'developments');
                    ?>
                        <?php if(!empty($listings_link) && !$show_excerpt): ?>
                          <a href="<?php echo esc_url($listing['permalink']); ?>" class="listing-link" target="<?php echo esc_attr($listings_link_target); ?>">
                        <?php endif; ?>

                  <div class="listing-card <?php echo esc_attr($status_class); ?>">
                      <?php if(!empty($listings_link) && $show_excerpt): ?>
                        <a href="<?php echo esc_url($listing['permalink']); ?>" class="listing-link" target="<?php echo esc_attr($listings_link_target); ?>">
                      <?php endif; ?>

                            <div class="listing-image loading-overlay">
                                <?php if ($has_thumbnail): ?>
                                    <img src="<?php echo esc_url($listing['thumbnail']); ?>"
                                         alt="<?php echo esc_attr($listing['title']); ?>"
                                         loading="lazy"
                                         class="lazy"
                                         data-src="<?php echo esc_url($listing['thumbnail']); ?>">
                                <?php elseif ($has_placeholder): ?>
                                    <div class="placeholder-wrapper">
                                        <img src="<?php echo esc_url($placeholder_image['url']); ?>"
                                             alt="<?php echo esc_attr($placeholder_text); ?>"
                                             class="placeholder-image lazy"
                                             loading="lazy"
                                             data-src="<?php echo esc_url($placeholder_image['url']); ?>">
                                        <div class="listing-placeholder">
                                            <?php echo esc_html($placeholder_text); ?>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="listing-placeholder">
                                        <?php echo esc_html($placeholder_text); ?>
                                    </div>
                                <?php endif; ?>

                          <?php if ((!empty($show_status) && $status_style == 'image') && !empty($listing['status_translation']) && (!$is_development || ($is_development && $show_sold_instead_of_price))): ?>
                              <div class="listing-status <?php echo esc_attr($listing['status']); ?>">
                                  <?php echo esc_html($listing['status_translation']); ?>
                              </div>
                          <?php endif; ?>
                      </div>

                      <?php if(!empty($listings_link) && $show_excerpt): ?>
                        </a>
                      <?php endif; ?>

                      <div class="listing-details">
                          <?php if ((!empty($show_status) && $status_style == 'inline') && !empty($listing['status_translation']) && (!$is_development || ($is_development && $show_sold_instead_of_price))): ?>
                              <span class="listing-status <?php echo esc_attr($listing['status']); ?>">
                                  <?php echo esc_html($listing['status_translation']); ?>
                              </span>
                          <?php endif; ?>

                          <?php if ($show_location): ?>
                              <div class="listing-location loading-overlay">
                                  <?php echo wp_kses_post($listing['locality']); ?>
                              </div>
                          <?php endif; ?>

                          <?php if($show_title): ?>
                              <div class="listing-title loading-overlay">
                                  <?php echo esc_html($listing['title']); ?>
                              </div>
                          <?php endif; ?>

                          <?php
                          $features_html = generate_features_html($listing, [
                              'show_property_type' => $show_property_type,
                              'show_rooms' => $show_rooms,
                              'show_floor_area' => $show_floor_area,
                              'features_separator' => $features_separator
                          ]);
                          if ($features_html):
                          ?>
                              <div class="listing-meta loading-overlay">
                                  <?php echo $features_html; ?>
                              </div>
                          <?php endif; ?>

                          <?php if ($show_excerpt): ?>
                              <div class="listing-excerpt loading-overlay">
                                  <?php echo esc_html($listing['excerpt']); ?> ...
                                  <a href="<?php echo esc_url($listing['permalink']); ?>" target="<?php echo esc_attr($listings_link_target); ?>">
                                      <?php echo __('Read more', 'brokersites-oxygen'); ?>
                                  </a>
                              </div>
                          <?php endif; ?>

                          <?php if ($show_price && !$hide_price && (!$is_development || ($is_development && !$show_sold_instead_of_price))): ?>
                            <?php if ($show_price && !$show_price_range): ?>
                              <div class="listing-price loading-overlay">
                                  <?php 
                                  $is_rental_listing = isset($listing['listing_type']) && $listing['listing_type'] === 'rent';
                                  if ($is_rental_listing) {
                                      echo wp_kses_post($listing['price']) . ' <span class="price-per-month">' . esc_html($price_per_month) . '</span>';
                                  } else if ($content_type === 'developments') {
                                      echo wp_kses_post($listing['from_price']);
                                  } else {
                                      echo wp_kses_post($listing['price']);
                                  }
                                  ?>
                              </div>
                            <?php elseif($show_price_range): ?>
                              <div class="listing-price-range loading-overlay">
                                  <?php if (!empty($listing['price_range']['price_indicator_html'])) : ?>
                                      <div class="price-indicator">
                                          <span class="price-indicator-symbols"><?php echo wp_kses_post($listing['price_range']['price_indicator_html']); ?></span>
                                      </div>
                                  <?php endif; ?>
                              </div>
                            <?php endif; ?>
                          <?php endif; ?>
                      </div>
                  </div>

                  <?php if(!empty($listings_link) && !$show_excerpt): ?>
                    </a>
                  <?php endif; ?>
              <?php endforeach; ?>

              <?php if ($show_price && $show_price_range): ?>
                <div id="price-range-tooltip" class="price-range-tooltip">
                  <ul class="tooltip-items">
                      <?php
                      $price_suffix = isset($show_price_suffix) ? $show_price_suffix : true;
                      foreach ($price_ranges as $range) :
                          $indicator = str_repeat('$', intval($range['price_indicator']));
                          $min_price = !empty($range['min_price']) ? Helpers::format_price($range['min_price'], true, false, $price_suffix) : ($price_suffix ? 'CHF 0.-' : 'CHF 0');
                          $max_price = !empty($range['max_price']) && $range['max_price'] !== -1
                              ? Helpers::format_price($range['max_price'], true, false, $price_suffix)
                            : '+';
                      ?>
                          <li class="tooltip-item">
                              <span class="price-indicator-symbol"><?php echo esc_html($indicator); ?></span>
                              <span class="price-range-text"><?php echo sprintf(__('%s <span>&</span> %s', 'brokersites-oxygen'), $min_price, $max_price); ?></span>
                          </li>
                      <?php endforeach; ?>
                  </ul>
                </div>
              <?php endif; ?>
          </div>

          <?php if ($pagination): ?>
              <div id="pagination" class="pagination-container">
                  <?php echo $pagination; ?>
              </div>
          <?php endif; ?>
      </div>

      <?php if (!$disable_map && $content_type !== 'developments'): ?>
          <script>
              // Make initial listings data available to map
              window.listingSearch = window.listingSearch || {};
              window.listingSearch.initialListingsData = <?php echo json_encode($data['initial_listings'] ?? []); ?>;
              window.listingSearch.initialShowMap = <?php echo $show_map ? 'true' : 'false'; ?>;
          </script>
          <aside id="map-container" class="loading-overlay-map">
              <div id="map"
                   data-set-map-bounds="<?php echo esc_attr($map_bounds); ?>"
                   data-map-latitude="<?php echo esc_attr($map_latitude); ?>"
                   data-map-longitude="<?php echo esc_attr($map_longitude); ?>"
                   data-map-zoom="<?php echo esc_attr($map_zoom); ?>"
                   data-marker-color="<?php echo esc_attr($marker_color); ?>"
                   data-marker-stroke-color="<?php echo esc_attr($marker_stroke_color); ?>"
                   data-marker-icon-type="<?php echo esc_attr($marker_icon_type); ?>"
                   data-marker-size="<?php echo esc_attr($marker_size); ?>"
                   data-map-style="<?php echo esc_attr($map_style); ?>"
                   data-features-separator="<?php echo esc_attr($features_separator); ?>"
                   <?php if ($full_height_map) echo 'data-full-height="true"'; ?>
                   style="max-height: calc(100vh); height: 100%; min-height: 600px;">
              </div>
          </aside>
      <?php endif; ?>
    </section>
  </div>
</div>

<?php

function generate_features_html($listing, $options) {
    $features = [];

    if ($options['show_property_type'] && !empty($listing['property_type'])) {
        $features[] = $listing['property_type'];
    }
    if ($options['show_rooms'] && !empty($listing['features']['rooms'])) {
        $features[] = $listing['features']['rooms'];
    }
    if ($options['show_floor_area'] && !empty($listing['features']['living_surface'])) {
        $features[] = $listing['features']['living_surface'];
    }

    // Get the separator from the options or use default
    $separator = $options['features_separator'] ?? 'line';
    $separatorChar = ' | '; // Default separator

    // Set the appropriate separator character
    switch ($separator) {
        case 'dot':
            $separatorChar = ' • ';
            break;
        case 'dash':
            $separatorChar = ' - ';
            break;
        case 'slash':
            $separatorChar = ' / ';
            break;
        case 'comma':
            $separatorChar = ', ';
            break;
    }

    return implode($separatorChar, $features);
}

function customCSS($options, $selector) {
    $css = '';

    // Add header styling only when full height map is enabled
    if (!empty($options['oxy_full_height_map']) && $options['oxy_full_height_map'] === 'true') {
        $css .= ".main-header { position: absolute !important; width: 100%; z-index: 100; }\n";
    }

    // Rest of your existing CSS...
    // Listing Cards Styling
    if (!empty($options['listing_cards_border_width'])) {
        $css .= "$selector #results .listing-card { border: {$options['listing_cards_border_width']}px solid; }\n";
    }
    // ... rest of your existing CSS rules ...

    return $css;
}

if (!empty($custom_css)) {
    echo "<style>" . $custom_css . "</style>";
}

?>
