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

final class JobDetails
{
    public const MAX_TEXT = 5000;

    public static function modes(string $current = ''): array
    {
        return ListingSettings::options('workplaces', self::defaultModes(), $current);
    }

    public static function defaultModes(): array
    {
        return [
            'On-site' => __('On-site', 'jobs'),
            'Hybrid'  => __('Hybrid', 'jobs'),
            'Remote'  => __('Remote', 'jobs'),
        ];
    }

    public static function types(string $current = ''): array
    {
        return ListingSettings::options('job_types', self::defaultTypes(), $current);
    }

    public static function defaultTypes(): array
    {
        return [
            'Full-time' => __('Full-time', 'jobs'),
            'Part-time' => __('Part-time', 'jobs'),
            'Contract'  => __('Contract', 'jobs'),
        ];
    }

    public static function units(): array
    {
        return [
            'year' => __('year', 'jobs'),
            'hour' => __('hour', 'jobs'),
        ];
    }

    public static function currency(): string
    {
        return strtoupper((string) osc_currency() ?: 'USD');
    }

    /** Only keep the fields the form can write. */
    public static function fields(array $data): array
    {
        $fields = [];
        foreach (['mode', 'type', 'unit', 'low', 'high', 'deadline', 'tasks', 'skills', 'apply_url'] as $key) {
            $fields[$key] = is_scalar($data[$key] ?? null) ? trim((string) $data[$key]) : '';
        }

        return $fields;
    }

    public static function validLink(string $url): bool
    {
        if (strlen($url) > 2048 || str_contains($url, '\\') || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $parts = parse_url($url);

        return strtolower($parts['scheme'] ?? '') === 'https' && !isset($parts['user']) && !isset($parts['pass']);
    }

    public static function validate(array $job, string $currency, array $stored = []): void
    {
        $modes = self::modes($stored['mode'] ?? '');
        $types = self::types($stored['type'] ?? '');
        if (!isset($modes[$job['mode']], $types[$job['type']], self::units()[$job['unit']])) {
            throw new InvalidArgumentException(__('Choose a workplace, job type and pay period.', 'jobs'));
        }

        $url = $job['apply_url'] ?? '';
        if ($url !== '' && (!self::validLink($url) || (!ListingSettings::externalAllowed() && $url !== ($stored['apply_url'] ?? '')))) {
            throw new InvalidArgumentException(__('Use an allowed HTTPS application link without a username or password.', 'jobs'));
        }

        $decimals = Money::decimals($currency);
        $fraction = $decimals === 0 ? '' : '(?:\.[0-9]{1,' . $decimals . '})?';
        foreach (['low', 'high'] as $key) {
            if (!preg_match('/^[0-9]{1,9}' . $fraction . '$/D', $job[$key]) || Money::toMicros($job[$key]) <= 0) {
                throw new InvalidArgumentException(__('Enter a positive minimum and maximum salary.', 'jobs'));
            }
        }
        if (Money::toMicros($job['low']) > Money::toMicros($job['high'])) {
            throw new InvalidArgumentException(__('Maximum pay must be at least the minimum.', 'jobs'));
        }

        if (!preg_match('/^([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})$/D', $job['deadline'], $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new InvalidArgumentException(__('Enter a valid application deadline.', 'jobs'));
        }

        $max = ListingSettings::deadline(true);
        if ($max !== '' && $job['deadline'] > $max && $job['deadline'] !== ($stored['deadline'] ?? '')) {
            throw new InvalidArgumentException(sprintf(__('Choose a deadline on or before %s.', 'jobs'), $max));
        }
        foreach (['tasks', 'skills'] as $key) {
            if ($job[$key] === '' || mb_strlen($job[$key]) > self::MAX_TEXT) {
                throw new InvalidArgumentException(sprintf(
                    __('Add responsibilities and requirements, up to %d characters each.', 'jobs'),
                    self::MAX_TEXT
                ));
            }
        }
    }

    public static function amount(int $micros, string $symbol, int $decimals): string
    {
        $text = Money::display($micros, $symbol, $decimals);
        $whole = intdiv($micros, Money::MICROS);
        if ($whole < 1000 || (string) osc_locale_thousands_sep() !== '') {
            return $text;
        }

        // Some language packs ship without a thousands separator.
        $separator = osc_locale_dec_point() === ',' ? '.' : ',';

        return str_replace((string) $whole, number_format($whole, 0, '', $separator), $text);
    }

    public static function read(array $row): array
    {
        $currency = $row['s_currency'];
        $symbol = CurrencyService::make()->symbol($currency);
        $decimals = Money::decimals($currency);
        $low = (int) $row['i_low'];
        $high = (int) $row['i_high'];
        $pay = self::amount($low, $symbol, $decimals);
        if ($low !== $high) {
            $pay .= ' – ' . self::amount($high, $symbol, $decimals);
        }

        return [
            'mode'       => $row['s_mode'],
            'type'       => $row['s_type'],
            'unit'       => $row['s_unit'],
            'currency'   => $currency,
            'low'        => Money::fromMicros($low, $decimals),
            'high'       => Money::fromMicros($high, $decimals),
            'deadline'   => $row['d_deadline'],
            'closed'     => (bool) $row['b_closed'],
            'tasks'      => $row['s_tasks'],
            'skills'     => $row['s_skills'],
            'apply_url'  => $row['s_apply_url'] ?? '',
            'mode_label' => self::defaultModes()[$row['s_mode']] ?? $row['s_mode'],
            'type_label' => self::defaultTypes()[$row['s_type']] ?? $row['s_type'],
            'unit_label' => self::units()[$row['s_unit']] ?? '',
            'pay'        => $pay,
        ];
    }
}
