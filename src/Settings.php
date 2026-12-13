<?php
/*
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\jobs;

final class Settings
{
    public static function register(): void
    {
        osc_add_filter('admin_form_before_save', static function (array $values, string $page): array {
            if ($page === 'jobs') {
                Resume::preserveCutoff();
            }

            return $values;
        });
        osc_register_settings_page('jobs', [
            'title' => __('Job settings', 'jobs'),
            'intro' => __('Choose how employers post jobs and how the site handles applications.', 'jobs'),
            'menu' => '',
            'after_save' => [Listings::class, 'refreshVisibility'],
            'groups' => [
                [
                    'title' => __('Posting', 'jobs'),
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
                ],
                ...ListingSettings::groups(),
                [
                    'title' => __('Applications', 'jobs'),
                    'fields' => [
                        [
                            'name' => 'employers_apply',
                            'label' => __('Allow employers to apply for other jobs', 'jobs'),
                            'type' => 'checkbox',
                            'default' => true,
                            'help' => __('Turning this off blocks new applications from employer accounts. Previous applications remain available. External sites set their own rules.', 'jobs'),
                        ],
                        [
                            'name' => 'interview_reminders',
                            'type' => 'checkbox',
                            'label' => __('Email candidates before a scheduled interview', 'jobs'),
                            'help' => __('Send one reminder in the 24 hours before the interview.', 'jobs'),
                            'default' => true,
                        ],
                        [
                            'name' => 'notify_status',
                            'type' => 'checkbox',
                            'label' => __('Email candidates when their application stage changes', 'jobs'),
                            'help' => __('Emails link to the application. Interview details and hiring notes stay out of the email.', 'jobs'),
                            'default' => false,
                        ],
                        [
                            'name' => 'resume_mb',
                            'type' => 'number',
                            'label' => __('Maximum PDF size (MB)', 'jobs'),
                            'default' => 2,
                            'required' => true,
                            'attrs' => ['min' => 1, 'max' => 10, 'step' => 1],
                            'validate' => static fn ($v) => preg_match('/^(?:[1-9]|10)$/D', (string) $v)
                                ? null : __('Choose a whole number from 1 to 10.', 'jobs'),
                            'help' => __('The server’s upload limit also applies.', 'jobs'),
                        ],
                        [
                            'name' => 'retention_days',
                            'type' => 'select',
                            'label' => __('Keep resume files for', 'jobs'),
                            'options' => Resume::retentionOptions(),
                            'default' => '0',
                            'help' => __('Applies to existing PDFs too. Files expire after upload or submission and are permanently deleted. Application records stay available.', 'jobs'),
                        ],
                    ],
                ],
            ],
        ]);
    }
}
