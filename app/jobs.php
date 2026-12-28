<?php
declare(strict_types=1);

/**
 * Everything time-based. Safe to run as often as you like: dedupe keys
 * stop any message being queued twice.
 */
function run_jobs(DateTimeImmutable $now): array
{
    $sent = ['reminder_24h' => 0, 'reminder_30m' => 0, 'followup' => 0, 'doctor_daily' => 0, 'weekly_report' => 0];
    $today = $now->format('Y-m-d');
    $ts = $now->getTimestamp();

    // Unsent messages that are now out of date.
    q("UPDATE messages m JOIN appointments a ON a.id = m.appointment_id SET m.status = 'expired'
       WHERE m.status = 'pending' AND m.template IN ('appt_confirmed','reminder_24h','reminder_30m','doctor_leave') AND TIMESTAMP(a.appt_date, a.appt_time) < ?", [sql_time($now)]);
    q("UPDATE messages SET status = 'expired' WHERE status = 'pending' AND created_at < ?", [sql_time($now->modify('-3 day'))]);

    // Reminders: 24 hours and 30 minutes before (up to 5 early, so a run every 5 minutes is on time).
    $upcoming = rows(APPT_SQL . "WHERE a.status IN ('Booked','Confirmed') AND a.appt_date BETWEEN ? AND ?", [$today, $now->modify('+2 day')->format('Y-m-d')]);
    foreach ($upcoming as $a) {
        if (on_leave((int) $a['doctor_id'], $a['appt_date'])) continue; // they were asked to pick another slot
        $at = strtotime("{$a['appt_date']} {$a['appt_time']}");
        $mins = ($at - $ts) / 60;
        $notice = ($at - strtotime($a['booked_at'])) / 60; // how early it was booked
        $slot = "{$a['id']}:{$a['appt_date']} {$a['appt_time']}";
        if ($mins <= 1455 && $mins > 1200 && $notice >= 1440) $sent['reminder_24h'] += (int) message_patient('reminder_24h', $a, "r24:$slot", [], $now);
        if ($mins <= 35 && $mins > 5 && $notice > 35) $sent['reminder_30m'] += (int) message_patient('reminder_30m', $a, "r30:$slot", [], $now);
    }

    // Follow-ups from 10 AM: two days before, and one last nudge two days after.
    if ((int) $now->format('G') >= 10) {
        foreach (followups_due($now->modify('+2 day')->format('Y-m-d')) as $a) {
            $days = (int) round((strtotime($a['followup_date']) - strtotime($today)) / 86400);
            $kind = $days >= 0 ? 'followup_reminder' : ($days <= -2 && $days >= -5 ? 'followup_last' : null);
            if (!$kind) continue;
            $sent['followup'] += (int) message_patient($kind, $a, "$kind:{$a['id']}",
                ['date' => fmt_date($a['followup_date']), 'link' => full_url('index.php?f=' . $a['manage_key'])], $now);
        }
    }

    // Each doctor's day: 30 minutes before their first OPD session. Counts only, no names.
    $doctors = rows("SELECT d.*, MIN(s.start_time) AS opens FROM doctors d JOIN schedules s ON s.doctor_id = d.id AND s.weekday = ?
                     WHERE d.active = 1 AND d.phone <> '' GROUP BY d.id", [(int) $now->format('N')]);
    foreach ($doctors as $d) {
        $opens = strtotime("$today {$d['opens']}");
        if ($ts < $opens - 1800 || $ts > $opens || on_leave((int) $d['id'], $today)) continue;
        $day = row("SELECT COUNT(*) n, MIN(appt_time) first,
                    COALESCE(SUM(EXISTS(SELECT 1 FROM appointments b WHERE b.patient_id = a.patient_id AND b.doctor_id = a.doctor_id AND b.status = 'Done' AND b.followup_date IS NOT NULL AND b.appt_date < a.appt_date)),0) f
                    FROM appointments a WHERE doctor_id = ? AND appt_date = ? AND status <> 'Cancelled'", [$d['id'], $today]);
        $sent['doctor_daily'] += (int) queue_message('doctor_daily', $d['phone'],
            ['count' => $day['n'], 'first' => $day['first'] ? fmt_time($day['first']) : '–', 'followups' => $day['f']],
            ['dedupe' => "dd:{$d['id']}:$today", 'now' => $now]);
    }

    // Owner's report: Monday from 9 AM, for the previous Monday to Sunday.
    if ($now->format('N') === '1' && (int) $now->format('G') >= 9 && ($owner = setting('owner_phone'))) {
        $s = report_stats($now->modify('-7 day')->format('Y-m-d'), $now->modify('-1 day')->format('Y-m-d'));
        $src = implode(', ', array_map(fn($k, $v) => "$k $v", array_keys($s['by_source']), $s['by_source']));
        $sent['weekly_report'] += (int) queue_message('weekly_report', $owner, [
            'total' => $s['total'], 'sources' => $src ?: '–', 'noshow' => $s['noshow'], 'noshow_rate' => $s['noshow_rate'],
            'reschedules' => $s['reschedules'], 'wait' => $s['avg_wait'] === null ? '–' : $s['avg_wait'] . ' min',
            'rating' => $s['rating'] ? "{$s['rating']}★ ({$s['ratings']})" : '–', 'busiest' => $s['busiest'] ?? '–',
        ], ['dedupe' => "wr:$today", 'now' => $now]);
    }
    return $sent;
}

/** Run the jobs from the open Queue page, at most once a minute across all screens. */
function run_jobs_if_due(DateTimeImmutable $now): void
{
    q("INSERT IGNORE INTO settings (name, value) VALUES ('jobs_last_run', '')");
    $mine = q("UPDATE settings SET value = ? WHERE name = 'jobs_last_run' AND value <= ?", [sql_time($now), sql_time($now->modify('-1 minute'))])->rowCount();
    if ($mine) run_jobs($now);
}
