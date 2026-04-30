<?php
namespace RealAdvisor\Oxygen\RealEstate\Classes;

class WPAllImportIntegration {
    public function __construct() {
        // Hook into WP All Import events with proper priority
        add_action('pmxi_saved_post', [$this, 'updateSpatialIndex'], 10, 1);
        add_action('pmxi_after_xml_import', [$this, 'updateAllSpatialIndexes'], 10, 1);
        add_action('pmxi_before_delete_post', [$this, 'cleanupSpatialIndex'], 10, 1);

        // Add action to allow manual update via wp-admin
        add_action('admin_post_update_spatial_indexes', [$this, 'handleManualUpdate']);
        add_action('admin_notices', [$this, 'addManualUpdateButton']);
    }

    /**
     * Add manual update button to wp-admin
     */
    public function addManualUpdateButton() {
        // Only show on listings page
        $screen = get_current_screen();
        if ($screen->post_type !== 'listing') return;

        ?>
        <div class="notice notice-info">
            <p>
                <?php _e('If listings are not appearing on the map, you can manually update the spatial indexes:', 'brokersites-oxygen'); ?>
                <a href="<?php echo admin_url('admin-post.php?action=update_spatial_indexes'); ?>" class="button button-primary">
                    <?php _e('Update Spatial Indexes', 'brokersites-oxygen'); ?>
                </a>
            </p>
        </div>
        <?php
    }

    /**
     * Handle manual update request
     */
    public function handleManualUpdate() {
        $this->updateAllSpatialIndexes();
        wp_redirect(admin_url('edit.php?post_type=listing&spatial_indexes_updated=1'));
        exit;
    }

    /**
     * Update spatial index for a single post
     */
    public function updateSpatialIndex($post_id) {
        if (get_post_type($post_id) !== 'listing') {
            return;
        }

        global $wpdb;

        // Get latitude and longitude
        $latitude = get_post_meta($post_id, 'latitude', true);
        $longitude = get_post_meta($post_id, 'longitude', true);

        // Validate coordinates
        if (!$this->isValidCoordinate($latitude, $longitude)) {
            return;
        }

        try {
            // Ensure the columns exist first
            $this->ensureSpatialColumn();

            // First update lat/lng columns
            $wpdb->query($wpdb->prepare("
                UPDATE {$wpdb->postmeta}
                SET
                    listing_lat = %f,
                    listing_lng = %f
                WHERE post_id = %d
                AND meta_key IN ('latitude', 'longitude')
            ", $latitude, $longitude, $post_id));

            // Then update the POINT column
            $wpdb->query($wpdb->prepare("
                UPDATE {$wpdb->postmeta}
                SET listing_location = ST_PointFromText(%s)
                WHERE post_id = %d
                AND meta_key IN ('latitude', 'longitude')
            ", "POINT($longitude $latitude)", $post_id));

        } catch (\Exception $e) {
            error_log('Error updating spatial index: ' . $e->getMessage());
        }
    }

    /**
     * Update all spatial indexes after import completes
     */
    public function updateAllSpatialIndexes($import_id = null) {
        global $wpdb;

        try {
            // Ensure the column exists
            $this->ensureSpatialColumn();

            // Update all listing locations
            $wpdb->query("
                UPDATE {$wpdb->postmeta} pm1
                INNER JOIN {$wpdb->postmeta} pm2 ON pm1.post_id = pm2.post_id
                INNER JOIN {$wpdb->posts} p ON p.ID = pm1.post_id
                SET pm1.listing_location = ST_PointFromText(CONCAT(
                    'POINT(',
                    CAST(NULLIF(TRIM(pm2.meta_value), '') AS DECIMAL(10,6)),
                    ' ',
                    CAST(NULLIF(TRIM(pm1.meta_value), '') AS DECIMAL(10,6)),
                    ')'
                ))
                WHERE p.post_type = 'listing'
                AND pm1.meta_key = 'latitude'
                AND pm2.meta_key = 'longitude'
                AND pm1.meta_value REGEXP '^-?[0-9]+\\.?[0-9]*$'
                AND pm2.meta_value REGEXP '^-?[0-9]+\\.?[0-9]*$'
            ");

        } catch (\Exception $e) {
            error_log('Error updating all spatial indexes: ' . $e->getMessage());
        }
    }

    /**
     * Clean up spatial index when a post is deleted
     */
    public function cleanupSpatialIndex($post_id) {
        if (get_post_type($post_id) !== 'listing') {
            return;
        }

        global $wpdb;

        try {
            $wpdb->query($wpdb->prepare("
                UPDATE {$wpdb->postmeta}
                SET listing_location = NULL
                WHERE post_id = %d
                AND meta_key IN ('latitude', 'longitude')
            ", $post_id));
        } catch (\Exception $e) {
            // Silent fail
        }
    }

    /**
     * Ensure the spatial column exists
     */
    private function ensureSpatialColumn() {
        global $wpdb;

        try {
            // First ensure the basic columns exist
            $wpdb->query("
                ALTER TABLE {$wpdb->postmeta}
                ADD COLUMN IF NOT EXISTS listing_lat DECIMAL(10,6) NULL,
                ADD COLUMN IF NOT EXISTS listing_lng DECIMAL(10,6) NULL,
                ADD INDEX IF NOT EXISTS idx_listing_coords (listing_lat, listing_lng)
            ");

            // Then check if POINT column exists
            $column_exists = $wpdb->get_var("
                SELECT COUNT(*)
                FROM information_schema.columns
                WHERE table_schema = DATABASE()
                AND table_name = '{$wpdb->postmeta}'
                AND column_name = 'listing_location'
            ");

            if (!$column_exists) {
                // Add the POINT column and spatial index
                $wpdb->query("
                    ALTER TABLE {$wpdb->postmeta}
                    ADD COLUMN listing_location POINT NULL,
                    ADD SPATIAL INDEX idx_listing_location (listing_location)
                ");
            }

            // Update lat/lng columns from meta values
            $wpdb->query("
                UPDATE {$wpdb->postmeta} pm1
                INNER JOIN {$wpdb->postmeta} pm2 ON pm1.post_id = pm2.post_id
                SET
                    pm1.listing_lat = CAST(NULLIF(TRIM(pm1.meta_value), '') AS DECIMAL(10,6)),
                    pm1.listing_lng = CAST(NULLIF(TRIM(pm2.meta_value), '') AS DECIMAL(10,6))
                WHERE pm1.meta_key = 'latitude'
                AND pm2.meta_key = 'longitude'
                AND pm1.meta_value REGEXP '^-?[0-9]+\\.?[0-9]*$'
                AND pm2.meta_value REGEXP '^-?[0-9]+\\.?[0-9]*$'
            ");

            // Update POINT column from lat/lng columns
            $wpdb->query("
                UPDATE {$wpdb->postmeta}
                SET listing_location = ST_PointFromText(CONCAT(
                    'POINT(',
                    listing_lng,
                    ' ',
                    listing_lat,
                    ')'
                ))
                WHERE listing_lat IS NOT NULL
                AND listing_lng IS NOT NULL
                AND listing_location IS NULL
            ");

        } catch (\Exception $e) {
            error_log('Error ensuring spatial columns: ' . $e->getMessage());
        }
    }

    /**
     * Validate coordinates
     */
    private function isValidCoordinate($lat, $lng) {
        return is_numeric($lat) && is_numeric($lng) &&
               $lat >= -90 && $lat <= 90 &&
               $lng >= -180 && $lng <= 180;
    }
}
