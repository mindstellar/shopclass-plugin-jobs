<?php
/*
Plugin Name: Jobs
Description: Publish jobs with salary ranges and closing dates. Accept private applications and review candidates.
Version: 1.0.0
Author: Mindstellar
Author URI: https://mindstellar.com
Short Name: jobs
Requires Shopclass: 7.1.8
Requires PHP: 8.2
Modes: classifieds
*/
declare(strict_types=1);

use mindstellar\jobs\Applications;
use mindstellar\jobs\Listings;
use mindstellar\migration\MigrationRunner;

if (!defined('ABS_PATH')) {
    exit;
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'mindstellar\\jobs\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $path = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

function jobs_install(): void
{
    $runner = MigrationRunner::forPlugin('jobs');
    $runner->ensureLedger();
    $result = $runner->run();
    if (!$result['ok']) {
        error_log('Jobs migration failed: ' . $result['error']);
        throw new RuntimeException(__('Could not create the Jobs tables. Check the database log.', 'jobs'));
    }
    osc_set_preference('schema', '2', 'jobs', 'INTEGER');
    osc_reset_preferences();
}

osc_register_plugin(osc_plugin_path(__FILE__), 'jobs_install');
osc_add_hook(osc_plugin_path(__FILE__) . '_uninstall', static function (): void {
    Applications::uninstall();
    Listings::uninstall();
    MigrationRunner::forPlugin('jobs')->forget();
    osc_delete_preference('schema', 'jobs');
    osc_delete_preference('posting', 'jobs');
    osc_reset_preferences();
});

osc_register_settings_page('jobs', [
    'title' => __('Jobs', 'jobs'),
    'menu' => 'plugins',
    'fields' => [[
        'name' => 'posting',
        'label' => __('Job details on the post form', 'jobs'),
        'type' => 'select',
        'default' => 'auto',
        'options' => [
            'auto' => __('Required on job board themes', 'jobs'),
            'required' => __('Required on every listing', 'jobs'),
            'optional' => __('Optional on new listings', 'jobs'),
        ],
    ]],
]);
osc_add_hook(osc_plugin_path(__FILE__) . '_configure', static function (): void {
    osc_redirect_to(osc_settings_page_url('jobs'));
});

Listings::register();
Applications::register();
