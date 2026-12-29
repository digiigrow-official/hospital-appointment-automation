'use strict';
const form = $('#book-form'), err = $('#form-error');
const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
let doctor = null, date = '', time = null, full = false;

const show = n => n.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'start' });

const picker = slotPicker({
  dateBox: $('#dates'), slotBox: $('#slots'), auto: true,
  onPick(d, t, isFull) {
    date = d; time = t; full = isFull;
    $('#step-slot').hidden = false;
    $('#step-details').hidden = !(t || isFull);
    $('#details-title').textContent = isFull ? 'Join the waiting list' : 'Who is the appointment for?';
    $('#booking-only').hidden = isFull;
    $('#waitlist-note').hidden = !isFull;
    form.querySelector('[type=submit]').textContent = isFull ? 'Tell me if a slot opens' : 'Confirm appointment';
    showError(err, '');
    summary();
    if (t) show($('#step-details'));
  },
});

function summary() {
  const now = !doctor ? 0 : time || full ? 2 : 1;
  document.querySelectorAll('#steps li').forEach((li, i) => {
    li.classList.toggle('done', i < now);
    i === now ? li.setAttribute('aria-current', 'step') : li.removeAttribute('aria-current');
  });
  $('#summary').hidden = false;
  const set = (id, text, blank) => { const n = $(id); n.textContent = text || blank; n.classList.toggle('blank', !text); };
  const day = date && new Date(date + 'T12:00:00').toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }).replace(',', '');
  const clock = time && new Date(`2000-01-01T${time}:00`).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
  const when = [day, clock].filter(Boolean).join(', ');
  set('#sum-doctor', doctor?.dataset.name, 'Not chosen yet');
  set('#sum-time', when, 'Not chosen yet');
  set('#sum-fee', doctor?.dataset.fee, 'Ask at reception');
  $('#chosen').textContent = [doctor?.dataset.name, when].filter(Boolean).join(', ');
}

function chooseDoctor(btn, wantDate) {
  document.querySelectorAll('#doctors button').forEach(b => b.setAttribute('aria-pressed', b === btn));
  doctor = btn;
  date = ''; time = null; full = false;
  $('#step-date').hidden = false;
  $('#step-slot').hidden = $('#step-details').hidden = true;
  summary();
  picker.loadDoctor(btn.dataset.id, wantDate);
  show($('#step-date'));
}

document.querySelectorAll('#departments button').forEach(chip => chip.addEventListener('click', () => {
  document.querySelectorAll('#departments button').forEach(b => b.setAttribute('aria-pressed', b === chip));
  document.querySelectorAll('#doctors button').forEach(b => { b.hidden = !!chip.dataset.id && b.dataset.dept !== chip.dataset.id; });
}));
document.querySelectorAll('#doctors button').forEach(b => b.addEventListener('click', () => chooseDoctor(b)));

function finish(id) {
  $('#booking').hidden = true;
  $(id).hidden = false;
  $(id).focus();
  scrollTo(0, 0);
}

form.addEventListener('submit', async ev => {
  ev.preventDefault();
  const btn = form.querySelector('[type=submit]');
  btn.disabled = true;
  showError(err, '');
  try {
    const body = Object.fromEntries(new FormData(form));
    const out = await api(`api/public.php?action=${full ? 'waitlist' : 'book'}`, { ...body, doctor_id: doctor.dataset.id, date, time: time || '' });
    if (out.emergency) finish('#emergency');
    else if (out.waitlisted) finish('#waitlisted');
    else { location.href = out.url; return; }
  } catch (e) {
    showError(err, e.message);
    if (/slot has just been taken/.test(e.message)) {
      showError($('#dates'), e.message);
      await picker.loadDoctor(doctor.dataset.id, date);
      show($('#step-date'));
    }
  }
  btn.disabled = false;
});

// Arriving from a follow-up or waiting-list message.
if (HA.doctor) {
  const btn = document.querySelector(`#doctors button[data-id="${HA.doctor}"]`);
  if (btn) chooseDoctor(btn, HA.date);
}
