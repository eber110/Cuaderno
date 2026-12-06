/**
 * Componente Vertical Menu - Módulo de menús de navegación colapsables para sidebar.
 * Soporta transiciones animadas con GSAP si el contenedor tiene la clase 'animated'.
 * Permite definir clases personalizadas para los estados activos mediante atributos
 * `active-principal` y `active-item` (incluso múltiples clases separadas por espacios),
 * modos múltiples con `.multi` / `.open-all`, estado inicial `.open` en cabeceras/ítems
 * y persistencia en `localStorage`.
 *
 * @function verticalMenu
 * @description Activa menús verticales con acordeones que expanden sub-ítems
 *              y administran clases de estado activo tanto para cabeceras
 *              como para sub-enlaces de forma declarativa y retrocompatible.
 *
 * @example
 * <div class="vertical-menu animated w100" active-principal="bg-active-header" active-item="bg-active-link">
 *   <div class="vertical-menu-item flex-column w100">
 *     <div class="vertical-menu-header w100 open">
 *       <p>Diseño</p>
 *       <p class="arrow-icon">v</p>
 *     </div>
 *     <div class="vertical-menu-content w100 hidden">
 *       <p class="vertical-menu-link active" data-remote="c1">Cabecera</p>
 *       <p class="vertical-menu-link" data-remote="c2">Fondo</p>
 *     </div>
 *   </div>
 *   <p class="vertical-menu-link">Contenido</p>
 * </div>
 *
 * @css .vertical-menu          - Contenedor principal
 * @css .vertical-menu.animated - Activa transiciones GSAP
 * @css .vertical-menu.multi    - Permite mantener múltiples submenús abiertos
 * @css .vertical-menu.open-all - Alias declarativo de .multi
 * @css .vertical-menu-item     - Grupo contenedor de cabecera y contenido
 * @css .vertical-menu-header   - Botón cabecera para expandir/colapsar (.open opcional inicial)
 * @css .vertical-menu-content  - Contenedor de sub-enlaces (colapsable)
 * @css .vertical-menu-link     - Enlace clickeable (sub-item o item raíz)
 * @css .active                 - Estado activo por defecto
 * @css .open                   - Estado de grupo abierto/desplegado
 * @css .hidden                 - Estado oculto
 *
 * @requires gsap - GreenSock Animation Platform (opcional)
 * @returns {{ syncRemote: Function, refresh: Function, destroy: Function }} Controlador del menú vertical
 */

const _vmAnimConfig = {
  duration: 0.3,
  ease: 'power2.out',
  easeClose: 'power2.in'
};

let _vmReducedMotionQuery = null;

function _vmGetGsap() {
  return typeof gsap !== 'undefined' ? gsap : null;
}

function _vmPrefersReducedMotion() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_vmReducedMotionQuery) {
    _vmReducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
  }
  return _vmReducedMotionQuery.matches;
}

function _vmParseClasses(raw, fallback = 'active') {
  const source = typeof raw === 'string' && raw.trim() ? raw : fallback;
  return source.trim().split(/\s+/).filter(Boolean);
}

function _vmAddClasses(el, classes) {
  if (!el || !classes.length) return;
  el.classList.add(...classes);
}

function _vmRemoveClasses(el, classes) {
  if (!el || !classes.length) return;
  el.classList.remove(...classes);
}

function _vmHasAllClasses(el, classes) {
  if (!el || !classes.length) return false;
  return classes.every((cls) => el.classList.contains(cls));
}

function _vmIsMulti(menu) {
  return Boolean(menu && (menu.classList.contains('multi') || menu.classList.contains('open-all')));
}

function _vmEscapeSelector(val) {
  if (typeof CSS !== 'undefined' && typeof CSS.escape === 'function') {
    return CSS.escape(val);
  }
  return String(val).replace(/([^\w-])/g, '\\$1');
}

function _vmGetStorageKey() {
  try {
    return `vertical_menu_active_${window.location.pathname}`;
  } catch {
    return 'vertical_menu_active_default';
  }
}

function _vmReadStorage(key) {
  try {
    if (typeof localStorage === 'undefined') return null;
    const raw = localStorage.getItem(key);
    if (!raw) return null;
    const parsed = JSON.parse(raw);
    return parsed && typeof parsed === 'object' ? parsed : null;
  } catch {
    return null;
  }
}

function _vmWriteStorage(key, value) {
  try {
    if (typeof localStorage === 'undefined') return;
    localStorage.setItem(key, JSON.stringify(value));
  } catch {
    // Modo privado o sandbox sin almacenamiento disponible
  }
}

function _vmOwnItems(menu) {
  return Array.from(menu.querySelectorAll('.vertical-menu-item')).filter(
    (item) => item.closest('.vertical-menu') === menu
  );
}

function _vmOwnHeaders(menu) {
  return Array.from(menu.querySelectorAll('.vertical-menu-header')).filter(
    (header) => header.closest('.vertical-menu') === menu
  );
}

function _vmOwnLinks(menu) {
  return Array.from(menu.querySelectorAll('.vertical-menu-link')).filter(
    (link) => link.closest('.vertical-menu') === menu
  );
}

function _vmGetItemHeader(item) {
  return Array.from(item.querySelectorAll('.vertical-menu-header')).find(
    (h) => h.closest('.vertical-menu-item') === item
  ) || null;
}

function _vmGetItemContent(item) {
  return Array.from(item.querySelectorAll('.vertical-menu-content')).find(
    (c) => c.closest('.vertical-menu-item') === item
  ) || null;
}

function _vmSyncHeaderAria(item, isOpen) {
  const header = _vmGetItemHeader(item);
  if (!header) return;
  if (!header.hasAttribute('role')) {
    header.setAttribute('role', 'button');
  }
  if (!header.hasAttribute('tabindex')) {
    header.setAttribute('tabindex', '0');
  }
  header.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
}

function _vmOpenWithoutAnimation(content, item) {
  const gsapRef = _vmGetGsap();
  if (gsapRef) gsapRef.killTweensOf(content);

  item.classList.add('open');
  content.classList.remove('hidden');
  content.style.removeProperty('max-height');
  content.style.removeProperty('height');
  content.style.removeProperty('opacity');
  content.style.removeProperty('overflow');
  _vmSyncHeaderAria(item, true);
}

function _vmCloseWithoutAnimation(content, item) {
  const gsapRef = _vmGetGsap();
  if (gsapRef) gsapRef.killTweensOf(content);

  item.classList.remove('open');
  content.style.removeProperty('max-height');
  content.style.removeProperty('height');
  content.style.removeProperty('opacity');
  content.style.removeProperty('overflow');
  content.classList.add('hidden');
  _vmSyncHeaderAria(item, false);
}

function _vmAnimateOpen(content, item, gsapRef) {
  gsapRef.killTweensOf(content);
  item.classList.add('open');
  content.classList.remove('hidden');
  content.style.removeProperty('max-height');
  content.style.overflow = 'hidden';
  _vmSyncHeaderAria(item, true);

  const height = content.scrollHeight;

  gsapRef.fromTo(
    content,
    { height: 0, opacity: 0 },
    {
      height: height,
      opacity: 1,
      duration: _vmAnimConfig.duration,
      ease: _vmAnimConfig.ease,
      onComplete: () => {
        gsapRef.set(content, { clearProps: 'height,opacity,overflow' });
      }
    }
  );
}

function _vmAnimateClose(content, item, gsapRef) {
  gsapRef.killTweensOf(content);
  content.style.overflow = 'hidden';
  _vmSyncHeaderAria(item, false);

  gsapRef.to(content, {
    height: 0,
    opacity: 0,
    duration: _vmAnimConfig.duration * 0.7,
    ease: _vmAnimConfig.easeClose,
    onComplete: () => {
      item.classList.remove('open');
      content.classList.add('hidden');
      gsapRef.set(content, { clearProps: 'height,opacity,overflow' });
    }
  });
}

function _vmShouldAnimate(menu) {
  const gsapRef = _vmGetGsap();
  return Boolean(
    gsapRef &&
    menu.classList.contains('animated') &&
    !_vmPrefersReducedMotion()
  ) ? gsapRef : null;
}

function _vmClearActiveLinks(menu, activeItemClasses) {
  _vmOwnLinks(menu).forEach((link) => {
    _vmRemoveClasses(link, activeItemClasses);
    link.classList.remove('active');
  });
}

function _vmClearActiveHeaders(menu, activePrincipalClasses) {
  _vmOwnHeaders(menu).forEach((header) => {
    _vmRemoveClasses(header, activePrincipalClasses);
    header.classList.remove('active');
    if (header.firstElementChild) {
      _vmRemoveClasses(header.firstElementChild, activePrincipalClasses);
      header.firstElementChild.classList.remove('active');
    }
  });
}

function _vmActivateHeader(item, activePrincipalClasses) {
  if (!item) return;
  const header = _vmGetItemHeader(item);
  if (!header) return;
  _vmAddClasses(header, activePrincipalClasses);
  if (header.firstElementChild) {
    _vmAddClasses(header.firstElementChild, activePrincipalClasses);
  }
}

function _vmCloseOtherItems(menu, exceptItem, gsapRef) {
  if (_vmIsMulti(menu)) return;

  _vmOwnItems(menu).forEach((openItem) => {
    if (openItem === exceptItem || !openItem.classList.contains('open')) return;
    const openContent = _vmGetItemContent(openItem);
    if (!openContent) {
      openItem.classList.remove('open');
      _vmSyncHeaderAria(openItem, false);
      return;
    }

    if (gsapRef) {
      _vmAnimateClose(openContent, openItem, gsapRef);
    } else {
      _vmCloseWithoutAnimation(openContent, openItem);
    }
  });
}

function _vmSyncActiveRemoteAcrossMenus(remoteId) {
  if (!remoteId) return;

  const escapedId = _vmEscapeSelector(remoteId);

  document.querySelectorAll('.vertical-menu').forEach((menu) => {
    const activePrincipalClasses = _vmParseClasses(menu.getAttribute('active-principal'), 'active');
    const activeItemClasses = _vmParseClasses(menu.getAttribute('active-item'), 'active');

    let targetLink = null;
    try {
      targetLink = _vmOwnLinks(menu).find(
        (link) => link.matches(`[data-remote="${escapedId}"]`) || (link.dataset && link.dataset.remote === remoteId)
      ) || null;
    } catch {
      targetLink = _vmOwnLinks(menu).find((link) => link.dataset && link.dataset.remote === remoteId) || null;
    }
    if (!targetLink) return;

    const parentItem = targetLink.closest('.vertical-menu-item');
    const gsapRef = menu.hasAttribute('data-menu-ready') ? _vmShouldAnimate(menu) : null;

    _vmClearActiveLinks(menu, activeItemClasses);
    _vmAddClasses(targetLink, activeItemClasses);

    _vmCloseOtherItems(menu, parentItem, gsapRef);

    _vmClearActiveHeaders(menu, activePrincipalClasses);

    if (parentItem && parentItem.closest('.vertical-menu') === menu) {
      _vmActivateHeader(parentItem, activePrincipalClasses);

      const content = _vmGetItemContent(parentItem);
      if (content) {
        if (!parentItem.classList.contains('open')) {
          if (gsapRef) {
            _vmAnimateOpen(content, parentItem, gsapRef);
          } else {
            _vmOpenWithoutAnimation(content, parentItem);
          }
        } else {
          content.classList.remove('hidden');
          // No pisar height si hay un tween de apertura GSAP en curso
          const isTweening = gsapRef && typeof gsapRef.isTweening === 'function' && gsapRef.isTweening(content);
          if (!isTweening) {
            content.style.removeProperty('height');
          }
          _vmSyncHeaderAria(parentItem, true);
        }
      }
    }
  });
}

function _vmToggleHeader(header) {
  const item = header.closest('.vertical-menu-item');
  const menu = header.closest('.vertical-menu');
  if (!item || !menu || item.closest('.vertical-menu') !== menu) return;

  const content = _vmGetItemContent(item);
  if (!content) return;

  const isOpen = item.classList.contains('open');
  const gsapRef = _vmShouldAnimate(menu);

  _vmCloseOtherItems(menu, item, gsapRef);

  if (isOpen) {
    if (gsapRef) {
      _vmAnimateClose(content, item, gsapRef);
    } else {
      _vmCloseWithoutAnimation(content, item);
    }
  } else {
    if (gsapRef) {
      _vmAnimateOpen(content, item, gsapRef);
    } else {
      _vmOpenWithoutAnimation(content, item);
    }

    // Al abrir el desplegable, seleccionar el primer link SOLO si no hay ya un link activo dentro
    const activeItemClasses = _vmParseClasses(menu.getAttribute('active-item'), 'active');
    const ownSubLinks = Array.from(content.querySelectorAll('.vertical-menu-link')).filter(
      (l) => l.closest('.vertical-menu-item') === item
    );
    const hasActiveLink = ownSubLinks.some((l) => _vmHasAllClasses(l, activeItemClasses));

    if (!hasActiveLink && ownSubLinks.length) {
      ownSubLinks[0].click();
    }
  }
}

function _vmHandleLinkClick(link) {
  const menu = link.closest('.vertical-menu');
  if (!menu) return;

  const remoteId = link.dataset ? link.dataset.remote : '';

  if (remoteId) {
    _vmSyncActiveRemoteAcrossMenus(remoteId);
    _vmWriteStorage(_vmGetStorageKey(), { remote: remoteId });
  } else {
    const activeItemClasses = _vmParseClasses(menu.getAttribute('active-item'), 'active');
    const activePrincipalClasses = _vmParseClasses(menu.getAttribute('active-principal'), 'active');
    const parentItem = link.closest('.vertical-menu-item');

    _vmClearActiveLinks(menu, activeItemClasses);
    _vmAddClasses(link, activeItemClasses);

    _vmClearActiveHeaders(menu, activePrincipalClasses);
    if (parentItem && parentItem.closest('.vertical-menu') === menu) {
      _vmActivateHeader(parentItem, activePrincipalClasses);
    }
  }
}

function _vmInitAllMenus() {
  const storageKey = _vmGetStorageKey();
  const savedState = _vmReadStorage(storageKey);
  let targetRemoteId = null;

  if (savedState && savedState.remote && document.getElementById(savedState.remote)) {
    targetRemoteId = savedState.remote;
  }

  // Fallback si no hay estado en localStorage: buscar link con .active o primer link con data-remote
  if (!targetRemoteId) {
    const activeLink = document.querySelector('.vertical-menu-link.active[data-remote]');
    if (activeLink && activeLink.dataset && activeLink.dataset.remote) {
      targetRemoteId = activeLink.dataset.remote;
    } else {
      const firstRemoteLink = document.querySelector('.vertical-menu-link[data-remote]');
      if (firstRemoteLink && firstRemoteLink.dataset && firstRemoteLink.dataset.remote) {
        targetRemoteId = firstRemoteLink.dataset.remote;
      }
    }
  }

  // Inicializar estado declarativo de cada menú (.open / colapsado por defecto)
  document.querySelectorAll('.vertical-menu').forEach((menu) => {
    const isMulti = _vmIsMulti(menu);
    const items = _vmOwnItems(menu);
    const activePrincipalClasses = _vmParseClasses(menu.getAttribute('active-principal'), 'active');

    let openedFirst = false;

    items.forEach((item) => {
      const header = _vmGetItemHeader(item);
      const content = _vmGetItemContent(item);
      const markedOpen = Boolean(
        (header && header.classList.contains('open')) ||
        item.classList.contains('open')
      );

      if (markedOpen && (isMulti || !openedFirst)) {
        openedFirst = true;
        if (content) {
          _vmOpenWithoutAnimation(content, item);
        } else {
          item.classList.add('open');
          _vmSyncHeaderAria(item, true);
        }
        _vmActivateHeader(item, activePrincipalClasses);
      } else {
        if (content) {
          _vmCloseWithoutAnimation(content, item);
        } else {
          item.classList.remove('open');
          _vmSyncHeaderAria(item, false);
        }
      }
    });
  });

  if (targetRemoteId) {
    _vmSyncActiveRemoteAcrossMenus(targetRemoteId);

    const targetPanel = document.getElementById(targetRemoteId);
    if (targetPanel) {
      const container = targetPanel.closest('.remote-container');
      if (container) {
        container.querySelectorAll('.remote-content').forEach((content) => {
          if (content === targetPanel) {
            content.classList.remove('hidden');
            content.classList.add('active');
          } else {
            content.classList.remove('active');
            content.classList.add('hidden');
          }
        });
      }
    }
  }

  document.querySelectorAll('.vertical-menu').forEach((menu) => {
    menu.setAttribute('data-menu-ready', 'true');
  });

  document.querySelectorAll('.remote-container').forEach((container) => {
    container.setAttribute('data-container-ready', 'true');
  });
}

export function verticalMenu() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { syncRemote: () => {}, refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeVerticalMenuBound && window.__fmeVerticalMenuController) {
    window.__fmeVerticalMenuController.refresh();
    return window.__fmeVerticalMenuController;
  }

  const onClick = (e) => {
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;

    const header = target.closest('.vertical-menu-header');
    if (header) {
      _vmToggleHeader(header);
      return;
    }

    const link = target.closest('.vertical-menu-link');
    if (link) {
      _vmHandleLinkClick(link);
    }
  };

  const onKeyDown = (e) => {
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;

    const header = target.closest('.vertical-menu-header');
    if (header && (e.key === 'Enter' || e.key === ' ')) {
      if (header.tagName !== 'BUTTON' && header.tagName !== 'A') {
        e.preventDefault();
        _vmToggleHeader(header);
      }
    }
  };

  const onDynamicContent = () => {
    _vmInitAllMenus();
  };

  document.addEventListener('click', onClick);
  document.addEventListener('keydown', onKeyDown);
  document.addEventListener('contentUpdated', onDynamicContent);
  document.addEventListener('remoteContentUpdated', onDynamicContent);
  document.addEventListener('previewUpdated', onDynamicContent);

  const controller = {
    syncRemote: _vmSyncActiveRemoteAcrossMenus,
    refresh: _vmInitAllMenus,
    destroy: () => {
      document.removeEventListener('click', onClick);
      document.removeEventListener('keydown', onKeyDown);
      document.removeEventListener('contentUpdated', onDynamicContent);
      document.removeEventListener('remoteContentUpdated', onDynamicContent);
      document.removeEventListener('previewUpdated', onDynamicContent);
      window.__fmeVerticalMenuBound = false;
      delete window.__fmeVerticalMenuController;
    }
  };

  window.__fmeVerticalMenuBound = true;
  window.__fmeVerticalMenuController = controller;

  _vmInitAllMenus();

  return controller;
}
