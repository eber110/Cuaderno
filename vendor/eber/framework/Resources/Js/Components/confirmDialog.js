/**
 * @function confirmDialog
 * @description Diálogo modal de confirmación asíncrono basado en `Promise<boolean>` (disponible también como `window.confirmDialog`). Permite reemplazar `window.confirm()` nativo con una interfaz accesible (`role="alertdialog"`, `aria-modal="true"`, trampa de foco `Tab`/`Shift+Tab`, cierre por `Escape` en pila LIFO y bloqueo de scroll del `body` con conteo de referencias).
 *
 * Todos sus estilos base en `Resources/Css/moduleJsStyle.css` usan `:where(.fme-confirm-*)` con especificidad `(0,0,0)` y soportan `prefers-reduced-motion`. Además, cada región del diálogo acepta clases adicionales (`overlayClass`, `dialogClass`, `titleClass`, `messageClass`, `actionsClass`, `confirmClass`, `cancelClass`) para aplicar utilidades JIT directamente desde JS sin `!important`.
 *
 * Cuando `danger: true`, enfoca automáticamente el botón de cancelación por seguridad y aplica `.fme-confirm-btn-danger` al botón de confirmación. Los textos omitidos toman sus valores traducidos mediante `t()` (`confirm_title`, `confirm_message`, `confirm_action`, `cancel`).
 *
 * @note Inserta título y mensaje mediante `textContent` (100 % seguro contra XSS).
 * @note Soporta múltiples diálogos apilados: mantiene una pila `_cdOpenStack` para que `Escape` cierre solo el diálogo superior y un contador `_cdLockCount` para no restaurar el scroll del `body` prematuramente.
 * @note Al cerrarse, devuelve automáticamente el foco teclado al elemento que disparó la acción si sigue conectado al DOM.
 *
 * @param {Object} [options={}] - Objeto de configuración del diálogo de confirmación.
 * @param {string} [options.title] - Encabezado principal del modal. Si se omite o es vacío, usa `t('confirm_title', {}, 'Confirmar acción')`.
 * @param {string} [options.message] - Texto explicativo de la acción y sus consecuencias. Si se omite o es vacío, usa `t('confirm_message', {}, '¿Estás seguro de que deseas continuar?')`.
 * @param {string} [options.confirmText] - Etiqueta del botón de confirmación. Por defecto usa `t('confirm_action', {}, 'Confirmar')`.
 * @param {string} [options.cancelText] - Etiqueta del botón de cancelación. Por defecto usa `t('cancel', {}, 'Cancelar')`.
 * @param {boolean} [options.danger=false] - Activa el estilo destructivo (`.fme-confirm-btn-danger`) y coloca el foco inicial en el botón Cancelar para prevenir confirmaciones accidentales en eliminaciones o revocaciones.
 * @param {boolean} [options.closeOnBackdrop=true] - Si es `true`, hacer clic fuera del cuadro del diálogo resuelve la promesa en `false`. Ponlo en `false` para decisiones obligatorias.
 * @param {string|Array<string>} [options.overlayClass=''] - Clases CSS o utilidades JIT adicionales aplicadas a `.fme-confirm-overlay` (ej. para ajustar blur o fondo del backdrop).
 * @param {string|Array<string>} [options.dialogClass=''] - Clases CSS adicionales aplicadas a `.fme-confirm-dialog` (ej. `'back1 br20 p25 max-w-500'`).
 * @param {string|Array<string>} [options.titleClass=''] - Clases CSS adicionales para el elemento `<h3>` del título (ej. `'x20 color2'`).
 * @param {string|Array<string>} [options.messageClass=''] - Clases CSS adicionales para el `<p>` del mensaje (ej. `'x15 text-muted'`).
 * @param {string|Array<string>} [options.actionsClass=''] - Clases CSS adicionales para el contenedor flex de botones `.fme-confirm-actions`.
 * @param {string|Array<string>} [options.confirmClass=''] - Clases CSS adicionales para el botón de confirmación (ej. `'back6 textw br10'`).
 * @param {string|Array<string>} [options.cancelClass=''] - Clases CSS adicionales para el botón de cancelación (ej. `'border2 br10'`).
 *
 * @css .fme-confirm-overlay - Overlay fijo de pantalla completa con `backdrop-filter`; recibe `.is-open` para animar la entrada.
 * @css .fme-confirm-dialog - Tarjeta centrada con `role="alertdialog"`, ancho máximo `440px` y animación de escala/traslación en `:where(.fme-confirm-dialog)`.
 * @css .fme-confirm-title - Encabezado `<h3>` del diálogo enlazado por `aria-labelledby`.
 * @css .fme-confirm-message - Párrafo `<p>` descriptivo enlazado por `aria-describedby`.
 * @css .fme-confirm-actions - Contenedor flex alineado a la derecha con los botones Cancelar y Confirmar.
 * @css .fme-confirm-cancel - Botón secundario de cancelación que resuelve la promesa a `false`.
 * @css .fme-confirm-accept - Botón principal de confirmación que resuelve la promesa a `true`.
 * @css .fme-confirm-btn-danger - Modificador aplicado al botón de aceptar cuando `options.danger === true` (usa `--danger`).
 *
 * @cssvar --body - (Defecto: #ffffff) Color de fondo del cuadro `.fme-confirm-dialog`.
 * @cssvar --text-primary - (Defecto: #111827) Color de texto del diálogo.
 * @cssvar --back-color6 - (Defecto: #2563eb) Color de fondo del botón `.fme-confirm-accept` en modo normal.
 * @cssvar --danger - (Defecto: #dc2626) Color de fondo del botón `.fme-confirm-btn-danger` cuando `danger: true`.
 * @cssvar --transition - (Defecto: 0.15s ease) Duración de transición hover de los botones.
 *
 * @method confirmDialog(options) - Abre el diálogo de confirmación y devuelve `Promise<boolean>` (`true` si el usuario confirma, `false` si cancela, pulsa `Escape` o hace clic en el backdrop). Disponible también en `window.confirmDialog`.
 *
 * @requires lang - Traducciones opcionales vía `t()` para las claves `confirm_title`, `confirm_message`, `confirm_action` y `cancel`.
 *
 * @example
 * // Confirmación destructiva asíncrona junto a httpRequest()
 * // @desc Protege una eliminación irreversible con danger: true, bloqueo de backdrop accidental y petición DELETE.
 * document.getElementById('btnEliminarCuenta').addEventListener('click', async () => {
 *   const confirmado = await confirmDialog({
 *     title: 'Eliminar proyecto',
 *     message: 'Se borrarán todos los archivos, sesiones y backups asociados. Esta acción no se puede deshacer.',
 *     confirmText: 'Sí, eliminar',
 *     cancelText: 'Conservar',
 *     danger: true,
 *     closeOnBackdrop: false
 *   });
 *
 *   if (!confirmado) return;
 *   await httpRequest('/api/proyectos/42', { method: 'DELETE' });
 * });
 *
 * @example
 * // Personalización visual con clases JIT y configuración en jsConfig.json
 * // @desc Aplica utilidades del proyecto directamente sobre el diálogo y botones sin escribir CSS adicional.
 * const publicar = await confirmDialog({
 *   title: 'Publicar cambios en producción',
 *   message: 'Los usuarios verán la nueva versión inmediatamente.',
 *   confirmText: 'Publicar ahora',
 *   dialogClass: 'back1 br20 p25',
 *   titleClass: 'x20 bold700',
 *   confirmClass: 'back-success textw br10 pl20 pr20',
 *   cancelClass: 'border2 br10'
 * });
 *
 * @example
 * // Uso con traducciones automáticas i18n (sin pasar textos fijos)
 * // @desc Si omites title, message, confirmText o cancelText, confirmDialog resuelve las claves desde lang.js (window.t).
 * const continuar = await confirmDialog({ danger: false });
 * if (continuar) {
 *   console.log('Usuario confirmó la acción estándar');
 * }
 *
 * @returns {Promise<boolean>} Promesa que resuelve a `true` al pulsar Confirmar o a `false` al cancelar/cerrar.
 */

const _cdTransitionFallbackMs = 200;
let _cdLockCount = 0;
let _cdSavedBodyOverflow = '';
let _cdIdCounter = 0;
const _cdOpenStack = [];

function _cdTranslate(key, fallback) {
  if (typeof t === 'function') {
    const val = t(key, {}, fallback);
    return val === key ? fallback : val;
  }
  if (typeof window !== 'undefined' && typeof window.t === 'function') {
    const val = window.t(key, {}, fallback);
    return val === key ? fallback : val;
  }
  return fallback;
}

function _cdPrefersReducedMotion() {
  return typeof window !== 'undefined'
    && typeof window.matchMedia === 'function'
    && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function _cdApplyClasses(el, extraClass) {
  if (!extraClass) return;
  const tokens = typeof extraClass === 'string'
    ? extraClass.trim().split(/\s+/).filter(Boolean)
    : (Array.isArray(extraClass) ? extraClass.map(String).map(s => s.trim()).filter(Boolean) : []);
  if (tokens.length > 0) {
    el.classList.add(...tokens);
  }
}

function _cdAcquireScrollLock() {
  if (!document.body) return;
  if (_cdLockCount === 0) {
    if (typeof window !== 'undefined' && window.FmeUi && typeof window.FmeUi.acquireScrollLock === 'function') {
      window.FmeUi.acquireScrollLock('fme-confirm-dialog');
    } else {
      _cdSavedBodyOverflow = document.body.style.overflow || '';
      document.body.style.overflow = 'hidden';
    }
  }
  _cdLockCount += 1;
}

function _cdReleaseScrollLock() {
  if (!document.body || _cdLockCount <= 0) return;
  _cdLockCount -= 1;
  if (_cdLockCount === 0) {
    if (typeof window !== 'undefined' && window.FmeUi && typeof window.FmeUi.releaseScrollLock === 'function') {
      window.FmeUi.releaseScrollLock('fme-confirm-dialog');
      _cdSavedBodyOverflow = '';
    } else {
      if (_cdSavedBodyOverflow) {
        document.body.style.overflow = _cdSavedBodyOverflow;
      } else {
        document.body.style.removeProperty('overflow');
      }
      _cdSavedBodyOverflow = '';
    }
  }
}

export function confirmDialog(options = {}) {
  const opts = (options && typeof options === 'object') ? options : {};
  const title = (opts.title !== undefined && opts.title !== null && String(opts.title) !== '')
    ? String(opts.title)
    : _cdTranslate('confirm_title', 'Confirmar acción');
  const message = (opts.message !== undefined && opts.message !== null && String(opts.message) !== '')
    ? String(opts.message)
    : _cdTranslate('confirm_message', '¿Estás seguro de que deseas continuar?');
  const confirmText = (opts.confirmText !== undefined && opts.confirmText !== null && String(opts.confirmText) !== '')
    ? String(opts.confirmText)
    : _cdTranslate('confirm_action', 'Confirmar');
  const cancelText = (opts.cancelText !== undefined && opts.cancelText !== null && String(opts.cancelText) !== '')
    ? String(opts.cancelText)
    : _cdTranslate('cancel', 'Cancelar');
  const isDanger = Boolean(opts.danger);
  const closeOnBackdrop = opts.closeOnBackdrop !== false;

  return new Promise((resolve) => {
    if (typeof document === 'undefined' || !document.body) {
      resolve(false);
      return;
    }

    const activeEl = document.activeElement;
    const previousFocus = (activeEl && typeof activeEl.focus === 'function' && activeEl !== document.body)
      ? activeEl
      : null;

    _cdIdCounter += 1;
    const uid = `fme-confirm-${_cdIdCounter}`;

    const overlay = document.createElement('div');
    overlay.className = 'fme-confirm-overlay';
    _cdApplyClasses(overlay, opts.overlayClass);

    const dialog = document.createElement('div');
    dialog.className = 'fme-confirm-dialog';
    _cdApplyClasses(dialog, opts.dialogClass);
    dialog.setAttribute('role', 'alertdialog');
    dialog.setAttribute('aria-modal', 'true');
    dialog.setAttribute('aria-labelledby', `${uid}-title`);
    dialog.setAttribute('aria-describedby', `${uid}-desc`);
    dialog.tabIndex = -1;

    const titleEl = document.createElement('h3');
    titleEl.id = `${uid}-title`;
    titleEl.className = 'fme-confirm-title';
    _cdApplyClasses(titleEl, opts.titleClass);
    titleEl.textContent = title;

    const descEl = document.createElement('p');
    descEl.id = `${uid}-desc`;
    descEl.className = 'fme-confirm-message';
    _cdApplyClasses(descEl, opts.messageClass);
    descEl.textContent = message;

    const actions = document.createElement('div');
    actions.className = 'fme-confirm-actions';
    _cdApplyClasses(actions, opts.actionsClass);

    const cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.className = 'fme-confirm-cancel';
    _cdApplyClasses(cancelBtn, opts.cancelClass);
    cancelBtn.textContent = cancelText;

    const confirmBtn = document.createElement('button');
    confirmBtn.type = 'button';
    confirmBtn.className = isDanger ? 'fme-confirm-accept fme-confirm-btn-danger' : 'fme-confirm-accept';
    _cdApplyClasses(confirmBtn, opts.confirmClass);
    confirmBtn.textContent = confirmText;

    actions.appendChild(cancelBtn);
    actions.appendChild(confirmBtn);
    dialog.appendChild(titleEl);
    dialog.appendChild(descEl);
    dialog.appendChild(actions);
    overlay.appendChild(dialog);
    document.body.appendChild(overlay);

    _cdAcquireScrollLock();
    _cdOpenStack.push(uid);

    let settled = false;
    let finalized = false;
    let finalResult = false;
    let openRaf1 = null;
    let openRaf2 = null;
    let closeTimer = null;

    function cancelOpenRafs() {
      if (typeof cancelAnimationFrame === 'function') {
        if (openRaf1 !== null) cancelAnimationFrame(openRaf1);
        if (openRaf2 !== null) cancelAnimationFrame(openRaf2);
      }
      openRaf1 = null;
      openRaf2 = null;
    }

    function onTransitionEnd(e) {
      if (e.target !== overlay || e.propertyName !== 'opacity') return;
      finalize(finalResult);
    }

    function finalize(result) {
      if (finalized) return;
      finalized = true;

      if (closeTimer !== null) {
        clearTimeout(closeTimer);
        closeTimer = null;
      }
      overlay.removeEventListener('transitionend', onTransitionEnd);

      if (overlay.parentNode) {
        overlay.remove();
      }
      _cdReleaseScrollLock();

      if (previousFocus && typeof previousFocus.focus === 'function' && (typeof document.contains !== 'function' || document.contains(previousFocus))) {
        previousFocus.focus();
      }

      resolve(result);
    }

    function cleanup(result) {
      if (settled) return;
      settled = true;
      finalResult = Boolean(result);

      cancelOpenRafs();
      document.removeEventListener('keydown', onKeyDown, true);
      const stackIdx = _cdOpenStack.indexOf(uid);
      if (stackIdx !== -1) {
        _cdOpenStack.splice(stackIdx, 1);
      }

      overlay.classList.remove('is-open');

      if (_cdPrefersReducedMotion()) {
        finalize(finalResult);
        return;
      }

      overlay.addEventListener('transitionend', onTransitionEnd);
      closeTimer = setTimeout(() => finalize(finalResult), _cdTransitionFallbackMs);
    }

    function onKeyDown(e) {
      if (_cdOpenStack[_cdOpenStack.length - 1] !== uid) {
        return;
      }

      if (e.key === 'Escape') {
        e.preventDefault();
        e.stopPropagation();
        cleanup(false);
        return;
      }

      if (e.key === 'Tab') {
        const focusable = [cancelBtn, confirmBtn];
        const idx = focusable.indexOf(document.activeElement);
        e.preventDefault();
        if (e.shiftKey) {
          const prev = idx <= 0 ? focusable[focusable.length - 1] : focusable[idx - 1];
          prev.focus();
        } else {
          const next = idx === -1 || idx >= focusable.length - 1 ? focusable[0] : focusable[idx + 1];
          next.focus();
        }
      }
    }

    cancelBtn.addEventListener('click', () => cleanup(false));
    confirmBtn.addEventListener('click', () => cleanup(true));
    overlay.addEventListener('click', (e) => {
      if (closeOnBackdrop && e.target === overlay) {
        cleanup(false);
      }
    });

    document.addEventListener('keydown', onKeyDown, true);

    const openDialog = () => {
      if (settled) return;
      overlay.classList.add('is-open');
      (isDanger ? cancelBtn : confirmBtn).focus();
    };

    if (_cdPrefersReducedMotion() || typeof requestAnimationFrame !== 'function') {
      openDialog();
    } else {
      openRaf1 = requestAnimationFrame(() => {
        openRaf1 = null;
        if (settled) return;
        openRaf2 = requestAnimationFrame(() => {
          openRaf2 = null;
          openDialog();
        });
      });
    }
  });
}

if (typeof window !== 'undefined') {
  window.confirmDialog = confirmDialog;
}
