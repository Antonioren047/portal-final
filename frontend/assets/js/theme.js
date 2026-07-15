(function () {
  const storageKey = 'smartRagTheme';

  function applyTheme(theme) {
    const resolved = theme === 'dark' ? 'dark' : 'light';
    document.documentElement.dataset.theme = resolved;
    localStorage.setItem(storageKey, resolved);

    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
      button.setAttribute('aria-pressed', resolved === 'dark' ? 'true' : 'false');
      const label = button.querySelector('[data-theme-label]');
      if (label) {
        label.textContent = resolved === 'dark' ? 'Modo oscuro' : 'Modo claro';
      }
    });
  }

  window.smartRagTheme = {
    apply: applyTheme,
    toggle() {
      applyTheme(document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark');
    },
  };

  applyTheme(localStorage.getItem(storageKey) || 'light');

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
      button.addEventListener('click', window.smartRagTheme.toggle);
    });
    applyTheme(localStorage.getItem(storageKey) || 'light');
  });
})();
