// Resident quick-search autocomplete: <input data-resident-search data-target="#resident_id" data-url="...">
document.querySelectorAll('[data-resident-search]').forEach(input => {
  const target = document.querySelector(input.dataset.target);
  const list = document.createElement('div');
  list.className = 'list-group autocomplete-list';
  input.parentNode.style.position = 'relative';
  input.parentNode.appendChild(list);
  let timer;
  input.addEventListener('input', () => {
    clearTimeout(timer);
    target.value = '';
    document.dispatchEvent(new CustomEvent('resident:cleared'));
    const q = input.value.trim();
    if (q.length < 2) { list.innerHTML = ''; return; }
    timer = setTimeout(async () => {
      const res = await fetch(input.dataset.url + '?q=' + encodeURIComponent(q));
      const rows = await res.json();
      list.innerHTML = '';
      rows.forEach(r => {
        const a = document.createElement('button');
        a.type = 'button';
        a.className = 'list-group-item list-group-item-action';
        a.textContent = `${r.name} — ${r.code} (${r.age} y/o, ${r.purok})`;
        a.addEventListener('click', () => {
          input.value = r.name; target.value = r.id; list.innerHTML = '';
          document.dispatchEvent(new CustomEvent('resident:selected', { detail: r }));
        });
        list.appendChild(a);
      });
    }, 250);
  });
});
