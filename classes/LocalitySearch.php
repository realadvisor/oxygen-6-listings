<?php

namespace RealAdvisor\Oxygen\RealEstate\Classes;

class LocalitySearch {

    protected function checkLocalityHasListings($locality, $content_type)
    {
        $allowed_listing_statues = ['available'];
        $show_sold_listings = get_field('show_sold_listings', 'option');
        $show_reserved_listings = get_field('show_reserved_listings', 'option');

        if ($show_sold_listings) {
            $allowed_listing_statues[] = 'sold';
        }
        if ($show_reserved_listings) {
            $allowed_listing_statues[] = 'reserved';
        }

        // Check locality has at least one listing available in search
        if ($content_type == 'developments') {
            $args = [
                'post_type' => 'development',
                'posts_per_page' => -1,
                'tax_query' => [
                    'relation' => 'AND',
                    [
                        'taxonomy' => 'locality',
                        'terms' => $locality->slug,
                        'field' => 'slug',
                    ]
                ]
            ];
        } else {
            $args = [
                'post_type' => 'listing',
                'posts_per_page' => -1,
                'tax_query' => [
                    'relation' => 'AND',
                    [
                        'taxonomy' => 'locality',
                        'terms' => $locality->slug,
                        'field' => 'slug',
                    ],
                    [
                        'taxonomy' => 'listing_status',
                        'terms' => $allowed_listing_statues,
                        'field' => 'slug',
                    ],
                    [
                        'taxonomy' => 'ra_feature',
                        'terms' => 'published-on-ra',
                        'field' => 'slug',
                    ]
                ]
            ];
        }

        $query = new \WP_Query($args);
        return $query->found_posts >= 1 ? true : false;
    }

    public function getStates($content_type)
    {
        $transient_name = 'ra_broker_sites_search_localities_' . $content_type;

        if (($result = get_transient($transient_name)) === false) {
            $result = array_map(function($state) use ($content_type) {
                $localities = array_map(function($locality) use ($content_type) {
                    return [
                        'label' => $locality->name,
                        'value' => $locality->slug,
                        'selected' => false,
                        'hasListings' => $this->checkLocalityHasListings($locality, $content_type)
                    ];
                }, get_terms([
                    'taxonomy' => 'locality',
                    'hide_empty' => true,
                    'parent' => $state->term_id,
                ]) ?? []);

                return [
                    'label' => $state->name,
                    'localities' => array_filter($localities, function($locality) {
                        return $locality['hasListings'];
                    })
                ];
            }, get_terms([
                'taxonomy' => 'locality',
                'hide_empty' => true,
                'parent' => 0,
            ]) ?? []);

            set_transient($transient_name, $result, 3600);
        }

        return $result;
    }
}
