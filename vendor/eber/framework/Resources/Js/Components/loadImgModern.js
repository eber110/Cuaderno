/**
 * Selector moderno de imágenes con Dropzone opcional, vista previa y reordenamiento táctil por arrastre.
 *
 * @function loadImgModern
 * @description Mejora `<input type="file" class="loadImgModern">` convirtiéndolo en botón o área
 *              Dropzone ampliada (`data-dropzone="true"`) con miniaturas generadas vía `ObjectURL`
 *              cacheadas en `WeakMap` (sin Base64 pesado ni parpadeos), eliminación individual de
 *              archivos, validación de tope (`data-max-files`) y peso en MB (`data-max-size`) con
 *              alertas `toast()`, contador opcional `.cantImgLoad` (`data-note`), reordenamiento
 *              táctil/ratón mediante clon flotante `translate3d`, sincronización continua con el input
 *              nativo vía `DataTransfer`, limpieza segura al ejecutar `form.reset()` y soporte CSS `:where(...)`.
 *
 * @note Cuando el `<input>` omite `multiple`, seleccionar o soltar un nuevo archivo reemplaza al anterior
 *       revocando su `ObjectURL` previo. Con `multiple` activo se filtran duplicados automáticamente.
 * @note Al reordenar las miniaturas arrastrándolas sobre `.js-load-img-preview-area`, tanto la lista visual
 *       como `input.files` se reindexan manteniendo el orden exacto para el `POST` del servidor.
 *
 * @example
 * // @title Dropzone múltiple de imágenes con reordenamiento táctil y contador
 * // @desc Permite subir hasta 6 imágenes (máx. 5 MB c/u), reordenarlas arrastrando y mostrar resumen `.cantImgLoad`.
 * <input type="file"
 *        name="galeria[]"
 *        accept="image/*"
 *        multiple
 *        class="loadImgModern"
 *        placeholder="Arrastra tus fotos aquí o pulsa para explorar"
 *        data-dropzone="true"
 *        data-max-files="6"
 *        data-max-size="5"
 *        data-note="mt10 text-muted"
 *        ui-trigger="br12 p20">
 *
 * @example
 * // @title Botón compacto de imagen única sin zona Dropzone
 * // @desc Renderiza un botón accesible estándar con límite de 2 MB que sustituye la imagen al volver a elegir.
 * <input type="file"
 *        name="portada"
 *        accept=".webp,.png,.jpg"
 *        class="loadImgModern btn btn-secondary"
 *        placeholder="Cambiar imagen de portada"
 *        data-max-size="2">
 *
 * @example
 * // @title Registro en jsConfig.json y escucha del orden final tras arrastrar
 * // @desc Activa `loadImgModern` globalmente y escucha `change` cada vez que se agregan, quitan o reordenan fotos.
 * // En jsConfig.json -> functions.defer:
 * // "loadImgModern": []
 *
 * import { loadImgModern } from './Components/loadImgModern.js';
 * const imgCtrl = loadImgModern();
 * document.querySelector('[name="galeria[]"]')?.addEventListener('change', (ev) => {
 *   console.log('Imágenes listas:', ev.target.files.length);
 * });
 *
 * @css .loadImgModern - Clase requerida sobre el `<input type="file">` origen
 * @css .ui-loadimg-wrap - Contenedor flex generado alrededor del disparador y las miniaturas
 * @css .js-load-img-mask - Botón o área Dropzone visible que delega el clic hacia el `<input>` real
 * @css .is-placeholder - Estado presente cuando aún no hay archivos cargados en el selector
 * @css .ui-dropzone-area - Estilo Dropzone aplicado a `.js-load-img-mask` cuando `data-dropzone="true"`
 * @css .ui-dropzone-icon - Contenedor del icono SVG de subida en modo Dropzone
 * @css .is-dragover - Estado resaltado mientras un archivo externo se arrastra sobre el área Dropzone
 * @css .js-load-img-preview-area - Rejilla flexible donde se renderizan las miniaturas `ObjectURL`
 * @css .is-empty - Estado de `.js-load-img-preview-area` cuando no existen imágenes seleccionadas
 * @css .is-inline-preview - Modificador usado en demostraciones embebidas de Theme Studio
 * @css .load-img-preview-item - Tarjeta individual de cada imagen con soporte de arrastre reordenable
 * @css .is-demo - Marca miniaturas simuladas durante la previsualización de Studio
 * @css .ui-img-delete-btn - Botón de eliminación situado sobre cada tarjeta de vista previa
 * @css .cantImgLoad - Insignia opcional con el conteo de archivos activada mediante `data-note`
 * @css .ui-sortable-floating - Clon flotante posicionado en `document.body` durante el arrastre de miniaturas
 * @css .is-dragging-source - Atenúa la miniatura original en su hueco destino mientras se arrastra el clon
 *
 * @attribute data-dropzone - Renderiza área arrastrable ampliada cuando vale `'true'` (default: botón simple)
 * @attribute data-max-files - Cantidad máxima de archivos en modo `multiple` (`0` = sin límite, opcional)
 * @attribute data-max-size - Tamaño máximo permitido por archivo expresado en megabytes (`MB`) (opcional)
 * @attribute data-note - Presencia activa el resumen `.cantImgLoad` con sus clases CSS extra (opcional)
 * @attribute multiple - Atributo HTML5 para admitir varias imágenes y permitir reordenamiento por arrastre (opcional)
 * @attribute accept - Filtro nativo de tipos MIME o extensiones para el selector de archivos (opcional)
 * @attribute placeholder - Texto de ayuda del botón o zona Dropzone (opcional)
 * @attribute disabled - Bloquea la apertura del diálogo de archivos desde el disparador (opcional)
 * @attribute ui-trigger - Clases CSS aplicadas directamente al disparador `.js-load-img-mask` (opcional)
 * @attribute data-initialized - Atributo interno `'true'` que evita reconstrucción duplicada
 * @attribute data-index - Índice numérico actualizado en cada `.load-img-preview-item` tras reordenar
 *
 * @method refresh() - Inicializa inputs `.loadImgModern` agregados dinámicamente al DOM
 * @method destroy() - Limpia las banderas y referencias globales del controlador
 *
 * @event fme:renderInlinePreview - Escuchado en el input para mostrar tarjetas demo en Frame Studio
 *
 * @requires uiFormUtils - Copia de variables `--ui-*`, `forwardInputClasses`, `FloatingScroll` e iconos (opcional)
 * @returns {{ refresh: Function, destroy: Function }} Controlador del selector de imágenes
 */

const _limFileUrlCache = typeof WeakMap !== 'undefined' ? new WeakMap() : null;

function _limTr(key, params = {}, fallback = '') {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  if (ui && typeof ui.t === 'function') return ui.t(key, params, fallback);
  if (typeof window !== 'undefined' && typeof window.t === 'function') return window.t(key, params, fallback);
  return fallback;
}

function _limIcon(name, fb) {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  return ui && ui.ICONS && ui.ICONS[name] ? ui.ICONS[name] : fb;
}

function _limGetObjectUrl(file) {
  if (!_limFileUrlCache) return URL.createObjectURL(file);
  let url = _limFileUrlCache.get(file);
  if (!url) {
    url = URL.createObjectURL(file);
    _limFileUrlCache.set(file, url);
  }
  return url;
}

function _limRevokeFileUrl(file) {
  if (!_limFileUrlCache || !file) return;
  const url = _limFileUrlCache.get(file);
  if (url) {
    try {
      URL.revokeObjectURL(url);
    } catch {}
    _limFileUrlCache.delete(file);
  }
}

export function loadImgModern() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeLoadImgBound && window.__fmeLoadImgController) {
    window.__fmeLoadImgController.refresh();
    return window.__fmeLoadImgController;
  }

  const ui = window.FmeUi || null;

  function updateInputFiles(input) {
    input._isUpdating = true;
    try {
      if (typeof DataTransfer !== 'undefined') {
        const dataTransfer = new DataTransfer();
        if (input._selectedFiles) {
          input._selectedFiles.forEach((file) => dataTransfer.items.add(file));
        }
        input.files = dataTransfer.files;
      }
    } catch {}
    input._isUpdating = false;
  }

  function renderNote(input, container, maskButton, count) {
    const oldMsg = container.querySelector('.cantImgLoad');
    if (oldMsg) oldMsg.remove();

    if (count > 0 && input.hasAttribute('data-note')) {
      const dataNoteVal = input.getAttribute('data-note') || '';
      const newMsg = document.createElement('div');
      newMsg.className = `cantImgLoad flex-row center-center w-auto ${dataNoteVal}`.trim();
      const defaultFileMsg = `${count} archivo${count !== 1 ? 's' : ''}`;
      newMsg.textContent = _limTr(count === 1 ? 'files_one' : 'files_many', { count }, defaultFileMsg);

      if (maskButton) {
        maskButton.insertAdjacentElement('afterend', newMsg);
      }
    }
  }

  function addFilesToInput(input, fileList, container, previewArea) {
    const incoming = Array.from(fileList || []);
    if (!incoming.length) return;

    const isMultiple = input.hasAttribute('multiple');
    const maxFilesRaw = Number.parseInt(input.getAttribute('data-max-files') || '0', 10);
    const maxFiles = Number.isFinite(maxFilesRaw) && maxFilesRaw > 0 ? maxFilesRaw : 0;
    const maxSizeMb = Number.parseFloat(input.getAttribute('data-max-size') || '0') || 0;
    const maxBytes = maxSizeMb > 0 ? maxSizeMb * 1024 * 1024 : 0;

    if (!isMultiple) {
      const firstFile = incoming[0];
      if (maxBytes > 0 && firstFile.size > maxBytes) {
        if (typeof window.toast === 'function') {
          window.toast(
            _limTr('max_size_error', { max: maxSizeMb }, `El archivo supera el límite de ${maxSizeMb} MB.`),
            'warning'
          );
        }
        return;
      }
      (input._selectedFiles || []).forEach(_limRevokeFileUrl);
      input._selectedFiles = [firstFile];
    } else {
      for (const file of incoming) {
        if (maxFiles > 0 && input._selectedFiles.length >= maxFiles) {
          if (typeof window.toast === 'function') {
            window.toast(
              _limTr('max_files_error', { max: maxFiles }, `Máximo ${maxFiles} archivo(s) permitido(s).`),
              'warning'
            );
          }
          break;
        }
        if (maxBytes > 0 && file.size > maxBytes) {
          if (typeof window.toast === 'function') {
            window.toast(
              _limTr('max_size_error', { max: maxSizeMb }, `El archivo supera el límite de ${maxSizeMb} MB.`),
              'warning'
            );
          }
          continue;
        }
        const isDuplicate = input._selectedFiles.some(
          (f) => f.name === file.name && f.size === file.size && f.lastModified === file.lastModified
        );
        if (!isDuplicate) {
          input._selectedFiles.push(file);
        }
      }
    }

    updateInputFiles(input);
    renderPreviews(input, container, previewArea);
    input.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function bindPointerSortable(item, fileRef, previewArea, input, container) {
    let pointerId = null;
    let startX = 0;
    let startY = 0;
    let baseLeft = 0;
    let baseTop = 0;
    let isDragging = false;
    let cloneEl = null;

    const cleanup = () => {
      window.removeEventListener('pointermove', onPointerMove);
      window.removeEventListener('pointerup', onPointerUp);
      window.removeEventListener('pointercancel', onPointerUp);
      if (cloneEl && cloneEl.parentNode) {
        cloneEl.parentNode.removeChild(cloneEl);
      }
      cloneEl = null;
      item.classList.remove('is-dragging-source');
      isDragging = false;
      pointerId = null;
    };

    const onPointerMove = (e) => {
      if (pointerId !== e.pointerId) return;
      const dx = e.clientX - startX;
      const dy = e.clientY - startY;

      if (!isDragging) {
        if (Math.hypot(dx, dy) < 8) return;
        isDragging = true;
        const rect = item.getBoundingClientRect();
        baseLeft = rect.left;
        baseTop = rect.top;

        cloneEl = item.cloneNode(true);
        cloneEl.classList.add('ui-sortable-floating');
        cloneEl.style.width = `${rect.width}px`;
        cloneEl.style.height = `${rect.height}px`;
        cloneEl.style.left = `${baseLeft}px`;
        cloneEl.style.top = `${baseTop}px`;
        cloneEl.style.transform = 'translate3d(0px, 0px, 0) scale(1.06)';
        document.body.appendChild(cloneEl);
        item.classList.add('is-dragging-source');
      }

      if (e.cancelable) e.preventDefault();
      if (cloneEl) {
        cloneEl.style.transform = `translate3d(${dx}px, ${dy}px, 0) scale(1.06)`;
      }

      const siblings = Array.from(previewArea.querySelectorAll('.load-img-preview-item'));
      const rects = siblings.map((sib) => ({ sib, rect: sib.getBoundingClientRect() }));
      const targetEntry = rects.find(
        ({ sib, rect: r }) =>
          sib !== item && e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom
      );

      if (targetEntry) {
        const target = targetEntry.sib;
        const fromIdx = siblings.indexOf(item);
        const toIdx = siblings.indexOf(target);
        if (fromIdx !== -1 && toIdx !== -1 && fromIdx !== toIdx) {
          if (fromIdx < toIdx) target.after(item);
          else target.before(item);

          const fileFromIdx = input._selectedFiles.indexOf(fileRef);
          if (fileFromIdx !== -1) {
            input._selectedFiles.splice(fileFromIdx, 1);
            input._selectedFiles.splice(toIdx, 0, fileRef);
          }
        }
      }
    };

    const onPointerUp = (e) => {
      if (pointerId !== e.pointerId) return;
      const wasDragging = isDragging;
      cleanup();
      if (wasDragging) {
        updateInputFiles(input);
        Array.from(previewArea.querySelectorAll('.load-img-preview-item')).forEach((el, idx) => {
          el.dataset.index = String(idx);
        });
        input.dispatchEvent(new Event('change', { bubbles: true }));
      }
    };

    item.addEventListener('pointerdown', (e) => {
      if (e.target && typeof e.target.closest === 'function' && e.target.closest('.ui-img-delete-btn')) return;
      if (e.pointerType === 'mouse' && e.button !== 0) return;
      pointerId = e.pointerId;
      startX = e.clientX;
      startY = e.clientY;
      isDragging = false;
      window.addEventListener('pointermove', onPointerMove, { passive: false });
      window.addEventListener('pointerup', onPointerUp);
      window.addEventListener('pointercancel', onPointerUp);
    });
  }

  function renderPreviews(input, container, previewArea) {
    previewArea.innerHTML = '';

    const files = input._selectedFiles || [];
    const maskButton = container.querySelector('.js-load-img-mask');
    if (maskButton) {
      maskButton.classList.toggle('is-placeholder', files.length === 0);
    }

    previewArea.classList.toggle('is-empty', files.length === 0);
    renderNote(input, container, maskButton, files.length);

    if (files.length === 0) {
      if (ui && typeof ui.detachFloatingScroll === 'function') {
        ui.detachFloatingScroll(previewArea);
      }
      return;
    }

    const frag = document.createDocumentFragment();
    files.forEach((file, index) => {
      const imgUrl = _limGetObjectUrl(file);

      const item = document.createElement('div');
      item.className = 'load-img-preview-item relative overflow-hidden';
      item.dataset.index = String(index);

      const img = document.createElement('img');
      img.src = imgUrl;
      img.className = 'w100 h100 cover';
      img.style.pointerEvents = 'none';
      item.appendChild(img);

      const deleteBtn = document.createElement('button');
      deleteBtn.type = 'button';
      deleteBtn.className = 'ui-img-delete-btn';
      deleteBtn.setAttribute('aria-label', _limTr('remove_item', {}, 'Eliminar'));
      deleteBtn.innerHTML = _limIcon('close', '✕');

      deleteBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        const currentIdx = input._selectedFiles.indexOf(file);
        if (currentIdx !== -1) {
          input._selectedFiles.splice(currentIdx, 1);
          _limRevokeFileUrl(file);
        }
        updateInputFiles(input);
        renderPreviews(input, container, previewArea);
        input.dispatchEvent(new Event('change', { bubbles: true }));
      });

      item.appendChild(deleteBtn);
      bindPointerSortable(item, file, previewArea, input, container);
      frag.appendChild(item);
    });

    previewArea.appendChild(frag);

    if (ui && typeof ui.attachFloatingScroll === 'function') {
      ui.attachFloatingScroll(previewArea, input);
    }
  }

  function initLoadImgInputs() {
    document.querySelectorAll('.loadImgModern:not([data-initialized])').forEach((inputEl) => {
      if (!inputEl.parentNode) return;
      inputEl.dataset.initialized = 'true';

      const containLoadImg = document.createElement('div');
      containLoadImg.className = 'ui-loadimg-wrap flex wrap';
      if (ui) ui.copyUiVars(inputEl, containLoadImg);

      const uiTrigger = (inputEl.getAttribute('ui-trigger') || '').split(/\s+/).filter(Boolean);
      const isDropzone = inputEl.getAttribute('data-dropzone') === 'true';

      const maskEl = document.createElement(isDropzone ? 'div' : 'button');
      if (!isDropzone) {
        maskEl.type = 'button';
      } else {
        maskEl.setAttribute('role', 'button');
        maskEl.setAttribute('tabindex', '0');
      }
      maskEl.className = isDropzone
        ? 'js-load-img-mask is-placeholder ui-dropzone-area'
        : 'js-load-img-mask is-placeholder cursor-pointer';

      if (ui && typeof ui.forwardInputClasses === 'function') {
        ui.forwardInputClasses(inputEl, maskEl, ['hidden', 'ui-input-component']);
      }
      if (uiTrigger.length) {
        const sanitized = ui && typeof ui.sanitizeClassList === 'function'
          ? ui.sanitizeClassList(uiTrigger.join(' '))
          : uiTrigger;
        if (sanitized.length) maskEl.classList.add(...sanitized);
      }
      if (ui) ui.copyUiVars(inputEl, maskEl);

      const placeholderText = inputEl.getAttribute('placeholder') || _limTr('add_image', {}, 'Agregar una imagen');

      if (isDropzone) {
        const iconSpan = document.createElement('span');
        iconSpan.className = 'ui-dropzone-icon';
        iconSpan.innerHTML = _limIcon('upload', '⬆');
        const labelSpan = document.createElement('span');
        labelSpan.textContent = placeholderText;
        maskEl.appendChild(iconSpan);
        maskEl.appendChild(labelSpan);
        maskEl.setAttribute('aria-label', placeholderText);
      } else {
        maskEl.textContent = placeholderText;
      }

      const previewArea = document.createElement('div');
      previewArea.className = 'js-load-img-preview-area flex wrap w100 is-empty';
      if (ui) ui.copyUiVars(inputEl, previewArea);

      inputEl.insertAdjacentElement('beforebegin', containLoadImg);
      containLoadImg.appendChild(maskEl);
      containLoadImg.appendChild(previewArea);

      const openFilePicker = () => {
        if (!inputEl.disabled) inputEl.click();
      };

      maskEl.addEventListener('click', openFilePicker);
      if (isDropzone) {
        maskEl.addEventListener('keydown', (e) => {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            openFilePicker();
          }
        });

        maskEl.addEventListener('dragover', (e) => {
          e.preventDefault();
          maskEl.classList.add('is-dragover');
        });
        maskEl.addEventListener('dragleave', (e) => {
          if (e.relatedTarget && maskEl.contains(e.relatedTarget)) return;
          maskEl.classList.remove('is-dragover');
        });
        maskEl.addEventListener('drop', (e) => {
          e.preventDefault();
          maskEl.classList.remove('is-dragover');
          if (e.dataTransfer && e.dataTransfer.files) {
            addFilesToInput(inputEl, e.dataTransfer.files, containLoadImg, previewArea);
          }
        });
      }

      inputEl._selectedFiles = [];
      if (inputEl.files && inputEl.files.length > 0) {
        inputEl._selectedFiles = Array.from(inputEl.files);
      }
      renderPreviews(inputEl, containLoadImg, previewArea);

      inputEl.addEventListener('change', () => {
        if (inputEl._isUpdating) return;
        addFilesToInput(inputEl, inputEl.files, containLoadImg, previewArea);
      });

      const parentForm = inputEl.form || inputEl.closest('form');
      if (parentForm) {
        parentForm.addEventListener('reset', () => {
          (inputEl._selectedFiles || []).forEach(_limRevokeFileUrl);
          inputEl._selectedFiles = [];
          updateInputFiles(inputEl);
          renderPreviews(inputEl, containLoadImg, previewArea);
        });
      }

      inputEl.addEventListener('fme:renderInlinePreview', (ev) => {
        const host = ev.detail && ev.detail.host;
        if (!host) return;

        if (ui && typeof ui.detachFloatingScroll === 'function') {
          const prev = host.querySelector('.js-load-img-preview-area.is-inline-preview');
          if (prev) ui.detachFloatingScroll(prev);
        }

        const demoArea = document.createElement('div');
        demoArea.className = 'js-load-img-preview-area flex wrap is-inline-preview';
        if (ui) ui.copyUiVars(inputEl, demoArea);

        const colors = ['#1d4ed8', '#0284c7'];
        const labels = ['IMG 01', 'IMG 02'];
        colors.forEach((bg, idx) => {
          const item = document.createElement('div');
          item.className = 'load-img-preview-item is-demo relative overflow-hidden';
          item.style.background = `linear-gradient(135deg, #0f172a, ${bg})`;
          item.textContent = labels[idx];

          const delBtn = document.createElement('button');
          delBtn.type = 'button';
          delBtn.className = 'ui-img-delete-btn';
          delBtn.setAttribute('aria-label', _limTr('remove_item', {}, 'Eliminar'));
          delBtn.innerHTML = _limIcon('close', '✕');
          item.appendChild(delBtn);
          demoArea.appendChild(item);
        });

        host.innerHTML = '';
        if (inputEl.hasAttribute('data-note')) {
          const noteEl = document.createElement('div');
          noteEl.className = `cantImgLoad flex-row center-center w-auto ${inputEl.getAttribute('data-note') || ''}`.trim();
          noteEl.textContent = _limTr('files_many', { count: 2 }, '2 archivos');
          host.appendChild(noteEl);
        }
        host.appendChild(demoArea);
        if (ui && typeof ui.attachFloatingScroll === 'function') {
          ui.attachFloatingScroll(demoArea, inputEl);
        }
      });
    });
  }

  if (ui && typeof ui.observeDynamic === 'function') {
    ui.observeDynamic(initLoadImgInputs);
  } else {
    initLoadImgInputs();
    document.addEventListener('previewUpdated', initLoadImgInputs);
  }

  const controller = {
    refresh: initLoadImgInputs,
    destroy: () => {
      window.__fmeLoadImgBound = false;
      delete window.__fmeLoadImgController;
    }
  };

  window.__fmeLoadImgBound = true;
  window.__fmeLoadImgController = controller;

  return controller;
}
