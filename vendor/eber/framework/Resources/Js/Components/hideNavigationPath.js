/**
 * @function hideNavigationPath
 * @scope global
 * @description Oculta las URLs de destino en la barra de estado inferior del navegador removiendo el atributo `href` de los enlaces `<a>` en reposo y guardando su ruta en `data-href`. Utiliza delegación O(1) en `document` (sin listeners individuales por enlace), restaura `href` temporalmente durante interacciones reales (`mousedown`, `contextmenu`, `focusin`, `dragstart`, `Ctrl/Shift/Meta+Click`), soporta clic central (`auxclick`), navegación por teclado (`Enter`/`Espacio`) y `MutationObserver` agrupado con `requestAnimationFrame` para enlaces añadidos dinámicamente.
 *
 * Por seguridad y compatibilidad funcional, omite automáticamente enlaces con atributo `download`, anclas `#...`, esquemas `javascript:`, `mailto:`, `tel:` y `sms:`. Cuando navega a `target="_blank"` o con botón central del ratón, abre la nueva pestaña con `'noopener,noreferrer'`.
 *
 * En CSS (`Resources/Css/moduleJsStyle.css`), `:where(a[data-href])` asigna `cursor: pointer` con especificidad `(0,0,0)` sin alterar estilos inline.
 *
 * @note Al remover `href` mientras el enlace está en reposo, las pseudoclases CSS nativas que dependen del atributo (`a:link`, `a:visited`, `a[href]`) no coinciden hasta que el usuario interactúa; estila tus enlaces por clase (ej. `.nav-link`, `a[data-href]`) en lugar de `a[href]`.
 * @note Si mantienes pulsado `Ctrl`, `Shift` o `Cmd/Meta` al hacer clic, restaura `href` antes de que el navegador procese el evento para permitir "Abrir en nueva pestaña" nativamente.
 * @note Añade `tabindex="0"` automáticamente si el enlace no tiene `tabindex`, asegurando accesibilidad por teclado tras quitar `href`.
 *
 * @attribute data-href="url" - (Automático, generado en runtime) Almacena la URL original extraída de `href` mientras el enlace está en reposo.
 * @attribute download - (Nativo HTML, respetado) Los enlaces `<a href="..." download>` se excluyen automáticamente de la conversión para no interferir con descargas directas.
 * @attribute target="_blank" - (Nativo HTML, respetado) Cuando está presente, la navegación ejecuta `window.open(url, '_blank', 'noopener,noreferrer')`.
 * @attribute data-secure-link-bound="true" - (Automático, generado en runtime) Marca los enlaces `<a>` ya procesados para evitar re-conversión.
 *
 * @method hideNavigationPath() - Convierte todos los `a[href]` elegibles del DOM, activa el `MutationObserver` y listeners delegados, y retorna `{ refresh, destroy }`.
 * @method controller.refresh() - Re-escanea manualmente el documento buscando nuevos `a[href]` para protegerlos.
 * @method controller.destroy() - Desconecta el `MutationObserver`, cancela `rAF` pendientes y remueve todos los listeners globales.
 *
 * @example
 * <!-- Barra de navegación y tarjetas con enlaces protegidos y excepciones omitidas -->
 * <!-- @desc Protege rutas internas y externas target="_blank", mientras omite automáticamente anclas #, descargas, mailto: y tel:. -->
 * <nav class="flex-row gap15 p15 back1">
 *   <a href="/catalogo" class="color2 bold600">Catálogo</a>
 *   <a href="/panel/reportes" class="color2 bold600">Reportes</a>
 *   <a href="https://docs.ejemplo.com" target="_blank" class="color2">Documentación externa</a>
 *   <a href="/archivos/brochure.pdf" download class="color2">Descargar PDF (omitido)</a>
 *   <a href="mailto:soporte@ejemplo.com" class="color2">Email (omitido)</a>
 *   <a href="tel:+56912345678" class="color2">Teléfono (omitido)</a>
 *   <a href="#contacto" class="color2">Ir abajo (omitido)</a>
 * </nav>
 *
 * @example
 * // Estilo CSS recomendado para enlaces protegidos sin depender de a[href]
 * // @desc Evita perder cursor o color al remover href en reposo usando selectores de clase o a[data-href].
 * a[data-href],
 * .nav-link {
 *   color: var(--text-primary, #0f172a);
 *   text-decoration: none;
 *   transition: color 0.15s ease;
 * }
 * a[data-href]:hover {
 *   color: var(--back-color6, #2563eb);
 * }
 *
 * @example
 * // Activación en jsConfig.json y refresco tras contenido AJAX
 * // @desc Aunque el MutationObserver detecta nodos nuevos automáticamente, refresh() permite forzar un escaneo síncrono.
 * // jsConfig.json: { "functions": { "defer": { "hideNavigationPath": [] } } }
 *
 * const hnpCtrl = hideNavigationPath();
 * // Si desactivas temporalmente en una vista de impresión o testing:
 * // hnpCtrl.destroy();
 *
 * @returns {{ refresh: Function, destroy: Function }} Controlador singleton del módulo.
 */

const _hnpRemoveTimers = typeof WeakMap !== 'undefined' ? new WeakMap() : null;

function _hnpShouldSkip(link) {
  if (!link || link.hasAttribute('download')) return true;
  const originalHref = link.getAttribute('href');
  if (!originalHref) return true;

  const lower = originalHref.trim().toLowerCase();
  return (
    !lower ||
    lower.startsWith('#') ||
    lower.startsWith('javascript:') ||
    lower.startsWith('mailto:') ||
    lower.startsWith('tel:') ||
    lower.startsWith('sms:')
  );
}

function _hnpConvertLink(link) {
  if (!link || (link.dataset && link.dataset.secureLinkBound)) return;
  if (_hnpShouldSkip(link)) return;

  const originalHref = link.getAttribute('href');
  link.dataset.secureLinkBound = 'true';
  link.dataset.href = originalHref;

  if (!link.hasAttribute('tabindex')) {
    link.setAttribute('tabindex', '0');
  }

  link.removeAttribute('href');
}

function _hnpScanRoot(root) {
  if (!root || typeof root.querySelectorAll !== 'function') return;
  if (root.tagName === 'A' && root.hasAttribute('href')) {
    _hnpConvertLink(root);
  }
  root.querySelectorAll('a[href]').forEach(_hnpConvertLink);
}

function _hnpCancelTimer(link) {
  if (!_hnpRemoveTimers) return;
  const timerId = _hnpRemoveTimers.get(link);
  if (timerId) {
    clearTimeout(timerId);
    _hnpRemoveTimers.delete(link);
  }
}

function _hnpRestoreHref(link) {
  if (!link || !link.dataset || !link.dataset.href) return;
  _hnpCancelTimer(link);
  link.setAttribute('href', link.dataset.href);
}

function _hnpRemoveHref(link) {
  if (!link || !link.dataset || !link.dataset.href) return;
  _hnpCancelTimer(link);
  if (document.activeElement === link) return;
  link.removeAttribute('href');
}

function _hnpNavigateLink(link, forceNewTab = false) {
  const url = link && link.dataset ? link.dataset.href : '';
  if (!url) return;

  if (forceNewTab || link.getAttribute('target') === '_blank') {
    window.open(url, '_blank', 'noopener,noreferrer');
  } else {
    window.location.href = url;
  }
}

export function hideNavigationPath() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeHideNavBound && window.__fmeHideNavController) {
    window.__fmeHideNavController.refresh();
    return window.__fmeHideNavController;
  }

  const getProtectedLink = (target) => {
    if (!target || typeof target.closest !== 'function') return null;
    const link = target.closest('a[data-href]');
    return link || null;
  };

  const onRestoreEvent = (e) => {
    const link = getProtectedLink(e.target);
    if (link) _hnpRestoreHref(link);
  };

  const onMouseUp = (e) => {
    const link = getProtectedLink(e.target);
    if (!link || !_hnpRemoveTimers) return;
    _hnpCancelTimer(link);
    const id = setTimeout(() => {
      _hnpRemoveTimers.delete(link);
      _hnpRemoveHref(link);
    }, 100);
    _hnpRemoveTimers.set(link, id);
  };

  const onMouseOut = (e) => {
    const link = getProtectedLink(e.target);
    if (!link) return;
    if (e.relatedTarget && link.contains(e.relatedTarget)) return;
    _hnpRemoveHref(link);
  };

  const onFocusOut = (e) => {
    const link = getProtectedLink(e.target);
    if (!link) return;
    if (e.relatedTarget && link.contains(e.relatedTarget)) return;
    _hnpCancelTimer(link);
    link.removeAttribute('href');
  };

  const onClick = (e) => {
    const link = getProtectedLink(e.target);
    if (!link) return;

    if (e.ctrlKey || e.shiftKey || e.metaKey) {
      _hnpRestoreHref(link);
      return;
    }

    e.preventDefault();
    _hnpNavigateLink(link, false);
  };

  const onAuxClick = (e) => {
    if (e.button !== 1) return;
    const link = getProtectedLink(e.target);
    if (!link) return;
    e.preventDefault();
    _hnpNavigateLink(link, true);
  };

  const onKeyDown = (e) => {
    if (e.key !== 'Enter' && e.key !== ' ') return;
    const link = getProtectedLink(e.target);
    if (!link) return;
    e.preventDefault();
    _hnpNavigateLink(link, false);
  };

  document.addEventListener('mousedown', onRestoreEvent);
  document.addEventListener('contextmenu', onRestoreEvent);
  document.addEventListener('focusin', onRestoreEvent);
  document.addEventListener('dragstart', onRestoreEvent);
  document.addEventListener('mouseup', onMouseUp);
  document.addEventListener('mouseout', onMouseOut);
  document.addEventListener('focusout', onFocusOut);
  document.addEventListener('click', onClick);
  document.addEventListener('auxclick', onAuxClick);
  document.addEventListener('keydown', onKeyDown);

  let observer = null;
  let pendingNodes = [];
  let scanRaf = null;

  if (typeof MutationObserver !== 'undefined' && document.body) {
    observer = new MutationObserver((mutations) => {
      mutations.forEach((mutation) => {
        mutation.addedNodes.forEach((node) => {
          if (node && node.nodeType === 1) {
            pendingNodes.push(node);
          }
        });
      });

      if (pendingNodes.length && scanRaf === null && typeof window.requestAnimationFrame === 'function') {
        scanRaf = window.requestAnimationFrame(() => {
          scanRaf = null;
          const batch = pendingNodes;
          pendingNodes = [];
          batch.forEach(_hnpScanRoot);
        });
      }
    });

    observer.observe(document.body, { childList: true, subtree: true });
  }

  const refresh = () => {
    _hnpScanRoot(document);
  };

  const controller = {
    refresh,
    destroy: () => {
      document.removeEventListener('mousedown', onRestoreEvent);
      document.removeEventListener('contextmenu', onRestoreEvent);
      document.removeEventListener('focusin', onRestoreEvent);
      document.removeEventListener('dragstart', onRestoreEvent);
      document.removeEventListener('mouseup', onMouseUp);
      document.removeEventListener('mouseout', onMouseOut);
      document.removeEventListener('focusout', onFocusOut);
      document.removeEventListener('click', onClick);
      document.removeEventListener('auxclick', onAuxClick);
      document.removeEventListener('keydown', onKeyDown);
      if (observer) observer.disconnect();
      if (scanRaf !== null && typeof window.cancelAnimationFrame === 'function') {
        window.cancelAnimationFrame(scanRaf);
        scanRaf = null;
      }
      pendingNodes = [];
      window.__fmeHideNavBound = false;
      delete window.__fmeHideNavController;
    }
  };

  window.__fmeHideNavBound = true;
  window.__fmeHideNavController = controller;

  refresh();

  return controller;
}
