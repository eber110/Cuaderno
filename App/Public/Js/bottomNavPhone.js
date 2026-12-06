/**
 * @module bottomNavPhone
 * @function bottomNavPhone
 * @description Controla la barra de navegación inferior para dispositivos móviles (`#bottom-nav-phone`) en el dashboard:
 *              gestiona el menú raíz de 3 grupos (`Diseño`, `Contenido`, `Estadísticas`), abre pistas de submenús con scroll
 *              horizontal y botón de retorno (`[data-bottom-back]`), sincroniza `.remote-btn` entre escritorio y móvil,
 *              anima las transiciones con GSAP si está disponible y persiste la pestaña activa durante 1 hora mediante `menuMemory`.
 *
 * @note Trabaja automáticamente en conjunto con `menuMemory` y `remoteContent`: al recargar antes de 1 hora restaura
 *       el submenú y botón activo; tras expirar el TTL vuelve a `#bottom-nav-root` con Diseño seleccionado.
 *
 * @example
 * // @title Barra móvil por niveles (#bottom-nav-phone) con submenú de Diseño
 * // @desc Estructura esperada para alternar entre menú raíz y submenús horizontales con retorno Home.
 * <nav id="bottom-nav-phone">
 *   <div id="bottom-nav-root" class="bottom-nav-track">
 *     <button type="button" data-bottom-target="bottom-nav-design" data-root-group="design">Diseño</button>
 *     <button type="button" data-bottom-target="bottom-nav-content" data-root-group="content">Contenido</button>
 *     <button type="button" class="remote-btn" data-root-group="stats" data-remote="statistics-remote">Estadísticas</button>
 *   </div>
 *   <div id="bottom-nav-design" class="bottom-nav-track hidden">
 *     <button type="button" data-bottom-back aria-label="Volver">🏠</button>
 *     <button type="button" class="remote-btn" data-remote="header-remote">Cabecera</button>
 *     <button type="button" class="remote-btn" data-remote="color-remote">Colores</button>
 *   </div>
 * </nav>
 *
 * @example
 * // @title Inicialización desde jsConfig.json
 * // @desc Se ejecuta automáticamente al cargar la página si existe `#bottom-nav-phone` en el DOM.
 * import { bottomNavPhone } from './bottomNavPhone.js';
 * bottomNavPhone();
 *
 * @css #bottom-nav-phone - Contenedor principal de la navegación móvil inferior
 * @css #bottom-nav-root - Pista de nivel raíz que agrupa Diseño, Contenido y Estadísticas
 * @css .bottom-nav-track - Cada nivel o submenú intercambiable (controlado con `.hidden`)
 * @css .remote-btn - Botones vinculados a paneles remotos sincronizados bidireccionalmente con la vista escritorio
 * @css .active - Clase asignada al grupo raíz o botón remoto seleccionado
 * @css .hidden - Clase usada para ocultar las pistas `.bottom-nav-track` inactivas
 *
 * @attribute data-bottom-target - ID de la pista submenú (`.bottom-nav-track`) a mostrar al hacer clic
 * @attribute data-bottom-back - Marca el botón de regreso (*House*) hacia `#bottom-nav-root`
 * @attribute data-remote - ID del panel remoto asociado al botón (coordinado con `remoteContent`)
 * @attribute data-root-group - Agrupador raíz (`design|content|stats`) para resaltar el botón padre activo (opcional)
 *
 * @requires menuMemory - Persiste durante 1 hora el `data-remote` activo en `localStorage`
 * @requires remoteContent - Renderiza los paneles remotos correspondientes en `.remote-container`
 *
 * @returns {void}
 */

function readActiveMemory() {
  if (typeof window !== "undefined" && window.__menuMemory?.get) return window.__menuMemory.get();
  if (typeof getMenuMemory === "function") return getMenuMemory();
  return null;
}

function saveActiveMemory(remoteId) {
  if (typeof window !== "undefined" && window.__menuMemory?.set) {
    window.__menuMemory.set(remoteId);
    return;
  }
  if (typeof setMenuMemory === "function") {
    setMenuMemory(remoteId);
  }
}

export function bottomNavPhone() {
  const container = document.getElementById("bottom-nav-phone");
  if (!container) return;

  const rootTrack = document.getElementById("bottom-nav-root");
  const allTracks = container.querySelectorAll(".bottom-nav-track");
  const hasGsap = typeof gsap !== "undefined";

  /**
   * Actualiza el resaltado activo en los 3 botones del menú raíz
   * según el panel remoto actualmente activo.
   * 
   * @param {string} remoteId ID del panel remoto activo.
   */
  function updateRootActiveState(remoteId) {
    if (!rootTrack) return;

    const designBtn = rootTrack.querySelector('[data-root-group="design"]');
    const contentBtn = rootTrack.querySelector('[data-root-group="content"]');
    const statsBtn = rootTrack.querySelector('[data-root-group="stats"]') || rootTrack.querySelector('[data-remote="statistics-remote"]');

    // Limpiar clases active
    if (designBtn) designBtn.classList.remove("active");
    if (contentBtn) contentBtn.classList.remove("active");
    if (statsBtn) statsBtn.classList.remove("active");

    const designRemotes = [
      "header-remote",
      "background-remote",
      "button-remote",
      "color-remote",
      "font-remote",
      "hide-profile-remote"
    ];
    const contentRemotes = [
      "Content-button",
      "Content-rrss"
    ];
    const statsRemotes = [
      "stats-general-remote",
      "stats-links-remote",
      "statistics-remote"
    ];

    if (designRemotes.includes(remoteId)) {
      if (designBtn) designBtn.classList.add("active");
    } else if (contentRemotes.includes(remoteId)) {
      if (contentBtn) contentBtn.classList.add("active");
    } else if (statsRemotes.includes(remoteId)) {
      if (statsBtn) statsBtn.classList.add("active");
    } else {
      // Fallback a Diseño
      if (designBtn) designBtn.classList.add("active");
    }
  }

  /**
   * Muestra un track específico y oculta los demás.
   * 
   * @param {string} trackId ID del elemento contenedor a mostrar.
   * @param {boolean} [animate=true] Si debe aplicar transición suave.
   */
  function showTrack(trackId, animate = true) {
    const targetTrack = document.getElementById(trackId);
    if (!targetTrack) return;

    let currentTrack = null;
    allTracks.forEach((track) => {
      if (!track.classList.contains("hidden")) {
        currentTrack = track;
      }
    });

    if (currentTrack === targetTrack) return;

    const doSwitch = () => {
      allTracks.forEach((track) => {
        if (track !== targetTrack) {
          track.classList.add("hidden");
        }
      });
      targetTrack.classList.remove("hidden");

      // Auto-centrar botón activo si el submenú tiene scroll horizontal
      const activeBtn = targetTrack.querySelector(".remote-btn.active");
      if (activeBtn) {
        setTimeout(() => {
          activeBtn.scrollIntoView({ behavior: "smooth", inline: "center", block: "nearest" });
        }, 60);
      } else {
        targetTrack.scrollLeft = 0;
      }
    };

    if (hasGsap && animate && currentTrack) {
      gsap.to(currentTrack, {
        opacity: 0,
        duration: 0.15,
        ease: "power1.inOut",
        onComplete: () => {
          gsap.set(currentTrack, { clearProps: "opacity" });
          doSwitch();
          gsap.fromTo(
            targetTrack,
            { opacity: 0 },
            { opacity: 1, duration: 0.18, ease: "power1.out" }
          );
        }
      });
    } else {
      doSwitch();
    }
  }

  /**
   * Vuelve a la vista raíz (Diseño, Contenido, Estadísticas).
   */
  function showRoot() {
    showTrack("bottom-nav-root");

    // Identificar qué panel remoto está activo en el DOM para marcar el botón raíz
    const activeRemoteContent = document.querySelector(".remote-container .remote-content.active");
    const activeId = activeRemoteContent ? activeRemoteContent.id : "header-remote";
    updateRootActiveState(activeId);
  }

  /**
   * Encuentra qué submenú contiene un remoteId específico.
   * 
   * @param {string} remoteId ID del panel remoto.
   * @returns {HTMLElement|null} El elemento track del submenú o null.
   */
  function findSubmenuByRemote(remoteId) {
    if (!remoteId) return null;
    const btn = container.querySelector(`.remote-btn[data-remote="${remoteId}"]`);
    if (!btn) return null;
    return btn.closest(".bottom-nav-track");
  }

  /**
   * Sincroniza la vista y el botón activo según el panel remoto actualmente activo.
   * 
   * @param {string} remoteId ID del panel remoto.
   * @param {boolean} [animate=false] Si debe animar el cambio.
   */
  function syncActiveRemote(remoteId, animate = false) {
    if (!remoteId) return;

    // Actualizar clase active en todos los botones de la barra inferior
    container.querySelectorAll(".remote-btn").forEach((btn) => {
      if (btn.dataset.remote === remoteId) {
        btn.classList.add("active");
      } else {
        btn.classList.remove("active");
      }
    });

    const parentTrack = findSubmenuByRemote(remoteId);
    if (parentTrack) {
      showTrack(parentTrack.id, animate);
    } else {
      updateRootActiveState(remoteId);
    }
  }

  // 1. Delegación de clicks dentro del contenedor del menú inferior
  container.addEventListener("click", (e) => {
    // A. Click en botón House (Volver al menú raíz)
    const backBtn = e.target.closest("[data-bottom-back]");
    if (backBtn) {
      e.preventDefault();
      showRoot();
      return;
    }

    // B. Click en botón de apertura de submenú (Diseño / Contenido)
    const targetTrigger = e.target.closest("[data-bottom-target]");
    if (targetTrigger) {
      e.preventDefault();
      const targetSubmenuId = targetTrigger.dataset.bottomTarget;
      const targetSubmenu = document.getElementById(targetSubmenuId);
      if (targetSubmenu) {
        showTrack(targetSubmenuId, true);

        // Si no hay un botón activo en el submenú, seleccionar el primero
        const currentActive = targetSubmenu.querySelector(".remote-btn.active");
        if (!currentActive) {
          const firstRemote = targetSubmenu.querySelector(".remote-btn");
          if (firstRemote) {
            firstRemote.click();
          }
        } else if (currentActive.dataset.remote) {
          saveActiveMemory(currentActive.dataset.remote);
        }
      }
      return;
    }

    // C. Click en botón remoto (.remote-btn)
    const remoteBtn = e.target.closest(".remote-btn");
    if (remoteBtn) {
      const remoteId = remoteBtn.dataset.remote;
      if (remoteId) {
        // Asegurar resaltado activo en la barra inferior
        container.querySelectorAll(".remote-btn").forEach((b) => b.classList.remove("active"));
        remoteBtn.classList.add("active");

        // Guardar en la memoria unificada con 1 hora de TTL
        saveActiveMemory(remoteId);

        // Si está en un track con scroll, centrarlo suavemente
        const parentTrack = remoteBtn.closest(".bottom-nav-track");
        if (parentTrack && parentTrack !== rootTrack) {
          setTimeout(() => {
            remoteBtn.scrollIntoView({ behavior: "smooth", inline: "center", block: "nearest" });
          }, 50);
        } else {
          updateRootActiveState(remoteId);
        }
      }
    }
  });

  // 2. Escuchar clicks globales en cualquier .remote-btn para sincronizar la barra inferior
  document.addEventListener("click", (e) => {
    const externalRemoteBtn = e.target.closest(".remote-btn");
    if (!externalRemoteBtn) return;
    if (container.contains(externalRemoteBtn)) return; // ya gestionado

    const remoteId = externalRemoteBtn.dataset.remote;
    if (remoteId) {
      syncActiveRemote(remoteId, false);
    }
  });

  // 3. Inicialización: validar memoria de 1 hora
  function initDefaultActive() {
    // A. Consultar memoria con expiración de 1 hora
    const savedRemoteId = readActiveMemory();

    if (savedRemoteId) {
      // Memoria vigente (< 1 hora): restaurar el menú y panel en el que estaba
      syncActiveRemote(savedRemoteId, false);
    } else {
      // Memoria expirada (> 1 hora) o primera visita:
      // Volver a la pantalla principal por defecto (Diseño)
      showRoot();
      updateRootActiveState("header-remote");
    }
  }

  // Inicializar en el próximo tick del navegador para asegurar que el DOM esté listo
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initDefaultActive);
  } else {
    setTimeout(initDefaultActive, 20);
  }
}
