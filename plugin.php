<?php

/**
 * Plugin Name: Brokersites Oxygen 6
 * Plugin URI: https://realadvisor.com
 * Description: Oxygen 6 plugin for Brokersites for building with Oxygen 6s' Element Studio.
 * Author: RealAdvisor
 * Author URI: https://realadvisor.com
 * License: GPLv2
 * Text Domain: breakdance
 * Domain Path: /languages/
 * Version: 0.0.1
 */

namespace RealAdvisorBrokersites;

use function Breakdance\Util\getDirectoryPathRelativeToPluginFolder;

add_action('breakdance_loaded', function () {
    \Breakdance\ElementStudio\registerSaveLocation(
        getDirectoryPathRelativeToPluginFolder(__DIR__) . '/elements',
        'RealAdvisorBrokersites',
        'element',
        'Realadvisor Elements',
        false
    );

    \Breakdance\ElementStudio\registerSaveLocation(
        getDirectoryPathRelativeToPluginFolder(__DIR__) . '/macros',
        'RealAdvisorBrokersites',
        'macro',
        'Realadvisor Macros',
        false,
    );

    \Breakdance\ElementStudio\registerSaveLocation(
        getDirectoryPathRelativeToPluginFolder(__DIR__) . '/presets',
        'RealAdvisorBrokersites',
        'preset',
        'Realadvisor Presets',
        false,
    );
},
    // register elements before loading them
    9
);
