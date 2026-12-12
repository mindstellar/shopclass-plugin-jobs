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

if (!defined('ABS_PATH')) {
    exit;
}
?>
<label class="select jobs-filter">
    <select aria-label="<?= osc_esc_html($label) ?>" name="<?= osc_esc_html($name) ?>">
        <option value=""><?= osc_esc_html($label) ?></option>
        <?php foreach ($options as $value => $option) { ?>
            <option value="<?= osc_esc_html((string) $value) ?>"<?= (string) $value === $selected ? ' selected' : '' ?>><?= osc_esc_html($option) ?></option>
        <?php } ?>
    </select>
    <?php if (defined('CAREERS_THEME')) { ?>
        <svg width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true">
            <path d="M2 5l6 6 6-6" stroke="currentColor" stroke-width="1.5"/>
        </svg>
    <?php } ?>
</label>
