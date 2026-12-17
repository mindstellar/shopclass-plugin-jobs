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

use mindstellar\seo\event\ListingTypesCollecting;
use mindstellar\seo\ListingFacts;

/**
 * Tells search engines a listing is a job (JobPosting), through the core listing type registry.
 */
final class StructuredData
{
    public const TYPE = 'job_posting';

    private const EMPLOYMENT = [
        'Full-time' => 'FULL_TIME',
        'Part-time' => 'PART_TIME',
        'Contract'  => 'CONTRACTOR',
    ];

    public static function register(ListingTypesCollecting $event): void
    {
        $event->add(
            self::TYPE,
            __('Job', 'jobs'),
            static fn (ListingFacts $facts): ?array => self::node($facts, Listings::get($facts->id)),
            static fn (ListingFacts $facts): bool => self::claims(Listings::get($facts->id))
        );
    }

    /**
     * A listing with job details belongs to this plugin, whatever the category says.
     *
     * @param array<string,mixed> $job
     */
    public static function claims(array $job): bool
    {
        return $job !== [];
    }

    /**
     * @param array<string,mixed> $job one listing's fields from Listings::get()
     *
     * @return array<string,mixed>|null
     */
    public static function node(ListingFacts $f, array $job, ?string $today = null): ?array
    {
        $today ??= date('Y-m-d');
        if ($job === [] || !($job['can_hire'] ?? false) || ($job['closed'] ?? true) || (string) ($job['deadline'] ?? '') < $today) {
            return null;
        }
        $remote  = ($job['mode'] ?? '') === 'Remote';
        $address = self::address($f);
        $node    = [
            '@type'              => 'JobPosting',
            'title'              => $f->title,
            'description'        => $f->description,
            'url'                => $f->url,
            'datePosted'         => $f->published,
            'validThrough'       => $job['deadline'] . 'T23:59:59',
            'employmentType'     => self::EMPLOYMENT[$job['type'] ?? ''] ?? null,
            'hiringOrganization' => $f->sellerName === '' ? null : ['@type' => 'Organization', 'name' => $f->sellerName],
            'directApply'        => ($job['apply_url'] ?? '') === '' ? true : null,
            'baseSalary'         => self::salary($job),
        ];
        if ($remote) {
            $node['jobLocationType'] = 'TELECOMMUTE';
            if ($f->country !== '') {
                $node['applicantLocationRequirements'] = ['@type' => 'Country', 'name' => $f->country];
            }
        } elseif ($address !== null) {
            $node['jobLocation'] = ['@type' => 'Place', 'address' => $address];
        }

        return array_filter($node, static fn ($value): bool => $value !== null && $value !== '' && $value !== []);
    }

    /**
     * @param array<string,mixed> $job
     *
     * @return array<string,mixed>|null
     */
    private static function salary(array $job): ?array
    {
        $unit = ['year' => 'YEAR', 'hour' => 'HOUR'][$job['unit'] ?? ''] ?? null;
        if ($unit === null || !is_numeric($job['low'] ?? null) || !is_numeric($job['high'] ?? null) || ($job['currency'] ?? '') === '') {
            return null;
        }

        return [
            '@type'    => 'MonetaryAmount',
            'currency' => $job['currency'],
            'value'    => [
                '@type'    => 'QuantitativeValue',
                'minValue' => (float) $job['low'],
                'maxValue' => (float) $job['high'],
                'unitText' => $unit,
            ],
        ];
    }

    /**
     * @return array<string,string>|null
     */
    private static function address(ListingFacts $f): ?array
    {
        $parts = array_filter([
            'streetAddress'   => $f->street,
            'addressLocality' => $f->city,
            'addressRegion'   => $f->region,
            'postalCode'      => $f->zip,
            'addressCountry'  => $f->country,
        ], static fn (string $value): bool => $value !== '');

        return $parts === [] ? null : ['@type' => 'PostalAddress'] + $parts;
    }
}
