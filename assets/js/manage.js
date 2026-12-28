'use strict';
const box = $('#reschedule');
if (box) {
  let doctorId = HA.doctor, date = '', time = null;
  const save = $('#save-time'), err = $('#resched-error');
  const picker = slotPicker({
    dateBox: $('#dates'), slotBox: $('#slots'), extra: `&k=${HA.key}`, auto: true,
    onPick(d, t) { date = d; time = t; save.disabled = !t; },
  });
  const load = () => { save.disabled = true; picker.loadDoctor(doctorId); };
  $('#show-reschedule').addEventListener('click', () => { box.hidden = false; load(); box.scrollIntoView({ behavior: 'smooth' }); });
  $('#other-doctor')?.addEventListener('change', e => { doctorId = e.target.value; load(); });
  save.addEventListener('click', async () => {
    save.disabled = true;
    showError(err, '');
    try {
      await api('api/public.php?action=reschedule', { k: HA.key, doctor_id: doctorId, date, time });
      location.reload();
    } catch (e) { showError(err, e.message); load(); }
  });
}
document.querySelectorAll('form[data-confirm]').forEach(f => f.addEventListener('submit', e => { if (!confirm(f.dataset.confirm)) e.preventDefault(); }));
