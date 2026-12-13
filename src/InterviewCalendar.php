<?php
/*
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\jobs;

use Params;

final class InterviewCalendar
{
    public static function download(): never
    {
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        $id = Params::getParamInt('id');
        $user = Applications::userId();
        $row = $user ? ApplicationStore::find($id, $user, false) ?? ApplicationStore::find($id, $user, true) : null;
        if (!$row || $row['s_stage'] !== 'interview' || !$row['dt_interview'] || $row['s_hold_reason'] !== null) {
            http_response_code(404);
            exit;
        }

        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="interview.ics"');
        echo self::event($row);
        exit;
    }

    public static function event(array $row): string
    {
        $start = strtotime($row['dt_interview'] . ' UTC');
        $end = $start + (int) $row['i_interview_minutes'] * 60;
        $uid = hash('sha256', osc_base_url() . 'interview/' . $row['pk_i_id']);
        $summary = sprintf(__('Interview with %s', 'jobs'), $row['s_company']) . ' — ' . $row['s_title'];
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Shopclass//Jobs//EN',
            'BEGIN:VEVENT',
            'UID:' . $uid,
            'SEQUENCE:' . (int) $row['i_interview_revision'],
            'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            'DTSTART:' . gmdate('Ymd\THis\Z', $start),
            'DTEND:' . gmdate('Ymd\THis\Z', $end),
            'CLASS:PRIVATE',
            'SUMMARY:' . self::text($summary),
        ];
        $notes = self::text((string) $row['s_interview_info']);
        if (Interviews::provider((string) $row['s_meeting_url'])) {
            $link = $row['s_meeting_url'];
            $lines[] = 'URL:' . $link;
            $notes = self::text($link) . ($notes !== '' ? '\n\n' . $notes : '');
        }
        $lines[] = 'DESCRIPTION:' . $notes;
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        $output = '';
        foreach ($lines as $line) {
            // A folded line includes its leading space in the 75-byte limit.
            while (strlen($line) > 75) {
                $chunk = mb_strcut($line, 0, 75, 'UTF-8');
                $output .= $chunk . "\r\n";
                $line = ' ' . substr($line, strlen($chunk));
            }
            $output .= $line . "\r\n";
        }

        return $output;
    }

    private static function text(string $value): string
    {
        return strtr(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), [
            '\\' => '\\\\', "\r\n" => '\n', "\r" => '\n', "\n" => '\n', ';' => '\;', ',' => '\,',
        ]);
    }
}
