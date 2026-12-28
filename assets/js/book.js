'use strict';
const form = $('#book-form'), err = $('#form-error');
let doctorId = 0, date = '', time = null, full = false;

const picker = slotPicker({
  dateBox: $('#dates'), slotBox: $('#slots'),
  onPick(d, t, isFull) {
    date = d; time = t; full = isFull;
    $('#step-slot').hidden = false;
    $('#step-details').hidden = !(t || isFull);
    $('#details-title').textContent = isFull ? 'Join the waiting list' : 'Patient details';
    $('#booking-only').hidden = isFull;
    $('#waitlist-note').hidden = !isFull;
    form.querySelector('[type=submit]').textContent = isFull ? 'Tell me if a slot opens' : 'Confirm appointment';
    showError(err, '');
  },
});

function chooseDoctor(btn, wantDate) {
  document.querySelectorAll('#doctors button').forEach(b => b.setAttribute('aria-pressed', b === btn));
  doctorId = btn.dataset.id;
  time = null;
  $('#step-date').hidden = false;
  $('#step-slot').hidden = $('#step-details').hidden = true;
  picker.loadDoctor(doctorId, wantDate);
}

function showDepartment(id) {
  document.querySelectorAll('#departments button').forEach(b => b.setAttribute('aria-pressed', b.dataset.id === id));
  document.querySelectorAll('#doctors button').forEach(b => { b.hidden = b.dataset.dept !== id; b.setAttribute('aria-pressed', 'false'); });
  $('#step-doctor').hidden = false;
  $('#step-date').hidden = $('#step-slot').hidden = $('#step-details').hidden = true;
}

document.querySelectorAll('#departments button').forEach(b => b.addEventListener('click', () => showDepartment(b.dataset.id)));
document.querySelectorAll('#doctors button').forEach(b => b.addEventListener('click', () => chooseDoctor(b)));

form.addEventListener('submit', async ev => {
  ev.preventDefault();
  const btn = form.querySelector('[type=submit]');
  btn.disabled = true;
  showError(err, '');
  try {
    const body = Object.fromEntries(new FormData(form));
    const out = await api(`api/public.php?action=${full ? 'waitlist' : 'book'}`, { ...body, doctor_id: doctorId, date, time: time || '' });
    if (out.emergency) {
      $('#booking').hidden = true;
      $('#emergency').hidden = false;
      $('#emergency').focus();
    } else if (out.waitlisted) {
      $('#booking').hidden = true;
      $('#waitlisted').hidden = false;
      $('#waitlisted').focus();
    } else {
      location.href = out.url;
      return;
    }
  } catch (e) {
    showError(err, e.message);
    if (/slot has just been taken/.test(e.message)) { $('#step-date').scrollIntoView({ behavior: 'smooth' }); picker.loadDoctor(doctorId, date); }
  }
  btn.disabled = false;
});

// Arriving from a follow-up or waiting-list message.
if (HA.doctor) {
  const btn = document.querySelector(`#doctors button[data-id="${HA.doctor}"]`);
  if (btn) { showDepartment(btn.dataset.dept); chooseDoctor(btn, HA.date); }
}
