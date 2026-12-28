<?php
declare(strict_types=1);

/** Numbers for one period, used by the Reports page and the Monday message. */
function report_stats(string $from, string $to): array
{
    $list = rows(APPT_SQL . 'WHERE a.appt_date BETWEEN ? AND ?', [$from, $to]);
    $kept = array_filter($list, fn($a) => $a['status'] !== 'Cancelled');
    $noshow = array_filter($kept, fn($a) => $a['status'] === 'No-show');

    $waits = [];
    $bySource = $byDoctor = $byHour = [];
    foreach ($kept as $a) {
        if ($a['arrived_at'] && $a['consult_at']) $waits[] = (strtotime($a['consult_at']) - strtotime($a['arrived_at'])) / 60;
        $bySource[$a['source']] = ($bySource[$a['source']] ?? 0) + 1;
        $byDoctor[$a['doctor']] = ($byDoctor[$a['doctor']] ?? 0) + 1;
        $slot = date('D', strtotime($a['appt_date'])) . ' ' . date('g A', strtotime($a['appt_time']));
        $byHour[$slot] = ($byHour[$slot] ?? 0) + 1;
    }
    arsort($bySource); arsort($byDoctor); arsort($byHour);

    // Compare no-shows between patients who confirmed and those who never replied, over finished visits.
    $finished = array_filter($kept, fn($a) => $a['source'] !== 'Walk-in' && in_array($a['status'], ['Done', 'No-show'], true));
    $rate = function (array $set) {
        $n = count($set);
        return ['n' => $n, 'rate' => $n ? round(100 * count(array_filter($set, fn($a) => $a['status'] === 'No-show')) / $n, 1) : null];
    };

    $fb = row('SELECT COUNT(*) n, ROUND(AVG(f.rating),1) avg FROM feedback f JOIN appointments a ON a.id = f.appointment_id WHERE a.appt_date BETWEEN ? AND ?', [$from, $to]);
    $fu = row("SELECT COUNT(*) due, COALESCE(SUM(EXISTS(SELECT 1 FROM appointments b WHERE b.patient_id = a.patient_id AND b.doctor_id = a.doctor_id
                 AND b.appt_date > a.appt_date AND b.status = 'Done')),0) kept
               FROM appointments a WHERE a.status = 'Done' AND a.followup_date BETWEEN ? AND ?", [$from, $to]);

    return [
        'total' => count($kept),
        'cancelled' => count($list) - count($kept),
        'noshow' => count($noshow),
        'noshow_rate' => $kept ? round(100 * count($noshow) / count($kept), 1) : 0,
        'reschedules' => array_sum(array_column($list, 'reschedules')),
        'avg_wait' => $waits ? (int) round(array_sum($waits) / count($waits)) : null,
        'by_source' => $bySource, 'by_doctor' => $byDoctor, 'busiest' => array_key_first($byHour),
        'confirmed' => $rate(array_filter($finished, fn($a) => $a['confirmed_at'] !== null)),
        'unconfirmed' => $rate(array_filter($finished, fn($a) => $a['confirmed_at'] === null)),
        'rating' => $fb['avg'], 'ratings' => (int) $fb['n'],
        'followups_due' => (int) $fu['due'], 'followups_kept' => (int) $fu['kept'],
    ];
}
