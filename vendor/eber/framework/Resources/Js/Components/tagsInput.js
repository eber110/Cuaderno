/**
 * Campo multi-etiqueta con píldoras táctiles, detección por delimitador, pegado en lote y límite configurable.
 *
 * @function tagsInput
 * @description Transforma `<input class="tags-input">` en contenedores `.ui-tags-box` con chips
 *              eliminables (`.ui-tag-chip`) y entrada integrada `.ui-tags-entry`. Sincroniza los
 *              valores únicos (insensible a mayúsculas) separados por `data-separator` en el input
 *              original para su envío normal en formularios. Soporta creación con `Enter`, tecla
 *              delimitadora, pérdida de foco (`blur`) y pegado múltiple (`Ctrl+V` con separadores),
 *              eliminación con `Backspace` sobre entrada vacía o botón `.ui-tag-remove`, aviso toast
 *              al superar `data-max-tags`, modo solo lectura (`disabled`/`readonly`) y `FloatingScroll`.
 *
 * @note Define `data-max-tags="0"` para permitir etiquetas ilimitadas; cualquier entero positivo limita
 *       la cantidad de chips y oculta `.ui-tags-entry` al alcanzar el tope mostrando un `toast` de alerta.
 * @note `ui-accent` inyecta clases utilitarias directamente sobre cada `.ui-tag-chip` generado (ej. `back-primary color-white`).
 *
 * @example
 * // @title Etiquetas técnicas precargadas con separador coma y límite máximo
 * // @desc Carga chips iniciales desde `value`, limita a 8 etiquetas y colorea las píldoras con `ui-accent`.
 * <input type="text"
 *        name="skills"
 *        class="tags-input"
 *        value="PHP,JavaScript,SQL,CSS"
 *        placeholder="Añade una tecnología y pulsa Enter o coma..."
 *        data-max-tags="8"
 *        data-separator=","
 *        ui-trigger="br8 p8"
 *        ui-accent="back-primary color-white">
 *
 * @example
 * // @title Correos separados por punto y coma sin límite y estado solo lectura
 * // @desc Cambia el delimitador a `;`, desactiva el tope (`0`) y muestra otro bloque de lectura únicamente.
 * <div class="flex-column gap15">
 *   <input type="text"
 *          name="destinatarios"
 *          class="tags-input"
 *          value="ana@empresa.com;luis@empresa.com"
 *          placeholder="Pega una lista separada por ;"
 *          data-separator=";"
 *          data-max-tags="0">
 *   <input type="text"
 *          name="etiquetas_fijas"
 *          class="tags-input"
 *          value="Producción,Verificado,v2"
 *          readonly>
 * </div>
 *
 * @example
 * // @title Registro en jsConfig.json y reacción a cambios de etiquetas
 * // @desc Habilita `tagsInput` globalmente y escucha `change` sobre el `<input>` sincronizado.
 * // En jsConfig.json -> functions.defer:
 * // "tagsInput": []
 *
 * import { tagsInput } from './Components/tagsInput.js';
 * const tagsCtrl = tagsInput();
 * document.querySelector('[name="skills"]')?.addEventListener('change', (ev) => {
 *   console.log('Etiquetas actuales:', ev.target.value.split(','));
 * });
 *
 * @css .tags-input - Clase requerida en el `<input>` origen que mantiene la cadena final serializada
 * @css .ui-tags-box - Contenedor visual interactivo generado inmediatamente después del `<input>`
 * @css .ui-tag-chip - Cada píldora/etiqueta renderizada con su texto y botón de borrado
 * @css .ui-tag-remove - Botón de eliminación dentro de cada chip con icono SVG
 * @css .ui-tags-entry - Campo de texto interno donde el usuario teclea o pega nuevas etiquetas
 * @css .is-hidden - Oculta `.ui-tags-entry` cuando está deshabilitado o se alcanzó `data-max-tags`
 *
 * @attribute data-separator - Carácter separador entre etiquetas al serializar y pegar en lote (default: `','`)
 * @attribute data-max-tags - Tope de etiquetas permitidas; usar `'0'` para ilimitadas (default: `'10'`)
 * @attribute placeholder - Texto de ayuda mostrado dentro de `.ui-tags-entry` (opcional)
 * @attribute disabled - Deshabilita edición y oculta botones `.ui-tag-remove` (opcional)
 * @attribute readonly - Mantiene las etiquetas legibles impidiendo altas o bajas (opcional)
 * @attribute ui-trigger - Clases CSS aplicadas al contenedor `.ui-tags-box` (opcional)
 * @attribute ui-accent - Clases CSS aplicadas individualmente a cada chip `.ui-tag-chip` (opcional)
 * @attribute data-tags-initialized - Atributo interno `'true'` para impedir doble montaje
 * @attribute data-tag-index - Índice de posición asignado a cada botón `.ui-tag-remove`
 *
 * @method refresh() - Inicializa campos `.tags-input` inyectados dinámicamente
 * @method destroy() - Limpia las referencias y banderas globales del controlador
 *
 * @requires uiFormUtils - Copia de variables `--ui-*`, `forwardInputClasses` y `FloatingScroll` (opcional)
 * @returns {{ refresh: Function, destroy: Function }} Controlador de etiquetas
 */

const _tagsCloseSvgFallback =
  '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">' +
  '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';

function _tagsTr(key, params = {}, fallback = '') {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  if (ui && typeof ui.t === 'function') return ui.t(key, params, fallback);
  if (typeof window !== 'undefined' && typeof window.t === 'function') return window.t(key, params, fallback);
  return fallback;
}

function _tagsAppendFromRaw(rawText, targetList, separator, maxTags, onMaxReached) {
  const candidates = String(rawText || '').split(separator);
  let added = false;

  for (const cand of candidates) {
    const clean = cand.trim();
    if (!clean) continue;
    if (targetList.some((tag) => tag.toLowerCase() === clean.toLowerCase())) continue;
    if (maxTags > 0 && targetList.length >= maxTags) {
      if (typeof onMaxReached === 'function') onMaxReached();
      break;
    }
    targetList.push(clean);
    added = true;
  }

  return added;
}

export function tagsInput() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeTagsBound && window.__fmeTagsController) {
    window.__fmeTagsController.refresh();
    return window.__fmeTagsController;
  }

  const ui = window.FmeUi || null;
  const iconClose = ui && ui.ICONS && ui.ICONS.close ? ui.ICONS.close : _tagsCloseSvgFallback;

  function initTagsInputs() {
    document.querySelectorAll('.tags-input:not([data-tags-initialized])').forEach((input) => {
      if (!input.parentNode) return;
      input.dataset.tagsInitialized = 'true';

      const separator = input.getAttribute('data-separator') || ',';
      const maxTagsRaw = Number.parseInt(input.getAttribute('data-max-tags') || '10', 10);
      const maxTags = Number.isFinite(maxTagsRaw) && maxTagsRaw > 0 ? maxTagsRaw : 0;
      const isDisabled = input.disabled || input.readOnly;
      const placeholder = input.getAttribute('placeholder') || _tagsTr('add_tag', {}, 'Añadir etiqueta...');
      const uiTrigger = input.getAttribute('ui-trigger') || '';
      const uiAccent = input.getAttribute('ui-accent') || '';

      const box = document.createElement('div');
      box.className = 'ui-tags-box';
      if (ui && typeof ui.forwardInputClasses === 'function') {
        ui.forwardInputClasses(input, box);
      }
      if (ui) {
        ui.copyUiVars(input, box);
        if (uiTrigger) ui.applyClasses(box, uiTrigger);
      }

      const entry = document.createElement('input');
      entry.type = 'text';
      entry.className = 'ui-tags-entry';
      entry.placeholder = placeholder;
      entry.disabled = isDisabled;
      entry.setAttribute('autocomplete', 'off');
      entry.setAttribute('aria-label', placeholder);

      box.appendChild(entry);
      input.insertAdjacentElement('afterend', box);

      if (ui && typeof ui.attachFloatingScroll === 'function') {
        ui.attachFloatingScroll(box, input);
      }

      const tags = [];

      const syncInput = (emit = true) => {
        input.value = tags.join(separator);
        if (emit) {
          input.dispatchEvent(new Event('input', { bubbles: true }));
          input.dispatchEvent(new Event('change', { bubbles: true }));
        }
      };

      const renderChips = () => {
        box.querySelectorAll('.ui-tag-chip').forEach((chip) => chip.remove());

        const frag = document.createDocumentFragment();
        tags.forEach((tag, index) => {
          const chip = document.createElement('span');
          chip.className = 'ui-tag-chip';
          if (uiAccent && ui) ui.applyClasses(chip, uiAccent);

          const labelSpan = document.createElement('span');
          labelSpan.textContent = tag;
          chip.appendChild(labelSpan);

          if (!isDisabled) {
            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'ui-tag-remove';
            removeBtn.dataset.tagIndex = String(index);
            removeBtn.innerHTML = iconClose;
            removeBtn.setAttribute('aria-label', `${_tagsTr('remove_item', {}, 'Eliminar')} ${tag}`);
            chip.appendChild(removeBtn);
          }

          frag.appendChild(chip);
        });

        box.insertBefore(frag, entry);

        const atLimit = maxTags > 0 && tags.length >= maxTags;
        entry.classList.toggle('is-hidden', isDisabled || atLimit);
        if (box.__floatingScrollInstance) {
          box.__floatingScrollInstance.refresh();
        }
      };

      const warnMax = () => {
        if (typeof window.toast === 'function') {
          window.toast(_tagsTr('max_tags_error', { max: maxTags }, `Máximo ${maxTags} etiqueta(s).`), 'warning');
        }
      };

      const addTagFromRaw = (rawText) => {
        if (isDisabled) return;
        if (_tagsAppendFromRaw(rawText, tags, separator, maxTags, warnMax)) {
          renderChips();
          syncInput(true);
        }
      };

      _tagsAppendFromRaw(input.value, tags, separator, maxTags, null);
      renderChips();
      syncInput(false);

      // Delegación única para eliminar chips o enfocar el campo
      box.addEventListener('click', (e) => {
        const target = e.target;
        const removeBtn = target && typeof target.closest === 'function' ? target.closest('.ui-tag-remove') : null;
        if (removeBtn && !isDisabled) {
          e.stopPropagation();
          const idx = Number.parseInt(removeBtn.dataset.tagIndex || '-1', 10);
          if (idx >= 0 && idx < tags.length) {
            tags.splice(idx, 1);
            renderChips();
            syncInput(true);
            entry.focus();
          }
          return;
        }

        if (!isDisabled && !entry.classList.contains('is-hidden')) {
          entry.focus();
        }
      });

      entry.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === separator) {
          if (entry.value.trim() !== '') {
            e.preventDefault();
            addTagFromRaw(entry.value);
            entry.value = '';
          } else if (e.key === separator) {
            e.preventDefault();
          }
        } else if (e.key === 'Backspace' && entry.value === '' && tags.length > 0) {
          tags.pop();
          renderChips();
          syncInput(true);
        }
      });

      entry.addEventListener('input', () => {
        if (separator && entry.value.includes(separator)) {
          addTagFromRaw(entry.value);
          entry.value = '';
        }
      });

      entry.addEventListener('paste', (e) => {
        const pasted = (e.clipboardData && typeof e.clipboardData.getData === 'function')
          ? e.clipboardData.getData('text')
          : '';
        if (pasted && separator && pasted.includes(separator)) {
          e.preventDefault();
          const combined = `${entry.value || ''}${pasted}`;
          addTagFromRaw(combined);
          entry.value = '';
        }
      });

      entry.addEventListener('blur', () => {
        if (entry.value.trim() !== '') {
          addTagFromRaw(entry.value);
          entry.value = '';
        }
      });
    });
  }

  if (ui && typeof ui.observeDynamic === 'function') {
    ui.observeDynamic(initTagsInputs);
  } else {
    initTagsInputs();
    document.addEventListener('previewUpdated', initTagsInputs);
  }

  const controller = {
    refresh: initTagsInputs,
    destroy: () => {
      window.__fmeTagsBound = false;
      delete window.__fmeTagsController;
    }
  };

  window.__fmeTagsBound = true;
  window.__fmeTagsController = controller;

  return controller;
}
