/**
 * Sistema de pestañas (tabs).
 * Incluye animaciones GSAP opcionales con clase 'animated', aislamiento para
 * pestañas anidadas, soporte declarativo inicial (.open/.active) y accesibilidad WAI-ARIA.
 *
 * @function tabs
 * @description Permite cambiar entre diferentes paneles de contenido
 *              usando pestañas navegables de forma declarativa y retrocompatible.
 *
 * @example
 * // HTML - Sin animación
 * <div class="tabs">
 *   <div class="tabs-nav">
 *     <button class="tab-btn open" data-tab="tab1">Tab 1</button>
 *     <button class="tab-btn" data-tab="tab2">Tab 2</button>
 *   </div>
 *   <div class="tab-content" id="tab1">Contenido 1</div>
 *   <div class="tab-content hidden" id="tab2">Contenido 2</div>
 * </div>
 *
 * @example
 * // HTML - Con animación GSAP
 * <div class="tabs animated">
 *   ...
 * </div>
 *
 * @css .tabs - Contenedor principal
 * @css .tabs.animated - Activa animaciones GSAP
 * @css .tabs-nav - Contenedor de botones de navegación
 * @css .tab-btn - Botón de pestaña
 * @css .tab-btn.open - Marca la pestaña inicial abierta (opcional)
 * @css .tab-content - Panel de contenido
 * @css .active - Indica tab/contenido activo
 * @css .hidden - Oculta paneles inactivos
 *
 * @requires gsap - GreenSock Animation Platform (opcional)
 * @returns {{ activate: Function, refresh: Function, destroy: Function }} Controlador de pestañas
 */

const _tabAnimConfig = {
  duration: 0.25,
  ease: 'power1.inOut'
};

let _tabReducedMotionQuery = null;

function _tabGetGsap() {
  return typeof gsap !== 'undefined' ? gsap : null;
}

function _tabPrefersReducedMotion() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_tabReducedMotionQuery) {
    _tabReducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
  }
  return _tabReducedMotionQuery.matches;
}

function _tabEscapeSelector(id) {
  if (typeof CSS !== 'undefined' && typeof CSS.escape === 'function') {
    return CSS.escape(id);
  }
  return String(id).replace(/([^\w-])/g, '\\$1');
}

function _tabOwnButtons(tabsContainer) {
  return Array.from(tabsContainer.querySelectorAll('.tab-btn')).filter(
    (btn) => btn.closest('.tabs') === tabsContainer
  );
}

function _tabOwnContents(tabsContainer) {
  return Array.from(tabsContainer.querySelectorAll('.tab-content')).filter(
    (panel) => panel.closest('.tabs') === tabsContainer
  );
}

function _tabFindContent(tabsContainer, targetId) {
  if (!targetId) return null;
  try {
    const escaped = _tabEscapeSelector(targetId);
    const candidates = tabsContainer.querySelectorAll(`#${escaped}`);
    for (const candidate of candidates) {
      if (candidate.closest('.tabs') === tabsContainer) {
        return candidate;
      }
    }
  } catch {
    return null;
  }
  return null;
}

function _tabStopContainerTweens(tabsContainer, gsapRef) {
  if (!gsapRef) return;
  _tabOwnContents(tabsContainer).forEach((panel) => {
    gsapRef.killTweensOf(panel);
  });
}

function _tabSyncAria(tabsContainer, activeBtn, activeContent) {
  const ownNav = Array.from(tabsContainer.querySelectorAll('.tabs-nav')).find(
    (nav) => nav.closest('.tabs') === tabsContainer
  );
  if (ownNav && !ownNav.hasAttribute('role')) {
    ownNav.setAttribute('role', 'tablist');
  }

  _tabOwnButtons(tabsContainer).forEach((btn) => {
    const isActive = btn === activeBtn;
    if (!btn.hasAttribute('role')) {
      btn.setAttribute('role', 'tab');
    }
    if (btn.tagName === 'BUTTON' && !btn.hasAttribute('type')) {
      btn.setAttribute('type', 'button');
    }
    btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
    btn.setAttribute('tabindex', isActive ? '0' : '-1');

    const targetId = btn.dataset ? btn.dataset.tab : '';
    if (targetId && !btn.hasAttribute('aria-controls')) {
      btn.setAttribute('aria-controls', targetId);
    }
  });

  _tabOwnContents(tabsContainer).forEach((panel) => {
    const isActive = panel === activeContent;
    if (!panel.hasAttribute('role')) {
      panel.setAttribute('role', 'tabpanel');
    }
    panel.setAttribute('aria-hidden', isActive ? 'false' : 'true');
  });
}

function _tabSwitchInstant(tabsContainer, activeBtn, targetContent) {
  const gsapRef = _tabGetGsap();
  _tabStopContainerTweens(tabsContainer, gsapRef);

  _tabOwnContents(tabsContainer).forEach((content) => {
    content.style.removeProperty('opacity');
    if (content === targetContent) {
      content.classList.remove('hidden');
      content.classList.add('active');
    } else {
      content.classList.remove('active');
      content.classList.add('hidden');
    }
  });

  _tabSyncAria(tabsContainer, activeBtn, targetContent);
}

function _tabAnimateTransition(tabsContainer, activeBtn, outContent, inContent, gsapRef) {
  _tabStopContainerTweens(tabsContainer, gsapRef);

  // Ocultar cualquier otro panel huérfano que no participe en la transición
  _tabOwnContents(tabsContainer).forEach((content) => {
    if (content !== outContent && content !== inContent) {
      content.classList.remove('active');
      content.classList.add('hidden');
      content.style.removeProperty('opacity');
    }
  });

  _tabSyncAria(tabsContainer, activeBtn, inContent);

  gsapRef.to(outContent, {
    opacity: 0,
    duration: _tabAnimConfig.duration * 0.6,
    ease: _tabAnimConfig.ease,
    onComplete: () => {
      outContent.classList.remove('active');
      outContent.classList.add('hidden');
      gsapRef.set(outContent, { clearProps: 'opacity' });

      inContent.classList.remove('hidden');
      inContent.classList.add('active');

      gsapRef.fromTo(
        inContent,
        { opacity: 0 },
        {
          opacity: 1,
          duration: _tabAnimConfig.duration,
          ease: _tabAnimConfig.ease,
          onComplete: () => {
            gsapRef.set(inContent, { clearProps: 'opacity' });
          }
        }
      );
    }
  });
}

function _tabActivateButton(tabBtn, animate = true) {
  if (!tabBtn) return false;

  const tabsContainer = tabBtn.closest('.tabs');
  if (!tabsContainer) return false;

  const targetId = tabBtn.dataset ? tabBtn.dataset.tab : '';
  const targetContent = _tabFindContent(tabsContainer, targetId);
  if (!targetContent) return false;

  const ownButtons = _tabOwnButtons(tabsContainer);
  const currentActiveContent = _tabOwnContents(tabsContainer).find((panel) =>
    panel.classList.contains('active')
  );

  // Si ya está activo y visible correctamente, no repetir transición
  if (tabBtn.classList.contains('active') && currentActiveContent === targetContent && !targetContent.classList.contains('hidden')) {
    return false;
  }

  ownButtons.forEach((btn) => btn.classList.remove('active'));
  tabBtn.classList.add('active');

  const gsapRef = _tabGetGsap();
  const useAnimation =
    animate &&
    Boolean(gsapRef) &&
    tabsContainer.classList.contains('animated') &&
    !_tabPrefersReducedMotion();

  if (useAnimation && currentActiveContent && currentActiveContent !== targetContent) {
    _tabAnimateTransition(tabsContainer, tabBtn, currentActiveContent, targetContent, gsapRef);
  } else {
    _tabSwitchInstant(tabsContainer, tabBtn, targetContent);
  }

  tabsContainer.dispatchEvent(
    new CustomEvent('fme:tabChanged', {
      bubbles: true,
      detail: { tabId: targetId, button: tabBtn, content: targetContent }
    })
  );

  return true;
}

function _tabInitContainer(tabsContainer) {
  const buttons = _tabOwnButtons(tabsContainer);
  if (!buttons.length) return;

  // Prioridad inicial: primer .open -> primer .active -> contenido .active -> primer botón
  let initialBtn =
    buttons.find((btn) => btn.classList.contains('open')) ||
    buttons.find((btn) => btn.classList.contains('active'));

  if (!initialBtn) {
    const activePanel = _tabOwnContents(tabsContainer).find(
      (panel) => panel.classList.contains('active') && !panel.classList.contains('hidden')
    );
    if (activePanel && activePanel.id) {
      initialBtn = buttons.find((btn) => btn.dataset && btn.dataset.tab === activePanel.id);
    }
  }

  if (!initialBtn) {
    initialBtn = buttons[0];
  }

  buttons.forEach((btn) => btn.classList.remove('active'));
  initialBtn.classList.add('active');

  const targetContent = _tabFindContent(tabsContainer, initialBtn.dataset ? initialBtn.dataset.tab : '');
  _tabSwitchInstant(tabsContainer, initialBtn, targetContent);
}

function _tabRefreshAll() {
  document.querySelectorAll('.tabs').forEach((tabsContainer) => {
    _tabInitContainer(tabsContainer);
  });
}

export function tabs() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { activate: () => false, refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeTabsBound && window.__fmeTabsController) {
    window.__fmeTabsController.refresh();
    return window.__fmeTabsController;
  }

  const onClick = (e) => {
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;
    const tabBtn = target.closest('.tab-btn');
    if (!tabBtn) return;

    _tabActivateButton(tabBtn, true);
  };

  const onKeyDown = (e) => {
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;
    const tabBtn = target.closest('.tab-btn');
    if (!tabBtn) return;

    const tabsContainer = tabBtn.closest('.tabs');
    if (!tabsContainer) return;

    const buttons = _tabOwnButtons(tabsContainer).filter((btn) => !btn.disabled);
    if (!buttons.length) return;

    const currentIdx = buttons.indexOf(tabBtn);
    if (currentIdx === -1) return;

    let nextIdx = -1;
    if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
      nextIdx = (currentIdx + 1) % buttons.length;
    } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
      nextIdx = (currentIdx - 1 + buttons.length) % buttons.length;
    } else if (e.key === 'Home') {
      nextIdx = 0;
    } else if (e.key === 'End') {
      nextIdx = buttons.length - 1;
    } else if ((e.key === 'Enter' || e.key === ' ') && tabBtn.tagName !== 'BUTTON') {
      e.preventDefault();
      _tabActivateButton(tabBtn, true);
      return;
    }

    if (nextIdx !== -1) {
      e.preventDefault();
      const nextBtn = buttons[nextIdx];
      nextBtn.focus();
      _tabActivateButton(nextBtn, true);
    }
  };

  const onDynamicContent = () => {
    _tabRefreshAll();
  };

  document.addEventListener('click', onClick);
  document.addEventListener('keydown', onKeyDown);
  document.addEventListener('contentUpdated', onDynamicContent);
  document.addEventListener('remoteContentUpdated', onDynamicContent);
  document.addEventListener('previewUpdated', onDynamicContent);

  const controller = {
    activate: (tabBtnOrSelector, animate = true) => {
      const btn =
        typeof tabBtnOrSelector === 'string'
          ? document.querySelector(tabBtnOrSelector)
          : tabBtnOrSelector;
      return _tabActivateButton(btn, animate);
    },
    refresh: _tabRefreshAll,
    destroy: () => {
      document.removeEventListener('click', onClick);
      document.removeEventListener('keydown', onKeyDown);
      document.removeEventListener('contentUpdated', onDynamicContent);
      document.removeEventListener('remoteContentUpdated', onDynamicContent);
      document.removeEventListener('previewUpdated', onDynamicContent);
      window.__fmeTabsBound = false;
      delete window.__fmeTabsController;
    }
  };

  window.__fmeTabsBound = true;
  window.__fmeTabsController = controller;

  _tabRefreshAll();

  return controller;
}
