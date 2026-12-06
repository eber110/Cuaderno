/**
 * Sistema de paneles colapsables (accordion).
 * Incluye animaciones GSAP opcionales con clase `animated`, soporte para apertura múltiple
 * (`.open-all` / `.multi`), apertura inicial controlada por `.accordion-header.open`,
 * aislamiento en acordeones anidados y accesibilidad por teclado.
 *
 * @function accordion
 * @description Permite expandir y colapsar secciones de contenido.
 *              Por defecto solo un ítem permanece abierto a la vez; con `.open-all` o `.multi`
 *              los ítems abiertos se mantienen activos hasta que el usuario los cierre manualmente.
 *              Si algún `.accordion-header` incluye la clase `.open`, solo el primero con `.open`
 *              dentro de cada acordeón iniciará abierto.
 *
 * @example
 * // HTML - Modo acordeón simple (solo uno abierto a la vez)
 * <div class="accordion">
 *   <div class="accordion-item">
 *     <div class="accordion-header">Título 1</div>
 *     <div class="accordion-content hidden">Contenido...</div>
 *   </div>
 * </div>
 *
 * @example
 * // HTML - Múltiples ítems abiertos (open-all) e inicio abierto con clase open
 * <div class="accordion open-all animated">
 *   <div class="accordion-item">
 *     <div class="accordion-header">Título 1</div>
 *     <div class="accordion-content hidden">Contenido 1...</div>
 *   </div>
 *   <div class="accordion-item">
 *     <div class="accordion-header open">Título 2 (inicia abierto)</div>
 *     <div class="accordion-content hidden">Contenido 2...</div>
 *   </div>
 * </div>
 *
 * @css .accordion - Contenedor principal
 * @css .accordion.open-all - Mantiene ítems abiertos al abrir otros (equivalente a `.multi`)
 * @css .accordion.multi - Alias retrocompatible de `.open-all`
 * @css .accordion.animated - Activa animaciones GSAP
 * @css .accordion-item - Cada panel individual
 * @css .accordion-header - Cabecera clickeable (soporta `.open` para iniciar abierto)
 * @css .accordion-content - Contenido colapsable
 * @css .active - Indica item expandido
 *
 * @requires gsap - GreenSock Animation Platform (opcional)
 * @returns {{ open: Function, close: Function, toggle: Function, refresh: Function, destroy: Function }|null}
 */

const _accAnimConfig = {
  duration: 0.35,
  ease: 'power2.out',
  easeClose: 'power2.in'
};

let _accActiveController = null;
let _accReducedMotionMql = null;

function _accGetGsap() {
  if (typeof window !== 'undefined' && typeof window.gsap !== 'undefined') {
    return window.gsap;
  }
  if (typeof gsap !== 'undefined') {
    return gsap;
  }
  return null;
}

function _accPrefersReducedMotion() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_accReducedMotionMql) {
    _accReducedMotionMql = window.matchMedia('(prefers-reduced-motion: reduce)');
  }
  return Boolean(_accReducedMotionMql && _accReducedMotionMql.matches);
}

function _accGetOwnItems(accordionEl) {
  if (!accordionEl) return [];
  return Array.from(accordionEl.querySelectorAll('.accordion-item')).filter(
    (item) => item.closest('.accordion') === accordionEl
  );
}

function _accFindOwnHeader(item) {
  if (!item) return null;
  return (
    Array.from(item.querySelectorAll('.accordion-header')).find(
      (header) => header.closest('.accordion-item') === item
    ) || null
  );
}

function _accFindOwnContent(item) {
  if (!item) return null;
  return (
    Array.from(item.querySelectorAll('.accordion-content')).find(
      (content) => content.closest('.accordion-item') === item
    ) || null
  );
}

export function accordion() {
  if (typeof window === 'undefined' || typeof document === 'undefined') {
    return null;
  }
  if (window.__fmeAccordionBound) {
    return _accActiveController;
  }
  window.__fmeAccordionBound = true;

  let destroyed = false;

  /**
   * Abre el contenido de un ítem del acordeón.
   * @param {HTMLElement} item - Item del accordion
   * @param {boolean} [useAnimation=false] - Si debe animar con GSAP
   */
  function openItem(item, useAnimation = false) {
    const content = _accFindOwnContent(item);
    if (!content) return;

    const header = _accFindOwnHeader(item);
    const gsapInstance = _accGetGsap();
    const shouldAnimate = Boolean(useAnimation && gsapInstance && !_accPrefersReducedMotion());

    if (gsapInstance) {
      gsapInstance.killTweensOf(content);
    }
    delete content.dataset.accClosing;

    item.classList.add('active');
    if (header) {
      header.setAttribute('aria-expanded', 'true');
    }
    content.classList.remove('hidden');
    content.style.removeProperty('max-height');

    if (!shouldAnimate) {
      if (gsapInstance) {
        gsapInstance.set(content, { clearProps: 'height,opacity,overflow' });
      }
      return;
    }

    gsapInstance.set(content, { clearProps: 'height,opacity,overflow' });
    const height = content.scrollHeight;

    gsapInstance.fromTo(
      content,
      { height: 0, opacity: 0, overflow: 'hidden' },
      {
        height,
        opacity: 1,
        duration: _accAnimConfig.duration,
        ease: _accAnimConfig.ease,
        onComplete: () => {
          gsapInstance.set(content, { clearProps: 'height,opacity,overflow' });
        }
      }
    );
  }

  /**
   * Cierra el contenido de un ítem del acordeón.
   * @param {HTMLElement} item - Item del accordion
   * @param {boolean} [useAnimation=false] - Si debe animar con GSAP
   */
  function closeItem(item, useAnimation = false) {
    const content = _accFindOwnContent(item);
    if (!content) return;

    const header = _accFindOwnHeader(item);
    const gsapInstance = _accGetGsap();
    const shouldAnimate = Boolean(useAnimation && gsapInstance && !_accPrefersReducedMotion());

    if (shouldAnimate && content.dataset.accClosing === 'true') {
      return;
    }

    if (gsapInstance) {
      gsapInstance.killTweensOf(content);
    }

    item.classList.remove('active');
    if (header) {
      header.setAttribute('aria-expanded', 'false');
    }
    content.style.removeProperty('max-height');

    if (!shouldAnimate) {
      delete content.dataset.accClosing;
      content.classList.add('hidden');
      if (gsapInstance) {
        gsapInstance.set(content, { clearProps: 'height,opacity,overflow' });
      }
      return;
    }

    content.dataset.accClosing = 'true';

    gsapInstance.to(content, {
      height: 0,
      opacity: 0,
      overflow: 'hidden',
      duration: _accAnimConfig.duration * 0.7,
      ease: _accAnimConfig.easeClose,
      onComplete: () => {
        delete content.dataset.accClosing;
        content.classList.add('hidden');
        gsapInstance.set(content, { clearProps: 'height,opacity,overflow' });
      }
    });
  }

  /**
   * Inicializa un contenedor `.accordion` respetando aislamiento anidado,
   * `.accordion-header.open` (solo el primero abierto) y `.accordion-item.active` legado.
   * @param {HTMLElement} accordionEl
   */
  function initAccordion(accordionEl) {
    if (!accordionEl || accordionEl.dataset.accordionInitialized === 'true') return;
    accordionEl.dataset.accordionInitialized = 'true';

    const ownItems = _accGetOwnItems(accordionEl);
    if (!ownItems.length) return;

    // Fase de lectura: evaluar estado inicial antes de mutar el DOM
    const entries = ownItems.map((item) => {
      const header = _accFindOwnHeader(item);
      const content = _accFindOwnContent(item);
      const headerHasOpen = Boolean(header && header.classList.contains('open'));
      const itemHasActive = item.classList.contains('active');
      return { item, header, content, headerHasOpen, itemHasActive };
    });

    const firstOpenEntry = entries.find((entry) => entry.headerHasOpen) || null;
    const hasAnyHeaderOpen = firstOpenEntry !== null;

    // Fase de escritura: aplicar accesibilidad y estado inicial limpio (sin maxHeight inline)
    entries.forEach((entry) => {
      const { item, header, content, itemHasActive } = entry;
      const shouldBeOpen = hasAnyHeaderOpen ? entry === firstOpenEntry : itemHasActive;

      if (header) {
        if (header.tagName !== 'BUTTON' && header.tagName !== 'A') {
          if (!header.hasAttribute('role')) {
            header.setAttribute('role', 'button');
          }
          if (!header.hasAttribute('tabindex')) {
            header.setAttribute('tabindex', '0');
          }
        }
        header.setAttribute('aria-expanded', shouldBeOpen ? 'true' : 'false');
      }

      if (content) {
        content.style.removeProperty('max-height');
        if (shouldBeOpen) {
          content.classList.remove('hidden');
        } else {
          content.classList.add('hidden');
        }
      }

      item.classList.toggle('active', shouldBeOpen);
    });
  }

  function initAllAccordions() {
    document.querySelectorAll('.accordion').forEach((accordionEl) => {
      initAccordion(accordionEl);
    });
  }

  function toggleFromHeader(header) {
    const item = header.closest('.accordion-item');
    const accordionEl = header.closest('.accordion');
    if (!item || !accordionEl || item.closest('.accordion') !== accordionEl) {
      return;
    }

    initAccordion(accordionEl);

    const content = _accFindOwnContent(item);
    if (!content) return;

    const allowMultiple =
      accordionEl.classList.contains('multi') ||
      accordionEl.classList.contains('open-all');
    const useAnimation = accordionEl.classList.contains('animated');
    const isCurrentlyOpen =
      item.classList.contains('active') && content.dataset.accClosing !== 'true';

    if (!allowMultiple) {
      _accGetOwnItems(accordionEl).forEach((activeItem) => {
        if (activeItem !== item && activeItem.classList.contains('active')) {
          closeItem(activeItem, useAnimation);
        }
      });
    }

    if (isCurrentlyOpen) {
      closeItem(item, useAnimation);
    } else {
      openItem(item, useAnimation);
    }
  }

  function handleClick(e) {
    const target = e.target;
    if (!target || !target.closest) return;

    const header = target.closest('.accordion-header');
    if (!header) return;

    if (header.tagName === 'A') {
      const href = header.getAttribute('href');
      if (href && href.startsWith('#')) {
        e.preventDefault();
      }
    }

    toggleFromHeader(header);
  }

  function handleKeyDown(e) {
    if (e.key !== 'Enter' && e.key !== ' ') return;
    const target = e.target;
    if (!target || !target.closest) return;
    if (target.closest('input, textarea, select')) return;

    const header = target.closest('.accordion-header');
    if (!header || header.tagName === 'BUTTON') return;
    if (header.tagName === 'A' && e.key === 'Enter') return;

    e.preventDefault();
    toggleFromHeader(header);
  }

  function handleContentUpdated() {
    initAllAccordions();
  }

  initAllAccordions();

  document.addEventListener('click', handleClick);
  document.addEventListener('keydown', handleKeyDown);
  document.addEventListener('contentUpdated', handleContentUpdated);
  document.addEventListener('remoteContentUpdated', handleContentUpdated);
  document.addEventListener('previewUpdated', handleContentUpdated);

  _accActiveController = {
    open(item) {
      const accordionEl = item?.closest?.('.accordion');
      if (!accordionEl) return;
      initAccordion(accordionEl);
      const allowMultiple =
        accordionEl.classList.contains('multi') ||
        accordionEl.classList.contains('open-all');
      const useAnimation = accordionEl.classList.contains('animated');
      if (!allowMultiple) {
        _accGetOwnItems(accordionEl).forEach((other) => {
          if (other !== item && other.classList.contains('active')) {
            closeItem(other, useAnimation);
          }
        });
      }
      openItem(item, useAnimation);
    },
    close(item) {
      const accordionEl = item?.closest?.('.accordion');
      closeItem(item, Boolean(accordionEl && accordionEl.classList.contains('animated')));
    },
    toggle(item) {
      const header = _accFindOwnHeader(item);
      if (header) toggleFromHeader(header);
    },
    refresh() {
      initAllAccordions();
    },
    destroy() {
      if (destroyed) return;
      destroyed = true;
      document.removeEventListener('click', handleClick);
      document.removeEventListener('keydown', handleKeyDown);
      document.removeEventListener('contentUpdated', handleContentUpdated);
      document.removeEventListener('remoteContentUpdated', handleContentUpdated);
      document.removeEventListener('previewUpdated', handleContentUpdated);
      window.__fmeAccordionBound = false;
      _accActiveController = null;
    }
  };

  return _accActiveController;
}
