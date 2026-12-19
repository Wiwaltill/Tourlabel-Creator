(() => {
  const key = 'tourlabel-theme';
  const media = window.matchMedia('(prefers-color-scheme: dark)');
  const labels = {system: 'System', light: 'Hell', dark: 'Dunkel'};
  const valid = value => Object.hasOwn(labels, value) ? value : 'system';
  let mode = 'system';
  try { mode = valid(localStorage.getItem(key) || document.documentElement.dataset.themeDefault); } catch { /* Private browsers may block storage. */ }
  function apply() {
    document.documentElement.dataset.bsTheme = mode === 'system' ? (media.matches ? 'dark' : 'light') : mode;
    document.querySelectorAll('[data-theme-current-label]').forEach(label => label.textContent = labels[mode]);
    document.querySelectorAll('[data-theme-current-icon]').forEach(icon => icon.hidden = icon.dataset.themeCurrentIcon !== mode);
    document.querySelectorAll('[data-theme-toggle]').forEach(button => button.setAttribute('aria-label', 'Darstellung wählen: ' + labels[mode]));
    document.querySelectorAll('[data-theme]').forEach(button => {
      const active = button.dataset.theme === mode;
      button.classList.toggle('active', active);
      button.setAttribute('aria-pressed', String(active));
    });
  }
  // Runs before stylesheets, so the first painted frame already uses the chosen mode.
  apply();
  document.addEventListener('DOMContentLoaded', apply, {once: true});
  document.addEventListener('click', event => {
    const button = event.target.closest('[data-theme]');
    if (!button) return;
    mode = valid(button.dataset.theme);
    try { localStorage.setItem(key, mode); } catch { /* Keep selection for this page. */ }
    apply();
  });
  media.addEventListener('change', () => { if (mode === 'system') apply(); });
  window.addEventListener('storage', event => { if (event.key === key || event.key === null) { mode = valid(event.newValue || document.documentElement.dataset.themeDefault); apply(); } });
})();
