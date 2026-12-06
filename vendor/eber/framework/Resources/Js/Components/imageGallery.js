/**
 * Galería de imágenes interactiva con tira de miniaturas autogenerada.
 *
 * @function imageGallery
 * @description Inicializa galerías `.image-gallery` con navegación mediante flechas, teclado
 *              (`ArrowLeft`/`ArrowRight`), gestos táctiles/arrastre y miniaturas sincronizadas.
 *              Soporta modo deslizante por defecto, deslizamiento circular infinito con clones
 *              (`.gallery-slide-continuous`) y desvanecimiento cruzado (`.gallery-fade`). Si una
 *              miniatura falla al cargar o el slide no contiene `<img>`, genera automáticamente un
 *              marcador SVG `.is-fallback` manteniendo la accesibilidad con teclado (`Enter`/`Space`).
 *
 * @note Cada `.gallery-item` puede incluir `data-thumb` para servir una miniatura ligera distinta
 *       de la fotografía principal de alta resolución.
 * @note Los estilos base residen bajo `:where(...)` `(0,0,0)` en `Resources/Css/moduleJsStyle.css`,
 *       por lo que cualquier vista puede personalizar dimensiones, bordes y opacidades sin `!important`.
 *
 * @example
 * // @title Galería continua de producto con miniaturas ligeras (data-thumb)
 * // @desc Configura un visor infinito de 4 fotografías usando miniaturas dedicadas para reducir peso inicial.
 * <div class="image-gallery gallery-slide-continuous" data-autoplay="5000">
 *   <div class="gallery-main">
 *     <div class="gallery-item active" data-thumb="/App/Rsc/Img/p1-thumb.webp"><img src="/App/Rsc/Img/p1.webp" alt="Vista frontal"></div>
 *     <div class="gallery-item" data-thumb="/App/Rsc/Img/p2-thumb.webp"><img src="/App/Rsc/Img/p2.webp" alt="Vista lateral"></div>
 *     <div class="gallery-item" data-thumb="/App/Rsc/Img/p3-thumb.webp"><img src="/App/Rsc/Img/p3.webp" alt="Detalle textura"></div>
 *     <div class="gallery-item" data-thumb="/App/Rsc/Img/p4-thumb.webp"><img src="/App/Rsc/Img/p4.webp" alt="Vista trasera"></div>
 *   </div>
 *   <button type="button" class="gallery-prev" aria-label="Imagen anterior">❮</button>
 *   <button type="button" class="gallery-next" aria-label="Imagen siguiente">❯</button>
 *   <div class="gallery-thumbs"></div>
 * </div>
 *
 * @example
 * // @title Galería con efecto fade sin bucle y autoplay pausable
 * // @desc Muestra 3 diapositivas fotográficas con transición suave por opacidad y controles táctiles.
 * <div class="image-gallery gallery-fade" data-autoplay="3500">
 *   <div class="gallery-main">
 *     <div class="gallery-item active"><img src="/App/Rsc/Img/espacio-1.webp" alt="Recepción"></div>
 *     <div class="gallery-item"><img src="/App/Rsc/Img/espacio-2.webp" alt="Sala de juntas"></div>
 *     <div class="gallery-item"><img src="/App/Rsc/Img/espacio-3.webp" alt="Terraza"></div>
 *   </div>
 *   <button type="button" class="gallery-prev" aria-label="Anterior">❮</button>
 *   <button type="button" class="gallery-next" aria-label="Siguiente">❯</button>
 *   <div class="gallery-thumbs"></div>
 * </div>
 *
 * @example
 * // @title Registro en jsConfig.json y reinicialización tras AJAX
 * // @desc Activa `imageGallery` en carga diferida y expone `refresh()` / `destroy()` sobre el DOM dinámico.
 * // En jsConfig.json -> functions.defer:
 * // "imageGallery": []
 *
 * import { imageGallery } from './Components/imageGallery.js';
 * const galleryCtrl = imageGallery();
 * document.addEventListener('remoteContentUpdated', () => galleryCtrl.refresh());
 *
 * @css .image-gallery - Contenedor raíz de la galería (modo deslizante finito por defecto)
 * @css .gallery-slide-continuous - Modificador que activa el bucle infinito clonando los extremos
 * @css .gallery-fade - Modificador que sustituye el desplazamiento lateral por desvanecimiento
 * @css .gallery-main - Área principal de visualización que aloja los ítems y controles
 * @css .gallery-inner - Track interno generado automáticamente en modos deslizantes
 * @css .gallery-item - Contenedor individual de cada imagen de la galería
 * @css .gallery-clone - Clase aplicada a los clones generados automáticamente en modo continuo
 * @css .active - Señala tanto el slide activo como la miniatura seleccionada
 * @css .gallery-prev - Botón de retroceso de imagen
 * @css .gallery-next - Botón de avance de imagen
 * @css .gallery-thumbs - Contenedor donde se inyecta dinámicamente la barra de miniaturas
 * @css .gallery-thumb - Cada miniatura interactiva con soporte `role="button"` y foco de teclado
 * @css .is-fallback - Marcador aplicado a miniaturas que muestran un SVG de respaldo ante error de carga
 * @css .is-gsap-animated - Marca temporal mientras GSAP ejecuta una animación de transición
 * @css .is-dragging - Estado activo mientras el usuario arrastra con puntero o dedo
 * @css .is-instant - Omite la transición animada al reubicar el carrusel continuo o en el montaje inicial
 *
 * @attribute data-autoplay - Intervalo en milisegundos (> 0) para avanzar imágenes automáticamente (opcional)
 * @attribute data-thumb - URL alternativa para la miniatura colocada sobre `.gallery-item` (opcional)
 * @attribute data-gallery-initialized - Atributo interno `'true'` que evita reinicializaciones duplicadas
 * @attribute data-gallery-ready - Atributo interno `'true'` aplicado tras construir track y miniaturas (anti-FOUC)
 * @attribute data-index - Índice numérico asignado a cada `.gallery-thumb` autogenerada
 *
 * @method refresh() - Inicializa galerías `.image-gallery` incorporadas tras renderizado dinámico
 * @method destroy() - Limpia timers de autoplay, observadores, eventos globales y clones temporales
 *
 * @event contentUpdated - Escuchado en `document` para detectar nuevas galerías en cambios dinámicos
 * @event remoteContentUpdated - Escuchado en `document` tras cargas remotas AJAX
 * @event previewUpdated - Escuchado en `document` al refrescar previsualizaciones
 *
 * @requires gsap - GreenSock Animation Platform (opcional; usa transiciones CSS si no está cargado)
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
