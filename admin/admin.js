document.querySelectorAll('form[data-confirm]').forEach((form) => {
  form.addEventListener('submit', (event) => {
    if (!window.confirm(form.dataset.confirm)) {
      event.preventDefault();
    }
  });
});

document.querySelectorAll('details.admin-collapse').forEach((details, index) => {
  const storageKey = 'appzic.admin.collapse.' + (details.dataset.collapseId || index);
  let storedState = null;

  try {
    storedState = window.sessionStorage.getItem(storageKey);
  } catch {}

  details.open = storedState === 'open';

  details.addEventListener('toggle', () => {
    try {
      window.sessionStorage.setItem(storageKey, details.open ? 'open' : 'closed');
    } catch {}
  });
});
