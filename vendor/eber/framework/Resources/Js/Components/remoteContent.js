/**
 * @function remoteContent
 * @description Controlador de conmutación de paneles remotos desacoplados (`.remote-btn[data-remote="id"]` → `.remote-container` → `.remote-content#id`). Permite que botones o enlaces ubicados en cualquier lugar de la página (cabecera, barra lateral, tarjetas o pies) muestren y oculten paneles específicos dentro de uno o varios `.remote-container` independientes sin acoplarse a `.vertical-menu`.
 *
 * Aislado por contenedor mediante `.closest('.remote-container')`, sincroniza el estado `.active` únicamente en los `.remote-btn` vinculados a los paneles de ese contenedor, soporta fundido GSAP opcional cuando `.remote-container` lleva `.animated` (limpiando `opacity` con `clearProps` y respetando `prefers-reduced-motion`) y emite `fme:remoteContentChanged` tras cada cambio.
 *
 * Sus estilos base en `Resources/Css/moduleJsStyle.css` usan `:where(.remote-btn)` y `:where(.remote-content.hidden)`, dejando libertad total a tus utilidades JIT sin `!important`.
 *
 * @note Durante la carga inicial (`_rcInitContainers`), cambia paneles al instante aunque exista `.animated`; las animaciones GSAP se activan únicamente en interacciones posteriores cuando el contenedor ya tiene `data-container-ready="true"`.
 * @note Marca el panel inicial visible con `.active` y los demás con `.hidden`; si ningún `.remote-content` trae `.active`, todos permanecen ocultos hasta pulsar un `.remote-btn` o llamar a `controller.show(id)`.
 * @note Totalmente compatible con `verticalMenu`: puedes tener botones `.remote-btn` fuera del menú lateral apuntando a los mismos paneles y ambos se sincronizan.
 *
 * @attribute data-remote="idPanel" - (Requerido en cada `.remote-btn`) ID del `.remote-content` dentro de algún `.remote-container` que se activará al hacer clic.
 * @attribute data-container-ready="true" - (Automático, generado en runtime) Indica que el `.remote-container` completó su inicialización y puede animar transiciones posteriores.
 *
 * @css .remote-btn - Clase activadora colocada en cualquier botón, enlace o pestaña desacoplada que disponga de `data-remote="idPanel"`.
 * @css .remote-container - Contenedor padre que agrupa y aísla un conjunto de paneles `.remote-content`.
 * @css .remote-container.animated - Habilita transición GSAP de opacidad al cambiar entre paneles dentro de ese contenedor.
 * @css .remote-content - Cada panel de contenido individual identificado por un `id` único.
 * @css .active - Estado añadido tanto al `.remote-btn` seleccionado como al `.remote-content` visible.
 * @css .hidden - Estado añadido automáticamente a los `.remote-content` inactivos (`display: none`).
 *
 * @method remoteContent() - Inicializa los contenedores existentes, enlaza delegación de clic y retorna `{ show, refresh, destroy }`.
 * @method controller.show(targetId, animate) - Muestra programáticamente el panel `#targetId` (pasa `animate = false` para cambiar sin transición GSAP).
 * @method controller.refresh() - Re-escanea `.remote-container` y `.remote-btn` tras insertar paneles nuevos vía AJAX.
 * @method controller.destroy() - Remueve listeners globales y limpia `window.__fmeRemoteContentBound` / `window.__fmeRemoteContentController`.
 *
 * @event fme:remoteContentChanged - [emite] Disparado en el `.remote-container` (`bubbles: true`) al cambiar de panel; `event.detail` contiene `{ targetId, container, button, content }`.
 * @event contentUpdated - [escucha] Ejecuta `refresh()` cuando se agregan nodos al DOM.
 * @event remoteContentUpdated - [escucha] Ejecuta `refresh()` cuando una carga remota inserta nuevos paneles.
 * @event previewUpdated - [escucha] Ejecuta `refresh()` al actualizar vistas parciales.
 *
 * @requires gsap - GreenSock Animation Platform (opcional; solo usada si `.remote-container` lleva `.animated`).
 *
 * @example
 * <!-- Navegación desacoplada con 3 botones remotos y paneles animados -->
 * <!-- @desc Los botones están fuera del .remote-container y conmutan paneles suavemente sin acoplarse a verticalMenu. -->
 * <div class="flex-row gap10 mb15">
 *   <button type="button" class="remote-btn active p10 br8 border1" data-remote="secResumen">Resumen</button>
 *   <button type="button" class="remote-btn p10 br8 border1" data-remote="secActividad">Actividad</button>
 *   <button type="button" class="remote-btn p10 br8 border1" data-remote="secAjustes">Ajustes</button>
 * </div>
 *
 * <div class="remote-container animated back1 p20 br12 border1">
 *   <section id="secResumen" class="remote-content active">Métricas generales de la cuenta.</section>
 *   <section id="secActividad" class="remote-content hidden">Registro reciente de accesos y cambios.</section>
 *   <section id="secAjustes" class="remote-content hidden">Preferencias avanzadas de notificación.</section>
 * </div>
 *
 * @example
 * <!-- Dos contenedores independientes en la misma página con múltiples botones sincronizados -->
 * <!-- @desc Cada .remote-container aísla sus propios paneles y sincroniza múltiples .remote-btn que apunten al mismo ID. -->
 * <div class="grid col-2 gap20">
 *   <div>
 *     <button type="button" class="remote-btn" data-remote="izqA">Panel Izq A</button>
 *     <button type="button" class="remote-btn" data-remote="izqB">Panel Izq B</button>
 *     <div class="remote-container mt10">
 *       <div id="izqA" class="remote-content active">Contenido Izq A</div>
 *       <div id="izqB" class="remote-content hidden">Contenido Izq B</div>
 *     </div>
 *   </div>
 *   <div>
 *     <button type="button" class="remote-btn" data-remote="derA">Panel Der A</button>
 *     <button type="button" class="remote-btn" data-remote="derB">Panel Der B</button>
 *     <div class="remote-container mt10">
 *       <div id="derA" class="remote-content active">Contenido Der A</div>
 *       <div id="derB" class="remote-content hidden">Contenido Der B</div>
 *     </div>
 *   </div>
 * </div>
 *
 * @example
 * // Escuchar fme:remoteContentChanged y cambiar de panel desde JS con show()
 * // @desc Carga contenido dinámico bajo demanda cuando se activa un panel remoto por primera vez.
 * const rcCtrl = remoteContent();
 * document.addEventListener('fme:remoteContentChanged', async (e) => {
 *   const { targetId, content } = e.detail;
 *   if (targetId === 'secActividad' && !content.dataset.loaded) {
 *     content.dataset.loaded = '1';
 *     content.innerHTML = await httpRequest('/api/actividad-html');
 *   }
 * });
 * // Cambiar al panel de Ajustes programáticamente:
 * // rcCtrl.show('secAjustes', true);
 *
 * @returns {{ show: Function, refresh: Function, destroy: Function }} Controlador singleton de contenido remoto.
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
