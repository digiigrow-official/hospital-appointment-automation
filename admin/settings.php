<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/layout.php';
require_login('admin');
$fields = [
    'clinic_name' => ['Clinic name', ''], 'address_map' => ['Address and Google Maps link', 'You can enter both, with a space between them. Sent with confirmations and reminders.'],
    'reception_phone' => ['Reception mobile', 'Shown to patients and used for emergency alerts.'], 'owner_phone' => ['Owner mobile', 'Gets the Monday report and low ratings.'],
    'review_link' => ['Google review link', 'Shown after a patient gives feedback.'], 'book_days_ahead' => ['Days open for online booking', ''],
    'emergency_words' => ['Emergency words', 'Separate with commas. A booking whose reason contains one of these is stopped, and the patient is told to call 108. Agree this list with your doctors.'],
    'medical_words' => ['Medical question words', 'Separate with commas. The booking goes through, with a note that only the doctor can answer.'],
];
handle_post('admin/settings.php', function () use ($fields) {
    $v = [];
    foreach ($fields as $k => $_) $v[$k] = input($k);
    if ($v['clinic_name'] === '') throw new UserError('Please enter the clinic name.');
    foreach (['reception_phone', 'owner_phone'] as $k) if ($v[$k] !== '') $v[$k] = clean_phone($v[$k]);
    if ($v['review_link'] !== '' && !preg_match('#^https?://#', $v['review_link'])) throw new UserError('The review link must start with https://');
    if (!ctype_digit($v['book_days_ahead']) || $v['book_days_ahead'] < 1 || $v['book_days_ahead'] > 60) throw new UserError('Days open for booking must be between 1 and 60.');
    if (trim($v['emergency_words'], " ,\n") === '') throw new UserError('Keep at least one emergency word.');
    foreach ($v as $k => $x) q('INSERT INTO settings (name, value) VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$k, $x]);
    return 'Settings saved.';
});
admin_header('Settings');
?>
<form method="post" class="panel" style="max-width:760px"><?= csrf_field() ?>
<?php foreach ($fields as $k => [$label, $help]): ?><div class="mb-3"><label class="form-label" for="<?= $k ?>"><?= $label ?></label>
<?php if (str_ends_with($k, '_words')): ?><textarea class="form-control" rows="4" id="<?= $k ?>" name="<?= $k ?>"><?= e(setting($k)) ?></textarea><?php else: ?><input class="form-control" id="<?= $k ?>" name="<?= $k ?>" value="<?= e(setting($k)) ?>"><?php endif ?>
<?php if ($help): ?><div class="form-text"><?= $help ?></div><?php endif ?></div><?php endforeach ?>
<button class="btn btn-primary">Save settings</button></form>
<?php admin_footer();
