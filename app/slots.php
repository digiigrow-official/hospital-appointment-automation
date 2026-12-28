<?php
declare(strict_types=1);

function doctor(int $id): ?array
{
    return row('SELECT d.*, p.name AS department FROM doctors d JOIN departments p ON p.id = d.department_id
                WHERE d.id = ? AND d.active = 1 AND p.active = 1', [$id]);
}

function on_leave(int $doctorId, string $date): bool
{
    return (bool) val('SELECT 1 FROM leaves WHERE doctor_id = ? AND ? BETWEEN date_from AND date_to LIMIT 1', [$doctorId, $date]);
}

/**
 * Free slot times ('HH:MM') for a doctor on a date.
 * $lead = minutes from now before a slot can be booked.
 */
function free_slots(array $doctor, string $date, DateTimeImmutable $now, int $lead = 30, int $ignoreAppt = 0): array
{
    if (on_leave((int) $doctor['id'], $date)) return [];
    $weekday = (int) date('N', strtotime($date));
    $blocks = rows('SELECT start_time, end_time FROM schedules WHERE doctor_id = ? AND weekday = ? ORDER BY start_time', [$doctor['id'], $weekday]);
    $taken = q("SELECT appt_time FROM appointments WHERE doctor_id = ? AND appt_date = ? AND status <> 'Cancelled' AND id <> ?",
        [$doctor['id'], $date, $ignoreAppt])->fetchAll(PDO::FETCH_COLUMN);
    $taken = array_map(fn($t) => strtotime("$date $t"), $taken);

    $earliest = $now->getTimestamp() + $lead * 60;
    $step = max(1, (int) $doctor['slot_min']) * 60;
    $free = [];
    foreach ($blocks as $b) {
        $end = strtotime("$date {$b['end_time']}");
        for ($t = strtotime("$date {$b['start_time']}"); $t + $step <= $end; $t += $step) {
            // Counting the whole window keeps this right even if slot_min was changed after bookings.
            $used = count(array_filter($taken, fn($x) => $x >= $t && $x < $t + $step));
            if ($t >= $earliest && $used < (int) $doctor['per_slot']) $free[date('H:i', $t)] = true;
        }
    }
    ksort($free);
    return array_keys($free);
}

/** Days in the booking window when the doctor sits, with the free slot count. */
function open_dates(array $doctor, DateTimeImmutable $now, int $lead = 30): array
{
    $weekdays = q('SELECT DISTINCT weekday FROM schedules WHERE doctor_id = ?', [$doctor['id']])->fetchAll(PDO::FETCH_COLUMN);
    $weekdays = array_map('intval', $weekdays);
    $out = [];
    for ($i = 0; $i <= (int) setting('book_days_ahead', '7'); $i++) {
        $d = $now->modify("+$i day");
        $date = $d->format('Y-m-d');
        if (!in_array((int) $d->format('N'), $weekdays, true) || on_leave((int) $doctor['id'], $date)) continue;
        $free = count(free_slots($doctor, $date, $now, $lead));
        if ($i === 0 && $free === 0) continue; // today is over or full
        $out[] = ['date' => $date, 'label' => fmt_date($date), 'free' => $free];
    }
    return $out;
}

/** 'emergency', 'medical' or null, from the clinic's own word lists. */
function guard_text(string $text): ?string
{
    $text = mb_strtolower($text);
    foreach (['emergency' => 'emergency_words', 'medical' => 'medical_words'] as $kind => $key) {
        foreach (preg_split('/[,\n]+/', mb_strtolower(setting($key))) as $w) {
            $w = trim($w);
            if ($w !== '' && str_contains($text, $w)) return $kind;
        }
    }
    return null;
}
