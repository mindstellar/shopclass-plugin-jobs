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

final class ListingSettings
{
    public static function groups(): array
    {
        return [
            [
                'title' => __('Job options', 'jobs'),
                'intro' => __('Enter one option per line, up to 16 characters each. Removing an option keeps it on existing jobs.', 'jobs'),
                'fields' => [
                    self::listField('job_types', __('Job types', 'jobs'), JobDetails::defaultTypes()),
                    self::listField('workplaces', __('Workplaces', 'jobs'), JobDetails::defaultModes()),
                ],
            ],
            [
                'title' => __('Pay and applications', 'jobs'),
                'fields' => [
                    [
                        'name' => 'salary_visibility',
                        'label' => __('Salary ranges', 'jobs'),
                        'type' => 'select',
                        'default' => 'public',
                        'options' => [
                            'public' => __('Show on job listings and in search', 'jobs'),
                            'hidden' => __('Only show on the job editing form', 'jobs'),
                        ],
                    ],
                    self::days('default_days', __('Default application period in days', 'jobs'), 30,
                        __('New jobs start with this deadline, up to the maximum. Use 0 to leave it blank.', 'jobs')),
                    self::days('max_days', __('Maximum application period in days', 'jobs'), 0,
                        __('Limit how far ahead employers can set a deadline. Use 0 for no limit.', 'jobs')),
                    [
                        'name' => 'external_apply',
                        'type' => 'select',
                        'label' => __('Application links', 'jobs'),
                        'default' => 'off',
                        'options' => [
                            'off' => __('Accept applications here only', 'jobs'),
                            'on' => __('Allow links to employer websites', 'jobs'),
                        ],
                        'help' => __('Turning links off pauses jobs that use them until the employer switches to this site or links are allowed again.', 'jobs'),
                    ],
                ],
            ],
        ];
    }

    private static function days(string $name, string $label, int $default, string $help): array
    {
        return [
            'name' => $name,
            'label' => $label,
            'type' => 'number',
            'default' => $default,
            'help' => $help,
            'required' => true,
            'attrs' => ['min' => 0, 'max' => 3650, 'step' => 1],
            'sanitize' => static fn (string $value) => ctype_digit($value) ? (int) $value : '',
            'max' => 3650,
        ];
    }

    private static function listField(string $name, string $label, array $defaults): array
    {
        return [
            'name' => $name,
            'label' => $label,
            'type' => 'textarea',
            'default' => implode("\n", array_keys($defaults)),
            'required' => true,
            'attrs' => ['rows' => 4, 'maxlength' => 1024],
            'sanitize' => static fn (string $value) => implode("\n", self::lines($value)),
            'validate' => static function (string $value): ?string {
                $seen = [];
                foreach (self::lines($value) as $line) {
                    $key = mb_strtolower($line);
                    if (!preg_match('/^[\pL\pN][\pL\pN\pM +.()\/-]{0,15}$/uD', $line)) {
                        return __('Use up to 16 characters per option. Start with a letter or number.', 'jobs');
                    }
                    if (isset($seen[$key])) {
                        return __('Each option must be different.', 'jobs');
                    }
                    $seen[$key] = true;
                }

                return null;
            },
        ];
    }

    private static function lines(string $text): array
    {
        return array_filter(array_map('trim', preg_split('/\R/u', $text) ?: []), 'strlen');
    }

    public static function options(string $name, array $defaults, string $current): array
    {
        $options = [];
        foreach (self::lines((string) osc_settings_value('jobs', $name)) as $key) {
            $options[$key] = $defaults[$key] ?? $key;
        }

        if (!$options) {
            $options = $defaults;
        }
        if ($current !== '') {
            $options[$current] = $defaults[$current] ?? $current;
        }

        return $options;
    }

    public static function salaryVisible(): bool
    {
        return osc_settings_value('jobs', 'salary_visibility') === 'public';
    }

    public static function externalAllowed(): bool
    {
        return osc_settings_value('jobs', 'external_apply') === 'on';
    }

    public static function deadline(bool $maximum = false): string
    {
        $limit = (int) osc_settings_value('jobs', 'max_days');
        $days = $maximum ? $limit : (int) osc_settings_value('jobs', 'default_days');
        if ($limit > 0) {
            $days = min($days, $limit);
        }

        return $days > 0 ? date('Y-m-d', strtotime("+$days days")) : '';
    }
}
