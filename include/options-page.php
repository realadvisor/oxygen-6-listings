<?php
namespace RealAdvisor\Oxygen\RealEstate;

class OptionsPage {
    public function add_options_page() {
        if (function_exists('acf_add_options_page')) {
            acf_add_options_page(array(
                'page_title'  => __('Oxygen Settings', 'brokersites-oxygen'),
                'menu_title'  => __('Oxygen Settings', 'brokersites-oxygen'),
                'menu_slug'   => 'ra-oxygen-settings',
                'capability'  => 'edit_pages',
                'parent'      => 'realadvisor-settings',
                'redirect'    => false,
                'position'    => '59.3',
                'icon_url'    => 'dashicons-admin-home',
                'autoload'    => true
            ));
        }
    }

    public function add_acf_fields() {
        if (function_exists('acf_add_local_field_group')) {
            acf_add_local_field_group(array(
                'key' => 'group_ra_price_ranges',
                'title' => __('Price Range Settings', 'brokersites-oxygen'),
                'fields' => array(
                    array(
                        'key' => 'field_ra_price_ranges',
                        'label' => __('Price Ranges', 'brokersites-oxygen'),
                        'name' => 'price_ranges',
                        'type' => 'repeater',
                        'layout' => 'table',
                        'button_label' => __('Add Price Range', 'brokersites-oxygen'),
                        'sub_fields' => array(
                            array(
                                'key' => 'field_ra_min_price',
                                'label' => __('Min Price', 'brokersites-oxygen'),
                                'name' => 'min_price',
                                'type' => 'number',
                                'wpml_cf_preferences' => 1,
                                'min' => 0,
                                'step' => 1000,
                            ),
                            array(
                                'key' => 'field_ra_max_price',
                                'label' => __('Max Price', 'brokersites-oxygen'),
                                'name' => 'max_price',
                                'type' => 'number',
                                'wpml_cf_preferences' => 1,
                                'min' => 0,
                                'step' => 1000,
                            ),
                            array(
                                'key' => 'field_ra_price_indicator',
                                'label' => __('Price Indicator', 'brokersites-oxygen'),
                                'name' => 'price_indicator',
                                'type' => 'range',
                                'required' => 1,
                                'min' => 1,
                                'max' => 5,
                                'step' => 1,
                                'default_value' => 1,
                                'wpml_cf_preferences' => 1,
                                'instructions' => __('Number of $ symbols to display (1-5)', 'brokersites-oxygen'),
                            ),
                        ),
                    ),
                ),
                'location' => array(
                    array(
                        array(
                            'param' => 'options_page',
                            'operator' => '==',
                            'value' => 'ra-oxygen-settings',
                        ),
                    ),
                ),
                'menu_order' => 0,
                'position' => 'normal',
                'style' => 'seamless',
                'label_placement' => 'top',
                'instruction_placement' => 'label',
                'hide_on_screen' => '',
                'active' => true,
                'description' => '',
                'show_in_rest' => false,
            ));

            acf_add_local_field_group(array(
                'key' => 'group_ra_listing_display',
                'title' => __('Listing Display Settings', 'brokersites-oxygen'),
                'fields' => array(
                    array(
                        'key' => 'field_ra_placeholder_text',
                        'label' => __('Image Placeholder Text', 'brokersites-oxygen'),
                        'name' => 'placeholder_text',
                        'type' => 'text',
                        'instructions' => __('Text to display when no image is available', 'brokersites-oxygen'),
                        'default_value' => __('Off Market', 'brokersites-oxygen'),
                        'placeholder' => __('Off Market', 'brokersites-oxygen'),
                        'wpml_cf_preferences' => 1,
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                    array(
                        'key' => 'field_ra_placeholder_image',
                        'label' => __('Default Placeholder Image', 'brokersites-oxygen'),
                        'name' => 'placeholder_image',
                        'type' => 'image',
                        'instructions' => __('Default image to display when no listing image is available', 'brokersites-oxygen'),
                        'return_format' => 'array',
                        'preview_size' => 'medium',
                        'library' => 'all',
                        'wpml_cf_preferences' => 1,
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                ),
                'location' => array(
                    array(
                        array(
                            'param' => 'options_page',
                            'operator' => '==',
                            'value' => 'ra-oxygen-settings',
                        ),
                    ),
                ),
                'menu_order' => 1,
                'position' => 'normal',
                'style' => 'seamless',
                'label_placement' => 'top',
                'instruction_placement' => 'label',
                'active' => true,
                'description' => '',
                'show_in_rest' => false,
            ));
        }
    }
}
