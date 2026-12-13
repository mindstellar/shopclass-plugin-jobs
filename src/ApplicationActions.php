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

use DomainException;
use Params;

final class ApplicationActions
{
    public static function handle(): never
    {
        header('Cache-Control: private, no-store');
        if (Params::getServerParam('REQUEST_METHOD') !== 'POST') {
            header('Allow: POST');
            http_response_code(405);
            exit;
        }
        osc_csrf_check();
        $user = Applications::userId();
        if ($user < 1) {
            osc_redirect_to(osc_user_login_url());
        }
        $id = Params::getParamInt('id');
        $action = Params::getParamString('jobs_action');
        $back = match ($action) {
            'apply' => Applications::url('apply', $id),
            'review' => Applications::url('applicant', $id),
            'withdraw' => Applications::url('application', $id),
            'add', 'replace', 'primary', 'remove' => self::profileUrl(),
            default => osc_user_dashboard_url(),
        };
        try {
            switch ($action) {
                case 'close':
                case 'reopen':
                    if (!Listings::setClosed($id, $user, $action === 'close')) {
                        throw new DomainException(__('This job could not be updated. Check the application deadline.', 'jobs'));
                    }
                    osc_add_flash_ok_message($action === 'close' ? __('Applications closed.', 'jobs') : __('Job reopened.', 'jobs'));
                    break;
                case 'apply':
                    $sent = self::apply($id, $user);
                    $back = Applications::url('application', $sent);
                    osc_add_flash_ok_message(__('Application sent.', 'jobs'));
                    break;
                case 'review':
                    self::review($id, $user);
                    osc_add_flash_ok_message(__('Review saved.', 'jobs'));
                    break;
                case 'withdraw':
                    if (Params::getParamString('confirm') !== 'yes' || !ApplicationStore::withdraw($id, $user)) {
                        throw new DomainException(__('This application could not be withdrawn.', 'jobs'));
                    }
                    osc_add_flash_ok_message(__('Application withdrawn.', 'jobs'));
                    break;
                case 'add':
                case 'replace':
                    if ($action === 'replace' && $id < 1) {
                        throw new DomainException(__('This resume is no longer available.', 'jobs'));
                    }
                    Resume::store($user, $action === 'add' ? 0 : $id, Params::getParamString('label', false, true, false), Resume::upload());
                    osc_add_flash_ok_message(__('Resume saved.', 'jobs'));
                    break;
                case 'primary':
                    Resume::makeDefault($user, $id);
                    osc_add_flash_ok_message(__('Default resume updated.', 'jobs'));
                    break;
                case 'remove':
                    if (Params::getParamString('confirm') !== 'yes') {
                        throw new DomainException(__('Confirm that you want to remove this resume.', 'jobs'));
                    }
                    Resume::remove($user, $id);
                    osc_add_flash_ok_message(__('Saved resume removed.', 'jobs'));
                    break;
            }
        } catch (DomainException $e) {
            osc_add_flash_error_message($e->getMessage());
        } catch (\mindstellar\database\DbException $e) {
            error_log('Jobs write failed (' . $e->getCode() . ').');
            osc_add_flash_error_message(__('We could not save your changes. Please try again.', 'jobs'));
        }
        osc_redirect_to($back);
        exit;
    }

    private static function profileUrl(): string
    {
        $url = osc_user_profile_url();
        if (defined('CAREERS_THEME')) {
            $url .= (str_contains($url, '?') ? '&' : '?') . 'view=profile';
        }

        return $url;
    }

    private static function apply(int $id, int $user): int
    {
        $item = Applications::opening($id, $user);
        if (!$item || (int) $item['fk_i_user_id'] !== Params::getParamInt('employer')) {
            throw new DomainException(__('This job is no longer accepting applications.', 'jobs'));
        }
        $name = trim(Params::getParamString('name'));
        $email = Params::getParamEmail('email');
        $note = trim(Params::getParamString('note'));
        if ($name === '' || mb_strlen($name) > 100 || strlen($email) > 254 || $email === '') {
            throw new DomainException(__('Enter a name and a valid email address.', 'jobs'));
        }
        if (mb_strlen($note) > 5000) {
            throw new DomainException(__('Keep your cover note under 5,000 characters.', 'jobs'));
        }
        $file = Resume::upload();
        if (!$file && Params::getParamString('saved') !== '') {
            $file = Resume::selection($user, Params::getParamString('saved'));
        }
        if (!$file || strlen($file['b_pdf']) > Resume::limit()) {
            throw new DomainException(Resume::label());
        }

        return ApplicationStore::submit(
            $id, $user, (int) $item['fk_i_user_id'], $item['s_title'], $item['s_company'],
            $name, $email, $note, $file['s_filename'], $file['b_pdf']
        );
    }

    private static function review(int $id, int $user): void
    {
        $notes = trim(Params::getParamString('notes'));
        $stage = Params::getParamString('stage');
        $info = trim(Params::getParamString('interview_info'));
        if (mb_strlen($notes) > 5000 || mb_strlen($info) > 1000) {
            throw new DomainException(__('Shorten your notes or interview details and try again.', 'jobs'));
        }
        $zone = Params::getParamString('interview_zone') ?: date_default_timezone_get();
        $when = $stage === 'interview' ? self::interviewTime(Params::getParamString('interview'), $zone) : '';
        $minutes = Params::getParamInt('interview_minutes', 30);
        $url = trim(Params::getParamString('meeting_url', false, false, false));
        if ($stage === 'interview') {
            if ($when === '') {
                throw new DomainException(__('Choose an interview date and time.', 'jobs'));
            }
            if (!in_array($minutes, Interviews::DURATIONS, true)) {
                throw new DomainException(__('Choose an interview duration.', 'jobs'));
            }
            if ($url !== '' && !Interviews::provider($url)) {
                throw new DomainException(__('Use an HTTPS meeting link from Zoom, Google Meet or Microsoft Teams.', 'jobs'));
            }
        }
        if (!ApplicationStore::review($id, $user, $stage, $notes, $when, $info, null, $zone, $minutes, $url)) {
            throw new DomainException(__('The review could not be saved. Check the application stage.', 'jobs'));
        }
    }

    public static function interviewTime(string $value, string $zone = ''): string
    {
        if ($value === '') {
            return '';
        }
        $zone = $zone ?: date_default_timezone_get();
        if ($zone !== date_default_timezone_get() && !in_array($zone, \DateTimeZone::listIdentifiers(), true)) {
            throw new DomainException(__('Choose a valid time zone.', 'jobs'));
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new \DateTimeZone($zone));
        if (!$date || $date->format('Y-m-d\TH:i') !== $value || (int) $date->format('Y') < 1000) {
            throw new DomainException(__('Enter a valid interview date and time.', 'jobs'));
        }

        // A repeated local time would otherwise pick one of the two offsets silently.
        $time = $date->getTimestamp();
        $offsets = $date->getTimezone()->getTransitions($time - 86400, $time + 86400);
        foreach ($offsets ?: [] as $transition) {
            $other = $time + $date->getOffset() - $transition['offset'];
            if ($other !== $time && $date->setTimestamp($other)->format('Y-m-d\TH:i') === $value) {
                throw new DomainException(__('This time occurs twice. Choose another time or use UTC.', 'jobs'));
            }
        }

        return gmdate('Y-m-d H:i:s', $time);
    }
}
