/**
 * @module saveButtonController
 * @function saveButtonController
 * @description Controlador maestro de la barra de guardado (`#save-btn-container`, `#save-btn`, `#discard-btn`) y carga
 *              bajo demanda de estadísticas en el panel de usuario. Muestra u oculta las acciones según `data-savable="true"`
 *              en el `.remote-btn` activo, anima estados de cambios pendientes (`pulse-once`), procesando (`Guardando...`) y
 *              descartar, sincroniza el indicador `.sidebar-profile-status` y carga gráficos de estadísticas (`SvgChartAnimator`)
 *              al activar `#stats-general-remote`, `#stats-links-remote` o `#statistics-remote`.
 *
 * @note Funciona automáticamente en coordinación con `designDraftManager`, `menuMemory`, `remoteContent` y `svgChartAnimator`
 *       mediante `window.__saveButtonController` y eventos personalizados. Para controlar qué secciones muestran el botón
 *       Guardar basta añadir `data-savable="true"` o `"false"` en el `.remote-btn` del menú.
 *
 * @example
 * // @title Barra de acciones Guardar / Descartar y botones de menú con data-savable
 * // @desc Muestra los botones solo cuando el usuario entra a una sección editable (data-savable="true").
 * <button type="button" class="remote-btn" data-remote="header-remote" data-savable="true">Cabecera</button>
 * <button type="button" class="remote-btn" data-remote="statistics-remote" data-savable="false">Estadísticas</button>
 *
 * <div id="save-btn-container" class="hidden">
 *   <button id="discard-btn" type="button" class="disabled-save-btn">Descartar</button>
 *   <button id="save-btn" type="button" class="disabled-save-btn">Guardar</button>
 * </div>
 *
 * @example
 * // @title Control programático desde scripts del editor (window.__saveButtonController)
 * // @desc Habilita, deshabilita o fuerza el estado spinner desde cualquier módulo colaborador.
 * if (window.__saveButtonController) {
 *   window.__saveButtonController.enableSaveButton();
 *   // Tras completar guardado:
 *   window.__saveButtonController.disableSaveButton();
 * }
 *
 * @example
 * // @title Escucha del evento statsLoaded tras cargar estadísticas bajo demanda
 * // @desc Dispara acciones adicionales cuando los paneles de analíticas terminan de hidratarse.
 * document.addEventListener('statsLoaded', () => {
 *   console.log('Paneles de estadísticas listos y gráficos animados.');
 * });
 *
 * @css #save-btn-container - Contenedor principal de acciones alternado con `.hidden` según `data-savable`
 * @css #save-btn - Botón de publicación; alterna `.disabled-save-btn`, `.pulse-once` y `.save-btn-saving`
 * @css #discard-btn - Botón para revertir los cambios del borrador a la versión oficial
 * @css .remote-btn - Botón de menú lateral/inferior consultado para decidir visibilidad vía `data-savable`
 * @css .sidebar-profile-status - Zona de estado del perfil en el sidebar actualizada tras guardar/descartar
 *
 * @attribute data-savable - En `.remote-btn`: `'true'` muestra la barra de guardado; `'false'` la oculta
 * @attribute data-remote - Identificador del panel remoto activo (`stats-general-remote`, `stats-links-remote`, `statistics-remote`, etc.)
 *
 * @method window.__saveButtonController.enableSaveButton() - Habilita Guardar y Descartar tras detectar cambios pendientes
 * @method window.__saveButtonController.disableSaveButton() - Deshabilita Guardar y oculta Descartar cuando no hay cambios
 * @method window.__saveButtonController.setSavingState() - Activa el estado visual `"Guardando..."` con spinner animado
 * @method window.__saveButtonController.updateSaveButtonVisibility(remoteBtn) - Actualiza visibilidad de `#save-btn-container` según `remoteBtn`
 *
 * @event remoteContentUpdated - Emitido al recargar paneles tras guardar/descartar; rehidrata componentes UI
 * @event statsLoaded - Emitido cuando los paneles de estadísticas reciben su HTML y preparan las gráficas SVG
 * @event designDraftStateChanged - Escuchado en `document` para habilitar/deshabilitar Guardar automáticamente
 * @event draftSaving - Escuchado en `document` para activar el spinner `Guardando...`
 * @event draftSaved - Escuchado en `document` tras confirmarse el guardado remoto
 * @event designDraftDiscarded - Escuchado en `document` al revertirse el borrador
 *
 * @requires designDraftManager - Gestiona el almacenamiento y envío real del borrador al hacer clic en Guardar/Descartar
 * @requires menuMemory - Consulta el `data-remote` activo para mostrar u ocultar la barra al iniciar la página
 *
 * @returns {void}
 */
export function saveButtonController() {
  const saveContainer = document.getElementById("save-btn-container");
  const saveBtn = document.getElementById("save-btn");
  const discardBtn = document.getElementById("discard-btn");
  if (!saveContainer || !saveBtn) return;

  const initialDiscardContent = discardBtn ? discardBtn.innerHTML : "Descartar";

  /**
   * Restaura el contenido visual del botón Descartar respetando su diseño responsive (texto en PC, icono en móvil)
   */
  function resetDiscardBtnContent() {
    if (discardBtn) {
      discardBtn.innerHTML = initialDiscardContent;
    }
  }

  /**
   * Actualiza la visibilidad del contenedor de acciones según el botón remoto activo del menú
   */
  function updateSaveButtonVisibility(remoteBtn) {
    if (!remoteBtn) return;

    const isSavable = remoteBtn.dataset.savable === "true";

    if (isSavable) {
      const wasHidden = saveContainer.classList.contains("hidden");
      saveContainer.classList.remove("hidden");

      // Si pasa de oculto a visible y está habilitado, aplicar animación de pulso de entrada
      if (wasHidden && !saveBtn.classList.contains("disabled-save-btn")) {
        triggerPulseAnimation();
      }
    } else {
      saveContainer.classList.add("hidden");
    }
  }

  /**
   * Obtiene el botón remoto activo actual soportando estado guardado en localStorage y clases de estado activo
   */
  function getActiveRemoteBtn() {
    // 1. Priorizar búsqueda según estado guardado en memoria con TTL de 1 hora
    const activeRemoteId = (typeof window !== "undefined" && window.__menuMemory?.get)
      ? window.__menuMemory.get()
      : (typeof getMenuMemory === "function" ? getMenuMemory() : null);

    if (activeRemoteId) {
      const targetBtn = document.querySelector(`.remote-btn[data-remote="${activeRemoteId}"]`);
      if (targetBtn) return targetBtn;
    }

    // 2. Fallback al panel de contenido remoto activo en el DOM
    const activeContent = document.querySelector(".remote-container .remote-content.active");
    if (activeContent && activeContent.id) {
      const matchBtn = document.querySelector(`.remote-btn[data-remote="${activeContent.id}"]`);
      if (matchBtn) return matchBtn;
    }

    // 3. Fallback a clases activas en el DOM
    return document.querySelector(".remote-btn.back-item-active, .remote-btn.active, .remote-btn[class*='active']");
  }

  /**
   * Ejecuta la animación de pulso de entrada una sola vez (one-shot)
   */
  function triggerPulseAnimation() {
    saveBtn.classList.remove("pulse-once");
    void saveBtn.offsetWidth;
    saveBtn.classList.add("pulse-once");
  }

  /**
   * Muestra el estado activo de "Guardando..." con animación de spinner
   */
  function setSavingState() {
    saveContainer.dataset.hasCustom = "true";
    const activeBtn = getActiveRemoteBtn();
    if (activeBtn && activeBtn.dataset.savable === "true") {
      saveContainer.classList.remove("hidden");
    }

    saveBtn.classList.remove("disabled-save-btn", "texto", "pulse-once", "back-card-graphic");
    saveBtn.classList.add("pointer", "back-card-graphic-red", "shadow-card-graphic", "hover-scale-soft", "textw", "bold500", "border-none", "save-btn-saving");
    saveBtn.removeAttribute("tabindex");
    saveBtn.removeAttribute("aria-disabled");
    saveBtn.innerHTML = '<span class="save-btn-spinner"></span><span class="save-btn-text">Guardando...</span>';

    if (discardBtn) {
      discardBtn.classList.remove("hidden", "disabled-save-btn");
      discardBtn.classList.add("pointer", "bold500", "texto", "back-card-graphic", "shadow-card-graphic", "hover-scale-soft", "border-none");
      discardBtn.removeAttribute("tabindex");
      discardBtn.removeAttribute("aria-disabled");
      resetDiscardBtnContent();
    }
  }

  /**
   * Habilita el botón Guardar y muestra el botón Descartar cuando hay cambios pendientes
   */
  function enableSaveButton() {
    saveContainer.dataset.hasCustom = "true";

    const activeBtn = getActiveRemoteBtn();
    if (!activeBtn || activeBtn.dataset.savable !== "false") {
      saveContainer.classList.remove("hidden");
    }

    const wasSaving = saveBtn.classList.contains("save-btn-saving");
    const wasDisabled = saveBtn.classList.contains("disabled-save-btn");

    saveBtn.classList.remove("disabled-save-btn", "texto", "save-btn-saving", "back-card-graphic");
    saveBtn.classList.add("pointer", "back-card-graphic-red", "shadow-card-graphic", "hover-scale-soft", "textw", "bold500", "border-none");
    saveBtn.removeAttribute("tabindex");
    saveBtn.removeAttribute("aria-disabled");
    saveBtn.innerHTML = "Guardar";

    if (!saveContainer.classList.contains("hidden") && (wasSaving || wasDisabled)) {
      triggerPulseAnimation();
    }

    if (discardBtn) {
      discardBtn.classList.remove("hidden", "disabled-save-btn");
      discardBtn.classList.add("pointer", "bold500", "texto", "back-card-graphic", "shadow-card-graphic", "hover-scale-soft", "border-none");
      discardBtn.removeAttribute("tabindex");
      discardBtn.removeAttribute("aria-disabled");
      resetDiscardBtnContent();
    }
  }

  /**
   * Deshabilita el botón Guardar y oculta el botón Descartar cuando no hay cambios pendientes
   */
  function disableSaveButton() {
    saveContainer.dataset.hasCustom = "false";

    saveBtn.classList.remove("pointer", "back-card-graphic-red", "textw", "bold500", "pulse-once", "save-btn-saving", "hover-scale-soft");
    saveBtn.classList.add("back-card-graphic", "shadow-card-graphic", "disabled-save-btn", "texto", "border-none");
    saveBtn.setAttribute("tabindex", "-1");
    saveBtn.setAttribute("aria-disabled", "true");
    saveBtn.innerHTML = "Guardar";

    if (discardBtn) {
      discardBtn.classList.remove("pointer", "bold500", "disabled-save-btn", "hover-scale-soft");
      discardBtn.classList.add("hidden", "back-card-graphic", "shadow-card-graphic", "border-none", "texto");
      discardBtn.setAttribute("tabindex", "-1");
      discardBtn.setAttribute("aria-disabled", "true");
      resetDiscardBtnContent();
    }
  }

  /**
   * Actualiza el HTML de la vista previa (.user-profile-preview) sin recargar la página
   */
  function updatePreviewHtml(html) {
    if (!html) return;
    const previewContainers = document.querySelectorAll(".user-profile-preview");
    previewContainers.forEach((container) => {
      const temp = document.createElement("div");
      temp.innerHTML = html.trim();
      const targetPreview = temp.querySelector(".user-profile-preview") || temp.firstElementChild;
      if (!targetPreview) return;

      // Preservar la posición de scroll interna antes del reemplazo en el DOM
      const currentScrollEl = container.querySelector('.overflow-y-scroll') || container;
      const savedScrollTop = currentScrollEl ? currentScrollEl.scrollTop : 0;

      const currentVideo = container.querySelector("video.back-video-bg");
      const newVideo = targetPreview.querySelector("video.back-video-bg");

      const currentSrc = currentVideo?.querySelector("source")?.getAttribute("src") || currentVideo?.getAttribute("src");
      const newSrc = newVideo?.querySelector("source")?.getAttribute("src") || newVideo?.getAttribute("src");

      // Si el video de fondo es idéntico, conservar el elemento <video> existente para evitar re-descargar los megabytes
      if (currentVideo && newVideo && currentSrc && newSrc && currentSrc === newSrc) {
        newVideo.replaceWith(currentVideo);
      }

      if (container.parentNode) {
        container.parentNode.replaceChild(targetPreview, container);
      } else {
        container.innerHTML = html;
      }

      // Restaurar inmediatamente el scroll de forma instantánea sin animación
      const newScrollEl = targetPreview.querySelector('.overflow-y-scroll') || targetPreview;
      if (newScrollEl && savedScrollTop > 0) {
        newScrollEl.style.setProperty('scroll-behavior', 'auto', 'important');
        newScrollEl.scrollTop = savedScrollTop;
        try {
          sessionStorage.setItem(`cuaderno_scroll_user-preview_${window.location.pathname}`, String(savedScrollTop));
        } catch (e) {}
      }
    });
  }

  /**
   * Restaura los formularios del contenedor remoto con el HTML actualizado
   */
  function restoreFormHtml(formHtml) {
    if (!formHtml) return;
    const remoteContainer = document.querySelector(".remote-container");
    if (!remoteContainer) return;

    const temp = document.createElement("div");
    temp.innerHTML = formHtml.trim();
    const newContainer = temp.querySelector(".remote-container") || temp.firstElementChild;
    if (!newContainer) return;

    // Preservar cuál sección remota estaba activa y su scroll antes de reemplazar
    const activeContent = remoteContainer.querySelector(".remote-content.active");
    const activeId = activeContent ? activeContent.id : null;
    const savedFormScrollTop = activeContent ? activeContent.scrollTop : 0;

    // Capturar bloques de contenido abiertos para no colapsarlos
    const openBlockIds = new Set();
    const storedActiveId = sessionStorage.getItem("active_content_block_id");
    if (storedActiveId) openBlockIds.add(storedActiveId);
    remoteContainer.querySelectorAll(".sortable-item.content-block.is-open").forEach((el) => {
      if (el.id) openBlockIds.add(el.id);
    });

    remoteContainer.innerHTML = newContainer.innerHTML;

    if (activeId) {
      const contents = remoteContainer.querySelectorAll(".remote-content");
      contents.forEach((c) => {
        if (c.id === activeId) {
          c.classList.remove("hidden");
          c.classList.add("active");
          if (savedFormScrollTop > 0) {
            c.style.setProperty('scroll-behavior', 'auto', 'important');
            c.scrollTop = savedFormScrollTop;
          }
        } else {
          c.classList.remove("active");
          c.classList.add("hidden");
        }
      });
    }

    // Restaurar bloques de contenido que estaban expandidos
    openBlockIds.forEach((id) => {
      const item = remoteContainer.querySelector("#" + CSS.escape(id));
      if (item) {
        item.classList.remove("is-collapsed");
        item.classList.add("is-open");
        const body = item.querySelector(".content-item-body");
        if (body) {
          body.style.display = "flex";
          body.style.height = "auto";
          body.style.opacity = "1";
          body.style.overflow = "visible";
        }
      }
    });

    // Inicializar inmediatamente switches y selectores de color en el HTML restaurado
    if (window.__formComponents) {
      window.__formComponents.initCheckboxSwitches?.();
      window.__formComponents.styleColorPickers?.();
      window.__formComponents.initCustomRangeSliders?.();
    }

    document.dispatchEvent(new CustomEvent("remoteContentUpdated", { detail: { formHtml } }));
  }

  // Escuchar clic en los botones remotos del sidebar
  document.addEventListener("click", (e) => {
    const remoteBtn = e.target.closest(".remote-btn");
    if (remoteBtn) {
      updateSaveButtonVisibility(remoteBtn);
    }
  });

  // Al detectar cualquier interacción de edición o color, habilitar el botón de guardar
  document.addEventListener("input", (e) => {
    if (e.target.closest(".remote-container, .custom-color-picker-popover") || e.target.classList.contains("color-picker") || e.target.type === "color") {
      enableSaveButton();
    }
  });

  document.addEventListener("change", (e) => {
    if (e.target.closest(".remote-container, .custom-color-picker-popover") || e.target.classList.contains("color-picker") || e.target.type === "color") {
      enableSaveButton();
    }
  });

  // Notificación de designDraftManager cuando cambia el estado del borrador local
  document.addEventListener("designDraftStateChanged", (e) => {
    if (isPublishing) return;
    if (e.detail && e.detail.hasDraft) {
      enableSaveButton();
    } else {
      const hasCustomServer = saveContainer.dataset.hasCustom === "true";
      if (!hasCustomServer) {
        disableSaveButton();
      }
    }
  });

  // Notificación de descarte del diseño
  document.addEventListener("designDraftDiscarded", () => {
    if (isPublishing) return;
    saveContainer.dataset.hasCustom = "false";
    disableSaveButton();
  });

  // Compatibilidad con eventos personalizados
  document.addEventListener("draftSaving", () => {
    setSavingState();
  });

  document.addEventListener("draftSaved", (e) => {
    if (isPublishing) return;
    if (e.detail && typeof e.detail.hasCustom === "boolean") {
      saveContainer.dataset.hasCustom = e.detail.hasCustom ? "true" : "false";
      if (e.detail.hasCustom) {
        enableSaveButton();
      } else {
        disableSaveButton();
      }
    } else {
      enableSaveButton();
    }
  });

  document.addEventListener("draftError", () => {
    if (isPublishing) return;
    enableSaveButton();
  });

  document.addEventListener("previewUpdated", (e) => {
    if (isPublishing) return;

    if (e.detail && typeof e.detail.hasCustom === "boolean") {
      saveContainer.dataset.hasCustom = e.detail.hasCustom ? "true" : "false";
      if (e.detail.hasCustom) {
        enableSaveButton();
      } else {
        disableSaveButton();
      }
    }

    if (e.detail && e.detail.sidebarStatusHtml) {
      document.querySelectorAll(".sidebar-profile-status").forEach((el) => {
        el.innerHTML = e.detail.sidebarStatusHtml;
      });
    }
  });

  // Sincronización síncrona inmediata al arrancar el controlador
  const activeBtn = getActiveRemoteBtn();
  if (activeBtn) {
    updateSaveButtonVisibility(activeBtn);
  }

  const hasCustom = saveContainer.dataset.hasCustom === "true" || (window.__designDraftManager && window.__designDraftManager.hasDraft && window.__designDraftManager.hasDraft());
  if (hasCustom) {
    enableSaveButton();
  } else {
    disableSaveButton();
  }

  let isPublishing = false;

  // Interceptar clic en el botón Guardar para publicar cambios en lote con fetch
  saveBtn.addEventListener("click", async (e) => {
    e.preventDefault();

    if (isPublishing) return;

    const isSaveDisabled = saveBtn.classList.contains("disabled-save-btn");
    const hasLocalDraft = window.__designDraftManager && typeof window.__designDraftManager.hasDraft === "function" ? window.__designDraftManager.hasDraft() : false;
    const hasCustomServer = saveContainer.dataset.hasCustom === "true";

    // Si está completamente deshabilitado y no hay cambios, ignorar
    if (isSaveDisabled && !hasLocalDraft && !hasCustomServer) {
      return;
    }

    isPublishing = true;
    setSavingState();

    try {
      if (window.__designDraftManager && typeof window.__designDraftManager.saveDraft === "function") {
        await window.__designDraftManager.saveDraft();
      } else {
        const targetUrl = saveBtn.getAttribute("href") || saveBtn.dataset.href;
        if (targetUrl) {
          const csrfMeta = document.querySelector('meta[name="csrf-token"]');
          const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
          const response = await fetch(targetUrl, {
            method: "POST",
            headers: { 
              "X-Requested-With": "XMLHttpRequest",
              ...(csrfToken ? { "X-CSRF-TOKEN": csrfToken } : {})
            }
          });
          if (!response.ok) throw new Error("Error en servidor al guardar.");
          const data = await response.json();
          if (data && data.sidebarStatusHtml) {
            document.querySelectorAll(".sidebar-profile-status").forEach((el) => {
              el.innerHTML = data.sidebarStatusHtml;
            });
          }
        }
      }

      saveBtn.classList.remove("save-btn-saving");
      saveBtn.innerHTML = "¡Guardado!";

      setTimeout(() => {
        disableSaveButton();
      }, 600);
    } catch (err) {
      console.error("Error al publicar el diseño con fetch:", err);
      enableSaveButton();
    } finally {
      isPublishing = false;
    }
  });

  // Interceptar clic en el botón Descartar para revertir borrador con fetch
  if (discardBtn) {
    discardBtn.addEventListener("click", async (e) => {
      e.preventDefault();

      if (discardBtn.classList.contains("hidden") || discardBtn.getAttribute("aria-disabled") === "true") {
        return;
      }

      if (isPublishing) return;

      isPublishing = true;
      discardBtn.setAttribute("aria-disabled", "true");
      discardBtn.classList.add("disabled-save-btn");
      discardBtn.classList.remove("pointer");
      discardBtn.innerHTML = '<span class="save-btn-spinner save-btn-spinner-dark"></span><span class="save-btn-text no-phone">Descartando...</span>';

      try {
        if (window.__designDraftManager && typeof window.__designDraftManager.discardDraft === "function") {
          await window.__designDraftManager.discardDraft();
        } else {
          const targetUrl = discardBtn.getAttribute("href") || discardBtn.dataset.href;
          if (targetUrl) {
            const csrfMeta = document.querySelector('meta[name="csrf-token"]');
            const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
            const response = await fetch(targetUrl, {
              method: "POST",
              headers: { 
                "X-Requested-With": "XMLHttpRequest",
                ...(csrfToken ? { "X-CSRF-TOKEN": csrfToken } : {})
              }
            });
            if (!response.ok) throw new Error("Error al descartar.");
            const data = await response.json();
            if (data && data.html) updatePreviewHtml(data.html);
            if (data && data.formHtml) restoreFormHtml(data.formHtml);
          }
        }
        disableSaveButton();
      } catch (err) {
        console.error("Error al descartar el diseño con fetch:", err);
        resetDiscardBtnContent();
        discardBtn.removeAttribute("aria-disabled");
        discardBtn.classList.remove("disabled-save-btn");
        discardBtn.classList.add("pointer", "bold500", "texto", "back-card-graphic", "shadow-card-graphic", "hover-scale-soft", "border-none");
      } finally {
        isPublishing = false;
      }
    });
  }

  /**
   * Carga bajo demanda el panel de estadísticas si aún no ha sido cargado
   */
  async function loadStatisticsIfNeeded() {
    const generalRemote = document.getElementById("stats-general-remote");
    const linksRemote   = document.getElementById("stats-links-remote");
    const legacyRemote  = document.getElementById("statistics-remote");

    const isLoaded = (generalRemote && generalRemote.dataset.loaded === "true") ||
                     (legacyRemote && legacyRemote.dataset.loaded === "true");
    const isLoading = (generalRemote && generalRemote.dataset.loading === "true") ||
                      (linksRemote && linksRemote.dataset.loading === "true") ||
                      (legacyRemote && legacyRemote.dataset.loading === "true");

    if (isLoaded || isLoading) return;

    if (generalRemote) generalRemote.dataset.loading = "true";
    if (linksRemote) linksRemote.dataset.loading = "true";
    if (legacyRemote) legacyRemote.dataset.loading = "true";

    const pathParts = window.location.pathname.split("/").filter(Boolean);
    const user = pathParts[1] || "";

    try {
      const res = await fetch(`/panel/${user}/estadisticas`, {
        headers: {
          "X-Requested-With": "XMLHttpRequest",
          "Accept": "application/json"
        }
      });
      const data = await res.json();
      if (data.success) {
        // 1. Contenedor Estadísticas Generales
        const generalWrapper = document.getElementById("stats-general-remote-wrapper") || generalRemote;
        if (generalWrapper && (data.generalHtml || data.statsHtml)) {
          generalWrapper.innerHTML = data.generalHtml || data.statsHtml;
          if (generalRemote) generalRemote.dataset.loaded = "true";
        }

        // 2. Contenedor Estadísticas por Enlace
        const linksWrapper = document.getElementById("stats-links-remote-wrapper") || linksRemote;
        if (linksWrapper && data.linksHtml) {
          linksWrapper.innerHTML = data.linksHtml;
          if (linksRemote) linksRemote.dataset.loaded = "true";
        }

        // 3. Contenedor de compatibilidad
        if (legacyRemote) {
          const legWrapper = document.getElementById("statistics-remote-wrapper") || legacyRemote;
          if (legWrapper && (data.generalHtml || data.statsHtml)) {
            legWrapper.innerHTML = data.generalHtml || data.statsHtml;
            legacyRemote.dataset.loaded = "true";
          }
        }

        // Preparar animación SVG al volverse visible cada panel (respetando transiciones GSAP de remoteContent)
        [
          [generalRemote, generalWrapper],
          [linksRemote, linksWrapper],
          [legacyRemote, legacyRemote ? (document.getElementById("statistics-remote-wrapper") || legacyRemote) : null]
        ].forEach(([panelEl, wrapperEl]) => {
          if (wrapperEl) wrapperEl.dataset.chartsAnimated = "false";
          if (panelEl && wrapperEl) scheduleChartsAnimation(panelEl, wrapperEl);
        });

        document.dispatchEvent(new CustomEvent("statsLoaded", { detail: data }));
      }
    } catch (err) {
      console.error("Error al cargar estadísticas bajo demanda:", err);
    } finally {
      if (generalRemote) generalRemote.dataset.loading = "false";
      if (linksRemote) linksRemote.dataset.loading = "false";
      if (legacyRemote) legacyRemote.dataset.loading = "false";
    }
  }

  /**
   * Anima los gráficos SVG de un panel de estadísticas en cuanto deja de tener la clase .hidden.
   *
   * @param {HTMLElement|null} panel Contenedor .remote-content del panel.
   * @param {HTMLElement|null} wrapper Contenedor interno donde residen los gráficos.
   */
  function scheduleChartsAnimation(panel, wrapper) {
    if (!wrapper || !panel || panel.dataset.loaded !== "true" || wrapper.dataset.chartsAnimated === "true") {
      return;
    }

    const triggerNow = () => {
      if (wrapper.dataset.chartsAnimated === "true" || panel.classList.contains("hidden")) {
        return false;
      }
      wrapper.dataset.chartsAnimated = "true";
      window.SvgChartAnimator?.initAllSvgCharts?.(wrapper, true);
      return true;
    };

    if (triggerNow()) return;

    if (panel._chartsVisibilityObserver) {
      panel._chartsVisibilityObserver.disconnect();
      panel._chartsVisibilityObserver = null;
    }

    const observer = new MutationObserver(() => {
      if (triggerNow()) {
        observer.disconnect();
        if (panel._chartsVisibilityObserver === observer) {
          panel._chartsVisibilityObserver = null;
        }
      }
    });
    panel._chartsVisibilityObserver = observer;
    observer.observe(panel, { attributes: true, attributeFilter: ["class"] });
  }

  // Detectar clic en cualquier botón de estadísticas para carga bajo demanda
  document.addEventListener("click", (e) => {
    const btn = e.target.closest('.remote-btn[data-remote="stats-general-remote"], .remote-btn[data-remote="stats-links-remote"], .remote-btn[data-remote="statistics-remote"]');
    if (btn) {
      loadStatisticsIfNeeded();

      // Programar animación SVG al completarse la transición de visibilidad del panel
      const targetId = btn.dataset.remote;
      requestAnimationFrame(() => {
        const panel = targetId ? document.getElementById(targetId) : null;
        const wrapper = panel ? (document.getElementById(`${targetId}-wrapper`) || panel) : null;
        scheduleChartsAnimation(panel, wrapper);
      });
    }
  });

  // Si la pestaña activa al cargar es de estadísticas, solicitar los datos
  const currentActiveBtn = getActiveRemoteBtn();
  const statsRemoteIds = ["stats-general-remote", "stats-links-remote", "statistics-remote"];
  const hasVisibleStatsPanel = statsRemoteIds.some((id) => {
    const el = document.getElementById(id);
    return el && !el.classList.contains("hidden");
  });
  if ((currentActiveBtn && statsRemoteIds.includes(currentActiveBtn.dataset.remote)) || hasVisibleStatsPanel) {
    loadStatisticsIfNeeded();
  }

  // Exponer interfaz global para otros módulos (sortableContent, designDraftManager, etc.)
  window.__saveButtonController = {
    enableSaveButton,
    disableSaveButton,
    setSavingState,
    updateSaveButtonVisibility
  };
}
