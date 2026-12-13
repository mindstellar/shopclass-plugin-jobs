<?php

/*
 * This file is part of the Jobs plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\jobs;

use InvalidArgumentException;
use mindstellar\currency\CurrencyService;
use mindstellar\currency\Money;
use mindstellar\database\Db;
use Params;
use Search;
use Session;

final class Listings
{
    public const EMPLOYER = 'jobs_employer';
    public const TABLE = 't_jobs_listing';

    /** @var array<int,array> Includes misses to keep a page of older listings to one query. */
    private static array $cache = [];

    /** The fields that passed the current listing's validation. */
    private static ?array $pending = null;

    public static function register(): void
    {
        osc_add_hook('item_form', [self::class, 'form']);
        osc_add_hook('item_edit', [self::class, 'form']);
        osc_add_filter('item_prepare_data', [self::class, 'prepare']);
        osc_add_filter('pre_item_add_error', [self::class, 'validate']);
        osc_add_filter('pre_item_edit_error', [self::class, 'validate']);
        osc_add_hook('posted_item', [self::class, 'persist']);
        osc_add_hook('edited_item', [self::class, 'persist']);
        osc_add_hook('item_expiration_updated', [self::class, 'held']);
        osc_add_hook('after_delete_item', static function ($id): void {
            unset(self::$cache[(int) $id]);
        });

        osc_add_hook('search_conditions', [self::class, 'conditions']);
        osc_add_filter('alert_search_params', [self::class, 'alertParams']);
        osc_add_hook('search_form', static function (): void {
            if (!defined('CAREERS_THEME')) {
                self::filters();
            }
        });
        osc_add_filter('listing_row_actions', [self::class, 'actions']);
        osc_add_hook('item_detail', [self::class, 'details']);
        osc_add_hook('header', static function (): void {
            if (osc_is_ad_page() || osc_is_publish_page() || osc_is_edit_page() || osc_is_search_page()) {
                osc_enqueue_style('jobs-listings', osc_plugin_url(dirname(__DIR__) . '/index.php') . 'assets/listings.css');
            }
        }, 1);
    }

    public static function uninstall(): void
    {
        Db::execute('DROP TABLE IF EXISTS ' . DB_TABLE_PREFIX . self::TABLE);
        self::$cache = [];
    }

    public static function prime(array $ids): void
    {
        $missing = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0 && !isset(self::$cache[$id])) {
                $missing[$id] = $id;
            }
        }
        if (!$missing) {
            return;
        }
        $marks = implode(',', array_fill(0, count($missing), '?'));
        $rows = Db::select(
            'SELECT j.*, ' . self::employerCondition('i.fk_i_user_id') . ' AS can_hire FROM ' . DB_TABLE_PREFIX . self::TABLE .
            ' j JOIN ' . DB_TABLE_PREFIX . 't_item i ON i.pk_i_id = j.fk_i_item_id WHERE j.fk_i_item_id IN (' . $marks . ')',
            [self::EMPLOYER, 'held', ...array_values($missing)]
        );
        self::$cache += array_fill_keys($missing, []);
        foreach ($rows as $row) {
            self::$cache[(int) $row['fk_i_item_id']] = JobDetails::read($row) + ['can_hire' => (bool) $row['can_hire']];
        }
    }

    public static function get(int $itemId): array
    {
        $job = self::stored($itemId);
        if (!$job) {
            return [];
        }
        if (!ListingSettings::salaryVisible()) {
            foreach (['low', 'high', 'pay', 'unit', 'unit_label'] as $key) {
                $job[$key] = '';
            }
        }
        if ($job['apply_url'] !== '' && (!ListingSettings::externalAllowed() || !JobDetails::validLink($job['apply_url']))) {
            $job['apply_url'] = '';
            $job['closed'] = true;
        }

        return $job;
    }

    private static function stored(int $itemId): array
    {
        self::prime([$itemId]);

        return self::$cache[$itemId] ?? [];
    }

    /** Core handles visibility. A deadline includes the entire day in the site's time zone. */
    public static function isOpen(int $itemId): bool
    {
        $job = self::get($itemId);

        return !$job || ($job['can_hire'] && !$job['closed'] && $job['deadline'] >= date('Y-m-d'));
    }

    public static function refreshVisibility(): void
    {
        self::$cache = [];
        osc_invalidate_search_cache();
    }

    public static function isEmployer(?int $userId = null): bool
    {
        return osc_user_has_role(self::EMPLOYER, $userId);
    }

    public static function actions(array $actions, array $item): array
    {
        $id = (int) ($item['pk_i_id'] ?? 0);
        $owner = (int) ($item['fk_i_user_id'] ?? 0);
        if (!$owner || $owner !== Applications::userId() || !self::isEmployer($owner)) {
            return $actions;
        }
        $job = self::stored($id);
        if (!$job || ($job['apply_url'] !== '' && !ListingSettings::externalAllowed()) || $job['deadline'] < date('Y-m-d')) {
            return $actions;
        }
        $actions['jobs_availability'] = [
            'label' => $job['closed'] ? __('Reopen job', 'jobs') : __('Close applications', 'jobs'),
            'url' => Applications::url('submit'),
            'method' => 'post',
            'fields' => ['jobs_action' => $job['closed'] ? 'reopen' : 'close', 'id' => $id],
        ];

        return $actions;
    }

    public static function setClosed(int $id, int $owner, bool $closed): bool
    {
        if (!self::isEmployer($owner)) {
            return false;
        }
        $updated = Db::execute(
            'UPDATE ' . DB_TABLE_PREFIX . self::TABLE . ' j JOIN ' . DB_TABLE_PREFIX . 't_item i ON i.pk_i_id = j.fk_i_item_id
             SET j.b_closed = ? WHERE i.pk_i_id = ? AND i.fk_i_user_id = ? AND j.d_deadline >= ?',
            [(int) $closed, $id, $owner, date('Y-m-d')]
        );
        if (!$updated) {
            return false;
        }
        unset(self::$cache[$id]);
        osc_invalidate_search_cache();

        return true;
    }

    private static function board(): bool
    {
        // API writes can run before the theme declares its features.
        return osc_theme() === 'careers' || !empty(osc_theme_supports('jobs')['board']);
    }

    private static function dedicated(): bool
    {
        return match (osc_settings_value('jobs', 'posting')) {
            'required' => true,
            'optional' => false,
            default => self::board(),
        };
    }

    public static function prepare(array $item): array
    {
        $required = self::dedicated() && Params::getParamString('action') === 'item_add_post';
        if (($required || Params::existParam('job')) && Params::getServerParam('REQUEST_METHOD') === 'POST') {
            $input = Params::getParamArray('job', false, true, false);
            $stored = self::stored((int) ($item['idItem'] ?? 0));
            if (self::dedicated() || Params::getParamInt('jobs_enabled') || $stored) {
                // Keep query separators intact. JobDetails checks the unmodified URL before saving.
                if (isset($input['apply_url'])) {
                    $input['apply_url'] = Params::getParamArray('job', false, false, false)['apply_url'];
                }
                if (!empty($stored['apply_url']) && !ListingSettings::externalAllowed() && empty($input['use_local'])) {
                    $input['apply_url'] = $stored['apply_url'];
                }
                $item['job'] = JobDetails::fields($input);
            }
        }

        return $item;
    }

    public static function validate(string $errors, array $item): string
    {
        self::$pending = null;
        $id = (int) ($item['idItem'] ?? 0);
        $stored = self::stored($id);
        $required = self::dedicated();
        if (!$stored && !$required && !self::board() && !isset($item['job'])) {
            return $errors;
        }
        // ListingInput resolves the owner from the authenticated actor on both web and API saves.
        if (!self::isEmployer((int) ($item['userId'] ?? 0))) {
            return $errors . __('Only employers can publish or edit jobs.', 'jobs') . PHP_EOL;
        }
        if (!isset($item['job'])) {
            return $required && !$stored ? $errors . __('Complete the job details before posting.', 'jobs') . PHP_EOL : $errors;
        }

        $currency = $stored['currency'] ?? JobDetails::currency();
        $job = $item['job'];
        try {
            JobDetails::validate($job, $currency, $stored);
        } catch (InvalidArgumentException $error) {
            return $errors . $error->getMessage() . PHP_EOL;
        }
        if ($job['deadline'] < date('Y-m-d') && $job['deadline'] !== ($stored['deadline'] ?? '')) {
            return $errors . __('Choose today or a later application deadline.', 'jobs') . PHP_EOL;
        }
        if ($errors === '') {
            self::$pending = [
                'id'       => $id,
                'owner'    => (int) ($item['userId'] ?? 0),
                'job'      => $job,
                'currency' => $currency,
            ];
        }

        return $errors;
    }

    /** Held posts get their initial expiration now, but posted_item only runs after payment. */
    public static function held(int $id): void
    {
        if (self::$pending === null || self::$pending['id'] !== 0 || !osc_billing_pay_at_post()) {
            return;
        }
        $held = Db::scalar(
            'SELECT 1 FROM ' . DB_TABLE_PREFIX . 't_item WHERE pk_i_id = ? AND fk_i_user_id = ? AND dt_first_pub_date IS NULL',
            [$id, self::$pending['owner']]
        );
        if ($held) {
            self::persist(['pk_i_id' => $id]);
        }
    }

    public static function persist(array $item): void
    {
        $id = (int) ($item['pk_i_id'] ?? 0);
        $pending = self::$pending;
        if ($pending === null || !$id || ($pending['id'] && $pending['id'] !== $id)) {
            return;
        }
        self::$pending = null;
        self::write($id, $pending['job'], $pending['currency']);
    }

    /** For programmatic imports, including archived jobs. */
    public static function save(int $id, array $data): void
    {
        $job = JobDetails::fields($data);
        $currency = JobDetails::currency();
        JobDetails::validate($job, $currency);
        self::write($id, $job, $currency);
        osc_invalidate_search_cache();
    }

    private static function write(int $id, array $job, string $currency): void
    {
        Db::execute(
            'INSERT INTO ' . DB_TABLE_PREFIX . self::TABLE .
            ' (fk_i_item_id, s_mode, s_type, s_unit, s_currency, i_low, i_high, d_deadline, s_tasks, s_skills, s_apply_url)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
             s_mode = VALUES(s_mode), s_type = VALUES(s_type), s_unit = VALUES(s_unit), s_currency = VALUES(s_currency),
             i_low = VALUES(i_low), i_high = VALUES(i_high), d_deadline = VALUES(d_deadline),
             s_tasks = VALUES(s_tasks), s_skills = VALUES(s_skills), s_apply_url = VALUES(s_apply_url)',
            [
                $id, $job['mode'], $job['type'], $job['unit'], $currency,
                Money::toMicros($job['low']), Money::toMicros($job['high']),
                $job['deadline'], $job['tasks'], $job['skills'], $job['apply_url'] ?? '',
            ]
        );
        unset(self::$cache[$id]);
    }

    public static function form($categoryId = null, $itemId = 0): void
    {
        $stored = self::stored((int) $itemId);
        $job = $stored;
        $optional = !self::dedicated() && !$job;
        if ($optional && !self::isEmployer() && !osc_is_admin_user_logged_in()) {
            return;
        }
        $currency = $job['currency'] ?? JobDetails::currency();
        $symbol = CurrencyService::make()->symbol($currency);
        $minDate = min($job['deadline'] ?? date('Y-m-d'), date('Y-m-d'));
        $form = Session::getInstance()->_getForm('job');
        if (is_array($form) && (int) Session::getInstance()->_getForm('idItem') === (int) $itemId) {
            $job = JobDetails::fields($form);
        }
        require dirname(__DIR__) . '/views/listing-form.php';
    }

    public static function details(): void
    {
        if (defined('CAREERS_THEME')) {
            return;
        }
        $item = osc_item();
        if (is_array($item) && !empty($item['pk_i_id'])) {
            $job = self::get((int) $item['pk_i_id']);
            if ($job) {
                require dirname(__DIR__) . '/views/listing-details.php';
            }
        }
    }

    private static function choices(): array
    {
        $pay = [];
        foreach (['year' => [50000, 75000, 100000], 'hour' => [20, 30, 40]] as $unit => $amounts) {
            foreach ($amounts as $minimum) {
                $pay[$unit . '-' . $minimum] = [$unit, $minimum];
            }
        }

        $choices = [
            'jobMode' => [__('Workplace', 'jobs'), JobDetails::modes()],
            'jobType' => [__('Job type', 'jobs'), JobDetails::types()],
            'jobPay'  => [__('Pay', 'jobs'), $pay],
            'jobAge'  => [__('Date posted', 'jobs'), [
                1  => __('Last 24 hours', 'jobs'),
                7  => __('Last 7 days', 'jobs'),
                30 => __('Last 30 days', 'jobs'),
            ]],
        ];
        if (!ListingSettings::salaryVisible()) {
            unset($choices['jobPay']);
        }

        return $choices;
    }

    private static function labelledChoices(): array
    {
        $choices = self::choices();
        foreach ($choices as $name => [$label, $options]) {
            if ($name === 'jobPay') {
                $symbol = CurrencyService::make()->symbol(JobDetails::currency());
                $decimals = Money::decimals(JobDetails::currency());
                foreach ($options as $key => [$unit, $minimum]) {
                    $options[$key] = sprintf(
                        __('%1$s+ / %2$s', 'jobs'),
                        JobDetails::amount(Money::toMicros($minimum), $symbol, $decimals),
                        JobDetails::units()[$unit]
                    );
                }
            }
            $choices[$name] = [$label, $options];
        }

        return $choices;
    }

    public static function filterLabels(array $params): array
    {
        $result = [];
        foreach (self::labelledChoices() as $key => [, $options]) {
            $value = $params[$key] ?? '';
            if (is_scalar($value) && isset($options[$value])) {
                $result[] = $options[$value];
            }
        }

        return $result;
    }

    public static function filters(): void
    {
        foreach (self::labelledChoices() as $name => [$label, $options]) {
            $selected = Params::getParamString($name);
            require dirname(__DIR__) . '/views/listing-filter.php';
        }
    }

    public static function alertParams(array $params, array $request): array
    {
        if (($request['jobsOnly'] ?? null) === '1') {
            $params['jobsOnly'] = '1';
        }
        foreach (self::choices() as $key => [, $options]) {
            $value = $request[$key] ?? '';
            if (is_scalar($value) && isset($options[(string) $value])) {
                $params[$key] = (string) $value;
            }
        }

        return $params;
    }

    /** Read role membership in bulk for previews and searches. Actions use osc_user_has_role(). */
    private static function employerCondition(string $owner): string
    {
        return 'EXISTS (SELECT 1 FROM ' . DB_TABLE_PREFIX . 't_user_role r JOIN ' . DB_TABLE_PREFIX .
            't_user u ON u.pk_i_id = r.fk_i_user_id WHERE r.fk_i_user_id = ' . $owner .
            ' AND r.s_role = ? AND r.s_state = ? AND u.b_active = 1 AND u.b_enabled = 1)';
    }

    /** Filter before pagination. Ordinary classifieds have no Jobs row. */
    public static function openCondition(string $itemIdColumn, bool $jobsOnly = false): array
    {
        if (!preg_match('/^([a-zA-Z0-9_]+)\.pk_i_id$/D', $itemIdColumn, $matches)) {
            throw new InvalidArgumentException('Expected a qualified item id column.');
        }
        $owner = $matches[1] . '.fk_i_user_id';

        [$open, $args] = self::openJob('j', $owner);

        if ($jobsOnly) {
            return [
                'EXISTS (SELECT 1 FROM ' . DB_TABLE_PREFIX . self::TABLE .
                ' j WHERE j.fk_i_item_id = ' . $itemIdColumn . ' AND ' . $open . ')',
                $args,
            ];
        }

        return [
            'NOT EXISTS (SELECT 1 FROM ' . DB_TABLE_PREFIX . self::TABLE .
            ' j WHERE j.fk_i_item_id = ' . $itemIdColumn . ' AND NOT (' . $open . '))',
            $args,
        ];
    }

    private static function openJob(string $alias, string $owner): array
    {
        $condition = "$alias.b_closed = 0 AND $alias.d_deadline >= ? AND " . self::employerCondition($owner);
        $args = [date('Y-m-d'), self::EMPLOYER, 'held'];
        if (!ListingSettings::externalAllowed()) {
            $condition .= " AND $alias.s_apply_url = ?";
            $args[] = '';
        }

        return [$condition, $args];
    }

    public static function onlyOpen(Search $search): void
    {
        $search->addCondition(...self::openCondition(DB_TABLE_PREFIX . 't_item.pk_i_id'));
    }

    public static function conditions(array $params, Search $search): void
    {
        $values = self::alertParams([], $params);
        $item = DB_TABLE_PREFIX . 't_item';
        if (($params['jobsOnly'] ?? '') === '1' || isset($values['jobMode']) || isset($values['jobType']) || isset($values['jobPay'])) {
            $search->addJoinTable('jobs', DB_TABLE_PREFIX . self::TABLE . ' jobs', 'jobs.fk_i_item_id = ' . $item . '.pk_i_id', 'INNER');
            $search->addCondition(...self::openJob('jobs', $item . '.fk_i_user_id'));
        } else {
            self::onlyOpen($search);
        }
        if (isset($values['jobMode'])) {
            $search->addCondition('jobs.s_mode = ?', [$values['jobMode']]);
        }
        if (isset($values['jobType'])) {
            $search->addCondition('jobs.s_type = ?', [$values['jobType']]);
        }
        if (isset($values['jobPay'])) {
            [$unit, $amount] = explode('-', $values['jobPay']);
            $search->addCondition(
                'jobs.s_currency = ? AND jobs.s_unit = ? AND jobs.i_low >= ?',
                [JobDetails::currency(), $unit, Money::toMicros($amount)]
            );
        }
        if (isset($values['jobAge'])) {
            $from = date('Y-m-d H:i:00', time() - (int) $values['jobAge'] * 86400);
            $search->addCondition($item . '.dt_first_pub_date >= ?', [$from]);
        }
    }
}
