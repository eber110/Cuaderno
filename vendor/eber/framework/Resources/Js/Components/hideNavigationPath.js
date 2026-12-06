/**
 * Oculta las rutas de navegación en la barra de estado inferior del navegador.
 * Utiliza delegación O(1) en document y estilos CSS :where(a[data-href]) sin
 * modificar inline styles del enlace.
 *
 * Nota técnica: remover `href` en reposo desactiva temporalmente pseudoclases CSS
 * nativas basadas en atributo (:link, :visited, a[href]) mientras el enlace no
 * tiene interacción activa.
 *
 * @function hideNavigationPath
 * @description Remueve el atributo `href` en reposo almacenándolo en `data-href` para mantener limpia la barra de estado, restaurándolo en interacciones reales.
 *
 * @example
 * // HTML - Los enlaces estándar <a href> se protegen automáticamente al activar el módulo
 * <nav>
 *   <a href="/productos">Productos</a>
 *   <a href="/contacto" target="_blank">Contacto</a>
 * </nav>
 *
 * @attribute data-href - Almacena temporalmente la URL original del enlace mientras está en reposo
 *
 * @returns {{ refresh: Function, destroy: Function }} Controlador del módulo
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
