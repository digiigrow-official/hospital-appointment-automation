'use strict';
const css = getComputedStyle(document.body), C1 = css.getPropertyValue('--series-1').trim(), C2 = css.getPropertyValue('--series-2').trim();
const rupees = n => '₹' + n.toLocaleString('en-IN');
const { trend, people } = HA;

chart($('#trend'), { type: 'line', labels: trend.labels, titles: trend.titles, empty: 'No appointments in this period.',
  series: [{ name: 'Scheduled', color: C1, values: trend.scheduled }, { name: 'Completed', color: C2, values: trend.completed }] });
chart($('#fees'), { type: 'line', labels: trend.labels, titles: trend.titles, format: rupees, empty: 'No finished visits in this period.',
  series: [{ name: 'Consultation fees', color: C1, values: trend.fees }] });
chart($('#people'), { type: 'column', labels: people.labels, empty: 'No patients with an age and gender in this period.',
  series: [{ name: 'Male', color: C1, values: people.Male }, { name: 'Female', color: C2, values: people.Female }] });

const badge = (text, cls) => el('span', { class: `status s-${cls}` }, text);
const line = (title, sub, end) => el('li', {}, el('div', {}, el('strong', {}, title), el('small', {}, sub)), end);

/** Today's figures. This request is also what prepares the reminders, so it runs as on the Queue page. */
async function live() {
  let data;
  try { data = await api('api/admin.php?action=today'); } catch (e) {
    if (e.status === 401) { location.href = HA.base + 'admin/login.php'; return; }
    $('#error').hidden = false;
    showError($('#error'), "Today's figures may be out of date. " + e.message);
    return;
  }
  $('#error').hidden = true;
  const list = data.appointments, count = (...s) => list.filter(a => s.includes(a.status)).length;
  $('#today').textContent = list.length;
  $('#today-note').textContent = `${count('Arrived')} waiting, ${count('Booked', 'Confirmed')} still to come`;
  $('#updated').textContent = 'Updated ' + new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });

  $('#alerts').replaceChildren(...(data.alerts.length ? [el('div', { class: 'alert alert-danger', role: 'alert' },
    el('strong', {}, 'Emergency word in an online booking. '), 'Call the patient now: ', el('a', { href: 'index.php' }, 'open the queue'), '.')] : []));

  const order = ['In consult', 'Arrived', 'Booked', 'Confirmed'], rank = s => Math.min(2, order.indexOf(s));
  const next = list.filter(a => order.includes(a.status)).sort((a, b) => rank(a.status) - rank(b.status)).slice(0, 6);
  const name = Object.fromEntries(data.doctors.map(d => [d.id, d.name]));
  $('#next').replaceChildren(next.length ? el('ul', { class: 'lines' }, ...next.map(a =>
    line(`${a.token} ${a.patient}`, [a.time, name[a.doctor_id]].filter(Boolean).join(' · '), badge(a.waiting !== null ? `Waiting ${a.waiting} min` : a.status, a.status.toLowerCase().replace(' ', '-')))))
    : el('div', { class: 'empty' }, 'No one left in the queue today.'));

  const doctors = data.doctors.map(d => ({ ...d, mine: list.filter(a => a.doctor_id === d.id) })).filter(d => d.sits || d.mine.length);
  $('#doctors').replaceChildren(doctors.length ? el('ul', { class: 'lines' }, ...doctors.map(d => {
    const state = d.on_leave ? 'On leave' : d.mine.some(a => a.status === 'In consult') ? 'Busy' : 'Free';
    return line(d.name, `${d.department} · ${d.mine.filter(a => a.status === 'Done').length} of ${d.mine.length} visits done`, badge(state, state.toLowerCase().replace(' ', '-')));
  })) : el('div', { class: 'empty' }, 'No doctors sit today.'));
}
live();
setInterval(live, 60000);
