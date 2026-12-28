'use strict';
const $ = (s, root = document) => root.querySelector(s);

/** Build an element. Text is always set as text, never as HTML. */
function el(tag, props = {}, ...children) {
  const n = document.createElement(tag);
  for (const [k, v] of Object.entries(props)) {
    if (k === 'class') n.className = v;
    else if (k.startsWith('on')) n.addEventListener(k.slice(2), v);
    else if (v !== null && v !== undefined && v !== false) n.setAttribute(k, v === true ? '' : v);
  }
  n.append(...children.filter(c => c !== null && c !== undefined && c !== false));
  return n;
}

async function api(url, body) {
  const opt = body ? { method: 'POST', headers: { 'X-CSRF': HA.csrf }, body: new URLSearchParams(body) } : {};
  let res, data;
  try {
    res = await fetch(HA.base + url, opt);
    data = await res.json();
  } catch {
    throw new Error('Could not reach the clinic server. Check your connection and try again.');
  }
  if (!res.ok || data.error) {
    const err = new Error(data.error || 'Something went wrong. Please try again.');
    err.status = res.status;
    throw err;
  }
  return data;
}

function showError(box, message) {
  box.replaceChildren(message ? el('div', { class: 'alert alert-danger mb-0', role: 'alert' }, message) : '');
}
