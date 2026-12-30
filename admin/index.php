<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/layout.php';
require_login();
$deps = rows('SELECT id, name FROM departments WHERE active = 1 ORDER BY name');
admin_header('Today, ' . fmt_date(date('Y-m-d')), '<a class="btn btn-primary" href="book.php">Add walk-in</a>');
?>
<div id="alerts"></div>
<div id="error" class="mb-3"></div>
<div class="tiles mb-3" id="tiles"></div>
<div class="d-flex flex-wrap gap-3 align-items-center mb-3">
  <select class="form-select w-auto" id="dept" aria-label="Department"><?= options(array_column($deps, 'name', 'id'), '', 'All departments') ?></select>
  <div class="form-check mb-0"><input class="form-check-input" type="checkbox" id="show-over"><label class="form-check-label" for="show-over">Show finished visits</label></div>
  <span class="small text-secondary ms-auto" id="updated"></span>
</div>
<div class="columns" id="columns"><p>Loading…</p></div>

<dialog id="done-dialog" class="panel">
  <form method="dialog">
    <h2 id="done-title"></h2>
    <label class="form-label" for="followup">Follow-up date, if the doctor asked for one</label>
    <div class="input-group mb-3"><input class="form-control" type="date" id="followup"><button class="btn btn-outline-primary" type="button" id="default-days"></button></div>
    <div class="d-flex justify-content-end gap-2"><button type="button" class="btn btn-outline-secondary" onclick="this.closest('dialog').close('')">Back</button><button class="btn btn-primary" value="save">Finish visit</button></div>
  </form>
</dialog>
<?php admin_footer(['common.js', 'queue.js'], ['today' => date('Y-m-d')]);
