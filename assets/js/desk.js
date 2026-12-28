'use strict';
const doc = $('#doctor'), save = $('#save');
const picker = slotPicker({
  dateBox: $('#dates'), slotBox: $('#slots'), extra: '&staff=1',
  onPick(d, t) { $('#date').value = d; $('#time').value = t || ''; save.disabled = !t; },
});
function sync() {
  const phone = $('#m2').checked;
  $('#slot-area').hidden = !phone;
  save.textContent = phone ? 'Book slot' : 'Give token';
  save.disabled = phone;
  $('#time').value = '';
  if (phone && doc.value) picker.loadDoctor(doc.value);
}
[doc, $('#m1'), $('#m2')].forEach(n => n.addEventListener('change', sync));
sync();
