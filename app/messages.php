<?php
declare(strict_types=1);

/**
 * All patient and staff message texts live here. Placeholders are {name}.
 * Never put an illness, test or medicine in a message.
 */
const TEMPLATES = [
    'appt_confirmed'    => "✅ Appointment confirmed\n{patient} · {doctor} ({department})\n{date}, {time} · Token {token}\n{address}\nTime badalna ya cancel karna ho: {link}",
    'reminder_24h'      => "🔔 Appointment reminder: {date}, {time}, {doctor}. Token {token}. Aa rahe hain?\nConfirm / time badlein / cancel: {link}",
    'reminder_30m'      => "🔔 Aaj {time}, {doctor}. Token {token}.\n{address}\nLate ho rahe hain to batayein: {link}",
    'appt_cancelled'    => "Aapki appointment cancel ho gayi hai: {doctor}, {date}, {time}.\nDobara book karein: {book_link}",
    'doctor_leave'      => "{doctor} {date} ko uplabdh nahi hain. Naya slot ya doosre doctor chunein: {link}",
    'slot_freed'        => "{doctor} ke paas {date} ko ek slot khaali hua hai. Pehle aayein, pehle paayein: {link}",
    'feedback'          => "Aapka experience kaisa raha? ⭐ Rating dein: {link}",
    'followup_reminder' => "📅 {doctor} ne {date} ko follow-up kaha tha. Slot book karein: {link}",
    'followup_last'     => "📅 {doctor} ke saath aapka follow-up {date} ko tha. Abhi bhi book kar sakte hain: {link}",
    'doctor_daily'      => "Aaj {count} appointments, pehla {first}. Follow-ups: {followups}.",
    'low_rating'        => "⚠ {rating}★ feedback, {doctor}, token {token} ({date}). Comment: {comment}",
    'emergency_alert'   => "🚨 Emergency word in an online booking. Call now: {name}, {phone}.",
    'weekly_report'     => "Pichhla hafta: {total} appointments ({sources}). No-shows: {noshow} ({noshow_rate}%). Reschedules: {reschedules}. Avg waiting: {wait}. Feedback: {rating}. Busiest: {busiest}.",
];

/** Add a message to the outbox. Returns false if this dedupe key was already used. */
function queue_message(string $template, string $phone, array $params, array $o = []): bool
{
    $clinic = setting('clinic_name', 'Clinic');
    $reception = setting('reception_phone');
    $body = TEMPLATES[$template];
    foreach ($params as $k => $v) $body = str_replace('{' . $k . '}', (string) $v, $body);
    $body = preg_replace("/\n{2,}/", "\n", $body);
    $body .= "\n– $clinic" . ($reception ? " · $reception" : '');

    $st = q(
        'INSERT INTO messages (template, phone, body, params, patient_id, appointment_id, dedupe_key, created_at)
         VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id = id',
        [$template, $phone, $body, json_encode($params, JSON_UNESCAPED_UNICODE), $o['patient_id'] ?? null,
         $o['appointment_id'] ?? null, $o['dedupe'] ?? null, sql_time($o['now'] ?? now())]
    );
    return $st->rowCount() === 1;
}

/** Message a patient about one appointment, only if they gave consent. */
function message_patient(string $template, array $a, ?string $dedupe = null, array $extra = [], ?DateTimeImmutable $now = null): bool
{
    if (!$a['consent']) return false;
    return queue_message($template, $a['phone'], $extra + [
        'patient' => $a['patient'], 'doctor' => $a['doctor'], 'department' => $a['department'],
        'date' => fmt_date($a['appt_date']), 'time' => fmt_time($a['appt_time']), 'token' => $a['token'],
        'address' => setting('address_map'),
        'link' => full_url('manage.php?k=' . $a['manage_key']),
        'book_link' => full_url('index.php'),
    ], ['patient_id' => $a['patient_id'], 'appointment_id' => $a['id'], 'dedupe' => $dedupe, 'now' => $now ?? now()]);
}

/** Ask for feedback once a visit is done, at most once per patient in 60 days. */
function request_feedback(array $a, DateTimeImmutable $now): bool
{
    if (val("SELECT 1 FROM messages WHERE template = 'feedback' AND patient_id = ? AND created_at > ? LIMIT 1",
        [$a['patient_id'], sql_time($now->modify('-60 day'))])) return false;
    return message_patient('feedback', $a, "fb:{$a['id']}", ['link' => full_url('feedback.php?k=' . $a['manage_key'])], $now);
}

/** Drop unsent messages that a cancel or reschedule has made wrong. */
function expire_messages(int $appointmentId): void
{
    q("UPDATE messages SET status = 'expired' WHERE appointment_id = ? AND status = 'pending'", [$appointmentId]);
}

/** Click-to-chat link that opens WhatsApp with the text already filled in. */
function wa_link(string $phone, string $body): string
{
    return 'https://wa.me/91' . $phone . '?text=' . rawurlencode($body);
}
