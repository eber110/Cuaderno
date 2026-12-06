/**
 * Carrusel / slider responsivo con transiciones modulares y Loop continuo infinito.
 *
 * @function carousel
 * @description Inicializa sliders `.carousel` soportando cuatro modos de presentación: intercambio
 *              instantáneo básico, deslizamiento lateral (`.carousel-slide`), desvanecimiento cruzado
 *              (`.carousel-fade`) y carrusel infinito con clonación automática de extremos
 *              (`.carousel-slide-continuous`). Gestiona autoplay seguro que se pausa en hover,
 *              pestaña oculta o fuera del viewport, gestos táctiles/ratón, navegación por teclado
 *              (`ArrowLeft`/`ArrowRight`), separación entre slides (`data-spacing`), indicadores
 *              `.carousel-dots` autogenerados y animación fluida opcional mediante GSAP sobre base
 *              CSS `:where(...)` sobrescribible.
 *
 * @note El modo `.carousel-slide-continuous` clona internamente el primer y último slide usando
 *       `.carousel-clone` y alterna `.is-instant` para reposicionar el bucle sin saltos visuales.
 * @note Cuando se define `data-spacing` > 0 en modo continuo o slide, cada slide envuelve su contenido
 *       en `.carousel-item-content` para aplicar el espaciado sin alterar el ancho del track.
 *
 * @example
 * // @title Carrusel continuo infinito con espaciado y puntos indicadores
 * // @desc Configura un carrusel de 4 tarjetas en bucle infinito con separación de 20 px, autoplay de 4.5 s y controles laterales.
 * <div class="carousel carousel-slide-continuous" data-autoplay="4500" data-spacing="20">
 *   <div class="carousel-inner">
 *     <div class="carousel-item active"><article class="card"><h4>Módulo 1</h4><p>Diseño adaptable.</p></article></div>
 *     <div class="carousel-item"><article class="card"><h4>Módulo 2</h4><p>Carga diferida.</p></article></div>
 *     <div class="carousel-item"><article class="card"><h4>Módulo 3</h4><p>Soporte táctil.</p></article></div>
 *     <div class="carousel-item"><article class="card"><h4>Módulo 4</h4><p>Integración GSAP.</p></article></div>
 *   </div>
 *   <button type="button" class="carousel-prev" aria-label="Anterior">‹</button>
 *   <button type="button" class="carousel-next" aria-label="Siguiente">›</button>
 *   <div class="carousel-dots"></div>
 * </div>
 *
 * @example
 * // @title Slider Hero con efecto fade y navegación por teclado
 * // @desc Presenta 3 banners superpuestos con transición por opacidad (`.carousel-fade`) y cambio automático cada 4 segundos.
 * <section class="carousel carousel-fade" data-autoplay="4000">
 *   <div class="carousel-inner">
 *     <div class="carousel-item active"><img src="/App/Rsc/Img/hero-1.webp" alt="Portada 1"></div>
 *     <div class="carousel-item"><img src="/App/Rsc/Img/hero-2.webp" alt="Portada 2"></div>
 *     <div class="carousel-item"><img src="/App/Rsc/Img/hero-3.webp" alt="Portada 3"></div>
 *   </div>
 *   <button type="button" class="carousel-prev" aria-label="Slide anterior">‹</button>
 *   <button type="button" class="carousel-next" aria-label="Slide siguiente">›</button>
 *   <div class="carousel-dots"></div>
 * </section>
 *
 * @example
 * // @title Registro en jsConfig.json y ciclo de vida programático
 * // @desc Activa `carousel` globalmente y permite reinicializar sliders inyectados dinámicamente con `.refresh()`.
 * // En jsConfig.json -> functions.defer:
 * // "carousel": []
 *
 * import { carousel } from './Components/carousel.js';
 * const sliderCtrl = carousel();
 * // Tras insertar un nuevo .carousel en el DOM:
 * sliderCtrl.refresh();
 *
 * @css .carousel - Contenedor principal del slider y alcance de eventos de teclado/puntero
 * @css .carousel-slide - Activa la transición horizontal deslizante finita entre diapositivas
 * @css .carousel-fade - Activa la transición por desvanecimiento de opacidad entre diapositivas
 * @css .carousel-slide-continuous - Activa el deslizamiento circular infinito clonando los extremos
 * @css .carousel-inner - Pista interna que agrupa las diapositivas del carrusel
 * @css .carousel-item - Cada diapositiva individual dentro de `.carousel-inner`
 * @css .carousel-item-content - Contenedor interno creado automáticamente cuando se aplica `data-spacing`
 * @css .carousel-clone - Clase asignada a los clones extremos generados en modo continuo
 * @css .active - Marca la diapositiva y el punto indicador actualmente visibles
 * @css .carousel-prev - Botón de navegación hacia la diapositiva anterior
 * @css .carousel-next - Botón de navegación hacia la diapositiva siguiente
 * @css .carousel-dots - Contenedor donde se generan los botones indicadores por slide
 * @css .carousel-dot - Cada botón indicador de diapositiva generado dinámicamente
 * @css .is-gsap-animated - Clase temporal aplicada mientras GSAP anima la transición
 * @css .is-dragging - Estado activo durante el arrastre manual con ratón o gesto táctil
 * @css .is-instant - Desactiva temporalmente la transición CSS para saltos invisibles en modo infinito
 *
 * @attribute data-autoplay - Intervalo en milisegundos (> 0) para avance automático seguro entre slides (opcional)
 * @attribute data-spacing - Separación horizontal en píxeles entre diapositivas en modos deslizantes (default: `0`)
 * @attribute data-carousel-initialized - Atributo interno `'true'` que evita doble inicialización en el mismo nodo
 * @attribute data-carousel-ready - Atributo interno `'true'` aplicado cuando el track queda calculado y visible (anti-FOUC)
 * @attribute data-spacing-applied - Atributo interno que registra el espaciado ya envuelto sobre `.carousel-item-content`
 * @attribute data-index - Índice numérico asignado automáticamente a cada botón `.carousel-dot`
 *
 * @method refresh() - Reescanea el DOM para inicializar nuevos nodos `.carousel` añadidos dinámicamente
 * @method destroy() - Detiene temporizadores, observadores GSAP/Intersection y listeners de los sliders activos
 *
 * @event contentUpdated - Escuchado en `document` para reinicializar carruseles tras actualizaciones AJAX
 * @event remoteContentUpdated - Escuchado en `document` al insertar fragmentos desde `remoteContent.js`
 * @event previewUpdated - Escuchado en `document` para refrescar sliders en vistas previas de estudio
 *
 * @requires gsap - GreenSock Animation Platform (opcional; si no existe usa transiciones CSS)
 * @returns {{ refresh: Function, destroy: Function }} Controlador del carrusel
 */

const _carCleanups = [];
let _carReducedMotionQuery = null;

function _carGetGsap() {
  return typeof gsap !== 'undefined' ? gsap : null;
}

function _carPrefersReducedMotion() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_carReducedMotionQuery) {
    _carReducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
  }
  return _carReducedMotionQuery.matches;
}

function _carT(key, params = {}, fallback = '') {
  if (typeof window !== 'undefined' && typeof window.t === 'function') {
    const val = window.t(key, params);
    if (val && val !== key) return val;
  }
  return fallback;
}

function _carSetupElement(carouselEl) {
  if (!carouselEl || (carouselEl.dataset && carouselEl.dataset.carouselInitialized === 'true')) {
    return;
  }

  const inner = carouselEl.querySelector('.carousel-inner');
  if (!inner) return;

  const items = Array.from(inner.querySelectorAll('.carousel-item')).filter(
    (item) => item.closest('.carousel-inner') === inner
  );
  if (items.length === 0) return;

  carouselEl.dataset.carouselInitialized = 'true';

  const prevBtn = carouselEl.querySelector('.carousel-prev');
  const nextBtn = carouselEl.querySelector('.carousel-next');
  const dotsContainer = carouselEl.querySelector('.carousel-dots');

  if (prevBtn && prevBtn.tagName === 'BUTTON' && !prevBtn.hasAttribute('type')) {
    prevBtn.setAttribute('type', 'button');
  }
  if (nextBtn && nextBtn.tagName === 'BUTTON' && !nextBtn.hasAttribute('type')) {
    nextBtn.setAttribute('type', 'button');
  }
  if (!carouselEl.hasAttribute('tabindex')) {
    carouselEl.setAttribute('tabindex', '0');
  }

  const isContinuousMode = carouselEl.classList.contains('carousel-slide-continuous');
  const isSlideMode = !isContinuousMode && carouselEl.classList.contains('carousel-slide');
  const isFadeMode = !isContinuousMode && !isSlideMode && carouselEl.classList.contains('carousel-fade');

  const spacing = Number.parseInt(carouselEl.dataset.spacing, 10) || 0;
  const totalItems = items.length;
  let allItems = items;
  let currentIndex = 0;
  let isTransitioning = false;
  let snapTimer = null;

  // Aplicar spacing copiando cualquier clase visual (no estructural) al wrapper
  if ((isSlideMode || isContinuousMode) && spacing > 0) {
    const structural = new Set(['carousel-item', 'active', 'carousel-clone']);
    items.forEach((item) => {
      if (item.dataset.spacingApplied === 'true') return;
      item.dataset.spacingApplied = 'true';

      const wrapper = document.createElement('div');
      wrapper.className = 'carousel-item-content';
      wrapper.style.marginLeft = `${spacing / 2}px`;
      wrapper.style.marginRight = `${spacing / 2}px`;

      Array.from(item.classList).forEach((cls) => {
        if (!structural.has(cls)) {
          wrapper.classList.add(cls);
          item.classList.remove(cls);
        }
      });

      if (item.style.background) {
        wrapper.style.background = item.style.background;
        item.style.removeProperty('background');
      }
      if (item.style.backgroundColor) {
        wrapper.style.backgroundColor = item.style.backgroundColor;
        item.style.removeProperty('background-color');
      }

      while (item.firstChild) {
        wrapper.appendChild(item.firstChild);
      }
      item.appendChild(wrapper);
    });
  }

  // Modo continuo: clonar primer y último slide
  if (isContinuousMode && totalItems > 1) {
    const firstClone = items[0].cloneNode(true);
    const lastClone = items[items.length - 1].cloneNode(true);
    firstClone.classList.add('carousel-clone');
    firstClone.classList.remove('active');
    lastClone.classList.add('carousel-clone');
    lastClone.classList.remove('active');

    inner.appendChild(firstClone);
    inner.insertBefore(lastClone, items[0]);

    allItems = Array.from(inner.querySelectorAll('.carousel-item')).filter(
      (item) => item.closest('.carousel-inner') === inner
    );
    currentIndex = 1;
  }

  const slidePercent = 100 / allItems.length;

  // Geometría dinámica proporcional al número de slides
  if (isSlideMode || isContinuousMode) {
    inner.style.width = `${allItems.length * 100}%`;
    allItems.forEach((item) => {
      item.style.flex = `0 0 ${slidePercent}%`;
      item.style.width = `${slidePercent}%`;
    });
  }

  // Crear dots si existe el contenedor (solo para items reales)
  if (dotsContainer) {
    dotsContainer.innerHTML = '';
    for (let i = 0; i < totalItems; i++) {
      const dot = document.createElement('button');
      dot.type = 'button';
      dot.className = `carousel-dot ${i === 0 ? 'active' : ''}`;
      dot.dataset.index = String(i);
      dot.setAttribute('aria-label', _carT('go_to_slide', { n: i + 1 }, `Slide ${i + 1}`));
      dot.setAttribute('aria-current', i === 0 ? 'true' : 'false');
      dotsContainer.appendChild(dot);
    }
  }

  function updateDots() {
    if (!dotsContainer) return;
    let realIndex = currentIndex;
    if (isContinuousMode && totalItems > 1) {
      realIndex = currentIndex - 1;
      if (realIndex < 0) realIndex = totalItems - 1;
      if (realIndex >= totalItems) realIndex = 0;
    }
    dotsContainer.querySelectorAll('.carousel-dot').forEach((dot, idx) => {
      const active = idx === realIndex;
      dot.classList.toggle('active', active);
      dot.setAttribute('aria-current', active ? 'true' : 'false');
    });
  }

  function clearSnapTimer() {
    if (snapTimer !== null) {
      clearTimeout(snapTimer);
      snapTimer = null;
    }
  }

  function finishContinuousSnap() {
    clearSnapTimer();
    const gsapRef = _carGetGsap();
    if (totalItems > 1) {
      if (currentIndex === 0) {
        currentIndex = totalItems;
      } else if (currentIndex === allItems.length - 1) {
        currentIndex = 1;
      }
      if (gsapRef) {
        gsapRef.set(inner, { x: `-${currentIndex * slidePercent}%` });
      } else {
        inner.classList.add('is-instant');
        inner.style.transform = `translateX(-${currentIndex * slidePercent}%)`;
        void inner.offsetWidth;
        inner.classList.remove('is-instant');
      }
      allItems.forEach((item, idx) => {
        item.classList.toggle('active', idx === currentIndex);
      });
    }
    isTransitioning = false;
  }

  function goToSlide(index, instant = false) {
    if (isTransitioning && !instant) return;
    clearSnapTimer();

    const gsapRef = _carPrefersReducedMotion() ? null : _carGetGsap();
    const reduced = _carPrefersReducedMotion();
    carouselEl.classList.toggle('is-gsap-animated', Boolean(gsapRef));

    if (isContinuousMode) {
      isTransitioning = !instant && !reduced && totalItems > 1;
      currentIndex = totalItems > 1 ? index : 0;

      if (gsapRef) {
        gsapRef.killTweensOf(inner);
        if (instant || reduced) {
          gsapRef.set(inner, { x: `-${currentIndex * slidePercent}%` });
          isTransitioning = false;
        } else {
          gsapRef.to(inner, {
            x: `-${currentIndex * slidePercent}%`,
            duration: 0.5,
            ease: 'power2.out',
            onComplete: finishContinuousSnap
          });
        }
      } else {
        inner.classList.toggle('is-instant', instant || reduced);
        inner.style.transform = `translateX(-${currentIndex * slidePercent}%)`;

        if (!instant && !reduced && totalItems > 1) {
          snapTimer = setTimeout(finishContinuousSnap, 520);
        } else {
          isTransitioning = false;
        }
      }

      allItems.forEach((item, idx) => {
        item.classList.toggle('active', idx === currentIndex);
      });
      updateDots();
    } else if (isSlideMode) {
      currentIndex = (index + totalItems) % totalItems;

      if (gsapRef) {
        gsapRef.killTweensOf(inner);
        if (instant || reduced) {
          gsapRef.set(inner, { x: `-${currentIndex * slidePercent}%` });
          isTransitioning = false;
        } else {
          isTransitioning = true;
          gsapRef.to(inner, {
            x: `-${currentIndex * slidePercent}%`,
            duration: 0.5,
            ease: 'power2.out',
            onComplete: () => {
              isTransitioning = false;
            }
          });
        }
      } else {
        inner.classList.toggle('is-instant', instant || reduced);
        inner.style.transform = `translateX(-${currentIndex * slidePercent}%)`;
      }

      allItems.forEach((item, idx) => {
        item.classList.toggle('active', idx === currentIndex);
      });
      updateDots();
    } else if (isFadeMode) {
      currentIndex = (index + totalItems) % totalItems;

      if (gsapRef && !instant && !reduced) {
        isTransitioning = true;
        allItems.forEach((item, idx) => {
          const isActive = idx === currentIndex;
          gsapRef.killTweensOf(item);
          item.classList.toggle('active', isActive);

          if (isActive) {
            item.style.position = 'relative';
            gsapRef.to(item, {
              opacity: 1,
              duration: 0.5,
              ease: 'power2.out',
              zIndex: 1,
              onComplete: () => {
                gsapRef.set(item, { clearProps: 'opacity,zIndex,position' });
                isTransitioning = false;
              }
            });
          } else {
            gsapRef.to(item, {
              opacity: 0,
              duration: 0.5,
              ease: 'power2.out',
              zIndex: 0,
              onComplete: () => {
                gsapRef.set(item, { clearProps: 'opacity,zIndex,position' });
              }
            });
          }
        });
      } else {
        allItems.forEach((item, idx) => {
          if (gsapRef) gsapRef.killTweensOf(item);
          item.style.removeProperty('opacity');
          item.style.removeProperty('z-index');
          item.style.removeProperty('position');
          item.classList.toggle('active', idx === currentIndex);
        });
        isTransitioning = false;
      }
      updateDots();
    } else {
      // Modo básico: CSS :where(...:not(.active)) oculta inactivos
      currentIndex = (index + totalItems) % totalItems;
      allItems.forEach((item, idx) => {
        item.style.removeProperty('display');
        item.classList.toggle('active', idx === currentIndex);
      });
      updateDots();
    }
  }

  function nextSlide() {
    goToSlide(currentIndex + 1);
  }

  function prevSlide() {
    goToSlide(currentIndex - 1);
  }

  function goToDotIndex(dotIndex) {
    if (Number.isNaN(dotIndex)) return;
    if (isContinuousMode && totalItems > 1) {
      goToSlide(dotIndex + 1);
    } else {
      goToSlide(dotIndex);
    }
  }

  // Autoplay con prevención de intervalos apilados + visibilitychange/viewport
  let autoplayInterval = null;
  let isHovered = false;
  let isInViewport = true;
  const autoplayDelay = Number.parseInt(carouselEl.dataset.autoplay, 10) || 0;

  function stopAutoplay() {
    if (autoplayInterval !== null) {
      clearInterval(autoplayInterval);
      autoplayInterval = null;
    }
  }

  function startAutoplay() {
    stopAutoplay();
    if (autoplayDelay <= 0 || isHovered || !isInViewport || document.hidden) {
      return;
    }
    autoplayInterval = setInterval(nextSlide, autoplayDelay);
  }

  const onNextClick = () => {
    nextSlide();
    if (autoplayDelay > 0) startAutoplay();
  };
  const onPrevClick = () => {
    prevSlide();
    if (autoplayDelay > 0) startAutoplay();
  };
  const onDotsClick = (e) => {
    const dot = e.target && typeof e.target.closest === 'function' ? e.target.closest('.carousel-dot') : null;
    if (dot) {
      goToDotIndex(Number.parseInt(dot.dataset.index, 10));
      if (autoplayDelay > 0) startAutoplay();
    }
  };
  const onKeyDown = (e) => {
    if (e.key === 'ArrowLeft') {
      e.preventDefault();
      prevSlide();
    } else if (e.key === 'ArrowRight') {
      e.preventDefault();
      nextSlide();
    }
  };
  const onMouseEnter = () => {
    isHovered = true;
    stopAutoplay();
  };
  const onMouseLeave = () => {
    isHovered = false;
    startAutoplay();
  };
  const onVisibilityChange = () => {
    if (document.hidden) {
      stopAutoplay();
    } else {
      startAutoplay();
    }
  };

  if (nextBtn) nextBtn.addEventListener('click', onNextClick);
  if (prevBtn) prevBtn.addEventListener('click', onPrevClick);
  if (dotsContainer) dotsContainer.addEventListener('click', onDotsClick);
  carouselEl.addEventListener('keydown', onKeyDown);

  let visibilityObserver = null;
  if (autoplayDelay > 0) {
    carouselEl.addEventListener('mouseenter', onMouseEnter);
    carouselEl.addEventListener('mouseleave', onMouseLeave);
    document.addEventListener('visibilitychange', onVisibilityChange);

    if (typeof IntersectionObserver !== 'undefined') {
      visibilityObserver = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
          isInViewport = entry.isIntersecting;
          if (isInViewport) startAutoplay();
          else stopAutoplay();
        });
      });
      visibilityObserver.observe(carouselEl);
    }
    startAutoplay();
  }

  // Gestos de swipe/drag
  let isDragging = false;
  let startX = 0;
  let startY = 0;
  let currentX = 0;
  let carouselWidth = 1;
  let dragAxis = null;
  const dragThreshold = 50;

  function getClientCoords(e) {
    if (e.touches && e.touches.length) {
      return { x: e.touches[0].clientX, y: e.touches[0].clientY };
    }
    return { x: e.clientX || 0, y: e.clientY || 0 };
  }

  function handleDragStart(e) {
    if (isTransitioning) return;
    isDragging = true;
    const coords = getClientCoords(e);
    startX = coords.x;
    startY = coords.y;
    currentX = startX;
    dragAxis = e.type.includes('mouse') ? 'x' : null;
    carouselWidth = carouselEl.offsetWidth || 1;

    stopAutoplay();

    if (isSlideMode || isContinuousMode) {
      const gsapRef = _carGetGsap();
      if (gsapRef) gsapRef.killTweensOf(inner);
      inner.classList.add('is-dragging');
    }
  }

  function handleDragMove(e) {
    if (!isDragging) return;
    const coords = getClientCoords(e);
    const dx = coords.x - startX;
    const dy = coords.y - startY;

    if (dragAxis === null) {
      if (Math.abs(dx) < 6 && Math.abs(dy) < 6) return;
      dragAxis = Math.abs(dx) >= Math.abs(dy) ? 'x' : 'y';
    }

    if (dragAxis === 'y') {
      isDragging = false;
      inner.classList.remove('is-dragging');
      startAutoplay();
      return;
    }

    if (e.cancelable) e.preventDefault();
    currentX = coords.x;

    if (isSlideMode || isContinuousMode) {
      const baseTranslate = currentIndex * slidePercent;
      const dragPercent = (dx / carouselWidth) * slidePercent;
      const nextPercent = `-${baseTranslate - dragPercent}%`;
      const gsapRef = _carGetGsap();
      if (gsapRef) {
        gsapRef.set(inner, { x: nextPercent });
      } else {
        inner.style.transform = `translateX(${nextPercent})`;
      }
    }
  }

  function handleDragEnd() {
    if (!isDragging) return;
    isDragging = false;
    inner.classList.remove('is-dragging');

    const diff = dragAxis === 'x' ? currentX - startX : 0;
    dragAxis = null;

    if (Math.abs(diff) > dragThreshold) {
      if (diff > 0) prevSlide();
      else nextSlide();
    } else {
      goToSlide(currentIndex, false);
    }

    startAutoplay();
  }

  const onDragStartPrevent = (e) => e.preventDefault();

  inner.addEventListener('touchstart', handleDragStart, { passive: true });
  inner.addEventListener('touchmove', handleDragMove, { passive: false });
  inner.addEventListener('touchend', handleDragEnd);
  inner.addEventListener('touchcancel', handleDragEnd);
  inner.addEventListener('mousedown', handleDragStart);
  inner.addEventListener('mousemove', handleDragMove);
  inner.addEventListener('mouseup', handleDragEnd);
  inner.addEventListener('mouseleave', handleDragEnd);
  inner.addEventListener('dragstart', onDragStartPrevent);

  // Inicializar primer slide de forma síncrona sin transición
  goToSlide(isContinuousMode && totalItems > 1 ? 1 : 0, true);

  let readyRaf1 = null;
  let readyRaf2 = null;
  readyRaf1 = window.requestAnimationFrame(() => {
    readyRaf2 = window.requestAnimationFrame(() => {
      carouselEl.dataset.carouselReady = 'true';
    });
  });

  _carCleanups.push(() => {
    stopAutoplay();
    clearSnapTimer();
    if (readyRaf1 !== null) window.cancelAnimationFrame(readyRaf1);
    if (readyRaf2 !== null) window.cancelAnimationFrame(readyRaf2);
    if (visibilityObserver) visibilityObserver.disconnect();
    if (nextBtn) nextBtn.removeEventListener('click', onNextClick);
    if (prevBtn) prevBtn.removeEventListener('click', onPrevClick);
    if (dotsContainer) dotsContainer.removeEventListener('click', onDotsClick);
    carouselEl.removeEventListener('keydown', onKeyDown);
    carouselEl.removeEventListener('mouseenter', onMouseEnter);
    carouselEl.removeEventListener('mouseleave', onMouseLeave);
    document.removeEventListener('visibilitychange', onVisibilityChange);
    inner.removeEventListener('touchstart', handleDragStart);
    inner.removeEventListener('touchmove', handleDragMove);
    inner.removeEventListener('touchend', handleDragEnd);
    inner.removeEventListener('touchcancel', handleDragEnd);
    inner.removeEventListener('mousedown', handleDragStart);
    inner.removeEventListener('mousemove', handleDragMove);
    inner.removeEventListener('mouseup', handleDragEnd);
    inner.removeEventListener('mouseleave', handleDragEnd);
    inner.removeEventListener('dragstart', onDragStartPrevent);
    delete carouselEl.dataset.carouselInitialized;
  });
}

function _carInitAll() {
  document.querySelectorAll('.carousel').forEach((el) => {
    _carSetupElement(el);
  });
}

export function carousel() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeCarouselBound && window.__fmeCarouselController) {
    window.__fmeCarouselController.refresh();
    return window.__fmeCarouselController;
  }

  const onDynamicContent = () => {
    _carInitAll();
  };

  document.addEventListener('contentUpdated', onDynamicContent);
  document.addEventListener('remoteContentUpdated', onDynamicContent);
  document.addEventListener('previewUpdated', onDynamicContent);

  const controller = {
    refresh: _carInitAll,
    destroy: () => {
      document.removeEventListener('contentUpdated', onDynamicContent);
      document.removeEventListener('remoteContentUpdated', onDynamicContent);
      document.removeEventListener('previewUpdated', onDynamicContent);
      while (_carCleanups.length) {
        const fn = _carCleanups.pop();
        if (typeof fn === 'function') fn();
      }
      window.__fmeCarouselBound = false;
      delete window.__fmeCarouselController;
    }
  };

  window.__fmeCarouselBound = true;
  window.__fmeCarouselController = controller;

  _carInitAll();

  return controller;
}
