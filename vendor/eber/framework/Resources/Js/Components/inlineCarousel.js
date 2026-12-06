/**
 * Carrusel en línea con múltiples elementos visibles, desplazamiento táctil y modo infinito opcional.
 * Todos los estilos base de diseño y botones residen en `:where(.inline-carousel ...)` `(0,0,0)` en
 * `Resources/Css/moduleJsStyle.css` para respetar `.gap*`, `.align-*` y estilos propios de la vista.
 *
 * @function inlineCarousel
 * @description Inicializa contenedores `.inline-carousel` con pista `.ic-track` y controles `.ic-prev` / `.ic-next`.
 *
 * @example
 * // HTML - Carrusel en línea en bucle con separación de 16px
 * <div class="inline-carousel" data-loop="true" data-gap="16px">
 *   <button type="button" class="ic-prev">‹</button>
 *   <div class="ic-track">
 *     <div class="ic-item">Elemento 1</div>
 *     <div class="ic-item">Elemento 2</div>
 *     <div class="ic-item">Elemento 3</div>
 *   </div>
 *   <button type="button" class="ic-next">›</button>
 * </div>
 *
 * @css .inline-carousel - Contenedor principal del carrusel en línea
 * @css .ic-track - Pista horizontal que agrupa los elementos desplazables
 * @css .ic-prev / .ic-next - Botones de navegación anterior y siguiente
 * @attribute data-loop - Activa desplazamiento circular infinito cuando vale `'true'` (opcional)
 * @attribute data-gap - Separación CSS explícita entre elementos (si se omite, respeta CSS/clases `.gap*`)
 *
 * @returns {{ refresh: Function, destroy: Function }} Controlador del carrusel en línea
 */

const _icInstances = new Set();
let _icHoverMediaQuery = null;

function _icHasHoverMouse() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return true;
  }
  if (!_icHoverMediaQuery) {
    _icHoverMediaQuery = window.matchMedia('(hover: hover) and (pointer: fine)');
  }
  return _icHoverMediaQuery.matches;
}

class _IcInlineCarousel {
  constructor(element) {
    this.container = element;
    this.cleanups = [];
    this.loopTimer = null;
    this.scrollRaf = null;
    this.resizeRaf = null;
    this.dragUnlockTimer = null;

    if (!this.container) return;

    this.track = this.container.querySelector('.ic-track');
    this.prevBtn = this.container.querySelector('.ic-prev');
    this.nextBtn = this.container.querySelector('.ic-next');
    if (!this.track) return;

    this.isLoop = this.container.dataset.loop === 'true';
    this.isAnimating = false;
    this.recentlyDragged = false;

    this.init();
  }

  init() {
    if (this.container.dataset && this.container.dataset.gap) {
      this.track.style.gap = this.container.dataset.gap;
    }

    const onTrackDragStart = (e) => e.preventDefault();
    this.track.addEventListener('dragstart', onTrackDragStart);
    this.cleanups.push(() => this.track.removeEventListener('dragstart', onTrackDragStart));

    if (this.nextBtn) {
      if (this.nextBtn.tagName === 'BUTTON' && !this.nextBtn.hasAttribute('type')) {
        this.nextBtn.setAttribute('type', 'button');
      }
      const onNext = () => this.slide('next');
      this.nextBtn.addEventListener('click', onNext);
      this.cleanups.push(() => this.nextBtn.removeEventListener('click', onNext));
    }
    if (this.prevBtn) {
      if (this.prevBtn.tagName === 'BUTTON' && !this.prevBtn.hasAttribute('type')) {
        this.prevBtn.setAttribute('type', 'button');
      }
      const onPrev = () => this.slide('prev');
      this.prevBtn.addEventListener('click', onPrev);
      this.cleanups.push(() => this.prevBtn.removeEventListener('click', onPrev));
    }

    this.isMouse = _icHasHoverMouse();
    this.isHovered = !this.isMouse;

    if (this.isMouse) {
      const onEnter = () => {
        this.isHovered = true;
        this.updateButtons();
      };
      const onLeave = () => {
        this.isHovered = false;
        this.updateButtons();
      };
      this.container.addEventListener('mouseenter', onEnter);
      this.container.addEventListener('mouseleave', onLeave);
      this.cleanups.push(() => {
        this.container.removeEventListener('mouseenter', onEnter);
        this.container.removeEventListener('mouseleave', onLeave);
      });
    }

    this.updateButtons();

    if (!this.isLoop) {
      const onScroll = () => {
        if (this.scrollRaf !== null) return;
        this.scrollRaf = window.requestAnimationFrame(() => {
          this.scrollRaf = null;
          this.updateButtons();
        });
      };
      const onResize = () => {
        if (this.resizeRaf !== null) return;
        this.resizeRaf = window.requestAnimationFrame(() => {
          this.resizeRaf = null;
          this.updateButtons();
        });
      };

      this.track.addEventListener('scroll', onScroll, { passive: true });
      window.addEventListener('resize', onResize, { passive: true });

      const initTimer = setTimeout(() => this.updateButtons(), 150);
      this.cleanups.push(() => {
        clearTimeout(initTimer);
        if (this.scrollRaf !== null) window.cancelAnimationFrame(this.scrollRaf);
        if (this.resizeRaf !== null) window.cancelAnimationFrame(this.resizeRaf);
        this.track.removeEventListener('scroll', onScroll);
        window.removeEventListener('resize', onResize);
      });
    }

    this.initDrag();
  }

  initDrag() {
    let isDown = false;
    let startX = 0;
    let startY = 0;
    let diffX = 0;
    let totalDragX = 0;
    let dragAxis = null;

    const getCoords = (e) => {
      if (e.touches && e.touches.length) {
        return { x: e.touches[0].pageX, y: e.touches[0].pageY };
      }
      return { x: e.pageX || 0, y: e.pageY || 0 };
    };

    const start = (e) => {
      isDown = true;
      this.recentlyDragged = false;
      const coords = getCoords(e);
      startX = coords.x;
      startY = coords.y;
      diffX = 0;
      totalDragX = 0;
      dragAxis = e.type.includes('mouse') ? 'x' : null;

      if (!this.isLoop) {
        this.track.classList.add('is-dragging');
      }
    };

    const move = (e) => {
      if (!isDown) return;
      const coords = getCoords(e);
      const dx = coords.x - startX;
      const dy = coords.y - startY;

      if (dragAxis === null) {
        if (Math.abs(dx) < 6 && Math.abs(dy) < 6) return;
        dragAxis = Math.abs(dx) >= Math.abs(dy) ? 'x' : 'y';
      }

      if (dragAxis === 'y') {
        isDown = false;
        this.track.classList.remove('is-dragging');
        return;
      }

      diffX = dx;
      totalDragX += Math.abs(dx);
      if (totalDragX > 4) {
        this.recentlyDragged = true;
      }

      if (!this.isLoop && this.recentlyDragged) {
        if (e.cancelable) e.preventDefault();
        this.track.scrollLeft -= dx;
        startX = coords.x;
      }
    };

    const end = () => {
      if (!isDown) return;
      isDown = false;
      dragAxis = null;

      if (!this.isLoop) {
        this.track.classList.remove('is-dragging');
      } else if (Math.abs(diffX) > 30) {
        this.slide(diffX > 0 ? 'prev' : 'next');
      }

      if (this.recentlyDragged) {
        if (this.dragUnlockTimer !== null) clearTimeout(this.dragUnlockTimer);
        this.dragUnlockTimer = setTimeout(() => {
          this.dragUnlockTimer = null;
          this.recentlyDragged = false;
        }, 50);
      }
    };

    const onTrackClick = (e) => {
      if (this.recentlyDragged) {
        e.preventDefault();
        e.stopPropagation();
        this.recentlyDragged = false;
      }
    };

    this.track.addEventListener('mousedown', start);
    this.track.addEventListener('mousemove', move);
    this.track.addEventListener('mouseup', end);
    this.track.addEventListener('mouseleave', end);
    this.track.addEventListener('touchstart', start, { passive: true });
    this.track.addEventListener('touchmove', move, { passive: false });
    this.track.addEventListener('touchend', end);
    this.track.addEventListener('touchcancel', end);
    this.track.addEventListener('click', onTrackClick, true);

    this.cleanups.push(() => {
      if (this.dragUnlockTimer !== null) clearTimeout(this.dragUnlockTimer);
      this.track.removeEventListener('mousedown', start);
      this.track.removeEventListener('mousemove', move);
      this.track.removeEventListener('mouseup', end);
      this.track.removeEventListener('mouseleave', end);
      this.track.removeEventListener('touchstart', start);
      this.track.removeEventListener('touchmove', move);
      this.track.removeEventListener('touchend', end);
      this.track.removeEventListener('touchcancel', end);
      this.track.removeEventListener('click', onTrackClick, true);
    });
  }

  getItemWidth(targetItem = null) {
    const item = targetItem || this.track.children[0];
    if (!item) return 0;
    const gap = Number.parseFloat(window.getComputedStyle(this.track).gap) || 0;
    return item.offsetWidth + gap;
  }

  slide(direction) {
    if (this.isAnimating) return;

    if (!this.isLoop) {
      const scrollAmount = this.track.clientWidth * 0.8;
      if (typeof this.track.scrollBy === 'function') {
        this.track.scrollBy({ left: direction === 'next' ? scrollAmount : -scrollAmount, behavior: 'smooth' });
      } else {
        this.track.scrollLeft += direction === 'next' ? scrollAmount : -scrollAmount;
      }
      return;
    }

    const childCount = this.track.children.length;
    if (childCount < 2) return;

    this.isAnimating = true;
    if (this.loopTimer !== null) {
      clearTimeout(this.loopTimer);
      this.loopTimer = null;
    }

    if (direction === 'next') {
      const moveDistance = this.getItemWidth(this.track.children[0]);
      this.track.classList.remove('is-instant');
      this.track.style.transform = `translateX(-${moveDistance}px)`;

      this.loopTimer = setTimeout(() => {
        this.loopTimer = null;
        this.track.classList.add('is-instant');
        if (this.track.children[0]) {
          this.track.appendChild(this.track.children[0]);
        }
        this.track.style.removeProperty('transform');
        this.isAnimating = false;
      }, 300);
    } else {
      const lastItem = this.track.children[childCount - 1];
      this.track.classList.add('is-instant');
      this.track.prepend(lastItem);
      const moveDistance = this.getItemWidth(lastItem);
      this.track.style.transform = `translateX(-${moveDistance}px)`;

      window.requestAnimationFrame(() => {
        window.requestAnimationFrame(() => {
          this.track.classList.remove('is-instant');
          this.track.style.transform = 'translateX(0)';
          this.loopTimer = setTimeout(() => {
            this.loopTimer = null;
            this.track.style.removeProperty('transform');
            this.isAnimating = false;
          }, 300);
        });
      });
    }
  }

  updateButtons() {
    if (!this.prevBtn && !this.nextBtn) return;

    const toggleBtn = (btn, visible) => {
      if (!btn) return;
      btn.classList.toggle('is-visible', visible);
      btn.classList.toggle('is-hidden', !visible);
      btn.disabled = !visible && !this.isHovered ? false : !visible && !this.isLoop;
    };

    if (this.isLoop) {
      toggleBtn(this.prevBtn, this.isHovered);
      toggleBtn(this.nextBtn, this.isHovered);
      return;
    }

    const atStart = this.track.scrollLeft <= 0;
    const atEnd = Math.ceil(this.track.scrollLeft + this.track.clientWidth) >= this.track.scrollWidth - 2;

    toggleBtn(this.prevBtn, !atStart && this.isHovered);
    toggleBtn(this.nextBtn, !atEnd && this.isHovered);
  }

  destroy() {
    if (this.loopTimer !== null) {
      clearTimeout(this.loopTimer);
      this.loopTimer = null;
    }
    while (this.cleanups.length) {
      const fn = this.cleanups.pop();
      if (typeof fn === 'function') fn();
    }
    if (this.container) {
      delete this.container.__ic_instance;
      this.container.classList.remove('ic-initialized');
    }
  }
}

function _icInitAll() {
  document.querySelectorAll('.inline-carousel').forEach((el) => {
    if (!el.__ic_instance) {
      const instance = new _IcInlineCarousel(el);
      el.__ic_instance = instance;
      el.classList.add('ic-initialized');
      _icInstances.add(instance);
    }
  });
}

export function inlineCarousel() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeInlineCarouselBound && window.__fmeInlineCarouselController) {
    window.__fmeInlineCarouselController.refresh();
    return window.__fmeInlineCarouselController;
  }

  const onDynamicContent = () => {
    _icInitAll();
  };

  document.addEventListener('contentUpdated', onDynamicContent);
  document.addEventListener('remoteContentUpdated', onDynamicContent);
  document.addEventListener('previewUpdated', onDynamicContent);

  let observer = null;
  let observerRaf = null;
  if (typeof MutationObserver !== 'undefined' && document.body) {
    observer = new MutationObserver((mutations) => {
      const hasAdded = mutations.some((m) => m.addedNodes && m.addedNodes.length > 0);
      if (hasAdded && observerRaf === null) {
        observerRaf = window.requestAnimationFrame(() => {
          observerRaf = null;
          _icInitAll();
        });
      }
    });
    observer.observe(document.body, { childList: true, subtree: true });
  }

  const controller = {
    refresh: _icInitAll,
    destroy: () => {
      document.removeEventListener('contentUpdated', onDynamicContent);
      document.removeEventListener('remoteContentUpdated', onDynamicContent);
      document.removeEventListener('previewUpdated', onDynamicContent);
      if (observer) observer.disconnect();
      if (observerRaf !== null) {
        window.cancelAnimationFrame(observerRaf);
        observerRaf = null;
      }
      _icInstances.forEach((inst) => inst.destroy());
      _icInstances.clear();
      window.__fmeInlineCarouselBound = false;
      delete window.__fmeInlineCarouselController;
    }
  };

  window.__fmeInlineCarouselBound = true;
  window.__fmeInlineCarouselController = controller;

  _icInitAll();

  return controller;
}
