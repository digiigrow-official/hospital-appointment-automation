'use strict';
// On narrow screens admin.css shows each table row as a card. Copy the column names onto the cells so the cards can label them.
document.querySelectorAll('.table-panel table, .table-stack table').forEach(table => {
  const names = [...table.querySelectorAll('thead th')].map(th => th.textContent.trim());
  table.querySelectorAll('tbody tr').forEach(tr => [...tr.cells].forEach((td, i) => {
    if (names[i]) td.dataset.label = names[i];
    if (!td.textContent.trim() && !td.querySelector('input, button, a')) td.classList.add('is-blank');
  }));
});
