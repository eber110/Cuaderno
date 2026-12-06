/**
 * @module productInfiniteCarousel
 * @function productInfiniteCarousel
 * @description Controlador de carrusel vertical infinito de tarjetas de producto animado con GSAP.
 *              Mide dinámicamente la distancia entre el primer y segundo bloque `.product-carousel-set` para
 *              ejecutar un bucle continuo de abajo hacia arriba (`35 px/s`), desacelera suavemente al pasar
 *              el cursor (`timeScale: 0.15`) escalando cada tarjeta (`.product-carousel-item`), pausa el tween
 *              cuando la pestaña se oculta y recalcula medidas al cargarse imágenes o cambiar el tamaño de pantalla.
 *
 * @note Requiere dos copias consecutivas de `.product-carousel-set` dentro de `.product-carousel-track` para que
 *       el reinicio de coordenadas sea invisible; espera automáticamente hasta que `window.gsap` esté cargado.
 *
 * @example
 * // @title Carrusel vertical continuo con dos sets clonados
 * // @desc Estructura mínima con dos .product-carousel-set idénticos para bucle vertical sin saltos.
 * <div class="product-vertical-carousel">
 *   <div class="product-carousel-track">
 *     <div class="product-carousel-set">
 *       <div class="product-carousel-item"><img src="/App/Rsc/Img/p1.webp" alt="Producto 1"></div>
 *       <div class="product-carousel-item"><img src="/App/Rsc/Img/p2.webp" alt="Producto 2"></div>
 *     </div>
 *     <div class="product-carousel-set" aria-hidden="true">
 *       <div class="product-carousel-item"><img src="/App/Rsc/Img/p1.webp" alt="Producto 1"></div>
 *       <div class="product-carousel-item"><img src="/App/Rsc/Img/p2.webp" alt="Producto 2"></div>
 *     </div>
 *   </div>
 * </div>
 *
 * @example
 * // @title Activación automática al cargar la landing o perfil
 * // @desc Protegido con `__pic_initialized` en `.product-vertical-carousel` para evitar dobles tweens.
 * import { productInfiniteCarousel } from './productInfiniteCarousel.js';
 * productInfiniteCarousel();
 *
 * @css .product-vertical-carousel - Contenedor raíz observable del carrusel vertical infinito
 * @css .product-carousel-track - Pista animada verticalmente mediante `gsap.fromTo(..., { y })`
 * @css .product-carousel-set - Cada grupo repetido de tarjetas usado para calcular la distancia exacta de loop
 * @css .product-carousel-item - Tarjeta individual que escala a `1.07` al hacer hover
 *
 * @event visibilitychange - Escuchado en `document` para pausar y reanudar el tween de GSAP según visibilidad
 *
 * @requires gsap - Librería GSAP (`App/Config/loadLibraryJsConfiguration.php`) usada para animar track, escala y `timeScale`
 *
 * @returns {void}
 */
export function productInfiniteCarousel() {
  const container = document.querySelector(".product-vertical-carousel");
  if (!container) return;

  // Evitar doble inicialización
  if (container.__pic_initialized) return;
  container.__pic_initialized = true;

  const track = container.querySelector(".product-carousel-track");
  if (!track) return;

  const sets = track.querySelectorAll(".product-carousel-set");
  if (sets.length === 0) return;

  let carouselTween = null;
  let singleSetHeight = 0;

  const init = () => {
    if (typeof gsap === "undefined") {
      setTimeout(init, 50);
      return;
    }

  /**
   * Calcula la distancia exacta entre el primer set y el segundo para el reinicio continuo.
   */
  const calculateDistance = () => {
    if (sets.length < 2) return 0;

    // Medición precisa en el sistema de coordenadas del track
    const offsetDiff = sets[1].offsetTop - sets[0].offsetTop;
    if (offsetDiff > 0) return offsetDiff;

    // Fallback con bounding client rect y gap computado
    const setRect = sets[0].getBoundingClientRect();
    const style = window.getComputedStyle(track);
    const gap = parseFloat(style.gap) || parseFloat(style.rowGap) || 0;

    return setRect.height + gap;
  };

  /**
   * Inicializa o reinicia la animación continua de GSAP.
   */
  const startLoop = () => {
    singleSetHeight = calculateDistance();
    if (singleSetHeight <= 0) return;

    const currentProgress = carouselTween ? carouselTween.progress() : 0;
    const currentTimeScale = carouselTween ? carouselTween.timeScale() : 1;

    if (carouselTween) {
      carouselTween.kill();
    }

    // Velocidad constante en píxeles por segundo (aprox 35px/s para lectura suave)
    const pixelsPerSecond = 35;
    const duration = Math.max(12, singleSetHeight / pixelsPerSecond);

    carouselTween = gsap.fromTo(track, 
      { y: 0 },
      {
        y: -singleSetHeight,
        duration: duration,
        ease: "none",
        repeat: -1
      }
    );

    // Restaurar progreso y timeScale si venía de un redimensionamiento
    if (currentProgress > 0) {
      carouselTween.progress(currentProgress);
    }
    if (currentTimeScale !== 1) {
      carouselTween.timeScale(currentTimeScale);
    }
  };

  // Interacción suave con las tarjetas
  const cards = track.querySelectorAll(".product-carousel-item");

  cards.forEach((card) => {
    // Escalar al pasar el ratón
    card.addEventListener("mouseenter", () => {
      gsap.to(card, {
        scale: 1.07,
        zIndex: 25,
        duration: 0.35,
        ease: "power2.out",
        overwrite: "auto"
      });

      // Ralentizar suavemente el carrusel para inspección cómoda
      if (carouselTween) {
        gsap.to(carouselTween, {
          timeScale: 0.15,
          duration: 0.4,
          overwrite: "auto"
        });
      }
    });

    // Volver a tamaño normal al retirar el ratón
    card.addEventListener("mouseleave", () => {
      gsap.to(card, {
        scale: 1,
        zIndex: 1,
        duration: 0.35,
        ease: "power2.out",
        overwrite: "auto"
      });

      // Reanudar la velocidad habitual del carrusel
      if (carouselTween) {
        gsap.to(carouselTween, {
          timeScale: 1,
          duration: 0.4,
          overwrite: "auto"
        });
      }
    });
  });

  // Pausar si el usuario cambia de pestaña para optimizar recursos
  document.addEventListener("visibilitychange", () => {
    if (!carouselTween) return;
    if (document.hidden) {
      carouselTween.pause();
    } else {
      carouselTween.resume();
    }
  });

  // Asegurar recálculo tras carga completa de todas las imágenes
  const images = track.querySelectorAll("img");
  images.forEach((img) => {
    if (!img.complete) {
      img.addEventListener("load", () => {
        startLoop();
      }, { once: true });
    }
  });

  // Ajuste en cambio de tamaño de pantalla
  let resizeTimeout = null;
  const handleResize = () => {
    clearTimeout(resizeTimeout);
    resizeTimeout = setTimeout(() => {
      startLoop();
    }, 150);
  };

  if (window.ResizeObserver) {
    const ro = new ResizeObserver(handleResize);
    ro.observe(container);
  } else {
    window.addEventListener("resize", handleResize);
  }

    // Inicio inmediato
    requestAnimationFrame(() => {
      startLoop();
      setTimeout(startLoop, 300);
    });
  };

  init();
}
