/**
 * Zona Dropzone universal de archivos con validación MIME, límites `"0"` ilimitados y lista interactiva.
 *
 * @function fileDropzone
 * @description Mejora `<input type="file" class="file-dropzone">` generando un área táctil y
 *              arrastrable `.ui-dropzone-area` libre de parpadeos (`dragDepth` en `dragleave`),
 *              accesible mediante `Enter`/`Space` y sincronizada con `input.files` vía `DataTransfer`
 *              (incluido `form.reset()`). Valida extensiones/MIME declarados en `accept`, cantidad
 *              máxima (`data-max-files`, donde `'0'` significa sin límite) y tamaño en MB
 *              (`data-max-size`, `'0'` ilimitado) notificando errores mediante `toast()`, renderiza
 *              tarjetas seguras con badge de extensión `.ui-dropzone-badge`, peso formateado y botón
 *              de borrado delegado `.ui-dropzone-remove` con `FloatingScroll`.
 *
 * @note Pasar `data-max-files="0"` o `data-max-size="0"` desactiva explícitamente ese límite sin
 *       recurrir al valor predeterminado (`5` archivos / `10 MB`). Sin `multiple`, acepta solo 1 archivo.
 * @note Soporta personalización visual directa desde HTML con `data-border-style`, `data-min-height`,
 *       `data-icon-size`, `data-subtext` y los tokens `ui-trigger`, `ui-surface` y `ui-accent`.
 *
 * @example
 * // @title Dropzone múltiple de documentos PDF/ZIP e imágenes con límites y subtítulo propio
 * // @desc Acepta hasta 5 archivos de 10 MB c/u validando `accept`, mostrando badge y tamaño de cada ítem.
 * <input type="file"
 *        name="adjuntos[]"
 *        multiple
 *        accept=".pdf,.zip,image/*"
 *        class="file-dropzone"
 *        placeholder="Suelta tus comprobantes o haz clic aquí"
 *        data-subtext="Formatos admitidos: PDF, ZIP e imágenes hasta 10 MB"
 *        data-max-files="5"
 *        data-max-size="10">
 *
 * @example
 * // @title Carga masiva sin límite de cantidad ("0") y personalización visual de borde/tarjetas
 * // @desc Configura borde punteado de 160 px de altura, icono de 32 px y tarjetas/badges estilizados.
 * <input type="file"
 *        name="importacion[]"
 *        multiple
 *        accept=".csv,.json"
 *        class="file-dropzone"
 *        placeholder="Importar lotes CSV/JSON sin límite"
 *        data-max-files="0"
 *        data-max-size="0"
 *        data-border-style="dotted"
 *        data-min-height="160"
 *        data-icon-size="32"
 *        ui-trigger="br12"
 *        ui-surface="card p10"
 *        ui-accent="back-primary color-white">
 *
 * @example
 * // @title Registro en jsConfig.json y validación al seleccionar/eliminar archivos
 * // @desc Habilita el dropzone globalmente y escucha `change` sobre el `<input>` sincronizado.
 * // En jsConfig.json -> functions.defer:
 * // "fileDropzone": []
 *
 * import { fileDropzone } from './Components/fileDropzone.js';
 * const dzCtrl = fileDropzone();
 * document.querySelector('[name="adjuntos[]"]')?.addEventListener('change', (ev) => {
 *   console.log('Total adjuntos:', ev.target.files.length);
 * });
 *
 * @css .file-dropzone - Clase requerida en el `<input type="file">` origen
 * @css .ui-dropzone-wrap - Wrapper principal que agrupa el área de carga y el listado de archivos
 * @css .ui-dropzone-area - Zona clickable y de soltado `role="button"` con variables `--ui-dropzone-*`
 * @css .is-dragover - Estado visual activo mientras se arrastran archivos sobre `.ui-dropzone-area`
 * @css .ui-dropzone-icon - Contenedor del icono SVG superior redimensionable con `data-icon-size`
 * @css .ui-dropzone-title - Título principal del área proveniente de `placeholder` o `t('dropzone_hint')`
 * @css .ui-dropzone-sub - Subtítulo con reglas detectadas automáticamente o texto de `data-subtext`
 * @css .ui-dropzone-list - Contenedor scrolleable de filas de archivos seleccionados
 * @css .is-empty - Estado de `.ui-dropzone-list` cuando no hay archivos adjuntos
 * @css .is-inline-preview - Modificador usado en vista previa incrustada dentro de Frame Studio
 * @css .ui-dropzone-item - Cada tarjeta/fila de archivo seleccionado (recibe clases de `ui-surface`)
 * @css .ui-dropzone-item-main - Bloque izquierdo con badge de extensión y metadatos del archivo
 * @css .ui-dropzone-badge - Etiqueta en mayúsculas con la extensión (`PDF`, `PNG`, `FILE`; recibe `ui-accent`)
 * @css .ui-dropzone-item-info - Contenedor vertical con nombre y peso del archivo
 * @css .ui-dropzone-item-name - Nombre completo seguro del archivo (`textContent`)
 * @css .ui-dropzone-item-size - Peso legible calculado en B, KB o MB
 * @css .ui-dropzone-remove - Botón de borrado por fila atendido por delegación única
 *
 * @cssvar --ui-dropzone-border-style - Estilo de borde CSS asignado desde `data-border-style`
 * @cssvar --ui-dropzone-min-height - Altura mínima CSS asignada desde `data-min-height`
 *
 * @attribute multiple - Habilita selección y acumulación de múltiples archivos (opcional)
 * @attribute accept - Reglas de extensión o MIME separadas por coma validadas al soltar o elegir (opcional)
 * @attribute placeholder - Texto principal dentro del área Dropzone (opcional)
 * @attribute disabled - Bloquea clics, teclado y arrastre añadiendo `aria-disabled="true"` (opcional)
 * @attribute data-max-files - Tope de archivos en modo `multiple`; `'0'` deshabilita el límite (default: `'5'`)
 * @attribute data-max-size - Peso máximo por archivo en MB; `'0'` deshabilita el límite (default: `'10'`)
 * @attribute data-subtext - Subtítulo informativo fijo en lugar de las reglas generadas (opcional)
 * @attribute data-border-style - Estilo del borde del área: `'dashed'`, `'solid'`, `'dotted'` o `'none'` (opcional)
 * @attribute data-min-height - Altura mínima entera en píxeles para el área de soltado (opcional)
 * @attribute data-icon-size - Tamaño cuadrado del icono SVG entre `12` y `64` px (opcional)
 * @attribute ui-trigger - Clases CSS aplicadas al área `.ui-dropzone-area` (opcional)
 * @attribute ui-surface - Clases CSS aplicadas a cada fila `.ui-dropzone-item` (opcional)
 * @attribute ui-accent - Clases CSS aplicadas a cada insignia `.ui-dropzone-badge` (opcional)
 * @attribute data-dropzone-initialized - Atributo interno `'true'` que evita doble enlace
 * @attribute data-file-index - Índice de archivo guardado internamente en cada botón `.ui-dropzone-remove`
 *
 * @method refresh() - Escanea e inicializa nuevos `<input class="file-dropzone">` dinámicos
 * @method destroy() - Limpia las banderas y referencias globales del controlador
 *
 * @event fme:renderInlinePreview - Escuchado en el input para renderizar archivos de ejemplo en Studio
 *
 * @requires uiFormUtils - Reenvío de clases, `FloatingScroll`, iconos y utilidades `--ui-*` (opcional)
 * @returns {{ refresh: Function, destroy: Function }} Controlador del dropzone
 */

const _fdzUploadSvgFallback =
  '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">' +
  '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>';

const _fdzCloseSvgFallback =
  '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">' +
  '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';

function _fdzTr(key, params = {}, fallback = '') {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  if (ui && typeof ui.t === 'function') return ui.t(key, params, fallback);
  if (typeof window !== 'undefined' && typeof window.t === 'function') return window.t(key, params, fallback);
  return fallback;
}

function _fdzIcon(name, fb) {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  return ui && ui.ICONS && ui.ICONS[name] ? ui.ICONS[name] : fb;
}

function _fdzParseLimit(rawAttr, fallback, parseFn) {
  if (rawAttr === null || rawAttr === undefined || String(rawAttr).trim() === '') {
    return fallback;
  }
  const n = parseFn(rawAttr);
  return Number.isFinite(n) && n >= 0 ? n : fallback;
}

function _fdzFormatBytes(bytes) {
  if (!Number.isFinite(bytes) || bytes <= 0) return '0 KB';
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

function _fdzFileMatchesAccept(file, acceptStr) {
  if (!acceptStr || !acceptStr.trim()) return true;
  const rules = acceptStr.split(',').map((r) => r.trim().toLowerCase()).filter(Boolean);
  if (!rules.length) return true;
  const fileName = (file.name || '').toLowerCase();
  const fileType = (file.type || '').toLowerCase();
  return rules.some((rule) => {
    if (rule === '*/*') return true;
    if (rule.startsWith('.')) return fileName.endsWith(rule);
    if (rule.endsWith('/*')) return fileType.startsWith(rule.slice(0, -1));
    return fileType === rule;
  });
}

function _fdzSyncNativeFiles(input) {
  input._isUpdating = true;
  try {
    if (typeof DataTransfer !== 'undefined') {
      const dt = new DataTransfer();
      (input._selectedFiles || []).forEach((f) => dt.items.add(f));
      input.files = dt.files;
    }
  } catch {}
  input._isUpdating = false;
}

function _fdzBuildItemRow({ ext, name, sizeLabel, index }, { uiSurface, uiAccent, ui }) {
  const item = document.createElement('div');
  item.className = 'ui-dropzone-item';
  if (uiSurface && ui) ui.applyClasses(item, uiSurface);

  const left = document.createElement('div');
  left.className = 'ui-dropzone-item-main';

  const badge = document.createElement('span');
  badge.className = 'ui-dropzone-badge';
  if (uiAccent && ui) ui.applyClasses(badge, uiAccent);
  badge.textContent = ext;

  const info = document.createElement('div');
  info.className = 'ui-dropzone-item-info';

  const nameSpan = document.createElement('div');
  nameSpan.className = 'ui-dropzone-item-name';
  nameSpan.textContent = name;

  const sizeSpan = document.createElement('div');
  sizeSpan.className = 'ui-dropzone-item-size';
  sizeSpan.textContent = sizeLabel;

  info.appendChild(nameSpan);
  info.appendChild(sizeSpan);
  left.appendChild(badge);
  left.appendChild(info);

  const removeBtn = document.createElement('button');
  removeBtn.type = 'button';
  removeBtn.className = 'ui-dropzone-remove';
  if (index !== undefined) removeBtn.dataset.fileIndex = String(index);
  removeBtn.innerHTML = _fdzIcon('close', _fdzCloseSvgFallback);
  removeBtn.setAttribute('aria-label', `${_fdzTr('remove_item', {}, 'Eliminar')} ${name}`);

  item.appendChild(left);
  item.appendChild(removeBtn);
  return item;
}

export function fileDropzone() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeDropzoneBound && window.__fmeDropzoneController) {
    window.__fmeDropzoneController.refresh();
    return window.__fmeDropzoneController;
  }

  const ui = window.FmeUi || null;

  function initDropzones() {
    document.querySelectorAll('.file-dropzone:not([data-dropzone-initialized])').forEach((input) => {
      if (!input.parentNode) return;
      input.dataset.dropzoneInitialized = 'true';
      input._selectedFiles = input.files && input.files.length ? Array.from(input.files) : [];
      input._isUpdating = false;

      const isMultiple = input.hasAttribute('multiple');
      const maxFiles = isMultiple
        ? _fdzParseLimit(input.getAttribute('data-max-files'), 5, (v) => Number.parseInt(v, 10))
        : 1;
      const maxSizeMb = _fdzParseLimit(input.getAttribute('data-max-size'), 10, (v) => Number.parseFloat(v));
      const maxBytes = maxSizeMb > 0 ? maxSizeMb * 1024 * 1024 : 0;
      const acceptAttr = input.getAttribute('accept') || '';
      const hintText = input.getAttribute('placeholder') || _fdzTr('dropzone_hint', {}, 'Arrastra archivos aquí o toca para seleccionar');
      const customSubtext = input.getAttribute('data-subtext') || '';
      const customBorderStyle = input.getAttribute('data-border-style') || '';
      const customMinHeight = input.getAttribute('data-min-height') || '';
      const customIconSize = Number.parseInt(input.getAttribute('data-icon-size') || '', 10);
      const uiTrigger = input.getAttribute('ui-trigger') || '';
      const uiSurface = input.getAttribute('ui-surface') || '';
      const uiAccent = input.getAttribute('ui-accent') || '';

      const wrap = document.createElement('div');
      wrap.className = 'ui-dropzone-wrap';
      if (ui && typeof ui.forwardInputClasses === 'function') {
        ui.forwardInputClasses(input, wrap);
      }
      if (ui) ui.copyUiVars(input, wrap);

      const area = document.createElement('div');
      area.className = 'ui-dropzone-area';
      area.setAttribute('role', 'button');
      area.setAttribute('tabindex', input.disabled ? '-1' : '0');
      area.setAttribute('aria-label', hintText);
      if (input.disabled) area.setAttribute('aria-disabled', 'true');
      if (customBorderStyle && /^(dashed|solid|dotted|none)$/i.test(customBorderStyle)) {
        area.style.setProperty('--ui-dropzone-border-style', customBorderStyle.toLowerCase());
      }
      if (customMinHeight && /^\d+$/.test(customMinHeight.trim())) {
        area.style.setProperty('--ui-dropzone-min-height', `${customMinHeight.trim()}px`);
      }
      if (uiTrigger && ui) ui.applyClasses(area, uiTrigger);

      const iconHolder = document.createElement('div');
      iconHolder.className = 'ui-dropzone-icon';
      iconHolder.innerHTML = _fdzIcon('upload', _fdzUploadSvgFallback);
      if (Number.isFinite(customIconSize) && customIconSize >= 12 && customIconSize <= 64) {
        const svgEl = iconHolder.querySelector('svg');
        if (svgEl) {
          svgEl.setAttribute('width', String(customIconSize));
          svgEl.setAttribute('height', String(customIconSize));
        }
      }

      const titleEl = document.createElement('div');
      titleEl.className = 'ui-dropzone-title';
      titleEl.textContent = hintText;

      const metaEl = document.createElement('div');
      metaEl.className = 'ui-dropzone-sub';
      if (customSubtext) {
        metaEl.textContent = customSubtext;
      } else {
        const metaParts = [];
        if (isMultiple && maxFiles > 0) metaParts.push(_fdzTr('files_many', { count: maxFiles }, `Máx. ${maxFiles} archivos`));
        if (maxSizeMb > 0) metaParts.push(`${maxSizeMb} MB`);
        if (acceptAttr) metaParts.push(acceptAttr);
        metaEl.textContent = metaParts.join(' · ');
      }

      area.appendChild(iconHolder);
      area.appendChild(titleEl);
      if (metaEl.textContent) area.appendChild(metaEl);

      const listEl = document.createElement('div');
      listEl.className = 'ui-dropzone-list is-empty';
      if (ui) ui.copyUiVars(input, listEl);

      wrap.appendChild(area);
      wrap.appendChild(listEl);
      input.insertAdjacentElement('afterend', wrap);

      const renderList = () => {
        listEl.innerHTML = '';
        const files = input._selectedFiles || [];
        listEl.classList.toggle('is-empty', files.length === 0);

        if (files.length === 0) {
          if (ui && typeof ui.detachFloatingScroll === 'function') {
            ui.detachFloatingScroll(listEl);
          }
          return;
        }

        const frag = document.createDocumentFragment();
        files.forEach((file, index) => {
          const extMatch = (file.name || '').match(/\.([a-zA-Z0-9]{1,6})$/);
          const row = _fdzBuildItemRow(
            {
              ext: extMatch ? extMatch[1].toUpperCase() : 'FILE',
              name: file.name,
              sizeLabel: _fdzFormatBytes(file.size),
              index
            },
            { uiSurface, uiAccent, ui }
          );
          frag.appendChild(row);
        });
        listEl.appendChild(frag);

        if (ui && typeof ui.attachFloatingScroll === 'function') {
          ui.attachFloatingScroll(listEl, input);
        }
      };

      // Delegación única para botones eliminar en listEl
      listEl.addEventListener('click', (e) => {
        const target = e.target;
        const remBtn = target && typeof target.closest === 'function' ? target.closest('.ui-dropzone-remove') : null;
        if (!remBtn) return;
        e.stopPropagation();
        const idx = Number.parseInt(remBtn.dataset.fileIndex || '-1', 10);
        if (idx >= 0 && idx < input._selectedFiles.length) {
          input._selectedFiles.splice(idx, 1);
          _fdzSyncNativeFiles(input);
          renderList();
          input.dispatchEvent(new Event('change', { bubbles: true }));
        }
      });

      const ingestFiles = (files) => {
        const list = Array.from(files || []);
        if (!list.length) return;

        if (!isMultiple) {
          const single = list[0];
          if (!_fdzFileMatchesAccept(single, acceptAttr)) {
            if (typeof window.toast === 'function') {
              window.toast(_fdzTr('file_type_error', {}, 'Tipo de archivo no permitido.'), 'warning');
            }
            return;
          }
          if (maxBytes > 0 && single.size > maxBytes) {
            if (typeof window.toast === 'function') {
              window.toast(
                _fdzTr('max_size_error', { max: maxSizeMb }, `El archivo supera el límite de ${maxSizeMb} MB.`),
                'warning'
              );
            }
            return;
          }
          input._selectedFiles = [single];
        } else {
          for (const file of list) {
            if (!_fdzFileMatchesAccept(file, acceptAttr)) {
              if (typeof window.toast === 'function') {
                window.toast(_fdzTr('file_type_error', {}, 'Tipo de archivo no permitido.'), 'warning');
              }
              continue;
            }
            if (maxFiles > 0 && input._selectedFiles.length >= maxFiles) {
              if (typeof window.toast === 'function') {
                window.toast(
                  _fdzTr('max_files_error', { max: maxFiles }, `Máximo ${maxFiles} archivo(s) permitido(s).`),
                  'warning'
                );
              }
              break;
            }
            if (maxBytes > 0 && file.size > maxBytes) {
              if (typeof window.toast === 'function') {
                window.toast(
                  _fdzTr('max_size_error', { max: maxSizeMb }, `El archivo supera el límite de ${maxSizeMb} MB.`),
                  'warning'
                );
              }
              continue;
            }
            const dup = input._selectedFiles.some(
              (f) => f.name === file.name && f.size === file.size && f.lastModified === file.lastModified
            );
            if (!dup) input._selectedFiles.push(file);
          }
        }

        _fdzSyncNativeFiles(input);
        renderList();
        input.dispatchEvent(new Event('change', { bubbles: true }));
      };

      area.addEventListener('click', () => {
        if (!input.disabled) input.click();
      });

      area.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          if (!input.disabled) input.click();
        }
      });

      let dragDepth = 0;
      area.addEventListener('dragenter', (e) => {
        e.preventDefault();
        dragDepth++;
        area.classList.add('is-dragover');
      });
      area.addEventListener('dragover', (e) => {
        e.preventDefault();
        area.classList.add('is-dragover');
      });
      area.addEventListener('dragleave', (e) => {
        if (e.relatedTarget && area.contains(e.relatedTarget)) return;
        dragDepth = Math.max(0, dragDepth - 1);
        if (dragDepth === 0 || !e.relatedTarget) {
          dragDepth = 0;
          area.classList.remove('is-dragover');
        }
      });
      area.addEventListener('dragend', () => {
        dragDepth = 0;
        area.classList.remove('is-dragover');
      });
      area.addEventListener('drop', (e) => {
        e.preventDefault();
        dragDepth = 0;
        area.classList.remove('is-dragover');
        if (e.dataTransfer && e.dataTransfer.files) {
          ingestFiles(e.dataTransfer.files);
        }
      });

      input.addEventListener('change', () => {
        if (input._isUpdating) return;
        ingestFiles(input.files);
      });

      const parentForm = input.form || input.closest('form');
      if (parentForm) {
        parentForm.addEventListener('reset', () => {
          input._selectedFiles = [];
          _fdzSyncNativeFiles(input);
          renderList();
        });
      }

      if (input._selectedFiles.length) {
        renderList();
      }

      input.addEventListener('fme:renderInlinePreview', (ev) => {
        const host = ev.detail && ev.detail.host;
        if (!host) return;

        if (ui && typeof ui.detachFloatingScroll === 'function') {
          const prev = host.querySelector('.ui-dropzone-list.is-inline-preview');
          if (prev) ui.detachFloatingScroll(prev);
        }

        const demoList = document.createElement('div');
        demoList.className = 'ui-dropzone-list is-inline-preview';
        if (ui) ui.copyUiVars(input, demoList);

        const samples = [
          { ext: 'PDF', name: 'contrato-servicio.pdf', sizeLabel: '1.42 MB' },
          { ext: 'PNG', name: 'comprobante-pago.png', sizeLabel: '420.5 KB' }
        ];
        samples.forEach((smp) => {
          demoList.appendChild(_fdzBuildItemRow(smp, { uiSurface, uiAccent, ui }));
        });

        host.innerHTML = '';
        host.appendChild(demoList);
        if (ui && typeof ui.attachFloatingScroll === 'function') {
          ui.attachFloatingScroll(demoList, input);
        }
      });
    });
  }

  if (ui && typeof ui.observeDynamic === 'function') {
    ui.observeDynamic(initDropzones);
  } else {
    initDropzones();
    document.addEventListener('previewUpdated', initDropzones);
  }

  const controller = {
    refresh: initDropzones,
    destroy: () => {
      window.__fmeDropzoneBound = false;
      delete window.__fmeDropzoneController;
    }
  };

  window.__fmeDropzoneBound = true;
  window.__fmeDropzoneController = controller;

  return controller;
}
