<?php
/*
Plugin Name: Jobs
Description: Publish jobs with salary ranges and closing dates. Accept private applications and review candidates.
Version: 1.0.0
Author: Mindstellar
Author URI: https://mindstellar.com
Short Name: jobs
Requires Shopclass: 7.2.0
Requires PHP: 8.2
Modes: classifieds
*/
declare(strict_types=1);

use mindstellar\container\Container;
use mindstellar\event\Dispatcher;
use mindstellar\jobs\Applications;
use mindstellar\jobs\Listings;
use mindstellar\migration\MigrationRunner;
use mindstellar\user\role\event\UserRoleChanged;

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

osc_add_hook('register_user_roles', static function (): void {
    osc_register_user_role(Listings::EMPLOYER, [
        'label' => __('Employer', 'jobs'),
        'about' => __('Post jobs, review applicants and schedule interviews.', 'jobs'),
        'plugin' => 'Jobs',
        'note_hint' => __('Include your organisation and the roles you plan to fill.', 'jobs'),
        'link' => static fn (): string => osc_user_dashboard_url(),
        'link_label' => __('Manage jobs', 'jobs'),
    ]);
});

Container::root()->get(Dispatcher::class)->listen(UserRoleChanged::class, static function (UserRoleChanged $event): void {
    if ($event->roleId() === Listings::EMPLOYER) {
        Listings::refreshVisibility();
    }
});

Listings::register();
Applications::register();
