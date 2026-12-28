<?php
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';

$key = input('k');
$a = appointment_by_key($key);
$ok = $a && $a['status'] === 'Done';

if ($ok) handle_post('feedback.php?k=' . $key, function () use ($a) {
    $rating = (int) input('rating');
    if ($rating < 1 || $rating > 5) throw new UserError('Please choose a rating.');
    $comment = mb_substr(input('comment'), 0, 500);
    $new = q('INSERT IGNORE INTO feedback (appointment_id, rating, comment, created_at) VALUES (?,?,?,?)',
        [$a['id'], $rating, $comment, sql_time(now())])->rowCount();
    if ($new && $rating <= 3 && ($owner = setting('owner_phone'))) {
        queue_message('low_rating', $owner, ['rating' => $rating, 'doctor' => $a['doctor'], 'token' => $a['token'],
            'date' => fmt_date($a['appt_date']), 'comment' => $comment ?: '–']);
    }
    return 'Thank you for your feedback.';
});

$given = $ok ? row('SELECT * FROM feedback WHERE appointment_id = ?', [$a['id']]) : null;
if (!$ok) http_response_code(404);
public_header('Feedback');
?>
<div class="panel">
<?php if (!$ok): ?>
  <h1 class="h3">Feedback is not open for this visit</h1><p class="mb-0">Check the link in your message.</p>
<?php elseif ($given): ?>
  <h1 class="h3">Your rating: <?= (int) $given['rating'] ?> out of 5</h1>
  <?php // Shown for every rating: Google does not allow asking only happy patients for reviews. ?>
  <?php if (preg_match('#^https?://#', $r = setting('review_link'))): ?>
    <p>You can also share your experience on Google.</p><a class="btn btn-primary" href="<?= e($r) ?>" rel="noopener">Write a Google review</a>
  <?php endif ?>
<?php else: ?>
  <h1 class="h3">How was your visit with <?= e($a['doctor']) ?>?</h1>
  <form method="post"><?= csrf_field() ?>
    <fieldset class="my-3"><legend class="form-label fs-6">Rating</legend>
      <div class="btn-group" role="group">
      <?php for ($i = 1; $i <= 5; $i++): ?>
        <input type="radio" class="btn-check" name="rating" id="r<?= $i ?>" value="<?= $i ?>" required>
        <label class="btn btn-outline-primary px-3" for="r<?= $i ?>"><?= $i ?> ★</label>
      <?php endfor ?></div></fieldset>
    <label class="form-label" for="comment">Anything we could do better? (optional)</label>
    <textarea class="form-control mb-3" id="comment" name="comment" rows="3" maxlength="500"></textarea>
    <button class="btn btn-primary">Send feedback</button>
  </form>
<?php endif ?>
</div>
<?php public_footer();
