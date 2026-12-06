/**
 * Componente Remote Content - Módulo de pestañas/contenidos desacoplados.
 * Soporta transiciones animadas con GSAP si el contenedor tiene la clase 'animated'.
 *
 * @function remoteContent
 * @description Activa la navegación de contenidos remotos mediante botones (.remote-btn)
 *              desacoplados que muestran/ocultan paneles (.remote-content) dentro
 *              de contenedores (.remote-container) mediante el atributo data-remote.
 *
 * @example
 * // HTML - Botones en el sidebar
 * <p class="remote-btn" data-remote="tab-1">Cabecera</p>
 * <p class="remote-btn" data-remote="tab-2">Fondo</p>
 *
 * // HTML - Contenedor y contenidos en la zona principal
 * <div class="remote-container animated">
 *   <div id="tab-1" class="remote-content active">Contenido 1</div>
 *   <div id="tab-2" class="remote-content hidden">Contenido 2</div>
 * </div>
 *
 * @css .remote-btn       - El botón gatillo
 * @css .remote-container - El contenedor de contenidos
 * @css .remote-content   - El panel de contenido individual
 * @css .active           - Estado activo
 * @css .hidden           - Estado oculto
 *
 * @requires gsap - GreenSock Animation Platform (opcional)
 * @returns {{ show: Function, refresh: Function, destroy: Function }} Controlador de contenido remoto
 */

const _rcAnimConfig = {
  duration: 0.25,
  ease: 'power1.inOut'
};

let _rcReducedMotionQuery = null;

function _rcGetGsap() {
  return typeof gsap !== 'undefined' ? gsap : null;
}

function _rcPrefersReducedMotion() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_rcReducedMotionQuery) {
    _rcReducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
  }
  return _rcReducedMotionQuery.matches;
}

function _rcOwnContents(container) {
  return Array.from(container.querySelectorAll('.remote-content')).filter(
    (panel) => panel.closest('.remote-container') === container
  );
}

function _rcStopContainerTweens(container, gsapRef) {
  if (!gsapRef) return;
  _rcOwnContents(container).forEach((panel) => {
    gsapRef.killTweensOf(panel);
  });
}

function _rcSyncButtons(container, targetId) {
  const contentIds = new Set(
    _rcOwnContents(container)
      .map((el) => el.id)
      .filter(Boolean)
  );

  document.querySelectorAll('.remote-btn').forEach((btn) => {
    const remote = btn.dataset ? btn.dataset.remote : '';
    if (!remote) return;
    if (remote === targetId) {
      btn.classList.add('active');
    } else if (contentIds.has(remote)) {
      btn.classList.remove('active');
    }
  });
}

function _rcSwitchInstant(container, targetContent) {
  const gsapRef = _rcGetGsap();
  _rcStopContainerTweens(container, gsapRef);

  _rcOwnContents(container).forEach((content) => {
    content.style.removeProperty('opacity');
    if (content === targetContent) {
      content.classList.remove('hidden');
      content.classList.add('active');
    } else {
      content.classList.remove('active');
      content.classList.add('hidden');
    }
  });
}

function _rcAnimateTransition(container, outContent, inContent, gsapRef) {
  _rcStopContainerTweens(container, gsapRef);

  _rcOwnContents(container).forEach((content) => {
    if (content !== outContent && content !== inContent) {
      content.classList.remove('active');
      content.classList.add('hidden');
      content.style.removeProperty('opacity');
    }
  });

  gsapRef.to(outContent, {
    opacity: 0,
    duration: _rcAnimConfig.duration * 0.6,
    ease: _rcAnimConfig.ease,
    onComplete: () => {
      outContent.classList.remove('active');
      outContent.classList.add('hidden');
      gsapRef.set(outContent, { clearProps: 'opacity' });

      inContent.classList.remove('hidden');
      inContent.classList.add('active');

      gsapRef.fromTo(
        inContent,
        { opacity: 0 },
        {
          opacity: 1,
          duration: _rcAnimConfig.duration,
          ease: _rcAnimConfig.ease,
          onComplete: () => {
            gsapRef.set(inContent, { clearProps: 'opacity' });
          }
        }
      );
    }
  });
}

function _rcShowTarget(targetId, triggerBtn = null, animate = true) {
  if (!targetId) return false;

  const targetContent = document.getElementById(targetId);
  if (!targetContent) return false;

  const container = targetContent.closest('.remote-container');
  if (!container) return false;

  const ownContents = _rcOwnContents(container);
  const currentActiveContent = ownContents.find((el) => el.classList.contains('active'));

  if (currentActiveContent === targetContent && !targetContent.classList.contains('hidden')) {
    return false;
  }

  _rcSyncButtons(container, targetId);

  const gsapRef = _rcGetGsap();
  const useAnimation =
    animate &&
    Boolean(gsapRef) &&
    container.classList.contains('animated') &&
    container.hasAttribute('data-container-ready') &&
    !_rcPrefersReducedMotion();

  if (useAnimation && currentActiveContent) {
    _rcAnimateTransition(container, currentActiveContent, targetContent, gsapRef);
  } else {
    _rcSwitchInstant(container, targetContent);
  }

  container.dispatchEvent(
    new CustomEvent('fme:remoteContentChanged', {
      bubbles: true,
      detail: {
        targetId,
        container,
        button: triggerBtn,
        content: targetContent
      }
    })
  );

  return true;
}

function _rcInitContainers() {
  const buttonsByRemote = new Map();
  document.querySelectorAll('.remote-btn').forEach((btn) => {
    const remote = btn.dataset ? btn.dataset.remote : '';
    if (!remote) return;
    if (!buttonsByRemote.has(remote)) {
      buttonsByRemote.set(remote, []);
    }
    buttonsByRemote.get(remote).push(btn);
  });

  document.querySelectorAll('.remote-container').forEach((container) => {
    const ownContents = _rcOwnContents(container);
    const activeContent = ownContents.find((el) => el.classList.contains('active')) || null;

    ownContents.forEach((content) => {
      content.style.removeProperty('opacity');
      if (content !== activeContent) {
        content.classList.add('hidden');
        content.classList.remove('active');
      } else {
        content.classList.remove('hidden');
        content.classList.add('active');
      }
    });

    if (activeContent && activeContent.id) {
      const matchingBtns = buttonsByRemote.get(activeContent.id);
      if (matchingBtns) {
        matchingBtns.forEach((btn) => btn.classList.add('active'));
      }
    }

    container.setAttribute('data-container-ready', 'true');
  });
}

export function remoteContent() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { show: () => false, refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeRemoteContentBound && window.__fmeRemoteContentController) {
    window.__fmeRemoteContentController.refresh();
    return window.__fmeRemoteContentController;
  }

  const onClick = (e) => {
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;

    const btn = target.closest('.remote-btn');
    if (!btn) return;

    const targetId = btn.dataset ? btn.dataset.remote : '';
    if (!targetId) return;

    _rcShowTarget(targetId, btn, true);
  };

  const onDynamicContent = () => {
    _rcInitContainers();
  };

  document.addEventListener('click', onClick);
  document.addEventListener('contentUpdated', onDynamicContent);
  document.addEventListener('remoteContentUpdated', onDynamicContent);
  document.addEventListener('previewUpdated', onDynamicContent);

  const controller = {
    show: (targetId, animate = true) => _rcShowTarget(targetId, null, animate),
    refresh: _rcInitContainers,
    destroy: () => {
      document.removeEventListener('click', onClick);
      document.removeEventListener('contentUpdated', onDynamicContent);
      document.removeEventListener('remoteContentUpdated', onDynamicContent);
      document.removeEventListener('previewUpdated', onDynamicContent);
      window.__fmeRemoteContentBound = false;
      delete window.__fmeRemoteContentController;
    }
  };

  window.__fmeRemoteContentBound = true;
  window.__fmeRemoteContentController = controller;

  _rcInitContainers();

  return controller;
}
