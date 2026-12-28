'use strict';
/**
 * Date and time picker, shared by online booking, rescheduling and the reception desk.
 * onPick(date, time) fires with time = null while only a full day is chosen.
 */
function slotPicker({ dateBox, slotBox, onPick, extra = '', auto = false }) {
  let doctor = 0, turn = 0;

  const press = (box, btn) => {
    box.querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', b === btn));
  };

  async function loadDoctor(id, wantDate = '') {
    doctor = id;
    const mine = ++turn;
    slotBox.replaceChildren();
    dateBox.replaceChildren('Loading…');
    try {
      const { dates } = await api(`api/public.php?action=dates&doctor_id=${id}${extra}`);
      if (mine !== turn) return;
      if (!dates.length) { dateBox.replaceChildren('No open days in the next few days. Please choose another doctor or call the clinic.'); return; }
      const grid = el('div', { class: 'pick tight' });
      for (const d of dates) {
        const b = el('button', { type: 'button', 'aria-pressed': 'false', onclick: () => { press(grid, b); loadDate(d); } },
          el('small', {}, d.label.split(' ')[0]), d.label.split(' ').slice(1).join(' '), el('small', {}, d.free ? `${d.free} free` : 'Full'));
        grid.append(b);
        if (d.date === wantDate) queueMicrotask(() => b.click());
      }
      dateBox.replaceChildren(grid);
      // Open the first day that has a free slot, to save the patient a tap.
      const first = dates.findIndex(d => d.free);
      if (auto && !dates.some(d => d.date === wantDate) && first >= 0) grid.children[first].click();
    } catch (e) { if (mine === turn) showError(dateBox, e.message); }
  }

  async function loadDate(d) {
    const mine = ++turn;
    onPick(d.date, null, false);
    slotBox.replaceChildren('Loading…');
    try {
      const { slots } = await api(`api/public.php?action=slots&doctor_id=${doctor}&date=${d.date}${extra}`);
      if (mine !== turn) return;
      if (!slots.length) { slotBox.replaceChildren('No free slots on this day.'); onPick(d.date, null, true); return; }
      slotBox.replaceChildren();
      for (const part of ['Morning', 'Afternoon', 'Evening']) {
        const list = slots.filter(s => s.part === part);
        if (!list.length) continue;
        const grid = el('div', { class: 'pick tight' });
        for (const s of list) {
          const b = el('button', { type: 'button', 'aria-pressed': 'false', onclick: () => { press(slotBox, b); onPick(d.date, s.time, false); } }, s.label);
          grid.append(b);
        }
        slotBox.append(el('div', { class: 'part' }, part), grid);
      }
    } catch (e) { if (mine === turn) showError(slotBox, e.message); }
  }

  return { loadDoctor };
}
