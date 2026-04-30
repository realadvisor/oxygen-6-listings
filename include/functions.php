<?php

// Block direct access to file
defined( 'ABSPATH' ) or die( 'Not Authorized!' );

class RealAdvisor_Oxygen_RealEstate_Functions {

    public function __construct() {
      add_filter( 'upload_mimes', [ $this, 'custom_mime_types' ]);
      add_filter( 'wp_check_filetype_and_ext', [ $this, 'fix_svg_mime_type' ], 10, 4 );
      add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
      add_action( 'wp_enqueue_scripts', [ $this, 'brokersites_enqueue_scripts' ]);
      
      // Prevent WPML from corrupting Oxygen data
      $this->prevent_wpml_oxygen_corruption();
    }


    // Enqueue the Splide.js script and CSS.
    public function enqueue_scripts() {
      // Define the paths to your Splide.js and CSS files
      $splide_js_path = 'https://cdn.jsdelivr.net/npm/@splidejs/splide@4.1.4/dist/js/splide.min.js';
      $splide_css_path = 'https://cdn.jsdelivr.net/npm/@splidejs/splide@4.1.4/dist/css/splide.min.css';

      // Enqueue the Splide.js script
      wp_enqueue_script( 'splide-js', $splide_js_path, array(), '4.1.4', true );
      // Enqueue the Splide.css styles
      wp_enqueue_style( 'splide-css', $splide_css_path, array(), '4.1.4' );
    }

    // Add custom mime types for upload.
    public function custom_mime_types($mimes) {
        // Allow SVG files
        $mimes['svg'] = 'image/svg+xml';
        $mimes['webp'] = 'image/webp';
        $mimes['mp4'] = 'video/mp4';

        return $mimes;
    }

    // Fix for SVG upload issues in some WordPress versions
    function fix_svg_mime_type($data, $file, $filename, $mimes) {
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        if ($ext === 'svg') {
            $data['ext'] = 'svg';
            $data['type'] = 'image/svg+xml';
        }
        return $data;
    }

    public function brokersites_enqueue_scripts() {
      wp_enqueue_script('jquery');

      // Enqueue your custom script
      wp_enqueue_script(
          'brokersites-custom',
          RAOXY6_DIRECTORY_URL . '/assets/src/js/custom.js', // Adjust the path as needed
          array('jquery'), // jQuery as a dependency
          '1.0.0',
          true // Load in footer
      );

      // Localize script with translatable strings
      wp_localize_script('brokersites-custom', 'BrokersitesData', [
          'readMore' => __('Read more', 'brokersites-oxygen'),
          'readLess' => __('Read less', 'brokersites-oxygen'),
      ]);


        // Localize the script with translations
        wp_set_script_translations( 'brokersites-custom', 'brokersites-oxygen', plugin_dir_path(__FILE__) . 'languages' );
    }

    /**
     * Prevent WPML from corrupting Oxygen data during main language saves
     */
    private function prevent_wpml_oxygen_corruption() {
        // Hook into save_post with high priority to run before Oxygen
        add_action('save_post', [$this, 'protect_wpml_languages_during_oxygen_save'], 5, 3);
        
        // Hook after Oxygen save to restore WPML functionality
        add_action('save_post', [$this, 'restore_wpml_after_oxygen_save'], 15, 3);
        
        // Additional safety: prevent Oxygen from modifying other language posts
        add_filter('oxygen_vsb_save_post_data', [$this, 'filter_oxygen_save_data'], 10, 2);
    }

    /**
     * Protect WPML languages during Oxygen main language saves
     */
    public function protect_wpml_languages_during_oxygen_save($post_id, $post, $update) {
        // Only run for Oxygen templates and when Oxygen is active
        if (!$this->is_oxygen_template($post) || !$this->is_oxygen_editor_active()) {
            return;
        }

        // Check if this is the main language
        if (!$this->is_main_language($post_id)) {
            return;
        }

        // Store current WPML state
        $this->wpml_state = [
            'filters_removed' => false,
            'original_filters' => []
        ];

        // Temporarily remove WPML filters that could interfere
        $this->remove_wpml_filters();
        
        // Log the protection action
        error_log("WPML protection activated for Oxygen save on post {$post_id}");
    }

    /**
     * Restore WPML functionality after Oxygen save
     */
    public function restore_wpml_after_oxygen_save($post_id, $post, $update) {
        // Only run for Oxygen templates and when Oxygen is active
        if (!$this->is_oxygen_template($post) || !$this->is_oxygen_editor_active()) {
            return;
        }

        // Check if this is the main language
        if (!$this->is_main_language($post_id)) {
            return;
        }

        // Restore WPML filters
        $this->restore_wpml_filters();
        
        // Validate that other languages weren't corrupted
        $this->validate_language_integrity($post_id);
        
        // Log the restoration
        error_log("WPML functionality restored after Oxygen save on post {$post_id}");
    }

    /**
     * Filter Oxygen save data to prevent cross-language corruption
     */
    public function filter_oxygen_save_data($data, $post_id) {
        // Only allow saving to the current post, never to other languages
        if (isset($data['ID']) && $data['ID'] != $post_id) {
            error_log("Oxygen attempted to save to different post ID: {$data['ID']} vs {$post_id}");
            return false;
        }

        // Ensure ct_template meta only gets saved to current post
        if (isset($data['meta_input']['ct_template'])) {
            // Double-check this is the correct post
            $current_lang = $this->get_post_language($post_id);
            if ($current_lang && $current_lang !== $this->get_main_language()) {
                error_log("Preventing Oxygen from saving ct_template to non-main language: {$post_id}");
                unset($data['meta_input']['ct_template']);
            }
        }

        return $data;
    }

    /**
     * Check if post is an Oxygen template
     */
    private function is_oxygen_template($post) {
        return $post && $post->post_type === 'ct_template';
    }

    /**
     * Check if Oxygen editor is currently active
     */
    private function is_oxygen_editor_active() {
        return defined('CT_VERSION') && 
               (isset($_GET['ct_builder']) || 
                (isset($_POST['action']) && $_POST['action'] === 'oxygen_save_post'));
    }

    /**
     * Check if post is in main language
     */
    private function is_main_language($post_id) {
        if (!function_exists('icl_object_id')) {
            return true; // WPML not active
        }

        $main_lang = $this->get_main_language();
        $post_lang = $this->get_post_language($post_id);
        
        return $post_lang === $main_lang;
    }

    /**
     * Get main language
     */
    private function get_main_language() {
        if (!function_exists('icl_object_id')) {
            return 'en'; // Default fallback
        }
        
        return apply_filters('wpml_current_language', 'en');
    }

    /**
     * Get post language
     */
    private function get_post_language($post_id) {
        if (!function_exists('icl_object_id')) {
            return 'en'; // Default fallback
        }
        
        return apply_filters('wpml_post_language', 'en', $post_id);
    }

    /**
     * Temporarily remove WPML filters
     */
    private function remove_wpml_filters() {
        if (!function_exists('icl_object_id')) {
            return;
        }

        // Store original filters
        global $wp_filter;
        $this->wpml_state['original_filters'] = [];
        
        // Remove WPML post meta filters temporarily
        if (isset($wp_filter['update_post_metadata'])) {
            $this->wpml_state['original_filters']['update_post_metadata'] = $wp_filter['update_post_metadata'];
            unset($wp_filter['update_post_metadata']);
        }
        
        if (isset($wp_filter['add_post_metadata'])) {
            $this->wpml_state['original_filters']['add_post_metadata'] = $wp_filter['add_post_metadata'];
            unset($wp_filter['add_post_metadata']);
        }

        $this->wpml_state['filters_removed'] = true;
    }

    /**
     * Restore WPML filters
     */
    private function restore_wpml_filters() {
        if (!function_exists('icl_object_id') || !$this->wpml_state['filters_removed']) {
            return;
        }

        global $wp_filter;
        
        // Restore original filters
        if (isset($this->wpml_state['original_filters']['update_post_metadata'])) {
            $wp_filter['update_post_metadata'] = $this->wpml_state['original_filters']['update_post_metadata'];
        }
        
        if (isset($this->wpml_state['original_filters']['add_post_metadata'])) {
            $wp_filter['add_post_metadata'] = $this->wpml_state['original_filters']['add_post_metadata'];
        }

        $this->wpml_state['filters_removed'] = false;
    }

    /**
     * Validate that other languages weren't corrupted
     */
    private function validate_language_integrity($main_post_id) {
        if (!function_exists('icl_object_id')) {
            return;
        }

        // Get all translations of this post
        $translations = apply_filters('wpml_get_element_translations', [], 
            apply_filters('wpml_element_trid', null, $main_post_id, 'post_ct_template'), 
            'post_ct_template'
        );

        foreach ($translations as $lang => $translation) {
            if ($lang === $this->get_main_language()) {
                continue; // Skip main language
            }

            // Check if ct_template meta is intact
            $ct_template = get_post_meta($translation->element_id, 'ct_template', true);
            if (empty($ct_template)) {
                error_log("WARNING: ct_template meta missing for language {$lang} post {$translation->element_id}");
                continue;
            }

            // Validate JSON structure
            if (!$this->is_valid_json($ct_template)) {
                error_log("ERROR: Corrupted ct_template JSON detected for language {$lang} post {$translation->element_id}");
                
                // Attempt to restore from revision
                $this->restore_from_revision($translation->element_id);
            }
        }
    }

    /**
     * Check if string is valid JSON
     */
    private function is_valid_json($string) {
        if (!is_string($string)) {
            return false;
        }
        
        json_decode($string);
        return json_last_error() === JSON_ERROR_NONE;
    }

    /**
     * Restore post from latest revision if corruption detected
     */
    private function restore_from_revision($post_id) {
        $revisions = wp_get_post_revisions($post_id, ['numberposts' => 1]);
        
        if (!empty($revisions)) {
            $latest_revision = array_shift($revisions);
            $revision_meta = get_post_meta($latest_revision->ID, 'ct_template', true);
            
            if ($this->is_valid_json($revision_meta)) {
                update_post_meta($post_id, 'ct_template', $revision_meta);
                error_log("Restored ct_template from revision for post {$post_id}");
            }
        }
    }

}

new RealAdvisor_Oxygen_RealEstate_Functions;

