/**
 * @function verticalMenu
 * @description Sistema de menús laterales colapsables por árbol de grupos (`.vertical-menu-item` → `.vertical-menu-header` + `.vertical-menu-content`) y enlaces directos (`.vertical-menu-link`). Administra clases de estado activo personalizables mediante `active-principal` y `active-item` (acepta múltiples clases separadas por espacio), soporte de apertura múltiple (`.open-all` / `.multi`) o exclusiva por defecto, estado inicial `.open` y persistencia automática de la sección remota activa en `localStorage` por ruta.
 *
 * Al expandir un grupo `.vertical-menu-item` que no tiene ningún enlace activo dentro, selecciona y hace clic automáticamente en su primer `.vertical-menu-link` hijo. Cuando se usan enlaces con `data-remote="idPanel"`, sincroniza automáticamente la cabecera y contenido activo entre todos los `.vertical-menu` de la página.
 *
 * Sus estilos base en `Resources/Css/moduleJsStyle.css` usan `:where(.vertical-menu-header)`, `:where(.vertical-menu-link)` y `:where(.vertical-menu-content.hidden)` sin `maxHeight` inline ni `!important`.
 *
 * @note En modo exclusivo (sin `.open-all`/`.multi`), si varios `.vertical-menu-header` llevan `.open`, solo el primero iniciará abierto; si agregas `.open-all` (o `.multi`), todos los marcados con `.open` permanecerán desplegados.
 * @note En `.vertical-menu-header`, además del propio nodo cabecera, aplica las clases de `active-principal` también a su primer hijo (`header.firstElementChild`) para resaltar iconos o textos internos.
 * @note La persistencia en `localStorage` (`vertical_menu_active_<pathname>`) está protegida con `try/catch` para entornos privados y requiere que exista en el DOM el nodo `#id` apuntado por `data-remote`.
 *
 * @attribute active-principal="clase1 clase2" - (Opcional en `.vertical-menu`, defecto: "active") Lista de clases CSS separadas por espacio que se añaden a la `.vertical-menu-header` activa y a su primer hijo.
 * @attribute active-item="clase1 clase2" - (Opcional en `.vertical-menu`, defecto: "active") Lista de clases CSS separadas por espacio aplicadas al `.vertical-menu-link` seleccionado.
 * @attribute data-remote="idPanel" - (Opcional en `.vertical-menu-link`) Vincula el enlace con un panel `.remote-content#idPanel` y guarda la selección en `localStorage` por URL.
 * @attribute data-menu-ready="true" - (Automático, generado en runtime) Indica que el menú completó su hidratación inicial sin animar durante la carga.
 *
 * @css .vertical-menu - Contenedor principal del menú vertical (soporta aislamiento si hay varios menús en la página).
 * @css .vertical-menu.animated - Activa animación GSAP suave de altura y opacidad al abrir/cerrar submenús.
 * @css .vertical-menu.open-all - Modificador opt-in para permitir múltiples submenús abiertos a la vez sin colapsar los demás.
 * @css .vertical-menu.multi - Alias retrocompatible de `.open-all`.
 * @css .vertical-menu-item - Grupo contenedor de una cabecera colapsable y su sublista de enlaces (admite `.open` inicial).
 * @css .vertical-menu-header - Cabecera interactiva (`role="button"`, `aria-expanded`) que expande/colapsa su grupo; admite `.open` para iniciar expandido.
 * @css .vertical-menu-content - Contenedor colapsable de los sub-enlaces `.vertical-menu-link` (iniciar con `.hidden` si parte cerrado).
 * @css .vertical-menu-link - Enlace o ítem seleccionable (tanto dentro de un submenú como en la raíz de `.vertical-menu`).
 * @css .open - Clase aplicada al `.vertical-menu-item` expandido (y utilizable en HTML inicial sobre `.vertical-menu-header` o `.vertical-menu-item`).
 * @css .active - Clase de estado activo por defecto cuando no se especifican `active-principal` o `active-item`.
 * @css .hidden - Oculta los `.vertical-menu-content` colapsados.
 *
 * @method verticalMenu() - Hidrata todos los `.vertical-menu`, restaura estado `localStorage`, registra eventos globales y retorna `{ syncRemote, refresh, destroy }`.
 * @method controller.syncRemote(remoteId) - Sincroniza manualmente el estado activo y abre el grupo padre correspondiente al `data-remote` indicado.
 * @method controller.refresh() - Re-inicializa menús añadidos dinámicamente al DOM.
 * @method controller.destroy() - Remueve listeners globales de clic, teclado y eventos dinámicos.
 *
 * @event contentUpdated - [escucha] Ejecuta `refresh()` al insertarse nuevos menús en el DOM.
 * @event remoteContentUpdated - [escucha] Ejecuta `refresh()` tras actualizar contenido remoto.
 * @event previewUpdated - [escucha] Ejecuta `refresh()` al actualizar vistas parciales.
 *
 * @requires gsap - GreenSock Animation Platform (opcional; usado únicamente cuando `.vertical-menu` incluye `.animated`).
 * @requires remoteContent - Módulo hermano opcional para conmutar los paneles `.remote-content` referenciados por `data-remote`.
 *
 * @example
 * <!-- Árbol de menú lateral multi-grupo con clases activas personalizadas y paneles remotos -->
 * <!-- @desc Muestra 3 grupos colapsables, enlace raíz directo, clases múltiples en active-principal/active-item y soporte data-remote. -->
 * <aside class="vertical-menu animated w100 back1 p15 br12" active-principal="back2 color2 bold700" active-item="back6 textw br8">
 *   <div class="vertical-menu-item flex-column">
 *     <div class="vertical-menu-header open flex-row space-between p10 br8">
 *       <span>Apariencia</span>
 *       <span>▾</span>
 *     </div>
 *     <div class="vertical-menu-content flex-column gap4 pl12 mt4">
 *       <button type="button" class="vertical-menu-link active p8" data-remote="panelColores">Colores del tema</button>
 *       <button type="button" class="vertical-menu-link p8" data-remote="panelFuentes">Tipografía</button>
 *     </div>
 *   </div>
 *
 *   <div class="vertical-menu-item flex-column">
 *     <div class="vertical-menu-header flex-row space-between p10 br8">
 *       <span>Seguridad</span>
 *       <span>▾</span>
 *     </div>
 *     <div class="vertical-menu-content hidden flex-column gap4 pl12 mt4">
 *       <button type="button" class="vertical-menu-link p8" data-remote="panelIps">IPs bloqueadas</button>
 *       <button type="button" class="vertical-menu-link p8" data-remote="panelSesiones">Sesiones activas</button>
 *     </div>
 *   </div>
 *
 *   <a href="/documentacion" class="vertical-menu-link block p10 br8 mt6">Documentación</a>
 * </aside>
 *
 * @example
 * <!-- Menú con apertura múltiple (.open-all) e ítems desplegados al iniciar -->
 * <!-- @desc Permite al usuario mantener varios grupos abiertos simultáneamente para explorar categorías largas en un sidebar. -->
 * <nav class="vertical-menu open-all animated flex-column gap8">
 *   <div class="vertical-menu-item">
 *     <div class="vertical-menu-header open p10 bold600">Catálogo</div>
 *     <div class="vertical-menu-content flex-column gap4 pl10">
 *       <a href="/productos" class="vertical-menu-link p6">Todos los productos</a>
 *       <a href="/categorias" class="vertical-menu-link p6">Categorías</a>
 *     </div>
 *   </div>
 *   <div class="vertical-menu-item">
 *     <div class="vertical-menu-header open p10 bold600">Reportes</div>
 *     <div class="vertical-menu-content flex-column gap4 pl10">
 *       <a href="/ventas" class="vertical-menu-link p6">Ventas mensuales</a>
 *       <a href="/stock" class="vertical-menu-link p6">Inventario bajo</a>
 *     </div>
 *   </div>
 * </nav>
 *
 * @example
 * // Sincronizar menú lateral desde JavaScript con syncRemote() y refresh()
 * // @desc Activa programáticamente un enlace remoto tras navegar por URL o recargar secciones por AJAX.
 * const vmCtrl = verticalMenu();
 * // Sincronizar estado activo al abrir una sección directamente:
 * vmCtrl.syncRemote('panelSesiones');
 *
 * @returns {{ syncRemote: Function, refresh: Function, destroy: Function }} Controlador singleton del menú vertical.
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
