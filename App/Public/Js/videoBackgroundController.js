/**
 * @module videoBackgroundController
 * @function videoBackgroundController
 * @description Controlador global por delegación de eventos para subir, recortar (`<= 20s`), previsualizar, eliminar
 *              y reproducir videos de fondo de perfil (`style_back = "video"`). Maneja el modal de recorte
 *              (`#video-trimmer-modal`), actualiza el thumbnail del panel (`#thumb-video-preview`), controla los videos
 *              en vivo dentro de `.user-profile-preview` (`video.back-video-bg`) y sobrevive recargas AJAX de `#background-remote`
 *              sin duplicar listeners gracias a `window.__videoBackgroundInitialized`.
 *
 * @note Este controlador opera mediante delegación en `document` sobre los IDs de la vista de fondo (`#background-remote`,
 *       `#upload-video-input`, `#video-trimmer-modal`, `#btn-delete-back-video`); también tolera fallos/404 de Cloudinary
 *       mostrando el dropzone limpio de subida al ocurrir un evento `error`.
 *
 * @example
 * // @title Controles de subida y vista previa miniatura en el panel de fondo
 * // @desc IDs esperados para habilitar la selección de video, reproducción en thumbnail y modal de recorte.
 * <div id="background-remote">
 *   <div id="video-controls-wrapper">
 *     <video id="thumb-video-preview" muted loop playsinline></video>
 *     <input type="file" id="upload-video-input" class="hidden no-auto-submit" accept="video/mp4,video/webm,video/quicktime" no-auto-submit>
 *     <button id="btn-delete-back-video" type="button">Eliminar video</button>
 *   </div>
 * </div>
 * <div id="video-trimmer-modal" class="hidden">
 *   <video id="trimmer-video-preview"></video>
 *   <button id="btn-play-pause-trim" type="button"><span id="trim-play-icon">▶</span></button>
 *   <button id="btn-confirm-trim" type="button">Confirmar recorte</button>
 *   <button id="btn-cancel-trim" type="button">Cancelar</button>
 * </div>
 *
 * @example
 * // @title Elemento de video dentro de la vista previa del perfil
 * // @desc Sincronizado en tiempo real cuando `style_back` cambia a `"video"` o llega `previewUpdated`.
 * <div class="user-profile-preview">
 *   <video class="back-video-bg" autoplay muted loop playsinline></video>
 * </div>
 *
 * @example
 * // @title Invocación segura al recargar fragmentos por AJAX
 * // @desc Si ya está inicializado el delegado global, solo resincroniza la visibilidad y reproducción del thumbnail.
 * import { videoBackgroundController } from './videoBackgroundController.js';
 * videoBackgroundController();
 *
 * @css #background-remote - Panel remoto que aloja el formulario de fondo y `#video-background-config`
 * @css #video-controls-wrapper - Contenedor mostrado (`flex`) u ocultado (`none`) según `style_back === "video"`
 * @css #upload-video-input - Input file marcado con `.no-auto-submit` para abrir el recortador hasta 20 segundos
 * @css #video-trimmer-modal - Modal con `#trimmer-video-preview` y controles `#btn-play-pause-trim`, `#btn-confirm-trim`, `#btn-cancel-trim`
 * @css .back-video-bg - Etiqueta `<video>` de fondo sincronizada dentro de `.user-profile-preview`
 * @css .no-auto-submit - Evita que la selección inicial de archivo dispare envíos antes de confirmar el recorte
 *
 * @event previewUpdated - Escuchado para resincronizar el thumbnail y emitido al aplicar cambios de video en vista previa
 * @event remoteContentUpdated - Emitido cuando cambia el bloque `#video-background-config` para rehidratar controles
 * @event draftSaved - Emitido al confirmarse la subida o eliminación de video de fondo en el servidor
 *
 * @returns {void}
 */
export function videoBackgroundController() {
  if (window.__videoBackgroundInitialized) {
    // Si ya está inicializado el delegado global, solo sincronizar miniaturas actuales
    syncThumbnailPlayback();
    return;
  }
  window.__videoBackgroundInitialized = true;

  let currentSelectedFile = null;
  let videoTotalDuration  = 0;
  let trimStartSeconds    = 0;
  let trimEndSeconds      = 0;
  const MAX_TRIM_DURATION = 20;

  // Formato mm:ss
  function formatTime(seconds) {
    const s = Math.max(0, Math.floor(seconds || 0));
    const m = Math.floor(s / 60);
    const remS = s % 60;
    return `${m.toString().padStart(2, '0')}:${remS.toString().padStart(2, '0')}`;
  }

  // Sincronizar UI de los deslizadores de recorte
  function updateTrimUI() {
    const startValText  = document.getElementById("trim-start-val");
    const endValText    = document.getElementById("trim-end-val");
    const rangeText     = document.getElementById("trim-range-text");
    const durationBadge = document.getElementById("trim-duration-badge");

    const diff = Math.max(0.5, trimEndSeconds - trimStartSeconds);
    const diffRounded = Math.round(diff * 10) / 10;

    if (startValText) startValText.textContent = formatTime(trimStartSeconds);
    if (endValText) endValText.textContent = formatTime(trimEndSeconds);
    if (rangeText) rangeText.textContent = `${formatTime(trimStartSeconds)} - ${formatTime(trimEndSeconds)}`;
    if (durationBadge) durationBadge.textContent = `${diffRounded}s`;
  }

  // Cerrar y resetear modal de recorte
  function closeTrimmerModal() {
    const trimmerModal = document.getElementById("video-trimmer-modal");
    const trimmerVideo = document.getElementById("trimmer-video-preview");
    const trimPlayIcon = document.getElementById("trim-play-icon");

    if (trimmerModal) {
      trimmerModal.style.display = "none";
      trimmerModal.classList.add("hidden");
    }
    if (trimmerVideo) {
      trimmerVideo.pause();
      trimmerVideo.removeAttribute("src");
      trimmerVideo.load();
    }
    if (trimPlayIcon) {
      trimPlayIcon.textContent = "▶";
    }
    const videoInput = document.getElementById("upload-video-input");
    if (videoInput) {
      videoInput.value = "";
    }
  }

  // Sincronizar reproducción del thumbnail y visibilidad del panel de video según el estilo seleccionado
  function syncThumbnailPlayback() {
    const checkedRadio = document.querySelector('input[name="background_mode"]:checked, input[name="style_back"]:checked');
    const isVideoActive = checkedRadio && checkedRadio.value === "video";
    const thumb = document.getElementById("thumb-video-preview");
    const videoWrapper = document.getElementById("video-controls-wrapper");

    if (videoWrapper) {
      videoWrapper.style.display = isVideoActive ? "flex" : "none";
    }

    if (thumb) {
      if (isVideoActive) {
        thumb.play().catch(() => {});
      } else {
        thumb.pause();
        thumb.currentTime = 0;
      }
    }
  }

  // =========================================================================
  // 1. DELEGACIÓN DE EVENTO: CHANGE (Selección de archivo y radios de estilo)
  // =========================================================================
  document.addEventListener("change", (e) => {
    const target = e.target;
    if (!target) return;

    // 1.1 Selección de nuevo archivo de video para recortar y encuadrar
    if (target.id === "upload-video-input") {
      const file = target.files && target.files[0];
      if (!file) return;

      currentSelectedFile = file;
      const trimmerModal = document.getElementById("video-trimmer-modal");
      const trimmerVideo = document.getElementById("trimmer-video-preview");
      const startSlider  = document.getElementById("trim-start-slider");
      const endSlider    = document.getElementById("trim-end-slider");
      const trimPlayIcon = document.getElementById("trim-play-icon");

      if (!trimmerModal || !trimmerVideo) return;

      const objectUrl = URL.createObjectURL(file);
      trimmerVideo.src = objectUrl;

      trimmerVideo.onloadedmetadata = () => {
        videoTotalDuration = trimmerVideo.duration;

        trimStartSeconds = 0;
        trimEndSeconds   = Math.min(videoTotalDuration, MAX_TRIM_DURATION);

        if (startSlider) {
          startSlider.min   = 0;
          startSlider.max   = videoTotalDuration;
          startSlider.step  = 0.1;
          startSlider.value = 0;
        }

        if (endSlider) {
          endSlider.min   = 0;
          endSlider.max   = videoTotalDuration;
          endSlider.step  = 0.1;
          endSlider.value = trimEndSeconds;
        }

        updateTrimUI();

        trimmerModal.classList.remove("hidden");
        trimmerModal.style.display = "flex";

        trimmerVideo.currentTime = 0;
        trimmerVideo.play().then(() => {
          if (trimPlayIcon) trimPlayIcon.textContent = "⏸";
        }).catch(() => {});
      };
    }

    // 1.2 Cambio de estilo de fondo (Video / Sólido / Degradado)
    if (target.name === "style_back" || target.name === "background_mode") {
      syncThumbnailPlayback();
    }

    // 1.3 Cambio de estilo de cabecera (voidHero / regularHero / midHero)
    if (target.name === "header") {
      const voidContainer = document.getElementById("void-space-container");
      if (voidContainer) {
        voidContainer.style.display = target.value === "voidHero" ? "flex" : "none";
      }
    }
  });

  // =========================================================================
  // 2. DELEGACIÓN DE EVENTO: INPUT (Deslizadores de Inicio y Fin de Recorte)
  // =========================================================================
  document.addEventListener("input", (e) => {
    const target = e.target;
    if (!target) return;

    const trimmerVideo = document.getElementById("trimmer-video-preview");
    const startSlider  = document.getElementById("trim-start-slider");
    const endSlider    = document.getElementById("trim-end-slider");

    // Slider Inicio
    if (target.id === "trim-start-slider") {
      let val = parseFloat(target.value) || 0;

      if (val >= trimEndSeconds) {
        trimEndSeconds = Math.min(videoTotalDuration, val + 1);
        if (endSlider) endSlider.value = trimEndSeconds;
      }

      if (trimEndSeconds - val > MAX_TRIM_DURATION) {
        trimEndSeconds = Math.min(videoTotalDuration, val + MAX_TRIM_DURATION);
        if (endSlider) endSlider.value = trimEndSeconds;
      }

      trimStartSeconds = val;
      if (trimmerVideo) trimmerVideo.currentTime = trimStartSeconds;
      updateTrimUI();
    }

    // Slider Fin
    if (target.id === "trim-end-slider") {
      let val = parseFloat(target.value) || 0;

      if (val <= trimStartSeconds) {
        trimStartSeconds = Math.max(0, val - 1);
        if (startSlider) startSlider.value = trimStartSeconds;
      }

      if (val - trimStartSeconds > MAX_TRIM_DURATION) {
        trimStartSeconds = Math.max(0, val - MAX_TRIM_DURATION);
        if (startSlider) startSlider.value = trimStartSeconds;
      }

      trimEndSeconds = val;
      if (trimmerVideo) trimmerVideo.currentTime = trimStartSeconds;
      updateTrimUI();
    }

    // Slider de Opacidad del Overlay en vivo (UI: 0% a 100%, Backend y CSS: 0% a 95%)
    if (target.id === "select-opacity-overlay") {
      const sliderVal = Math.max(0, Math.min(100, parseInt(target.value, 10) || 0));
      const actualOpacity = Math.round((sliderVal / 100) * 95);

      target.style.setProperty("--range-progress", `${sliderVal}%`);

      const valText = document.getElementById("video-opacity-val");
      if (valText) valText.textContent = `${sliderVal}%`;

      const hiddenInput = document.getElementById("input-opacity-val");
      if (hiddenInput) hiddenInput.value = actualOpacity;

      if (window.__designDraftManager && typeof window.__designDraftManager.setDraftField === "function") {
        window.__designDraftManager.setDraftField("back_video_opacity", actualOpacity);
      }

      const colorPicker = document.getElementById("select-color-overlay");
      const overlayColor = colorPicker ? colorPicker.value : "#000000";
      document.querySelectorAll(".back-video-overlay").forEach((overlay) => {
        overlay.style.backgroundColor = overlayColor;
        overlay.style.opacity = (actualOpacity / 100).toFixed(2);
      });
    }

    // Selector de Color del Overlay en vivo
    if (target.id === "select-color-overlay") {
      const hiddenInput = document.getElementById("input-opacity-val");
      const val = hiddenInput ? parseInt(hiddenInput.value, 10) : 45;

      if (window.__designDraftManager && typeof window.__designDraftManager.setDraftField === "function") {
        window.__designDraftManager.setDraftField("back_video_overlay", target.value);
      }

      document.querySelectorAll(".back-video-overlay").forEach((overlay) => {
        overlay.style.backgroundColor = target.value;
        overlay.style.opacity = (val / 100).toFixed(2);
      });
    }
  });

  // =========================================================================
  // 3. DELEGACIÓN DE EVENTO: CLICK (Botones, eliminar, reproducir, confirmar)
  // =========================================================================
  document.addEventListener("click", async (e) => {
    const target = e.target;
    if (!target) return;

    // 3.1 Botón Play/Pausa en Modal de Recorte
    const btnPlayPause = target.closest("#btn-play-pause-trim");
    if (btnPlayPause) {
      e.preventDefault();
      const trimmerVideo = document.getElementById("trimmer-video-preview");
      const trimPlayIcon = document.getElementById("trim-play-icon");
      if (trimmerVideo) {
        if (trimmerVideo.paused) {
          trimmerVideo.play();
          if (trimPlayIcon) trimPlayIcon.textContent = "⏸";
        } else {
          trimmerVideo.pause();
          if (trimPlayIcon) trimPlayIcon.textContent = "▶";
        }
      }
      return;
    }

    // 3.2 Botones Cancelar / Cerrar Modal de Recorte
    if (target.closest("#btn-close-trimmer") || target.closest("#btn-cancel-trim")) {
      e.preventDefault();
      closeTrimmerModal();
      return;
    }

    // 3.3 Confirmar Recorte y Subir en Segundo Plano
    const btnConfirmTrim = target.closest("#btn-confirm-trim");
    if (btnConfirmTrim) {
      e.preventDefault();
      if (!currentSelectedFile) return;

      const fileToUpload = currentSelectedFile;
      const startSec     = Math.max(0, Math.round(trimStartSeconds * 10) / 10);
      const durationSec  = Math.min(MAX_TRIM_DURATION, Math.max(0.5, Math.round((trimEndSeconds - trimStartSeconds) * 10) / 10));

      closeTrimmerModal();

      const form = document.querySelector("#background-remote form") || document.querySelector("form.auto-submit");
      if (!form) return;

      const formAction = form.action || window.location.href;
      const panelMatch = formAction.match(/(\/panel\/[^\/?#]+)/i);
      const panelBasePath = panelMatch ? panelMatch[1] : "/panel";
      const signUrl = `${panelBasePath}/cloudinary-sign?start=${startSec}&duration=${durationSec}`;

      const sizeMb = (fileToUpload.size / (1024 * 1024)).toFixed(1);
      const statusBox = document.getElementById("video-upload-status");

      if (statusBox) {
        statusBox.classList.remove("hidden");
        statusBox.innerHTML = `
          <div class="p15 br15 back-item-menu flex-column gap10 border-smooth">
            <div class="flex-row center-between w100">
              <span class="x13 bold500 texto">⏳ Subiendo y encuadrando video (${sizeMb} MB, ${durationSec}s)...</span>
              <span id="video-progress-percent" class="x13 bold600 color-success">0%</span>
            </div>
            <div class="w100 br10 overflow-hidden" style="background: rgba(120,120,120,0.2); height: 8px;">
              <div id="video-progress-bar" class="h100 br10" style="width: 0%; background: linear-gradient(90deg, #2563eb, #38bdf8); transition: width 0.2s ease;"></div>
            </div>
            <p class="x11 texto opacity-70">Procesando encuadre vertical 9:16 y recorte de ${startSec}s a ${startSec + durationSec}s.</p>
          </div>
        `;
      }

      try {
        const signRes = await fetch(signUrl, {
          headers: { "X-Requested-With": "XMLHttpRequest" }
        });
        const signData = await signRes.json();

        if (!signData || !signData.success) {
          throw new Error(signData.error || "No se pudo obtener la firma de Cloudinary.");
        }

        const cldFormData = new FormData();
        cldFormData.append("file", fileToUpload);
        cldFormData.append("api_key", signData.api_key);
        cldFormData.append("timestamp", signData.timestamp);
        cldFormData.append("signature", signData.signature);
        cldFormData.append("folder", signData.folder);
        if (signData.eager) {
          cldFormData.append("eager", signData.eager);
        }

        const xhr = new XMLHttpRequest();
        xhr.open("POST", signData.upload_url, true);

        const progressBar = document.getElementById("video-progress-bar");
        const progressPercent = document.getElementById("video-progress-percent");

        xhr.upload.onprogress = (event) => {
          if (event.lengthComputable) {
            const percent = Math.round((event.loaded / event.total) * 100);
            if (progressBar) progressBar.style.width = `${percent}%`;
            if (progressPercent) progressPercent.textContent = `${percent}%`;
          }
        };

        xhr.onload = async () => {
          if (xhr.status >= 200 && xhr.status < 300) {
            const cldResponse = JSON.parse(xhr.responseText);
            let secureUrl = cldResponse.secure_url;
            if (cldResponse.eager && cldResponse.eager.length > 0 && cldResponse.eager[0].secure_url) {
              secureUrl = cldResponse.eager[0].secure_url;
            }
            const publicId = cldResponse.public_id;

            const curStatus = document.getElementById("video-upload-status");
            if (curStatus) {
              curStatus.innerHTML = `
                <div class="p12 br15 back-item-menu flex-row center-start gap10">
                  <span class="x16">⚙️</span>
                  <p class="x13 bold500 texto">Guardando fondo en tu perfil...</p>
                </div>
              `;
            }

            // Enviar formulario al backend
            const saveFormData = new FormData(form);
            saveFormData.set("style_back", "video");
            saveFormData.set("background_mode", "video");
            saveFormData.set("back_video_url_direct", secureUrl);
            saveFormData.set("back_video_public_id_direct", publicId);
            saveFormData.delete("back_video");

            const opacityInput = document.getElementById("select-opacity-overlay");
            if (opacityInput) saveFormData.set("back_video_opacity", opacityInput.value);
            const overlayColorInput = document.getElementById("select-color-overlay");
            if (overlayColorInput) saveFormData.set("back_video_overlay", overlayColorInput.value);

            const csrfMeta = document.querySelector('meta[name="csrf-token"]');
            const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
            if (csrfToken && !saveFormData.has("_token") && !saveFormData.has("csrf_token")) {
              saveFormData.append("_token", csrfToken);
            }

            const saveResponse = await fetch(formAction, {
              method: "POST",
              body: saveFormData,
              headers: { 
                "X-Requested-With": "XMLHttpRequest",
                ...(csrfToken ? { "X-CSRF-TOKEN": csrfToken } : {})
              }
            });

            if (!saveResponse.ok) {
              throw new Error("Error en el servidor al guardar el diseño (" + saveResponse.status + ")");
            }

            const resData = await saveResponse.json();

            // 1. Actualizar vista previa del perfil
            if (resData && resData.html) {
              document.querySelectorAll(".user-profile-preview").forEach((container) => {
                const temp = document.createElement("div");
                temp.innerHTML = resData.html.trim();
                const targetPreview = temp.querySelector(".user-profile-preview") || temp.firstElementChild;
                if (targetPreview && container.parentNode) {
                  container.parentNode.replaceChild(targetPreview, container);
                } else {
                  container.innerHTML = resData.html;
                }
              });

              // Asegurar reproducción automática del video en el preview
              document.querySelectorAll(".user-profile-preview video.back-video-bg").forEach((v) => {
                v.play().catch(() => {});
              });
            }

            // 2. Actualizar el panel #background-remote con el nuevo HTML del form
            if (resData && resData.formHtml) {
              const activeRemote = document.querySelector("#background-remote") || form.closest(".remote-content");
              if (activeRemote && activeRemote.id) {
                const tempForm = document.createElement("div");
                tempForm.innerHTML = resData.formHtml.trim();
                const matchingNewContent = tempForm.querySelector("#" + CSS.escape(activeRemote.id));
                if (matchingNewContent) {
                  activeRemote.innerHTML = matchingNewContent.innerHTML;
                  if (window.__formComponents) {
                    window.__formComponents.initCheckboxSwitches?.();
                    window.__formComponents.styleColorPickers?.();
                    window.__formComponents.initCustomRangeSliders?.();
                  }
                }
              }
            }

            // 3. Sincronizar miniaturas y reproducción
            syncThumbnailPlayback();

            const finalStatus = document.getElementById("video-upload-status");
            if (finalStatus) {
              finalStatus.classList.remove("hidden");
              finalStatus.innerHTML = `
                <div class="p12 br15 back-live-view color-live-view flex-row center-start gap10">
                  <span class="x16">✅</span>
                  <p class="x13 bold500">Video encuadrado y subido con éxito.</p>
                </div>
              `;
            }

            // 4. Activar botón guardar global y notificar a los demás módulos
            document.dispatchEvent(new CustomEvent("previewUpdated", { detail: resData }));
            document.dispatchEvent(new CustomEvent("remoteContentUpdated", { detail: resData }));
            document.dispatchEvent(new CustomEvent("draftSaved", { detail: resData }));

          } else {
            let errorMsg = "Error en la subida a Cloudinary.";
            try {
              const errObj = JSON.parse(xhr.responseText);
              if (errObj && errObj.error && errObj.error.message) {
                errorMsg = errObj.error.message;
              }
            } catch (e) {}

            const errStatus = document.getElementById("video-upload-status");
            if (errStatus) {
              errStatus.innerHTML = `
                <div class="p12 br15 back-danger textw flex-column gap5">
                  <p class="x13 bold600">❌ Error al subir video:</p>
                  <p class="x12">${errorMsg}</p>
                </div>
              `;
            }
          }
        };

        xhr.onerror = () => {
          const netStatus = document.getElementById("video-upload-status");
          if (netStatus) {
            netStatus.innerHTML = `
              <div class="p12 br15 back-danger textw flex-column gap5">
                <p class="x13 bold600">❌ Error de conexión:</p>
                <p class="x12">No se pudo completar la transferencia a Cloudinary.</p>
              </div>
            `;
          }
        };

        xhr.send(cldFormData);

      } catch (err) {
        const catchStatus = document.getElementById("video-upload-status");
        if (catchStatus) {
          catchStatus.innerHTML = `
            <div class="p12 br15 back-danger textw flex-column gap5">
              <p class="x13 bold600">❌ Error:</p>
              <p class="x12">${err.message || 'No se pudo iniciar la subida.'}</p>
            </div>
          `;
        }
      }
      return;
    }

    // 3.4 Botón Eliminar Video de Fondo
    const deleteBtn = target.closest("#btn-delete-back-video");
    if (deleteBtn) {
      e.preventDefault();
      e.stopPropagation();

      const form = deleteBtn.closest("form.auto-submit") || deleteBtn.closest("form") || document.querySelector("#background-remote form");
      if (!form) return;

      const deleteFlag = document.getElementById("delete-video-flag");
      if (deleteFlag) deleteFlag.value = "true";

      const solidRadio = form.querySelector('input[name="background_mode"][value="solid"], input[name="style_back"][value="solid"]');
      if (solidRadio) solidRadio.checked = true;
      const inputStyleBack = form.querySelector('#input_style_back');
      if (inputStyleBack) inputStyleBack.value = "solid";

      const statusBox = document.getElementById("video-upload-status");
      if (statusBox) {
        statusBox.classList.remove("hidden");
        statusBox.innerHTML = `<div class="p10 br10 back-item-menu"><p class="x13 texto">Eliminando video de fondo...</p></div>`;
      }

      if (typeof form.requestSubmit === "function") {
        form.requestSubmit();
      } else {
        form.submit();
      }
      return;
    }
  });

  // =========================================================================
  // 4. DELEGACIÓN DE EVENTO: TIMEUPDATE (Bucle de reproducción dentro del rango)
  // =========================================================================
  document.addEventListener("timeupdate", (e) => {
    if (e.target && e.target.id === "trimmer-video-preview") {
      const v = e.target;
      if (v.currentTime >= trimEndSeconds || v.currentTime < trimStartSeconds) {
        v.currentTime = trimStartSeconds;
      }
    }
  }, true);

  // =========================================================================
  // 5. DELEGACIÓN DE EVENTO: ERROR (Videos rotos o 404 de Cloudinary)
  // =========================================================================
  document.addEventListener("error", (e) => {
    const target = e.target;
    if (!target) return;

    // Si falla el thumbnail
    if (target.id === "thumb-video-preview") {
      target.style.display = "none";
      const icon = target.nextElementSibling;
      if (icon) icon.style.display = "inline-block";
    }

    // Si falla el visor horizontal del panel de configuración
    if (target.closest && target.closest("#video-background-config") && target.tagName === "VIDEO") {
      const configBox = document.getElementById("video-background-config");
      if (configBox) {
        configBox.innerHTML = `
          <div class="flex-row center-between w100">
            <p class="texto bold500">Video de fondo (máx. 20s)</p>
            <span class="x12 texto opacity-70">Cloudinary</span>
          </div>
          <label for="upload-video-input" class="w100 p20 br15 pointer flex-column center-center gap10 hover-scale-soft back-item-menu" style="border: 2px dashed rgba(150,150,150,0.4);">
            <span class="x28">📹</span>
            <p class="texto x14 bold500 text-center">Haz clic para subir un video corto (MP4, WebM)</p>
            <p class="texto x12 opacity-70 text-center">Duración máxima: 20 segundos</p>
          </label>
          <input type="file" id="upload-video-input" accept="video/mp4,video/webm,video/quicktime" class="hidden no-auto-submit" no-auto-submit>
          <input type="hidden" id="input-back-video-url" name="back_video_url_direct" value="">
          <input type="hidden" id="input-back-video-public-id" name="back_video_public_id_direct" value="">
          <input type="hidden" id="delete-video-flag" name="delete_video" value="false">
          <div id="video-upload-status" class="x13 texto mt5 hidden"></div>
        `;
      }
    }
  }, true);

  // Sincronización al actualizarse el preview
  document.addEventListener("previewUpdated", () => {
    try {
      syncThumbnailPlayback();
    } catch (err) {
      console.warn("videoBackgroundController previewUpdated warning:", err);
    }
  });

  // Sincronización inicial
  try {
    syncThumbnailPlayback();
  } catch (err) {
    console.warn("videoBackgroundController init warning:", err);
  }
}
