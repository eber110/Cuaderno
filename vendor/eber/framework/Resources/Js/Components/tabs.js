/**
 * @function tabs
 * @description Sistema de pestañas accesibles WAI-ARIA (`role="tablist"`, `role="tab"`, `role="tabpanel"`, `aria-selected`, `aria-controls`, `aria-hidden`) con navegación por teclado (`ArrowLeft`/`ArrowRight`/`ArrowUp`/`ArrowDown`/`Home`/`End`), aislamiento completo para pestañas anidadas, transiciones GSAP opcionales (`.animated`) y emisión del evento `fme:tabChanged`.
 *
 * Selecciona la pestaña inicial siguiendo esta prioridad: primer `.tab-btn.open` → primer `.tab-btn.active` → botón cuyo `data-tab` coincida con un `.tab-content.active` visible → primer `.tab-btn` disponible. Todos los demás paneles reciben `.hidden` y `aria-hidden="true"`.
 *
 * Sus reglas base en `Resources/Css/moduleJsStyle.css` usan `:where(.tab-btn)` y `:where(.tab-content.hidden)` para dejar el diseño visual libre a tus utilidades JIT sin `!important`.
 *
 * @note Gracias al aislamiento mediante `.closest('.tabs')`, puedes anidar un bloque `.tabs` completo dentro de un `.tab-content` padre sin conflictos de IDs ni transiciones cruzadas.
 * @note Al activar una pestaña con GSAP (`.tabs.animated`), limpia la propiedad `opacity` con `clearProps` al terminar la transición y respeta `prefers-reduced-motion: reduce`.
 * @note Usa `CSS.escape()` al resolver `data-tab` como `#id`, por lo que admite IDs con puntos, dos puntos o guiones de forma segura.
 *
 * @attribute data-tab="idPanel" - (Requerido en cada `.tab-btn`) ID del `.tab-content` correspondiente dentro del mismo contenedor `.tabs` que se mostrará al activar la pestaña.
 *
 * @css .tabs - Contenedor raíz que agrupa `.tabs-nav` y sus paneles `.tab-content`.
 * @css .tabs.animated - Activa fundido cruzado GSAP de entrada y salida al cambiar de pestaña.
 * @css .tabs-nav - Contenedor de botones de navegación (recibe `role="tablist"` automáticamente).
 * @css .tab-btn - Botón disparador de cada pestaña (recibe `role="tab"`, `cursor: pointer` y `tabindex` gestionado).
 * @css .tab-btn.open - Marca declarativamente la pestaña que debe mostrarse abierta al cargar la página (también acepta `.active`).
 * @css .tab-content - Cada panel de contenido cuyo `id` coincide con el `data-tab` de su botón (recibe `role="tabpanel"`).
 * @css .active - Clase añadida al `.tab-btn` y al `.tab-content` visibles en cada momento.
 * @css .hidden - Clase añadida a los `.tab-content` inactivos (`display: none`).
 *
 * @method tabs() - Inicializa todos los `.tabs` del DOM, vincula eventos de clic/teclado y retorna `{ activate, refresh, destroy }`.
 * @method controller.activate(tabBtnOrSelector, animate) - Activa programáticamente una pestaña pasando su nodo `.tab-btn` o selector CSS (`animate = false` cambia al instante).
 * @method controller.refresh() - Re-inicializa pestañas añadidas dinámicamente tras cargas AJAX.
 * @method controller.destroy() - Remueve listeners globales y limpia `window.__fmeTabsBound` / `window.__fmeTabsController`.
 *
 * @event fme:tabChanged - [emite] Disparado en el contenedor `.tabs` (`bubbles: true`) tras activar una pestaña; `event.detail` contiene `{ tabId, button, content }`.
 * @event contentUpdated - [escucha] Ejecuta `refresh()` cuando se inserta nuevo HTML en el DOM.
 * @event remoteContentUpdated - [escucha] Ejecuta `refresh()` cuando `remoteContent` actualiza la vista.
 * @event previewUpdated - [escucha] Ejecuta `refresh()` al actualizar vistas parciales.
 *
 * @requires gsap - GreenSock Animation Platform (opcional; solo usada si `.tabs` tiene la clase `.animated`).
 *
 * @example
 * <!-- Grupo de 4 pestañas reales con estado inicial .open y estilos JIT -->
 * <!-- @desc Muestra pestañas horizontales completas con panel inicial abierto y navegación por flechas del teclado. -->
 * <div class="tabs animated flex-column gap15">
 *   <div class="tabs-nav flex-row gap8 border-b-1 pb10">
 *     <button type="button" class="tab-btn open p10 pl15 pr15 br8" data-tab="tabResumen">Resumen</button>
 *     <button type="button" class="tab-btn p10 pl15 pr15 br8" data-tab="tabPedidos">Pedidos (12)</button>
 *     <button type="button" class="tab-btn p10 pl15 pr15 br8" data-tab="tabFacturas">Facturas</button>
 *     <button type="button" class="tab-btn p10 pl15 pr15 br8" data-tab="tabSeguridad">Seguridad</button>
 *   </div>
 *   <div id="tabResumen" class="tab-content p15 back1 br10">Resumen de actividad y saldo del cliente.</div>
 *   <div id="tabPedidos" class="tab-content hidden p15 back1 br10">Listado histórico de los 12 pedidos recientes.</div>
 *   <div id="tabFacturas" class="tab-content hidden p15 back1 br10">Comprobantes fiscales disponibles para descarga.</div>
 *   <div id="tabSeguridad" class="tab-content hidden p15 back1 br10">Sesiones activas y autenticación en dos pasos.</div>
 * </div>
 *
 * @example
 * <!-- Pestañas anidadas completamente aisladas dentro de un panel padre -->
 * <!-- @desc Un .tabs hijo dentro de #tabConfiguracion mantiene su propio estado sin afectar a las pestañas principales. -->
 * <div class="tabs">
 *   <div class="tabs-nav flex-row gap10">
 *     <button type="button" class="tab-btn open" data-tab="tabGeneral">General</button>
 *     <button type="button" class="tab-btn" data-tab="tabConfig">Configuración</button>
 *   </div>
 *   <div id="tabGeneral" class="tab-content p15">Datos generales de la cuenta.</div>
 *   <div id="tabConfig" class="tab-content hidden p15">
 *     <div class="tabs animated">
 *       <div class="tabs-nav flex-row gap8 mb10">
 *         <button type="button" class="tab-btn open" data-tab="subNotif">Notificaciones</button>
 *         <button type="button" class="tab-btn" data-tab="subApi">Claves API</button>
 *       </div>
 *       <div id="subNotif" class="tab-content">Alertas por correo y webhook.</div>
 *       <div id="subApi" class="tab-content hidden">Tokens de acceso personal.</div>
 *     </div>
 *   </div>
 * </div>
 *
 * @example
 * // Escuchar fme:tabChanged y activar una pestaña desde JavaScript
 * // @desc Carga datos perezosos cuando el usuario entra a una pestaña o navega directamente hacia ella.
 * const tabsCtrl = tabs();
 * document.querySelector('.tabs')?.addEventListener('fme:tabChanged', (e) => {
 *   console.log('Pestaña activa:', e.detail.tabId, e.detail.content);
 * });
 *
 * // Activar la pestaña de Seguridad al instante (sin animación):
 * // tabsCtrl.activate('[data-tab="tabSeguridad"]', false);
 *
 * @returns {{ activate: Function, refresh: Function, destroy: Function }} Controlador singleton de pestañas.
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
