<?php
/*
Plugin Name: Jobs
Plugin URI: https://github.com/mindstellar/shopclass-plugin-jobs
Description: Publish jobs with salary ranges and closing dates. Accept private applications and review candidates.
Version: 1.0.0-beta1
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
use mindstellar\database\Db;
use mindstellar\jobs\Admin;
use mindstellar\jobs\Applications;
use mindstellar\jobs\Interviews;
use mindstellar\jobs\Pipeline;
use mindstellar\jobs\Employers;
use mindstellar\jobs\Resume;
use mindstellar\jobs\SavedSearches;
use mindstellar\jobs\Settings;
use mindstellar\jobs\Listings;
use mindstellar\jobs\StructuredData;
use mindstellar\migration\MigrationRunner;
use mindstellar\seo\event\ListingTypesCollecting;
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
    osc_set_preference('schema', '5', 'jobs', 'INTEGER');
    osc_reset_preferences();
}

osc_register_plugin(osc_plugin_path(__FILE__), 'jobs_install');
osc_add_hook(osc_plugin_path(__FILE__) . '_uninstall', static function (): void {
    Applications::uninstall();
    Listings::uninstall();
    MigrationRunner::forPlugin('jobs')->forget();
    Db::execute('DELETE FROM ' . DB_TABLE_PREFIX . 't_preference WHERE s_section = ?', ['jobs']);
    osc_kv_delete_group('jobs');
    osc_kv_delete_group(Employers::GROUP);
    osc_kv_delete_group(SavedSearches::GROUP);
    osc_reset_preferences();
});

if ((int) osc_get_preference('schema', 'jobs') < 5 && osc_plugin_is_enabled(osc_plugin_relative_path(__FILE__))) {
    try {
        jobs_install();
    } catch (Throwable $error) {
        error_log('Jobs upgrade failed: ' . $error->getMessage());
        define('JOBS_UPGRADE_FAILED', true);
        osc_add_hook('init_admin', static function (): void {
            osc_add_flash_error_message(__('Jobs could not finish updating. Check the database log.', 'jobs'), 'admin');
        });

        return;
    }
}

osc_add_hook('init', [Resume::class, 'maybePurge']);
osc_add_hook('cron_hourly', [Resume::class, 'purge']);
osc_add_hook('user_edit_completed', [Employers::class, 'profileChanged']);
osc_add_hook('delete_user', [Employers::class, 'forget']);
Settings::register();
Admin::register();
osc_add_hook(osc_plugin_path(__FILE__) . '_configure', static function (): void {
    osc_redirect_to(Admin::url(Admin::OVERVIEW));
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
        Employers::forget($event->userId());
        Listings::refreshVisibility();
    }
});

Listings::register();
if (class_exists(ListingTypesCollecting::class)) {
    Container::root()->get(Dispatcher::class)->listen(ListingTypesCollecting::class, [StructuredData::class, 'register']);
}
Applications::register();
Interviews::register();
Pipeline::register();
SavedSearches::register();
