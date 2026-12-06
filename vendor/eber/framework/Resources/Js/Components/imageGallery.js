/**
 * Galería de imágenes con miniaturas de navegación.
 * Todos los estilos visuales base (miniaturas, bordes activos, transiciones, FOUC)
 * residen en `Resources/Css/moduleJsStyle.css` bajo `:where(...)` `(0,0,0)`
 * para poder personalizarse desde cualquier vista sin `!important`.
 *
 * @function imageGallery
 * @description Slider de imágenes con miniaturas clickeables como navegación.
 *              Soporta múltiples modos de transición, swipe/drag, teclado y autoplay seguro.
 *
 * @example
 * // HTML - Galería básica (modo slide por defecto)
 * <div class="image-gallery">
 *   <div class="gallery-main">
 *     <div class="gallery-item active"><img src="img1.jpg" alt="1"></div>
 *     <div class="gallery-item"><img src="img2.jpg" alt="2"></div>
 *   </div>
 *   <button class="gallery-prev">❮</button>
 *   <button class="gallery-next">❯</button>
 *   <div class="gallery-thumbs"></div>
 * </div>
 *
 * @example
 * // HTML - Con efecto slide continuo (loop infinito)
 * <div class="image-gallery gallery-slide-continuous" data-autoplay="4000">...</div>
 *
 * @example
 * // HTML - Con efecto fade (desvanecimiento)
 * <div class="image-gallery gallery-fade" data-autoplay="3000">...</div>
 *
 * @css .image-gallery - Contenedor principal (modo slide básico)
 * @css .gallery-slide-continuous - Activa deslizamiento continuo infinito
 * @css .gallery-fade - Activa efecto de desvanecimiento
 * @css .gallery-main - Contenedor de slides principales
 * @css .gallery-item - Cada slide de imagen
 * @css .gallery-prev/.gallery-next - Botones de navegación
 * @css .gallery-thumbs - Contenedor de miniaturas (generadas automáticamente)
 * @attribute data-autoplay - Intervalo de autoplay en ms
 * @attribute data-thumb - URL de miniatura personalizada (en gallery-item)
 *
 * @requires gsap - GreenSock Animation Platform (opcional)
 * @returns {{ refresh: Function, destroy: Function }} Controlador de la galería
 */

const _igCleanups = [];
let _igReducedMotionQuery = null;

function _igGetGsap() {
  return typeof gsap !== 'undefined' ? gsap : null;
}

function _igPrefersReducedMotion() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_igReducedMotionQuery) {
    _igReducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
  }
  return _igReducedMotionQuery.matches;
}

function _igT(key, params = {}, fallback = '') {
  if (typeof window !== 'undefined' && typeof window.t === 'function') {
    const val = window.t(key, params);
    if (val && val !== key) return val;
  }
  return fallback;
}

function _igSetupElement(galleryEl) {
  if (!galleryEl || (galleryEl.dataset && galleryEl.dataset.galleryInitialized === 'true')) {
    return;
  }

  const main = galleryEl.querySelector('.gallery-main');
  if (!main) return;

  const items = Array.from(main.querySelectorAll('.gallery-item')).filter(
    (item) => item.closest('.gallery-main') === main
  );
  if (items.length === 0) return;

  galleryEl.dataset.galleryInitialized = 'true';

  const prevBtn = galleryEl.querySelector('.gallery-prev');
  const nextBtn = galleryEl.querySelector('.gallery-next');
  const thumbsContainer = galleryEl.querySelector('.gallery-thumbs');

  if (prevBtn && prevBtn.tagName === 'BUTTON' && !prevBtn.hasAttribute('type')) {
    prevBtn.setAttribute('type', 'button');
  }
  if (nextBtn && nextBtn.tagName === 'BUTTON' && !nextBtn.hasAttribute('type')) {
    nextBtn.setAttribute('type', 'button');
  }
  if (!galleryEl.hasAttribute('tabindex')) {
    galleryEl.setAttribute('tabindex', '0');
  }

  const isContinuousMode = galleryEl.classList.contains('gallery-slide-continuous');
  const isFadeMode = !isContinuousMode && galleryEl.classList.contains('gallery-fade');
  const isSlideMode = !isFadeMode;

  const totalItems = items.length;
  let allItems = items;
  let currentIndex = 0;
  let isTransitioning = false;
  let snapTimer = null;
  let inner = null;

  if (!isFadeMode) {
    inner = document.createElement('div');
    inner.className = 'gallery-inner';

    if (isContinuousMode && totalItems > 1) {
      const firstClone = items[0].cloneNode(true);
      const lastClone = items[items.length - 1].cloneNode(true);
      firstClone.classList.add('gallery-clone');
      firstClone.classList.remove('active');
      lastClone.classList.add('gallery-clone');
      lastClone.classList.remove('active');

      items.forEach((item) => inner.appendChild(item));
      inner.appendChild(firstClone);
      inner.insertBefore(lastClone, items[0]);

      allItems = Array.from(inner.querySelectorAll('.gallery-item'));
      currentIndex = 1;
    } else {
      items.forEach((item) => inner.appendChild(item));
    }

    const itemWidthPercent = 100 / allItems.length;
    inner.style.width = `${allItems.length * 100}%`;
    allItems.forEach((item) => {
      item.style.flex = `0 0 ${itemWidthPercent}%`;
      item.style.width = `${itemWidthPercent}%`;
    });

    main.appendChild(inner);
  }

  // Generar miniaturas sin estilos inline de diseño (controlados desde moduleJsStyle.css)
  if (thumbsContainer) {
    thumbsContainer.innerHTML = '';
    items.forEach((item, idx) => {
      const thumb = document.createElement('div');
      thumb.className = `gallery-thumb ${idx === 0 ? 'active' : ''}`;
      thumb.dataset.index = String(idx);
      thumb.setAttribute('role', 'button');
      thumb.setAttribute('tabindex', '0');
      thumb.setAttribute('aria-label', _igT('thumbnail_n', { n: idx + 1 }, `Thumbnail ${idx + 1}`));
      thumb.setAttribute('aria-current', idx === 0 ? 'true' : 'false');

      let thumbSrc = item.dataset ? item.dataset.thumb : '';
      if (!thumbSrc) {
        const img = item.querySelector('img');
        if (img) thumbSrc = img.src;
      }

      if (thumbSrc) {
        const thumbImg = document.createElement('img');
        thumbImg.src = thumbSrc;
        thumbImg.alt = _igT('thumbnail_n', { n: idx + 1 }, `Thumbnail ${idx + 1}`);
        thumb.appendChild(thumbImg);
      } else {
        thumb.classList.add('is-fallback');
        thumb.textContent = String(idx + 1);
      }

      thumbsContainer.appendChild(thumb);
    });
  }

  function updateThumbs() {
    if (!thumbsContainer) return;

    let realIndex = currentIndex;
    if (isContinuousMode && totalItems > 1) {
      realIndex = currentIndex - 1;
      if (realIndex < 0) realIndex = totalItems - 1;
      if (realIndex >= totalItems) realIndex = 0;
    }

    thumbsContainer.querySelectorAll('.gallery-thumb').forEach((thumb, idx) => {
      const isActive = idx === realIndex;
      thumb.classList.toggle('active', isActive);
      thumb.setAttribute('aria-current', isActive ? 'true' : 'false');
    });
  }

  function clearSnapTimer() {
    if (snapTimer !== null) {
      clearTimeout(snapTimer);
      snapTimer = null;
    }
  }

  function finishContinuousSnap(slidePercent) {
    clearSnapTimer();
    const gsapRef = _igGetGsap();
    if (totalItems > 1) {
      if (currentIndex === 0) {
        currentIndex = totalItems;
      } else if (currentIndex === allItems.length - 1) {
        currentIndex = 1;
      }
      if (gsapRef && inner) {
        gsapRef.set(inner, { x: `-${currentIndex * slidePercent}%` });
      } else if (inner) {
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

    const gsapRef = _igPrefersReducedMotion() ? null : _igGetGsap();
    const reduced = _igPrefersReducedMotion();
    galleryEl.classList.toggle('is-gsap-animated', Boolean(gsapRef));

    const slidePercent = 100 / allItems.length;

    if (isFadeMode) {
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
              duration: 0.4,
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
              duration: 0.4,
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
      updateThumbs();
    } else if (isContinuousMode) {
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
            duration: 0.4,
            ease: 'power2.out',
            onComplete: () => finishContinuousSnap(slidePercent)
          });
        }
      } else {
        inner.classList.toggle('is-instant', instant || reduced);
        inner.style.transform = `translateX(-${currentIndex * slidePercent}%)`;

        if (!instant && !reduced && totalItems > 1) {
          snapTimer = setTimeout(() => finishContinuousSnap(slidePercent), 420);
        } else {
          isTransitioning = false;
        }
      }

      allItems.forEach((item, idx) => {
        item.classList.toggle('active', idx === currentIndex);
      });
      updateThumbs();
    } else {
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
            duration: 0.4,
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
      updateThumbs();
    }
  }

  function goToThumbIndex(thumbIndex) {
    if (Number.isNaN(thumbIndex)) return;
    if (isContinuousMode && totalItems > 1) {
      goToSlide(thumbIndex + 1);
    } else {
      goToSlide(thumbIndex);
    }
  }

  function nextSlide() {
    goToSlide(currentIndex + 1);
  }

  function prevSlide() {
    goToSlide(currentIndex - 1);
  }

  // Autoplay sin fugas ni intervalos apilados
  let autoplayInterval = null;
  let isHovered = false;
  let isInViewport = true;
  const autoplayDelay = Number.parseInt(galleryEl.dataset.autoplay, 10) || 0;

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
  const onThumbsClick = (e) => {
    const thumb = e.target && typeof e.target.closest === 'function' ? e.target.closest('.gallery-thumb') : null;
    if (thumb) {
      goToThumbIndex(Number.parseInt(thumb.dataset.index, 10));
      if (autoplayDelay > 0) startAutoplay();
    }
  };
  const onThumbsKeyDown = (e) => {
    if (e.key !== 'Enter' && e.key !== ' ') return;
    const thumb = e.target && typeof e.target.closest === 'function' ? e.target.closest('.gallery-thumb') : null;
    if (thumb) {
      e.preventDefault();
      goToThumbIndex(Number.parseInt(thumb.dataset.index, 10));
      if (autoplayDelay > 0) startAutoplay();
    }
  };
  const onGalleryKeyDown = (e) => {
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
    if (document.hidden) stopAutoplay();
    else startAutoplay();
  };

  if (nextBtn) nextBtn.addEventListener('click', onNextClick);
  if (prevBtn) prevBtn.addEventListener('click', onPrevClick);
  if (thumbsContainer) {
    thumbsContainer.addEventListener('click', onThumbsClick);
    thumbsContainer.addEventListener('keydown', onThumbsKeyDown);
  }
  galleryEl.addEventListener('keydown', onGalleryKeyDown);

  let visibilityObserver = null;
  if (autoplayDelay > 0) {
    galleryEl.addEventListener('mouseenter', onMouseEnter);
    galleryEl.addEventListener('mouseleave', onMouseLeave);
    document.addEventListener('visibilitychange', onVisibilityChange);

    if (typeof IntersectionObserver !== 'undefined') {
      visibilityObserver = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
          isInViewport = entry.isIntersecting;
          if (isInViewport) startAutoplay();
          else stopAutoplay();
        });
      });
      visibilityObserver.observe(galleryEl);
    }
    startAutoplay();
  }

  // Drag / swipe solo para modos slide
  let dragCleanup = null;
  if (isSlideMode && inner) {
    let isDragging = false;
    let startX = 0;
    let startY = 0;
    let currentX = 0;
    let galleryWidth = 1;
    let dragAxis = null;
    const dragThreshold = 50;

    function getCoords(e) {
      if (e.touches && e.touches.length) {
        return { x: e.touches[0].clientX, y: e.touches[0].clientY };
      }
      return { x: e.clientX || 0, y: e.clientY || 0 };
    }

    function handleDragStart(e) {
      if (isTransitioning) return;
      isDragging = true;
      const coords = getCoords(e);
      startX = coords.x;
      startY = coords.y;
      currentX = startX;
      dragAxis = e.type.includes('mouse') ? 'x' : null;
      galleryWidth = galleryEl.offsetWidth || 1;
      stopAutoplay();

      const gsapRef = _igGetGsap();
      if (gsapRef) gsapRef.killTweensOf(inner);
      inner.classList.add('is-dragging');
    }

    function handleDragMove(e) {
      if (!isDragging) return;
      const coords = getCoords(e);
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

      const slidePercent = 100 / allItems.length;
      const baseTranslate = currentIndex * slidePercent;
      const dragPercent = (dx / galleryWidth) * slidePercent;
      const nextPercent = `-${baseTranslate - dragPercent}%`;
      const gsapRef = _igGetGsap();
      if (gsapRef) {
        gsapRef.set(inner, { x: nextPercent });
      } else {
        inner.style.transform = `translateX(${nextPercent})`;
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
        goToSlide(currentIndex);
      }

      startAutoplay();
    }

    const onDragStartPrevent = (e) => e.preventDefault();

    main.addEventListener('touchstart', handleDragStart, { passive: true });
    main.addEventListener('touchmove', handleDragMove, { passive: false });
    main.addEventListener('touchend', handleDragEnd);
    main.addEventListener('touchcancel', handleDragEnd);
    main.addEventListener('mousedown', handleDragStart);
    main.addEventListener('mousemove', handleDragMove);
    main.addEventListener('mouseup', handleDragEnd);
    main.addEventListener('mouseleave', handleDragEnd);
    main.addEventListener('dragstart', onDragStartPrevent);

    dragCleanup = () => {
      main.removeEventListener('touchstart', handleDragStart);
      main.removeEventListener('touchmove', handleDragMove);
      main.removeEventListener('touchend', handleDragEnd);
      main.removeEventListener('touchcancel', handleDragEnd);
      main.removeEventListener('mousedown', handleDragStart);
      main.removeEventListener('mousemove', handleDragMove);
      main.removeEventListener('mouseup', handleDragEnd);
      main.removeEventListener('mouseleave', handleDragEnd);
      main.removeEventListener('dragstart', onDragStartPrevent);
    };
  }

  goToSlide(isContinuousMode && totalItems > 1 ? 1 : 0, true);

  let readyRaf1 = null;
  let readyRaf2 = null;
  readyRaf1 = window.requestAnimationFrame(() => {
    readyRaf2 = window.requestAnimationFrame(() => {
      galleryEl.dataset.galleryReady = 'true';
    });
  });

  _igCleanups.push(() => {
    stopAutoplay();
    clearSnapTimer();
    if (readyRaf1 !== null) window.cancelAnimationFrame(readyRaf1);
    if (readyRaf2 !== null) window.cancelAnimationFrame(readyRaf2);
    if (visibilityObserver) visibilityObserver.disconnect();
    if (dragCleanup) dragCleanup();
    if (nextBtn) nextBtn.removeEventListener('click', onNextClick);
    if (prevBtn) prevBtn.removeEventListener('click', onPrevClick);
    if (thumbsContainer) {
      thumbsContainer.removeEventListener('click', onThumbsClick);
      thumbsContainer.removeEventListener('keydown', onThumbsKeyDown);
    }
    galleryEl.removeEventListener('keydown', onGalleryKeyDown);
    galleryEl.removeEventListener('mouseenter', onMouseEnter);
    galleryEl.removeEventListener('mouseleave', onMouseLeave);
    document.removeEventListener('visibilitychange', onVisibilityChange);
    delete galleryEl.dataset.galleryInitialized;
  });
}

function _igInitAll() {
  document.querySelectorAll('.image-gallery').forEach((el) => {
    _igSetupElement(el);
  });
}

export function imageGallery() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeImageGalleryBound && window.__fmeImageGalleryController) {
    window.__fmeImageGalleryController.refresh();
    return window.__fmeImageGalleryController;
  }

  const onDynamicContent = () => {
    _igInitAll();
  };

  document.addEventListener('contentUpdated', onDynamicContent);
  document.addEventListener('remoteContentUpdated', onDynamicContent);
  document.addEventListener('previewUpdated', onDynamicContent);

  const controller = {
    refresh: _igInitAll,
    destroy: () => {
      document.removeEventListener('contentUpdated', onDynamicContent);
      document.removeEventListener('remoteContentUpdated', onDynamicContent);
      document.removeEventListener('previewUpdated', onDynamicContent);
      while (_igCleanups.length) {
        const fn = _igCleanups.pop();
        if (typeof fn === 'function') fn();
      }
      window.__fmeImageGalleryBound = false;
      delete window.__fmeImageGalleryController;
    }
  };

  window.__fmeImageGalleryBound = true;
  window.__fmeImageGalleryController = controller;

  _igInitAll();

  return controller;
}
