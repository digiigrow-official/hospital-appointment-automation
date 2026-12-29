<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/layout.php';
require_login();
$tab = in_array(input('show'), ['sent', 'expired'], true) ? input('show') : 'pending';
handle_post('admin/messages.php', function () {
    $sent = input('do') === 'sent';
    q("UPDATE messages SET status = ?, sent_at = ? WHERE id = ? AND status = 'pending'", [$sent ? 'sent' : 'expired', $sent ? sql_time(now()) : null, (int) input('id')]);
    return $sent ? 'Marked as sent.' : 'Message skipped.';
});
$list = rows('SELECT m.*, p.name patient FROM messages m LEFT JOIN patients p ON p.id = m.patient_id WHERE m.status = ? ORDER BY m.id DESC LIMIT 200', [$tab]);
admin_header('Messages');
?>
<p class="text-secondary">Until the WhatsApp API is connected, open each message in WhatsApp, press send there, then mark it as sent here.</p>
<ul class="nav nav-tabs mb-3"><?php foreach (['pending' => 'To send', 'sent' => 'Sent', 'expired' => 'Not sent'] as $k => $l): ?>
<li class="nav-item"><a class="nav-link <?= $tab === $k ? 'active' : '' ?>" href="?show=<?= $k ?>"><?= $l ?></a></li><?php endforeach ?></ul>
<div class="table-panel wide"><?php if (!$list): ?><div class="empty"><?= $tab === 'pending' ? 'Nothing to send.' : 'No messages here.' ?></div><?php else: ?>
<table class="table"><thead><tr><th>To</th><th>Message</th><th>Created</th><th></th></tr></thead><tbody>
<?php foreach ($list as $m): ?><tr class="align-top"><td class="main"><?= e($m['patient'] ?? 'Clinic staff') ?><br><span class="text-secondary"><?= e($m['phone']) ?></span></td>
<td class="full"><div class="msg small"><?= e($m['body']) ?></div></td><td class="text-nowrap small"><?= e(date('j M, g:i A', strtotime($m['created_at']))) ?></td>
<td class="text-end text-nowrap"><?php if ($tab === 'pending'): ?><form method="post" class="d-inline-flex gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $m['id'] ?>">
<?php if ($m['phone'] !== ''): ?><a class="btn btn-sm btn-primary" target="_blank" rel="noopener" href="<?= e(wa_link($m['phone'], $m['body'])) ?>">Open in WhatsApp</a><?php endif ?>
<button class="btn btn-sm btn-outline-primary" name="do" value="sent">Mark sent</button><button class="btn btn-sm btn-outline-secondary" name="do" value="skip">Skip</button></form><?php endif ?></td></tr><?php endforeach ?>
</tbody></table><?php endif ?></div>
<?php admin_footer();
