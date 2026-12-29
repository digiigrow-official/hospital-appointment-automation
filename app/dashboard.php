<?php
declare(strict_types=1);

/** Number of appointments the doctors sitting on a date can take. */
function day_capacity(string $date): int
{
    $blocks = rows('SELECT d.slot_min, d.per_slot, s.start_time, s.end_time FROM schedules s JOIN doctors d ON d.id = s.doctor_id
        WHERE d.active = 1 AND s.weekday = ? AND NOT EXISTS(SELECT 1 FROM leaves l WHERE l.doctor_id = d.id AND ? BETWEEN l.date_from AND l.date_to)',
        [(int) date('N', strtotime($date)), $date]);
    $n = 0;
    foreach ($blocks as $b) {
        $mins = (strtotime("$date {$b['end_time']}") - strtotime("$date {$b['start_time']}")) / 60;
        $n += (int) floor($mins / max(1, (int) $b['slot_min'])) * (int) $b['per_slot'];
    }
    return $n;
}

/** Consultation fees for finished visits. Fees are not stored per visit, so this uses each doctor's current fee. */
function fees_between(string $from, string $to): int
{
    return (int) val("SELECT COALESCE(SUM(d.fee),0) FROM appointments a JOIN doctors d ON d.id = a.doctor_id WHERE a.status = 'Done' AND a.appt_date BETWEEN ? AND ?", [$from, $to]);
}

/** Change in percent, or null when there is nothing to compare with. */
function change_pct(int $new, int $old): ?float { return $old ? round(100 * ($new - $old) / $old, 1) : null; }

/** Everything on the admin dashboard, for the $days days up to and including $now. Longer periods are grouped by week. */
function dashboard_stats(int $days, DateTimeImmutable $now): array
{
    $today = $now->format('Y-m-d');
    $first = $now->setTime(0, 0)->modify('-' . ($days - 1) . ' day');
    $from = $first->format('Y-m-d');
    $step = $days > 31 ? 7 : 1;

    $byDay = array_column(rows("SELECT a.appt_date, SUM(a.status <> 'Cancelled') scheduled, SUM(a.status = 'Done') completed, SUM(IF(a.status = 'Done', d.fee, 0)) fees
        FROM appointments a JOIN doctors d ON d.id = a.doctor_id WHERE a.appt_date BETWEEN ? AND ? GROUP BY a.appt_date", [$from, $today]), null, 'appt_date');
    $trend = ['labels' => [], 'titles' => [], 'scheduled' => [], 'completed' => [], 'fees' => []];
    for ($i = 0; $i < $days; $i += $step) {
        $start = $first->modify("+$i day");
        $sum = ['scheduled' => 0, 'completed' => 0, 'fees' => 0];
        for ($j = 0; $j < $step; $j++) {
            $r = $byDay[$start->modify("+$j day")->format('Y-m-d')] ?? [];
            foreach ($sum as $k => $_) $sum[$k] += (int) ($r[$k] ?? 0);
        }
        $trend['labels'][] = $start->format($days === 7 ? 'D' : 'j M');
        $trend['titles'][] = $step === 1 ? $start->format('D j M') : $start->format('j M') . ' to ' . $start->modify('+6 day')->format('j M');
        foreach ($sum as $k => $n) $trend[$k][] = $n;
    }

    // Each patient seen in the period counts once.
    $ages = ['0–12' => 12, '13–25' => 25, '26–40' => 40, '41–60' => 60, 'Over 60' => 200];
    $people = ['labels' => array_keys($ages), 'Male' => array_fill(0, 5, 0), 'Female' => array_fill(0, 5, 0), 'left_out' => 0];
    foreach (rows("SELECT p.age, p.gender FROM patients p WHERE EXISTS(SELECT 1 FROM appointments a WHERE a.patient_id = p.id AND a.status <> 'Cancelled' AND a.appt_date BETWEEN ? AND ?)", [$from, $today]) as $p) {
        if ($p['age'] === null || !in_array($p['gender'], ['Male', 'Female'], true)) { $people['left_out']++; continue; }
        $i = 0;
        foreach (array_values($ages) as $i => $max) if ($p['age'] <= $max) break;
        $people[$p['gender']][$i]++;
    }

    $monthStart = $now->format('Y-m-01');
    $lastMonth = new DateTimeImmutable("$monthStart -1 month");
    $lastMonthTo = $lastMonth->format('Y-m-') . sprintf('%02d', min((int) $now->format('j'), (int) $lastMonth->format('t')));
    $feesMonth = fees_between($monthStart, $today);
    $feesPeriod = array_sum($trend['fees']);
    $booked = fn(string $d) => (int) val("SELECT COUNT(*) FROM appointments WHERE appt_date = ? AND status <> 'Cancelled'", [$d]);
    $capacity = day_capacity($today);
    $s = report_stats($from, $today);
    $finished = $s['noshow'] + array_sum($trend['completed']);

    return [
        'from' => $from, 'to' => $today, 'trend' => $trend, 'people' => $people, 'report' => $s,
        'patients' => (int) val('SELECT COUNT(*) FROM patients'),
        'patients_new' => (int) val('SELECT COUNT(*) FROM patients WHERE created_at >= ?', [$monthStart]),
        'doctors' => (int) val('SELECT COUNT(*) FROM doctors WHERE active = 1'),
        'doctors_today' => (int) val('SELECT COUNT(DISTINCT d.id) FROM doctors d JOIN schedules s ON s.doctor_id = d.id AND s.weekday = ?
            WHERE d.active = 1 AND NOT EXISTS(SELECT 1 FROM leaves l WHERE l.doctor_id = d.id AND ? BETWEEN l.date_from AND l.date_to)', [(int) $now->format('N'), $today]),
        'today' => $booked($today), 'last_week' => $booked($now->modify('-7 day')->format('Y-m-d')),
        'fees_month' => $feesMonth, 'fees_month_vs' => '1–' . (int) substr($lastMonthTo, -2) . ' ' . $lastMonth->format('M'), 'fees_month_change' => change_pct($feesMonth, fees_between($lastMonth->format('Y-m-d'), $lastMonthTo)),
        'fees_period' => $feesPeriod,
        'fees_period_change' => change_pct($feesPeriod, fees_between($first->modify("-$days day")->format('Y-m-d'), $first->modify('-1 day')->format('Y-m-d'))),
        'completed' => array_sum($trend['completed']),
        'slots_filled' => $capacity ? min(100, (int) round(100 * $booked($today) / $capacity)) : null,
        'turned_up' => $finished ? (int) round(100 * ($finished - $s['noshow']) / $finished) : null,
        'followups_kept' => $s['followups_due'] ? (int) round(100 * $s['followups_kept'] / $s['followups_due']) : null,
    ];
}
