/**
 * Input de Etiquetas / Chips Interactivos (.tags-input).
 * Convierte un input de texto en un campo multi-etiqueta con píldoras táctiles,
 * delegación única, `DocumentFragment`, concatenación segura en `paste` y `:where(.ui-tag-remove)`.
 *
 * @function tagsInput
 * @description Mejora inputs `.tags-input` sincronizando valores separados por delimitador
 *              en el input original para envío estándar de formularios.
 *
 * @example
 * <input type="text" name="tags" class="tags-input" value="PHP,JS" data-max-tags="8" data-separator=",">
 *
 * @css .ui-tags-box, .ui-tag-chip, .ui-tag-remove, .ui-tags-entry
 * @requires window.FmeUi (opcional, con respaldo integrado)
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
