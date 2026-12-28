'use strict';
const ACTIONS = {
  'Booked': ['Arrived', 'No-show'], 'Confirmed': ['Arrived', 'No-show'],
  'Arrived': ['In consult', 'No-show'], 'In consult': ['Done'], 'No-show': ['Arrived'], 'Done': [],
};
const LABEL = { 'In consult': 'Send in' };
const ORDER = { 'In consult': 0, 'Arrived': 1, 'Booked': 2, 'Confirmed': 2, 'No-show': 3, 'Done': 4 };
const dlg = $('#done-dialog');
let data = null, busy = false;

const slug = s => s.toLowerCase().replace(' ', '-');
const badge = (s, cls = slug(s)) => el('span', { class: `status s-${cls}` }, s);

async function refresh() {
  try {
    const fresh = await api('api/admin.php?action=today');
    data = fresh;
    render();
    showError($('#error'), '');
    $('#updated').textContent = 'Updated ' + new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
  } catch (e) {
    if (e.status === 401) location.href = HA.base + 'admin/login.php';
    else showError($('#error'), 'This list may be out of date. ' + e.message);
  }
}

function render() {
  const dept = $('#dept').value, over = $('#show-over').checked;
  const doctors = data.doctors.filter(d => !dept || String(d.department_id) === dept);
  const ids = new Set(doctors.map(d => d.id));
  const list = data.appointments.filter(a => ids.has(a.doctor_id));
  const count = (...s) => list.filter(a => s.includes(a.status)).length;

  $('#tiles').replaceChildren(...[
    ['Today', list.length], ['Still to come', count('Booked', 'Confirmed')], ['Waiting', count('Arrived')],
    ['In consult', count('In consult')], ['Done', count('Done')], ['No-show', count('No-show')],
  ].map(([k, v]) => el('div', { class: 'tile' }, el('span', {}, k), el('b', {}, String(v)))),
  el('a', { class: 'tile text-decoration-none', href: 'followups.php' }, el('span', {}, 'Follow-ups due'), el('b', {}, String(data.followups))),
  el('a', { class: 'tile text-decoration-none' + (data.messages ? ' todo' : ''), href: 'messages.php' }, el('span', {}, 'Messages to send'), el('b', {}, String(data.messages))));

  $('#alerts').replaceChildren(...data.alerts.map(a => el('div', { class: 'alert alert-danger d-flex flex-wrap gap-2 align-items-center', role: 'alert' },
    el('strong', {}, 'Emergency word in an online booking.'), `${a.name || 'No name'}, ${a.at}. Call now:`, el('a', { href: `tel:${a.phone}` }, a.phone),
    el('button', { class: 'btn btn-sm btn-outline-danger ms-auto', onclick: () => post('dismiss_alert', { id: a.id }) }, 'Called, dismiss'))));

  const cols = doctors.map(d => {
    const mine = list.filter(a => a.doctor_id === d.id);
    if (!mine.length && !d.sits) return null; // not in today
    const state = d.on_leave ? 'On leave' : mine.some(a => a.status === 'In consult') ? 'Busy' : 'Free';
    const shown = mine.filter(a => over || !['Done', 'No-show'].includes(a.status)).sort((x, y) => ORDER[x.status] - ORDER[y.status]);
    return el('section', { class: 'doc-col' },
      el('header', {}, el('div', {}, el('strong', {}, d.name), el('div', { class: 'small text-secondary' }, `${d.department}, ${mine.filter(a => a.status === 'Arrived').length} waiting`)), badge(state)),
      ...(shown.length ? shown.map(a => card(a, d)) : [el('div', { class: 'empty' }, mine.length ? 'No one left in the queue.' : 'No appointments today.')]));
  }).filter(Boolean);
  $('#columns').replaceChildren(...(cols.length ? cols : [el('p', {}, 'No doctors sit today.')]));
}

function card(a, d) {
  const cls = a.status === 'In consult' ? ' current' : ['Done', 'No-show'].includes(a.status) ? ' over' : '';
  const facts = [a.time, a.age !== null && `${a.age} yrs`, `••${a.phone}`, a.source, a.reason].filter(Boolean).join(' · ');
  const buttons = ACTIONS[a.status].filter(s => s !== 'No-show' || a.can_noshow).map((s, i) =>
    el('button', { class: `btn btn-sm ${i ? 'btn-outline-secondary' : 'btn-primary'}`, onclick: () => act(a, d, s) }, LABEL[s] || s));
  return el('div', { class: 'appt' + cls },
    el('div', { class: 'd-flex justify-content-between gap-2' },
      el('div', {}, el('span', { class: 'tok' }, a.token), a.patient),
      el('div', { class: 'text-end' }, a.late && ['Booked', 'Confirmed'].includes(a.status) ? badge('Late') : null, ' ', badge(a.waiting !== null ? `Waiting ${a.waiting} min` : a.status, slug(a.status)))),
    el('div', { class: 'small text-secondary' }, facts),
    buttons.length ? el('div', { class: 'd-flex gap-2 mt-2' }, ...buttons) : null);
}

function act(a, d, status) {
  if (status !== 'Done') return post('status', { id: a.id, status });
  const day = n => { const t = new Date(HA.today + 'T12:00:00'); t.setDate(t.getDate() + n); return `${t.getFullYear()}-${String(t.getMonth() + 1).padStart(2, '0')}-${String(t.getDate()).padStart(2, '0')}`; };
  $('#done-title').textContent = `Finish ${a.token}, ${a.patient}`;
  $('#followup').value = '';
  $('#followup').min = day(1);
  $('#default-days').textContent = `In ${d.followup_days} days`;
  $('#default-days').onclick = () => { $('#followup').value = day(Number(d.followup_days)); };
  dlg.returnValue = '';
  dlg.onclose = () => { if (dlg.returnValue === 'save') post('status', { id: a.id, status, followup_date: $('#followup').value }); };
  dlg.showModal();
}

async function post(action, body) {
  if (busy) return;
  busy = true;
  let failed = '';
  try { await api(`api/admin.php?action=${action}`, body); } catch (e) { failed = e.message; }
  busy = false;
  await refresh();
  if (failed) showError($('#error'), failed);
}

$('#dept').addEventListener('change', () => data && render());
$('#show-over').addEventListener('change', () => data && render());
refresh();
// Keeps running in a background tab: this request is also what prepares the reminders.
setInterval(() => { if (!dlg.open) refresh(); }, 30000);
document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
