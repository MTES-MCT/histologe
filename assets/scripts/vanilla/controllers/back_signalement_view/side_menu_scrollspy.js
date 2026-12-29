document.addEventListener('DOMContentLoaded', () => {
  initSideMenuScrollspy();
});

export function initSideMenuScrollspy() {
  const menus = document.querySelectorAll('.silo-tab-side-menu-container');
  if (!menus.length) return;

  const OFFSET = 100;

  menus.forEach((menu) => {
    const links = Array.from(menu.querySelectorAll('a[href^="#"]'));
    if (!links.length) return;

    const setActive = (activeLink) => {
      links.forEach((link) => {
        if (link === activeLink) {
          link.setAttribute('aria-current', 'location');
        } else {
          link.removeAttribute('aria-current');
        }
      });
    };

    const updateActive = () => {
      const panel = menu.closest('.fr-tabs__panel');
      if (panel && !panel.classList.contains('fr-tabs__panel--selected')) return;

      const items = links
        .map((link) => ({
          link,
          target: document.querySelector(link.getAttribute('href')),
        }))
        .filter(({ target }) => target);

      if (!items.length) return;

      const isAtBottom =
        window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2;
      if (isAtBottom) {
        setActive(items[items.length - 1].link);
        return;
      }

      let current = items[0].link;
      for (const { link, target } of items) {
        if (target.getBoundingClientRect().top <= OFFSET) {
          current = link;
        }
      }
      setActive(current);
    };

    links.forEach((link) => {
      link.addEventListener('click', () => setActive(link));
    });

    let ticking = false;
    window.addEventListener(
      'scroll',
      () => {
        if (!ticking) {
          requestAnimationFrame(() => {
            updateActive();
            ticking = false;
          });
          ticking = true;
        }
      },
      { passive: true }
    );

    // Recalculer lors du changement d'onglet DSFR
    const tabs = menu.closest('.fr-tabs');
    tabs?.querySelectorAll('.fr-tabs__tab').forEach((tab) => {
      tab.addEventListener('click', () => requestAnimationFrame(updateActive));
    });

    updateActive();
  });
}
