/**
 * @function accordion
 * @description Sistema de paneles colapsables (acordeón) con aislamiento estricto para acordeones anidados, accesibilidad automática (`role="button"`, `tabindex="0"`, `aria-expanded`, teclado `Enter`/`Espacio`), soporte de animación GSAP opcional (`.animated`) y reglas base `:where(.accordion-header)` / `:where(.accordion-content.hidden)` sin `maxHeight` inline.
 *
 * **Reglas de apertura inicial y exclusividad:**
 * - Por defecto es **exclusivo** (abrir un ítem cierra los demás hermanos del mismo `.accordion`). Añade `.open-all` (o su alias `.multi`) en `.accordion` para permitir mantener varios ítems abiertos al mismo tiempo.
 * - Si algún `.accordion-header` tiene la clase `.open`, **únicamente el primer `.accordion-header.open`** dentro de cada contenedor iniciará expandido; si ninguno lleva `.open` ni `.accordion-item.active`, todos iniciarán cerrados.
 *
 * @note Cada `.accordion` aísla sus propios `.accordion-item` mediante `.closest('.accordion')`, por lo que puedes anidar un acordeón dentro del `.accordion-content` de otro sin interferencias.
 * @note Si colocas un `<input>`, `<textarea>` o `<select>` dentro de un `.accordion-header`, pulsar `Espacio` o `Enter` sobre ese campo no colapsará el panel accidentalmente.
 * @note Limpia siempre `height`, `opacity` y `overflow` con `clearProps` al terminar la animación GSAP y respeta `prefers-reduced-motion: reduce`.
 *
 * @attribute data-accordion-initialized="true" - (Automático, generado en runtime) Marca los contenedores `.accordion` cuyo estado inicial y ARIA ya fueron configurados.
 *
 * @css .accordion - Contenedor principal del grupo de paneles colapsables.
 * @css .accordion.open-all - Modificador opt-in que permite mantener múltiples ítems abiertos simultáneamente sin cerrar los anteriores (recomendado frente a `.multi`).
 * @css .accordion.multi - Alias retrocompatible de `.open-all` para apertura múltiple simultánea.
 * @css .accordion.animated - Activa transición suave de altura y opacidad mediante GSAP al expandir/colapsar.
 * @css .accordion-item - Contenedor de cada par cabecera + panel colapsable.
 * @css .accordion-item.active - Clase añadida al ítem actualmente expandido (también soportada en HTML inicial si no hay `.open` en cabeceras).
 * @css .accordion-header - Cabecera clicable/enfocable del ítem (`cursor: pointer` vía `:where()`).
 * @css .accordion-header.open - Marca declarativamente el ítem que debe iniciar abierto (solo el primero con `.open` se abre al inicio).
 * @css .accordion-content - Panel de contenido del ítem (añade `.hidden` en HTML para evitar destellos antes de inicializar).
 * @css .hidden - Oculta los `.accordion-content` cerrados (`display: none` vía `:where()`).
 *
 * @method accordion() - Inicializa todos los `.accordion` del DOM, registra delegación global y retorna `{ open, close, toggle, refresh, destroy }`.
 * @method controller.open(itemEl) - Expande programáticamente un `.accordion-item` respetando `.open-all` / exclusividad y `.animated`.
 * @method controller.close(itemEl) - Colapsa programáticamente un `.accordion-item`.
 * @method controller.toggle(itemEl) - Alterna el estado abierto/cerrado de un `.accordion-item`.
 * @method controller.refresh() - Inicializa nuevos acordeones añadidos dinámicamente al DOM.
 * @method controller.destroy() - Remueve todos los listeners globales y libera `window.__fmeAccordionBound`.
 *
 * @event contentUpdated - [escucha] Ejecuta `refresh()` para inicializar acordeones insertados dinámicamente.
 * @event remoteContentUpdated - [escucha] Ejecuta `refresh()` tras cargas AJAX con `remoteContent`.
 * @event previewUpdated - [escucha] Ejecuta `refresh()` al actualizar vistas parciales.
 *
 * @requires gsap - GreenSock Animation Platform (opcional; usado únicamente cuando `.accordion` incluye `.animated`).
 *
 * @example
 * <!-- Acordeón exclusivo de 3 preguntas frecuentes con el 1.º ítem abierto -->
 * <!-- @desc Modo por defecto: al abrir la pregunta 2 o 3, la pregunta abierta anteriormente se cierra automáticamente. -->
 * <div class="accordion animated flex-column gap10">
 *   <div class="accordion-item border1 br10 back1">
 *     <div class="accordion-header open p15 bold600 flex-row space-between">
 *       <span>¿Cómo configuro los métodos de pago?</span>
 *       <span>▾</span>
 *     </div>
 *     <div class="accordion-content p15 border-t-1">
 *       Accede al panel de facturación y selecciona tus pasarelas activas.
 *     </div>
 *   </div>
 *   <div class="accordion-item border1 br10 back1">
 *     <div class="accordion-header p15 bold600 flex-row space-between">
 *       <span>¿Puedo exportar mis facturas en PDF?</span>
 *       <span>▾</span>
 *     </div>
 *     <div class="accordion-content hidden p15 border-t-1">
 *       Sí, cada pedido genera un comprobante PDF descargable al instante.
 *     </div>
 *   </div>
 *   <div class="accordion-item border1 br10 back1">
 *     <div class="accordion-header p15 bold600 flex-row space-between">
 *       <span>¿Cuál es el horario de soporte técnico?</span>
 *       <span>▾</span>
 *     </div>
 *     <div class="accordion-content hidden p15 border-t-1">
 *       Nuestro equipo atiende de lunes a viernes de 09:00 a 18:00 hs.
 *     </div>
 *   </div>
 * </div>
 *
 * @example
 * <!-- Modo múltiple (.open-all) con acordeón anidado aislado -->
 * <!-- @desc Con .open-all varios paneles permanecen abiertos a la vez y el acordeón interno funciona de forma independiente. -->
 * <div class="accordion open-all animated flex-column gap10">
 *   <div class="accordion-item border1 br10 p15">
 *     <div class="accordion-header open bold600">Sección A: Seguridad y Sub-opciones</div>
 *     <div class="accordion-content mt10">
 *       <div class="accordion flex-column gap8">
 *         <div class="accordion-item border1 br8 p10">
 *           <div class="accordion-header">Sub-panel A1</div>
 *           <div class="accordion-content hidden mt8">Detalle A1 aislado del padre.</div>
 *         </div>
 *         <div class="accordion-item border1 br8 p10">
 *           <div class="accordion-header">Sub-panel A2</div>
 *           <div class="accordion-content hidden mt8">Detalle A2 aislado del padre.</div>
 *         </div>
 *       </div>
 *     </div>
 *   </div>
 *   <div class="accordion-item border1 br10 p15">
 *     <div class="accordion-header bold600">Sección B: Notificaciones</div>
 *     <div class="accordion-content hidden mt10">Preferencias de alertas por correo y webhook.</div>
 *   </div>
 * </div>
 *
 * @example
 * // Control programático con open(), close(), toggle() y refresh()
 * // @desc Expande o colapsa un ítem específico desde JS tras validar un paso o cargar ítems nuevos por AJAX.
 * const accCtrl = accordion();
 * const primerItem = document.querySelector('.accordion-item');
 *
 * document.getElementById('btnExpandirPrimero')?.addEventListener('click', () => {
 *   if (primerItem) accCtrl?.open(primerItem);
 * });
 *
 * @returns {{ open: Function, close: Function, toggle: Function, refresh: Function, destroy: Function }|null} Controlador singleton o `null` fuera del navegador.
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
