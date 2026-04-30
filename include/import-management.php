<?php
namespace RealAdvisor\Oxygen\RealEstate;

class ImportManagement {
    private $option_name = 'ra_import_cooldowns';
    private $capability = 'edit_others_posts'; // Allow editors and administrators

    public function __construct() {
        // Add the admin bar menu
        add_action('admin_bar_menu', [$this, 'add_toolbar_items'], 100);

        // Handle the import action
        add_action('admin_post_run_import', [$this, 'handleImport']);

        // Add necessary scripts and styles
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /**
     * Add custom styles for the dropdown
     */
    public function enqueue_assets() {
        if (!is_admin_bar_showing() || !current_user_can($this->capability)) {
            return;
        }

        wp_add_inline_style('admin-bar', '
            #wp-admin-bar-ra-imports .ab-sub-wrapper {
                min-width: 400px !important;
            }
            #wp-admin-bar-ra-imports .ab-item {
                height: auto !important;
            }
            #wp-admin-bar-ra-imports .import-item-wrapper {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 5px 0;
            }
            #wp-admin-bar-ra-imports .import-name {
                flex: 1;
                padding-right: 10px;
            }
            #wp-admin-bar-ra-imports .import-status {
                display: block;
                font-size: 11px;
                line-height: 1.2;
                margin-top: 4px;
                opacity: 0.7;
            }
            #wp-admin-bar-ra-imports .button {
                margin: 0 !important;
                padding: 4px 8px !important;
                height: auto !important;
                line-height: 1.4 !important;
                min-height: 26px !important;
                white-space: nowrap !important;
            }
            #wp-admin-bar-ra-imports .button-primary {
                background: #2271b1 !important;
                color: #fff !important;
                border-color: #2271b1 !important;
            }
            #wp-admin-bar-ra-imports .button-primary:hover {
                background: #135e96 !important;
                border-color: #135e96 !important;
            }
            #wp-admin-bar-ra-imports .disabled {
                opacity: 0.7;
                cursor: not-allowed;
            }
            #wp-admin-bar-ra-imports .ab-empty-item {
                cursor: default !important;
            }
        ');
    }

    /**
     * Add the imports dropdown to the toolbar
     */
    public function add_toolbar_items($admin_bar) {
        if (!current_user_can($this->capability)) {
            return;
        }

        // Add the main menu item
        $admin_bar->add_menu(array(
            'id'    => 'ra-imports',
            'title' => __('Import Jobs', 'brokersites-oxygen'),
            'href'  => '#',
            'meta'  => array(
                'title' => __('Run Import Jobs', 'brokersites-oxygen'),
            ),
        ));

        if (!class_exists('\\PMXI_Plugin')) {
            $admin_bar->add_menu(array(
                'id'     => 'ra-imports-not-installed',
                'parent' => 'ra-imports',
                'title'  => __('WP All Import is not installed or activated.', 'brokersites-oxygen'),
                'href'   => '#',
                'meta'   => array(
                    'class' => 'import-error',
                ),
            ));
            return;
        }

        // Get all imports
        $imports = new \PMXI_Import_List();
        $imports->getBy()->convertRecords();

        if ($imports->isEmpty()) {
            $admin_bar->add_menu(array(
                'id'     => 'ra-imports-none',
                'parent' => 'ra-imports',
                'title'  => __('No imports found. Create some imports in WP All Import first.', 'brokersites-oxygen'),
                'href'   => '#',
            ));
            return;
        }

        $cooldowns = get_option($this->option_name, array());

        foreach ($imports as $import) {
            $last_run = isset($cooldowns[$import->id]) ? $cooldowns[$import->id] : 0;
            $can_run = (time() - $last_run) >= 3600;
            $next_run_time = $last_run + 3600;

            $title = '<div class="import-item-wrapper">';
            $title .= '<div class="import-name">';
            $title .= esc_html($import->friendly_name ?: sprintf(__('Import #%d', 'brokersites-oxygen'), $import->id));

            // Add status information
            if ($last_run) {
                $title .= sprintf(
                    '<span class="import-status">%s</span>',
                    esc_html(sprintf(
                        __('Last run: %s', 'brokersites-oxygen'),
                        date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $last_run)
                    ))
                );
            }
            $title .= '</div>';

            // Add the run button
            if ($can_run) {
                $nonce = wp_create_nonce('run_import_' . $import->id);
                $run_url = admin_url('admin-post.php?action=run_import&import_id=' . $import->id . '&_wpnonce=' . $nonce);
                $title .= sprintf(
                    '<a href="%s" class="button button-primary button-small">%s</a>',
                    esc_url($run_url),
                    __('Run Import Now', 'brokersites-oxygen')
                );
            } else {
                $title .= '<div class="button-wrapper">';
                $title .= sprintf(
                    '<span class="button button-secondary button-small disabled">%s</span>',
                    __('Cooling down...', 'brokersites-oxygen')
                );
                $title .= sprintf(
                    '<span class="import-status">%s</span>',
                    esc_html(sprintf(
                        __('Available again at: %s', 'brokersites-oxygen'),
                        date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $next_run_time)
                    ))
                );
                $title .= '</div>';
            }
            $title .= '</div>';

            $admin_bar->add_menu(array(
                'id'     => 'ra-import-' . $import->id,
                'parent' => 'ra-imports',
                'title'  => $title,
                'href'   => '#',
                'meta'   => array(
                    'class' => 'ra-import-item',
                ),
            ));
        }
    }

    /**
     * Handle the import action
     */
    public function handleImport() {
        // Verify user capability
        if (!current_user_can($this->capability)) {
            wp_die(__('You do not have permission to run imports.', 'brokersites-oxygen'));
        }

        // Verify nonce
        $import_id = isset($_GET['import_id']) ? intval($_GET['import_id']) : 0;
        if (!isset($_GET['_wpnonce']) || !wp_verify_nonce($_GET['_wpnonce'], 'run_import_' . $import_id)) {
            wp_die(__('Invalid request.', 'brokersites-oxygen'));
        }

        // Check cooldown
        $cooldowns = get_option($this->option_name, array());
        $last_run = isset($cooldowns[$import_id]) ? $cooldowns[$import_id] : 0;

        if ((time() - $last_run) < 3600) {
            wp_redirect(add_query_arg('error', 'cooldown', wp_get_referer()));
            exit;
        }

        // Get the import to verify it exists
        if (class_exists('\\PMXI_Plugin')) {
            $import = new \PMXI_Import_Record();
            $import->getById($import_id);

            if ($import->isEmpty()) {
                wp_redirect(add_query_arg('error', 'not_found', wp_get_referer()));
                exit;
            }

            // Update cooldown time
            $cooldowns[$import_id] = time();
            update_option($this->option_name, $cooldowns);

            // Schedule the import to run immediately
            $import->set(array(
                'triggered'   => 1,
                'processing' => 0,
                'executing'  => 0,
                'iteration' => (!empty($import->iteration)) ? $import->iteration : 0
            ))->update();

            // Clear any existing scheduled events for this import
            wp_clear_scheduled_hook('pmxi_cron_check_emails');
            wp_clear_scheduled_hook('wp_all_import_feed_update');
            wp_clear_scheduled_hook('pmxi_cron');

            // Schedule the import to run immediately
            wp_schedule_single_event(time(), 'pmxi_cron');

            wp_redirect(add_query_arg('import_started', '1', wp_get_referer()));
            exit;
        }

        wp_redirect(wp_get_referer());
        exit;
    }
}
