document.addEventListener('DOMContentLoaded', () => {
    'use strict';

    const panel = document.getElementById('jobs-interview');
    if (panel) {
        const form = panel.closest('form');
        const stage = form.elements.namedItem('stage');
        const time = form.elements.namedItem('interview');
        const zone = form.elements.namedItem('interview_zone');
        if (!time.value) {
            const local = Intl.DateTimeFormat().resolvedOptions().timeZone;
            if (Array.from(zone.options).some(option => option.value === local)) zone.value = local;
        }
        function update() {
            const scheduled = stage.value === 'interview';
            panel.hidden = !scheduled;
            panel.open = scheduled;
            time.required = scheduled;
            for (const input of panel.querySelectorAll('input, select, textarea')) input.disabled = !scheduled;
        }
        panel.addEventListener('invalid', () => { panel.open = true; }, true);
        stage.addEventListener('change', update);
        update();
    }

    const locale = document.documentElement.lang.replaceAll('_', '-') || undefined;
    const local = new Intl.DateTimeFormat(locale, {
        year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZoneName: 'short'
    });
    for (const time of document.querySelectorAll('.jobs-appointment time, .jobs-history time, .meeting time')) {
        const date = new Date(time.dateTime);
        if (Number.isNaN(date.getTime())) continue;
        time.textContent = local.format(date);
        const badge = time.closest('.meeting')?.querySelector('.date');
        if (badge) {
            badge.querySelector('small').textContent = date.toLocaleDateString(locale, {month: 'short'}).toLocaleUpperCase(locale);
            badge.querySelector('strong').textContent = date.toLocaleDateString(locale, {day: 'numeric'});
        }
    }
});
