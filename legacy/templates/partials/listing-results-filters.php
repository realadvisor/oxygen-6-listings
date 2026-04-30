<?php
use RealAdvisor\Oxygen\RealEstate\Classes\LocalitySearch;

// Early return if filters should not be shown
if (!isset($show_filters) || !$show_filters || !empty($broker_id)) {
    return;
}

// Ensure all required variables are available
$required_vars = [
    'disable_map',
    'disable_map_mobile',
    'content_type',
    'show_filter_locality',
    'search_type',
    'data',
    'show_filter_property_type',
    'show_filter_rooms',
    'show_filter_price_range',
    'show_filter_living_surface',
    'show_filter_listing_status',
    'show_filter_listing_type',
    'show_total_text',
    'total_listings',
    'show_filter_order_by',
    'show_breadcrumbs'
];

foreach ($required_vars as $var) {
    if (!isset($$var)) {
        error_log("Missing required variable: $var in listing-results-filters.php");
        return;
    }
}
?>

<?php if ($show_breadcrumbs): ?>
<div class="listing-breadcrumbs">
    <span class="site-name"><?php echo esc_html(get_bloginfo('name')); ?></span>
    <span class="separator">/</span>
    <span class="page-name"><?php echo esc_html(get_the_title()); ?></span>
</div>
<?php endif; ?>

<div id="filters" class="filters-container">
    <div class="filters-first-row">
        <div <?php if(!empty($max_width)): ?>style="max-width: <?php echo esc_attr($max_width); ?>px; margin-left: auto; margin-right: auto;"<?php endif; ?>>
            <?php if ($show_filter_locality): ?>
                <?php if($search_type == 'list'): ?>
                    <div class="filter-item locality-container">
                        <select id="locality" name="locality" multiple>
                            <?php
                            $locality_search = new LocalitySearch();
                            $states = $locality_search->getStates($content_type);
                            $current_localities = isset($_GET['locality']) ? explode(',', $_GET['locality']) : [];

                            foreach ($states as $state):
                                if (!empty($state['localities'])):
                                    echo '<optgroup label="' . esc_attr($state['label']) . '">';
                                    foreach ($state['localities'] as $locality):
                                        $selected = in_array($locality['value'], $current_localities) ? 'selected' : '';
                                        printf(
                                            '<option value="%s" %s>%s</option>',
                                            esc_attr($locality['value']),
                                            $selected,
                                            esc_html($locality['label'])
                                        );
                                    endforeach;
                                    echo '</optgroup>';
                                endif;
                            endforeach;
                            ?>
                        </select>
                    </div>
                <?php else: ?>
                    <div class="filter-item locality-container">
                        <svg class="locality-search-icon" width="14" height="14" viewBox="0 0 14 14" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M10.8983 9.91341C14.0692 5.99049 11.2011 -0.0243417 6.1123 7.40992e-05C2.74298 7.40992e-05 7.37967e-05 2.74302 7.37967e-05 6.11239C-0.0242917 11.2014 5.99041 14.0661 9.91327 10.895L12.8128 13.7946C12.9486 13.9304 13.1261 14 13.3036 14C13.9162 14.0035 14.2365 13.2481 13.7944 12.813C13.7979 12.813 10.8983 9.91341 10.8983 9.91341ZM6.1123 10.8323C3.50877 10.8323 1.39247 8.716 1.39247 6.11243C1.65004 -0.149593 10.5746 -0.146029 10.8323 6.11243C10.8323 8.716 8.71584 10.8323 6.1123 10.8323Z" fill="black"/>
                        </svg>
                        <input type="text"
                               id="locality-search"
                               name="locality"
                               placeholder="<?php echo esc_attr__('Enter a location', 'brokersites-oxygen'); ?>"
                               value="<?php echo !empty($_GET['locality']) ? esc_attr($_GET['locality']) : ''; ?>"
                               autocomplete="off"
                               data-google-places="true">
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($content_type !== 'developments'): ?>
                <button id="toggle-filters" class="toggle-filters-button">
                    <?php echo esc_html__('Advanced Filters', 'brokersites-oxygen'); ?>
                    <span><div class="oxy-nav-menu-hamburger-wrap">...</div></span>
                </button>

                <div class="advanced-filters">

                <?php if ($content_type === 'both' && $show_filter_listing_type): ?>
                        <div class="filter-item listing-type-container">
                            <select id="listing_type" name="listing_type" multiple>
                                <?php
                                $current_listing_types = isset($_GET['listing_type']) ? explode(',', $_GET['listing_type']) : [];
                                $listing_type_options = [
                                    'buy' => __('Buy', 'brokersites-oxygen'),
                                    'rent' => __('Rent', 'brokersites-oxygen')
                                ];
                                
                                foreach ($listing_type_options as $value => $label):
                                    $selected = in_array($value, $current_listing_types) ? 'selected' : '';
                                    printf(
                                        '<option value="%s" %s>%s</option>',
                                        esc_attr($value),
                                        $selected,
                                        esc_html($label)
                                    );
                                endforeach;
                                ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($show_filter_property_type): ?>
                        <div class="filter-item property-type-container">
                            <select id="property_type" name="property_type">
                                <?php 
                                // Only set selected if property_type parameter exists in URL
                                $current_property_type = isset($_GET['property_type']) ? sanitize_key($_GET['property_type']) : null;
                                foreach ($data['search_taxonomy_options']['property_type'] as $property_type): 
                                    // Only mark as selected if there's an explicit parameter match
                                    $selected = ($current_property_type !== null && $property_type['value'] === $current_property_type) ? 'selected' : '';
                                ?>
                                    <option value="<?php echo esc_attr($property_type['value']); ?>" <?php echo $selected; ?>>
                                        <?php echo esc_html($property_type['label']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <?php if ($show_filter_rooms): ?>
                        <div class="filter-item rooms-container">
                            <select id="no_of_rooms" name="no_of_rooms">
                                <?php for ($i = 1; $i <= 6; $i++): ?>
                                    <option value="<?php echo $i; ?>"><?php echo $i . '+'; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <?php if ($show_filter_price_range): ?>
                        <div class="filter-item">
                            <div class="price-label">
                                <?php echo esc_html__('Price', 'brokersites-oxygen'); ?>
                            </div>
                            <div class="price-range-slider">
                                <div class="nouislider-range"></div>
                                <div class="price-input-container">
                                    <input type="hidden" name="min_price" value="0">
                                    <input type="hidden" name="max_price" value="-1">
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($show_filter_living_surface): ?>
                        <div class="filter-item living-surface-container">
                            <select id="living_surface" name="living_surface">
                                <option value="0-50"><?php echo esc_html__('Up to 50 m²', 'brokersites-oxygen'); ?></option>
                                <option value="50-100"><?php echo esc_html__('50 - 100 m²', 'brokersites-oxygen'); ?></option>
                                <option value="100-200"><?php echo esc_html__('100 - 200 m²', 'brokersites-oxygen'); ?></option>
                                <option value="200-500"><?php echo esc_html__('200 - 500 m²', 'brokersites-oxygen'); ?></option>
                                <option value="500+"><?php echo esc_html__('500+ m²', 'brokersites-oxygen'); ?></option>
                            </select>
                        </div>
                    <?php endif; ?>

                    <?php if ($show_filter_listing_status): ?>
                        <div class="filter-item listing-status-container">
                            <select id="listing_status" name="listing_status" multiple>
                                <option value="available"><?php echo esc_html__('Available', 'brokersites-oxygen'); ?></option>
                                <?php if (get_field('show_reserved_listings', 'option')): ?>
                                    <option value="reserved"><?php echo esc_html__('Reserved', 'brokersites-oxygen'); ?></option>
                                <?php endif; ?>
                                <?php if (get_field('show_sold_listings', 'option')): ?>
                                    <option value="sold"><?php echo esc_html__('Sold', 'brokersites-oxygen'); ?></option>
                                <?php endif; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="filters-second-row" style="<?php if(!empty($max_width)): ?>max-width: <?php echo esc_attr($max_width); ?>px;<?php endif; ?>">
        <?php if (!$disable_map && !$disable_map_mobile && $content_type !== 'developments'): ?>
            <?php
            $is_list_active = (isset($_GET['show_map']) && $_GET['show_map'] === 'false') || (!isset($_GET['show_map']) && isset($show_map) && !$show_map);
            ?>
            <div class="view-toggle">
                <a href="#" class="view-toggle-btn list-view<?php echo $is_list_active ? ' active' : ''; ?>" data-view="list">
                    <?php echo esc_html__('List', 'brokersites-oxygen'); ?>
                </a>
                <a href="#" class="view-toggle-btn map-view<?php echo !$is_list_active ? ' active' : ''; ?>" data-view="map">
                    <?php echo esc_html__('Map', 'brokersites-oxygen'); ?>
                </a>
            </div>
        <?php endif; ?>

        <div id="totals-text">
            <?php if ($show_total_text == 'true'): ?>
                <?php if(!empty($total_listings)): ?>
                    <?php echo sprintf(esc_html__('%s listings found', 'brokersites-oxygen'), $total_listings); ?>
                <?php else: ?>
                    <?php echo esc_html__('No listings were found with your search criteria.', 'brokersites-oxygen'); ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php if ($show_filter_order_by): ?>
            <div class="filter-item order-by-container">
                <select id="order_by" name="order_by">
                    <?php foreach ($data['order_by_choices'] as $value => $label): ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected($data['order_by'], $value); ?>>
                            <?php echo esc_html($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
    </div>
</div>
