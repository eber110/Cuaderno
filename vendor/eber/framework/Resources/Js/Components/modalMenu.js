/**
 * @function modalMenu
 * @description Sistema de menús desplegables y contextuales posicionados en `fixed` respecto a un botón activador `.open-modal-menu`, tomando automáticamente su hermano inmediato `.content-modal-menu`. Soporta activación por clic o por hover (`.on-mouse` en puntero fino), exclusividad entre múltiples menús abiertos, cierre por cambio de foco (`focusin`), `Escape`, scroll externo o `resize`, y ajuste automático dentro de los bordes del viewport (*clamping*).
 *
 * Al abrir un menú, cierra cualquier otro `.content-modal-menu` abierto, añade `.active` y `aria-expanded="true"` al botón disparador, y aplica `data-modal-align="right"` si el botón tiene clase `.right`. Cuando pierde el foco hacia fuera del botón o del menú (por ejemplo al pulsar `Tab`), se cierra automáticamente.
 *
 * Sus estilos base en `Resources/Css/moduleJsStyle.css` están envueltos en `:where(.content-modal-menu)` con `z-index: var(--modal-menu-z, 900)`, permitiendo aplicar fondos, sombras, padding y bordes JIT directamente en `.content-modal-menu` sin usar `!important`.
 *
 * @note El nodo `.content-modal-menu` debe colocarse inmediatamente después (`nextElementSibling`) de su botón `.open-modal-menu` y comenzar con la clase `.hidden`.
 * @note En dispositivos táctiles (`hover: none`), `.on-mouse` se ignora para hover y conmuta automáticamente a apertura por toque/clic.
 * @note Al hacer scroll dentro del propio `.content-modal-menu` (menús largos), el menú permanece abierto; solo se cierra si se hace scroll en el documento o en otro contenedor padre.
 *
 * @attribute data-modal-align="right" - (Automático, generado en runtime) Aplicado sobre `.content-modal-menu` cuando el disparador tiene clase `.right` (y no `.left`) para alinear el contenido a la derecha.
 *
 * @css .open-modal-menu - Botón o elemento disparador obligatorio cuyo hermano siguiente debe ser `.content-modal-menu`.
 * @css .open-modal-menu.active - Estado activo añadido al disparador mientras su menú está abierto (útil para rotar flechas o animar iconos).
 * @css .open-modal-menu.animated - Activa animación GSAP suave en apertura y cierre (respeta `prefers-reduced-motion` y usa `killTweensOf`).
 * @css .open-modal-menu.on-mouse - Activa apertura y cierre al pasar el cursor (`mouseenter`/`mouseleave` con retardo de `150 ms` para poder moverse hacia el panel) en dispositivos con puntero fino.
 * @css .open-modal-menu.left - Alinea el borde izquierdo del menú con el botón (comportamiento por defecto si no es `.right`).
 * @css .open-modal-menu.right - Alinea el borde derecho del menú con el borde derecho del botón activador.
 * @css .open-modal-menu.bottom - Intenta desplegar el menú hacia arriba encima del botón (revierte hacia abajo automáticamente si no cabe en pantalla).
 * @css .content-modal-menu - Panel desplegable flotante hermano del disparador (`position: fixed`, envuelto en `:where(.content-modal-menu)`).
 * @css .hidden - Clase inicial obligatoria en `.content-modal-menu` para ocultarlo hasta su apertura.
 *
 * @cssvar --modal-menu-z - (Defecto: 900) Capa `z-index` aplicada a `:where(.content-modal-menu)`.
 *
 * @method modalMenu() - Registra la delegación global de hover, clic, foco, teclado y scroll; devuelve `{ closeAll, destroy }`.
 * @method controller.closeAll(animate) - Cierra todos los `.content-modal-menu` abiertos (pasa `true` para animar con GSAP si corresponde).
 * @method controller.destroy() - Cierra los menús abiertos, remueve todos los listeners globales y limpia `window.__fmeModalMenuBound`.
 *
 * @requires gsap - GreenSock Animation Platform (opcional; usado únicamente en disparadores con clase `.animated`).
 *
 * @example
 * <!-- Barra de navegación con múltiples menús contextuales exclusivos (clic y hover) -->
 * <!-- @desc Al abrir un menú o mover el foco con Tab, cualquier otro menú abierto en la barra se cierra automáticamente. -->
 * <nav class="flex-row space-between center-v p15 back1 border-b-1">
 *   <div class="flex-row gap15">
 *     <div>
 *       <button type="button" class="open-modal-menu on-mouse animated left p8 br8" aria-expanded="false">
 *         Productos ▾
 *       </button>
 *       <div class="content-modal-menu hidden back1 p12 br12 border1 shadow wpx220">
 *         <a href="/productos/web" class="block p8 br6">Aplicaciones Web</a>
 *         <a href="/productos/cloud" class="block p8 br6">Servicios Cloud</a>
 *         <a href="/productos/api" class="block p8 br6">API Pública</a>
 *       </div>
 *     </div>
 *     <div>
 *       <button type="button" class="open-modal-menu animated left p8 br8" aria-expanded="false">
 *         Acciones ▾
 *       </button>
 *       <div class="content-modal-menu hidden back1 p12 br12 border1 shadow wpx200">
 *         <button type="button" class="w100 p8 br6">Exportar CSV</button>
 *         <button type="button" class="w100 p8 br6">Duplicar vista</button>
 *       </div>
 *     </div>
 *   </div>
 *
 *   <div>
 *     <button type="button" class="open-modal-menu right animated p8 br50 border1" aria-expanded="false">
 *       Mi Perfil ▾
 *     </button>
 *     <div class="content-modal-menu hidden back1 p15 br12 border1 shadow wpx220">
 *       <a href="/perfil" class="block p8 br6">Configuración</a>
 *       <a href="/logout" class="block p8 br6 color-danger">Cerrar sesión</a>
 *     </div>
 *   </div>
 * </nav>
 *
 * @example
 * <!-- Menú desplegado hacia arriba en barra inferior o footer (.bottom) -->
 * <!-- @desc Posiciona el menú encima del disparador y se ajusta automáticamente al viewport si el espacio superior es insuficiente. -->
 * <div class="p20">
 *   <button type="button" class="open-modal-menu bottom right animated p10 br8 back2">
 *     Opciones rápidas ▲
 *   </button>
 *   <div class="content-modal-menu hidden back1 p10 br10 border1 shadow wpx180">
 *     <a href="#ayuda" class="block p8">Centro de ayuda</a>
 *     <a href="#soporte" class="block p8">Contactar soporte</a>
 *   </div>
 * </div>
 *
 * @example
 * // Personalizar z-index y cerrar menús programáticamente tras una acción
 * // @desc Eleva --modal-menu-z por encima de cabeceras sticky y cierra menús abiertos al disparar un modal o navegación SPA.
 * // CSS:
 * // :root { --modal-menu-z: 1200; }
 *
 * const menuCtrl = modalMenu();
 * document.querySelectorAll('.content-modal-menu a').forEach((link) => {
 *   link.addEventListener('click', () => menuCtrl?.closeAll(true));
 * });
 *
 * @returns {{ closeAll: Function, destroy: Function }|null} Controlador singleton o `null` fuera del navegador.
 */

const _mmAnimConfig = {
  duration: 0.15,
  ease: 'power2.out',
  openFromY: -15,
  openFromOpacity: 0,
  closeToY: -10,
  closeToOpacity: 0
};

let _mmActiveController = null;
let _mmHoverNoneMql = null;
let _mmHoverFineMql = null;
let _mmReducedMotionMql = null;

const _mmMenuToButton = new WeakMap();
const _mmHoverTimers = new WeakMap();

function _mmGetGsap() {
  if (typeof window !== 'undefined' && typeof window.gsap !== 'undefined') {
    return window.gsap;
  }
  if (typeof gsap !== 'undefined') {
    return gsap;
  }
  return null;
}

function _mmIsTouchOnly() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_mmHoverNoneMql) {
    _mmHoverNoneMql = window.matchMedia('(hover: none)');
  }
  return Boolean(_mmHoverNoneMql && _mmHoverNoneMql.matches);
}

function _mmSupportsHover() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return true;
  }
  if (!_mmHoverFineMql) {
    _mmHoverFineMql = window.matchMedia('(hover: hover) and (pointer: fine)');
  }
  return Boolean(_mmHoverFineMql && _mmHoverFineMql.matches);
}

function _mmPrefersReducedMotion() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_mmReducedMotionMql) {
    _mmReducedMotionMql = window.matchMedia('(prefers-reduced-motion: reduce)');
  }
  return Boolean(_mmReducedMotionMql && _mmReducedMotionMql.matches);
}

function _mmCancelMenuHoverTimer(menu) {
  if (!menu) return;
  const timerId = _mmHoverTimers.get(menu);
  if (timerId !== undefined) {
    clearTimeout(timerId);
    _mmHoverTimers.delete(menu);
  }
}

function _mmResolveButton(menu) {
  if (!menu) return null;
  const tracked = _mmMenuToButton.get(menu);
  if (tracked && tracked.isConnected) {
    return tracked;
  }
  const prev = menu.previousElementSibling;
  if (prev && prev.classList && prev.classList.contains('open-modal-menu')) {
    return prev;
  }
  return null;
}

export function modalMenu() {
  if (typeof window === 'undefined' || typeof document === 'undefined') {
    return null;
  }
  if (window.__fmeModalMenuBound) {
    return _mmActiveController;
  }
  window.__fmeModalMenuBound = true;

  let destroyed = false;

  /**
   * Anima la apertura del menú usando GSAP si el botón tiene clase 'animated'.
   * @param {HTMLElement} menu - Menú a animar
   * @param {HTMLElement|null} button - Botón activador
   */
  function animateMenuOpen(menu, button) {
    const gsapInstance = _mmGetGsap();
    const shouldAnimate = Boolean(
      gsapInstance &&
      button &&
      button.classList.contains('animated') &&
      !_mmPrefersReducedMotion()
    );

    delete menu.dataset.mmClosing;
    if (gsapInstance) {
      gsapInstance.killTweensOf(menu);
    }

    if (button) {
      button.classList.add('active');
      button.setAttribute('aria-expanded', 'true');
    }

    if (!shouldAnimate) {
      if (gsapInstance) {
        gsapInstance.set(menu, { clearProps: 'opacity,y,scale' });
      }
      return;
    }

    gsapInstance.fromTo(
      menu,
      {
        opacity: _mmAnimConfig.openFromOpacity,
        y: _mmAnimConfig.openFromY,
        scale: 0.95
      },
      {
        opacity: 1,
        y: 0,
        scale: 1,
        duration: _mmAnimConfig.duration,
        ease: _mmAnimConfig.ease,
        onComplete: () => {
          gsapInstance.set(menu, { clearProps: 'opacity,y,scale' });
        }
      }
    );
  }

  /**
   * Anima el cierre del menú usando GSAP si el botón tiene clase 'animated'.
   * @param {HTMLElement} menu - Menú a animar
   * @param {HTMLElement|null} button - Botón activador (opcional)
   */
  function animateMenuClose(menu, button = null) {
    if (!menu) return;
    _mmCancelMenuHoverTimer(menu);

    const gsapInstance = _mmGetGsap();
    const resolvedButton = button || _mmResolveButton(menu);
    const shouldAnimate = Boolean(
      gsapInstance &&
      resolvedButton &&
      resolvedButton.classList.contains('animated') &&
      !_mmPrefersReducedMotion()
    );

    if (shouldAnimate && menu.dataset.mmClosing === 'true') {
      return;
    }

    if (gsapInstance) {
      gsapInstance.killTweensOf(menu);
    }

    if (resolvedButton) {
      resolvedButton.classList.remove('active');
      resolvedButton.setAttribute('aria-expanded', 'false');
    }

    if (!shouldAnimate) {
      delete menu.dataset.mmClosing;
      menu.classList.add('hidden');
      if (gsapInstance) {
        gsapInstance.set(menu, { clearProps: 'opacity,y,scale' });
      }
      return;
    }

    menu.dataset.mmClosing = 'true';

    gsapInstance.to(menu, {
      opacity: _mmAnimConfig.closeToOpacity,
      y: _mmAnimConfig.closeToY,
      scale: 0.95,
      duration: _mmAnimConfig.duration * 0.7,
      ease: 'power2.in',
      onComplete: () => {
        delete menu.dataset.mmClosing;
        menu.classList.add('hidden');
        gsapInstance.set(menu, { clearProps: 'opacity,y,scale' });
      }
    });
  }

  /**
   * Posiciona y muestra el menú relativo al botón activador, ajustando al viewport.
   * @param {HTMLElement} openButton - Botón que activa el menú
   * @param {HTMLElement} contentMenuModal - Contenedor del menú
   */
  function showMenu(openButton, contentMenuModal) {
    _mmCancelMenuHoverTimer(contentMenuModal);
    _mmMenuToButton.set(contentMenuModal, openButton);

    const gsapInstance = _mmGetGsap();
    if (gsapInstance) {
      gsapInstance.killTweensOf(contentMenuModal);
      gsapInstance.set(contentMenuModal, { clearProps: 'opacity,y,scale' });
    }
    delete contentMenuModal.dataset.mmClosing;

    const classLocationLeft = openButton.classList.contains('left');
    const classLocationRight = openButton.classList.contains('right') && !classLocationLeft;
    const classLocationBottom = openButton.classList.contains('bottom');
    const location = openButton.getBoundingClientRect();

    const docEl = document.documentElement;
    const vw = docEl && docEl.clientWidth > 0
      ? Math.min(window.innerWidth, docEl.clientWidth)
      : window.innerWidth;
    const vh = docEl && docEl.clientHeight > 0
      ? Math.min(window.innerHeight, docEl.clientHeight)
      : window.innerHeight;

    if (classLocationRight) {
      contentMenuModal.setAttribute('data-modal-align', 'right');
    } else {
      contentMenuModal.removeAttribute('data-modal-align');
    }

    contentMenuModal.style.position = 'fixed';
    contentMenuModal.style.top = 'auto';
    contentMenuModal.style.bottom = 'auto';
    contentMenuModal.style.left = 'auto';
    contentMenuModal.style.right = 'auto';

    contentMenuModal.classList.remove('hidden');

    const menuRect = contentMenuModal.getBoundingClientRect();
    const menuWidth = menuRect.width || contentMenuModal.offsetWidth || 0;
    const menuHeight = menuRect.height || contentMenuModal.offsetHeight || 0;

    if (classLocationBottom) {
      const buttonTop = Math.floor(location.top);
      let bottomPos = vh - buttonTop;

      if (menuHeight > 0 && vh > 0) {
        const topEdge = buttonTop - menuHeight;
        if (topEdge < 0) {
          const spaceBelow = vh - Math.floor(location.bottom);
          if (spaceBelow >= menuHeight) {
            contentMenuModal.style.top = `${Math.floor(location.bottom)}px`;
          } else {
            bottomPos = Math.max(0, vh - menuHeight);
            contentMenuModal.style.bottom = `${bottomPos}px`;
          }
        } else {
          contentMenuModal.style.bottom = `${Math.max(0, bottomPos)}px`;
        }
      } else {
        contentMenuModal.style.bottom = `${bottomPos}px`;
      }
    } else {
      let topPos = Math.floor(location.bottom);

      if (menuHeight > 0 && vh > 0) {
        if (topPos + menuHeight > vh) {
          const spaceAbove = Math.floor(location.top);
          if (spaceAbove >= menuHeight) {
            contentMenuModal.style.bottom = `${vh - spaceAbove}px`;
          } else {
            topPos = Math.max(0, vh - menuHeight);
            contentMenuModal.style.top = `${topPos}px`;
          }
        } else {
          contentMenuModal.style.top = `${Math.max(0, topPos)}px`;
        }
      } else {
        contentMenuModal.style.top = `${topPos}px`;
      }
    }

    const buttonRight = Math.floor(vw - location.right);
    const buttonLeft = Math.floor(location.left);

    if (classLocationRight) {
      let rightPos = buttonRight;
      if (menuWidth > 0 && vw > 0) {
        if (rightPos < 0) rightPos = 0;
        const leftEdge = vw - rightPos - menuWidth;
        if (leftEdge < 0) {
          rightPos = Math.max(0, vw - menuWidth);
        }
      }
      contentMenuModal.style.right = `${rightPos}px`;
    } else {
      let leftPos = buttonLeft;
      if (menuWidth > 0 && vw > 0) {
        if (leftPos + menuWidth > vw) {
          leftPos = Math.max(0, vw - menuWidth);
        }
        if (leftPos < 0) leftPos = 0;
      }
      contentMenuModal.style.left = `${leftPos}px`;
    }

    animateMenuOpen(contentMenuModal, openButton);
  }

  /**
   * Cierra todos los menús abiertos excepto el especificado.
   * @param {HTMLElement|null} exceptMenu - Menú a mantener abierto (opcional)
   * @param {boolean} animate - Si debe animar el cierre (default: true)
   */
  function closeAllMenusExcept(exceptMenu = null, animate = true) {
    document.querySelectorAll('.content-modal-menu:not(.hidden)').forEach((menu) => {
      if (menu === exceptMenu) return;
      const button = _mmResolveButton(menu);
      if (animate) {
        animateMenuClose(menu, button);
      } else {
        _mmCancelMenuHoverTimer(menu);
        const gsapInstance = _mmGetGsap();
        if (gsapInstance) {
          gsapInstance.killTweensOf(menu);
          gsapInstance.set(menu, { clearProps: 'opacity,y,scale' });
        }
        delete menu.dataset.mmClosing;
        menu.classList.add('hidden');
        if (button) {
          button.classList.remove('active');
          button.setAttribute('aria-expanded', 'false');
        }
      }
    });
  }

  function scheduleMenuClose(menuModal) {
    _mmCancelMenuHoverTimer(menuModal);
    const timerId = setTimeout(() => {
      _mmHoverTimers.delete(menuModal);
      if (destroyed) return;
      animateMenuClose(menuModal, _mmResolveButton(menuModal));
    }, 150);
    _mmHoverTimers.set(menuModal, timerId);
  }

  function handleMouseEnter(e) {
    if (!e.target || !e.target.closest) return;
    if (_mmIsTouchOnly()) return;

    const openButton = e.target.closest('.open-modal-menu.on-mouse');
    if (openButton) {
      const contentMenuModal = openButton.nextElementSibling;
      if (!contentMenuModal || !contentMenuModal.classList.contains('content-modal-menu')) {
        return;
      }
      _mmCancelMenuHoverTimer(contentMenuModal);
      if (!contentMenuModal.classList.contains('hidden') && !contentMenuModal.dataset.mmClosing) {
        return;
      }
      closeAllMenusExcept(contentMenuModal);
      showMenu(openButton, contentMenuModal);
      return;
    }

    const menuModal = e.target.closest('.content-modal-menu');
    if (menuModal) {
      const prevButton = _mmResolveButton(menuModal);
      if (prevButton && prevButton.classList.contains('on-mouse')) {
        _mmCancelMenuHoverTimer(menuModal);
      }
    }
  }

  function handleMouseLeave(e) {
    if (!e.target || !e.target.closest) return;

    const openButton = e.target.closest('.open-modal-menu.on-mouse');
    if (openButton) {
      const contentMenuModal = openButton.nextElementSibling;
      if (!contentMenuModal || !contentMenuModal.classList.contains('content-modal-menu')) {
        return;
      }
      const relatedTarget = e.relatedTarget;
      if (
        relatedTarget &&
        (openButton.contains(relatedTarget) ||
          contentMenuModal.contains(relatedTarget) ||
          contentMenuModal === relatedTarget)
      ) {
        return;
      }
      scheduleMenuClose(contentMenuModal);
      return;
    }

    const menuModal = e.target.closest('.content-modal-menu');
    if (menuModal) {
      const prevButton = _mmResolveButton(menuModal);
      if (!prevButton || !prevButton.classList.contains('on-mouse')) return;
      const relatedTarget = e.relatedTarget;
      if (
        relatedTarget &&
        (menuModal.contains(relatedTarget) ||
          prevButton.contains(relatedTarget) ||
          prevButton === relatedTarget)
      ) {
        return;
      }
      scheduleMenuClose(menuModal);
    }
  }

  function handleClick(e) {
    const target = e.target;
    if (!target || !target.closest) return;

    const openButton = target.closest('.open-modal-menu');
    if (openButton) {
      e.preventDefault();
      if (openButton.classList.contains('on-mouse') && e.detail !== 0 && _mmSupportsHover()) {
        return;
      }
      e.stopPropagation();

      const contentMenuModal = openButton.nextElementSibling;
      if (!contentMenuModal || !contentMenuModal.classList.contains('content-modal-menu')) {
        closeAllMenusExcept();
        return;
      }

      const isCurrentlyClosed =
        contentMenuModal.classList.contains('hidden') ||
        Boolean(contentMenuModal.dataset.mmClosing);

      closeAllMenusExcept(contentMenuModal);

      if (isCurrentlyClosed) {
        showMenu(openButton, contentMenuModal);
      } else {
        animateMenuClose(contentMenuModal, openButton);
      }
      return;
    }

    if (!target.closest('.content-modal-menu:not(.hidden)')) {
      closeAllMenusExcept(null, true);
    }
  }

  function handleFocusIn(e) {
    const target = e.target;
    if (!target || target === document || target === window) return;

    document.querySelectorAll('.content-modal-menu:not(.hidden)').forEach((menu) => {
      if (menu.dataset.mmClosing === 'true') return;
      const button = _mmResolveButton(menu);
      if (menu.contains(target)) return;
      if (button && (button === target || button.contains(target))) return;
      animateMenuClose(menu, button);
    });
  }

  function handleKeyDown(e) {
    if (e.key !== 'Escape') return;
    const openMenus = document.querySelectorAll('.content-modal-menu:not(.hidden)');
    if (openMenus.length === 0) return;

    const activeEl = document.activeElement;
    let triggerToRestore = null;
    if (activeEl) {
      for (const menu of openMenus) {
        if (menu.contains(activeEl)) {
          triggerToRestore = _mmResolveButton(menu);
          break;
        }
      }
    }

    closeAllMenusExcept(null, true);

    if (triggerToRestore && typeof triggerToRestore.focus === 'function') {
      try {
        triggerToRestore.focus({ preventScroll: true });
      } catch (_) {
        triggerToRestore.focus();
      }
    }
  }

  function handleScroll(e) {
    const target = e.target;
    if (
      target &&
      (target.classList?.contains('content-modal-menu') ||
        (target.closest && target.closest('.content-modal-menu')))
    ) {
      return;
    }
    closeAllMenusExcept(null, false);
  }

  function handleResize() {
    closeAllMenusExcept(null, false);
  }

  document.addEventListener('mouseenter', handleMouseEnter, true);
  document.addEventListener('mouseleave', handleMouseLeave, true);
  document.addEventListener('click', handleClick);
  document.addEventListener('focusin', handleFocusIn);
  document.addEventListener('keydown', handleKeyDown);
  window.addEventListener('scroll', handleScroll, { passive: true, capture: true });
  window.addEventListener('resize', handleResize, { passive: true });

  _mmActiveController = {
    closeAll(animate = false) {
      closeAllMenusExcept(null, animate);
    },
    destroy() {
      if (destroyed) return;
      destroyed = true;
      closeAllMenusExcept(null, false);
      document.removeEventListener('mouseenter', handleMouseEnter, true);
      document.removeEventListener('mouseleave', handleMouseLeave, true);
      document.removeEventListener('click', handleClick);
      document.removeEventListener('focusin', handleFocusIn);
      document.removeEventListener('keydown', handleKeyDown);
      window.removeEventListener('scroll', handleScroll, true);
      window.removeEventListener('resize', handleResize);
      window.__fmeModalMenuBound = false;
      _mmActiveController = null;
    }
  };

  return _mmActiveController;
}
