/**
 * Sistema de listas reordenables Drag & Drop (mouse y táctil) con animación FLIP, auto-scroll y acordeón de bloques.
 *
 * @function sortableContent
 * @description Permite reordenar ítems directos `.sortable-item` dentro de contenedores `.sortable-container`
 *              o `[data-sortable]` con soporte completo para mouse (umbral `4 px`) y pantallas táctiles
 *              (retardo anti-scroll de `500 ms` con vibración háptica opcional), clon flotante posicionado por
 *              GPU (`translate3d`), transición FLIP optimizada en un único reflow para hermanos afectados,
 *              auto-scroll suave en los bordes del viewport o padre scrolleable y soporte de listas anidadas
 *              sin interferir entre sí. Integra gestión de bloques colapsables (`.content-block` o
 *              `[data-collapsible]`) suavizada con GSAP, reindexación automática de `name`/`id`/`for`/`data-*`,
 *              badge de estado `.sortable-sync-badge`, actualización optimista en vistas previas y emisión de
 *              eventos `sortableChange` y `sortableUpdated`.
 *
 * @note Únicamente los elementos agarrados desde `.drag-handle` o `[data-drag-handle]` inician el arrastre;
 *       se excluyen automáticamente clics sobre controles interactivos (`input`, `textarea`, `select`, `button`,
 *       `a`, `[contenteditable]`, `.checkbox-switch`).
 * @note El acordeón exclusivo de bloques persiste temporalmente el ID abierto en `sessionStorage`
 *       (`active_content_block_id`) y enfoca automáticamente el primer título en bloques recién añadidos.
 *
 * @example
 * // @title Lista de bloques editables colapsables con manijas drag-handle
 * // @desc Permite arrastrar bloques desde `[data-drag-handle]`, expandir uno a la vez y actualizar cabeceras en vivo.
 * <div class="sortable-container flex-column gap10" data-sortable="bloques" data-sortable-accordion="true">
 *   <article class="sortable-item content-block is-open" id="content-item-0" data-type="link">
 *     <header class="content-item-header" data-sortable-header="true">
 *       <span class="drag-handle" data-drag-handle="true">⋮⋮</span>
 *       <span class="item-title-label" data-sortable-title-label="true">Enlace - Documentación</span>
 *     </header>
 *     <div class="content-item-body" data-sortable-body="true">
 *       <input type="text" name="content[0][title]" value="Documentación" data-sortable-title-input="true">
 *     </div>
 *   </article>
 *   <article class="sortable-item content-block is-collapsed" id="content-item-1" data-type="link">
 *     <header class="content-item-header" data-sortable-header="true">
 *       <span class="drag-handle" data-drag-handle="true">⋮⋮</span>
 *       <span class="item-title-label" data-sortable-title-label="true">Enlace - Repositorio</span>
 *     </header>
 *     <div class="content-item-body" data-sortable-body="true">
 *       <input type="text" name="content[1][title]" value="Repositorio" data-sortable-title-input="true">
 *     </div>
 *   </article>
 * </div>
 *
 * @example
 * // @title Listas anidadas independientes usando data-sortable-list
 * // @desc `_scGetDirectItems` aísla los hijos directos de cada lista evitando que ítems internos se mezclen con el padre.
 * <div class="sortable-container" data-sortable="grupos">
 *   <div class="sortable-item card p15">
 *     <span class="drag-handle">⋮⋮</span> Grupo Principal A
 *     <ul class="sortable-container mt10" data-sortable-list="sub-a">
 *       <li class="sortable-item"><span class="drag-handle">⋮</span> Sub-elemento 1</li>
 *       <li class="sortable-item"><span class="drag-handle">⋮</span> Sub-elemento 2</li>
 *       <li class="sortable-item"><span class="drag-handle">⋮</span> Sub-elemento 3</li>
 *       <li class="sortable-item"><span class="drag-handle">⋮</span> Sub-elemento 4</li>
 *     </ul>
 *   </div>
 * </div>
 *
 * @example
 * // @title Registro en jsConfig.json, control expand/collapse y evento sortableChange
 * // @desc Activa `sortableContent` al cargar y sincroniza el nuevo orden hacia el servidor al recibir `sortableChange`.
 * // En jsConfig.json -> functions.defer:
 * // "sortableContent": []
 *
 * import { sortableContent } from './Components/sortableContent.js';
 * const scApi = sortableContent();
 * document.querySelector('[data-sortable="bloques"]')?.addEventListener('sortableChange', (ev) => {
 *   console.log('Nuevo orden en contenedor:', ev.detail.container, ev.detail.oldIndices);
 * });
 * scApi?.expand(document.getElementById('content-item-1'), true, true);
 *
 * @css .sortable-container - Selector principal que define un ámbito independiente de reordenamiento
 * @css #sortable-content-list - Lista especializada de bloques de contenido con sincronización optimista en vivo
 * @css #sortable-rrss-list - Lista especializada para reordenamiento de enlaces/iconos sociales
 * @css .sortable-item - Cada elemento movible directo perteneciente al contenedor padre más cercano
 * @css .drag-handle - Zona de agarre exclusiva permitida para iniciar el arrastre de un `.sortable-item`
 * @css .dragging - Aplicada al ítem original mientras su clon flotante está en movimiento
 * @css .is-drop-placeholder - Estilo de marcador hueco aplicado al ítem original en la lista
 * @css .sortable-floating-avatar - Clon flotante elevado en `document.body` siguiendo el puntero con `translate3d`
 * @css .is-sorting-items - Aplicada a `<body>` durante el arrastre para cursor/deshabilitar selección de texto
 * @css .content-block - Habilita apertura/cierre tipo acordeón en `.sortable-item`
 * @css .is-open - Estado expandido de un bloque `.content-block` o `[data-collapsible]`
 * @css .is-collapsed - Estado contraído que oculta `.content-item-body`
 * @css .content-item-header - Barra superior clickable que alterna entre `.is-open` y `.is-collapsed`
 * @css .content-item-body - Cuerpo colapsable animado al abrir o cerrar un bloque
 * @css .item-title-label - Texto en cabecera actualizado en tiempo real al editar títulos, URL o tipo
 * @css .sortable-sync-badge - Badge temporal insertado sobre la lista mostrando estado de guardado
 * @css .is-done - Estado verde de confirmación en `.sortable-sync-badge`
 * @css .is-error - Estado de error en `.sortable-sync-badge`
 * @css .is-leaving - Animación de salida aplicada antes de remover `.sortable-sync-badge`
 * @css .item-syncing - Marca temporal sobre el bloque movido mientras dura la transición de guardado
 *
 * @attribute data-sortable - Alternativa declarativa a `.sortable-container` para registrar la lista (opcional)
 * @attribute data-sortable-list - Selector atributo alternativo reconocido para sub-listas ordenables (opcional)
 * @attribute data-drag-handle - Alternativa declarativa a `.drag-handle` para habilitar el agarre (opcional)
 * @attribute data-collapsible - Alternativa a `.content-block` para permitir acordeón al hacer clic en cabecera (opcional)
 * @attribute data-sortable-accordion - Habilita restauración y persistencia de bloque abierto en listas genéricas (opcional)
 * @attribute data-sortable-header - Alternativa declarativa a `.content-item-header` (opcional)
 * @attribute data-sortable-body - Alternativa declarativa a `.content-item-body` (opcional)
 * @attribute data-sortable-title-label - Alternativa a `.item-title-label` para sincronizar título en vivo (opcional)
 * @attribute data-sortable-title-input - Alternativa a `input[name*="[title]"]` como fuente de título en tiempo real (opcional)
 * @attribute data-sortable-focus - Elemento enfocado automáticamente al expandir nuevos bloques añadidos (opcional)
 * @attribute data-sortable-add-btn - Botón cuyo clic guarda `open_new_block_on_load` en `sessionStorage` (opcional)
 * @attribute data-type - Tipo de bloque que gobierna el formato de cabecera (`product_group`, `banner`, `text`, `separator`, `product`, `campaign`, `title`, `video`, `link`)
 * @attribute data-block-id - Identificador sincronizado en vistas previas para reordenamiento optimista DOM (opcional)
 * @attribute data-content-index - Índice de contenido actualizado automáticamente en nodos de vista previa (opcional)
 * @attribute data-rrss-name - Nombre de red social usado al reordenar iconos en vistas previas (opcional)
 * @attribute data-sortable-bound - Atributo interno `'true'` que evita doble enlace sobre el mismo contenedor
 *
 * @method initContainer(container) - Vincula drag & drop manualmente a un nodo contenedor puntual
 * @method expand(item, focusTitle, animate) - Expande un bloque colapsando sus hermanos directos del mismo contenedor
 * @method collapse(item, animate, clearActive) - Contrae un bloque limpiando opcionalmente su clave activa
 * @method refresh() - Escanea e inicializa nuevos contenedores sortables incorporados dinámicamente
 * @method destroy() - Destruye instancias, listeners globales, aborta arrastres en curso y limpia banderas
 *
 * @event sortableChange - Disparado en el contenedor tras cambiar orden con `{ item, container, oldIndices }`
 * @event sortableUpdated - Disparado en `document` simultáneamente con `{ item, container, oldIndices }`
 * @event designDraftStateChanged - Emitido en `document` indicando cambios sin guardar `{ hasDraft: true }`
 * @event previewUpdated - Escuchado en `document` para reenlazar contenedores tras recargas
 * @event remoteContentUpdated - Escuchado en `document` tras cargar contenido remoto
 * @event designDraftDiscarded - Escuchado en `document` para reinicializar listas tras descartar borrador
 *
 * @requires gsap - GreenSock Animation Platform (opcional, suaviza expansión/colapso de bloques)
 * @returns {{ init: Function, initContainer: Function, expand: Function, collapse: Function, refresh: Function, destroy: Function }|undefined} API de listas ordenables
 */

const _SC_CONTAINER_SELECTOR =
  ".sortable-container, [data-sortable], [data-sortable-list], #sortable-content-list, #sortable-rrss-list";

const _scAnimConfig = {
  duration: 0.3,
  ease: "power2.out",
  easeClose: "power2.in"
};

const _scBadgeTimers = new WeakMap();
const _scContainerDestroyers = new Set();

let _scIsDragging = false;
let _scBlockNextClick = false;
let _scBlockClickTimer = null;
let _scActiveSessionFinish = null;
let _scBootState = null;
let _scInteractiveState = null;

/**
 * Resuelve un texto traducido utilizando `window.FmeUi.t` con fallback seguro.
 *
 * @param {string} key Clave de diccionario `js.*`.
 * @param {string} fallback Texto de respaldo.
 * @param {Object} [params={}] Parámetros de interpolación.
 * @returns {string}
 */
function _scT(key, fallback, params = {}) {
  const ui = typeof window !== "undefined" ? window.FmeUi : null;
  if (ui && typeof ui.t === "function") {
    return ui.t(key, params, fallback);
  }
  let text = fallback;
  Object.keys(params).forEach((k) => {
    text = text.replace(`:${k}`, String(params[k]));
  });
  return text;
}

/**
 * Devuelve únicamente los `.sortable-item` que pertenecen directamente a `container`
 * (sin incluir ítems de sub-contenedores `.sortable-container` anidados).
 *
 * @param {HTMLElement} container Contenedor padre.
 * @param {string} [extraFilter=""] Selector filtro adicional por ítem.
 * @returns {HTMLElement[]}
 */
function _scGetDirectItems(container, extraFilter = "") {
  if (!container) return [];
  const query = `.sortable-item${extraFilter}`;
  return Array.from(container.querySelectorAll(query)).filter((el) => {
    const owner = el.parentElement
      ? el.parentElement.closest(_SC_CONTAINER_SELECTOR)
      : null;
    return owner === container;
  });
}

/**
 * Limpia propiedades inline transitorias de un cuerpo colapsable permitiendo
 * que las reglas CSS de `.is-open` / `.is-collapsed` controlen la visualización.
 *
 * @param {HTMLElement} body Elemento `.content-item-body`.
 */
function _scClearBodyAnimationStyles(body) {
  if (!body || !body.style) return;
  body.style.removeProperty("display");
  body.style.removeProperty("height");
  body.style.removeProperty("opacity");
  body.style.removeProperty("overflow");
}

/**
 * Expande un bloque de contenido con animación y colapsa sus hermanos directos.
 *
 * @param {HTMLElement} item Elemento `.sortable-item` a expandir.
 * @param {boolean} [focusTitle=false] Enfoca el input de título al abrir.
 * @param {boolean} [animate=true] Ejecuta animación fluida si GSAP está disponible.
 */
function _scExpandBlock(item, focusTitle = false, animate = true) {
  if (!item) return;

  if (item.id && typeof sessionStorage !== "undefined") {
    try {
      sessionStorage.setItem("active_content_block_id", item.id);
    } catch (_) {}
  }

  const container = item.closest(_SC_CONTAINER_SELECTOR);
  if (container) {
    _scGetDirectItems(container, ".is-open").forEach((openItem) => {
      if (
        openItem !== item &&
        (openItem.classList.contains("content-block") || openItem.hasAttribute("data-collapsible"))
      ) {
        _scCollapseBlock(openItem, animate, false);
      }
    });
  }

  item.classList.remove("is-collapsed");
  item.classList.add("is-open");

  const body = item.querySelector(".content-item-body, [data-sortable-body]");
  const hasGsap = typeof gsap !== "undefined";

  if (body) {
    if (hasGsap && animate) {
      gsap.killTweensOf(body);
      body.style.display = "flex";
      const height = body.scrollHeight;
      body.style.overflow = "hidden";
      gsap.fromTo(
        body,
        { height: 0, opacity: 0 },
        {
          height,
          opacity: 1,
          duration: _scAnimConfig.duration,
          ease: _scAnimConfig.ease,
          onComplete: () => _scClearBodyAnimationStyles(body)
        }
      );
    } else {
      _scClearBodyAnimationStyles(body);
    }
  }

  if (focusTitle) {
    const titleInput = item.querySelector('input[name*="[title]"], [data-sortable-focus]');
    if (titleInput && typeof titleInput.focus === "function") {
      setTimeout(() => {
        titleInput.focus();
      }, 120);
    }
  }
}

/**
 * Colapsa un bloque de contenido de forma segura.
 *
 * @param {HTMLElement} item Elemento `.sortable-item` a colapsar.
 * @param {boolean} [animate=true] Ejecuta animación fluida si GSAP está disponible.
 * @param {boolean} [clearActive=true] Limpia el registro activo en `sessionStorage`.
 */
function _scCollapseBlock(item, animate = true, clearActive = true) {
  if (!item) return;

  if (clearActive && item.id && typeof sessionStorage !== "undefined") {
    try {
      if (sessionStorage.getItem("active_content_block_id") === item.id) {
        sessionStorage.removeItem("active_content_block_id");
      }
    } catch (_) {}
  }

  const body = item.querySelector(".content-item-body, [data-sortable-body]");
  if (!body) {
    item.classList.remove("is-open");
    item.classList.add("is-collapsed");
    return;
  }

  const hasGsap = typeof gsap !== "undefined";
  if (hasGsap && animate && item.classList.contains("is-open")) {
    gsap.killTweensOf(body);
    body.style.overflow = "hidden";
    gsap.to(body, {
      height: 0,
      opacity: 0,
      duration: _scAnimConfig.duration * 0.75,
      ease: _scAnimConfig.easeClose,
      onComplete: () => {
        item.classList.remove("is-open");
        item.classList.add("is-collapsed");
        _scClearBodyAnimationStyles(body);
      }
    });
  } else {
    item.classList.remove("is-open");
    item.classList.add("is-collapsed");
    _scClearBodyAnimationStyles(body);
  }
}

/**
 * Actualiza el texto de la cabecera en tiempo real según el tipo de bloque y su título.
 *
 * @param {HTMLElement} item Elemento `.sortable-item`.
 */
function _scSyncHeaderTitle(item) {
  if (!item) return;

  const label = item.querySelector(".item-title-label, [data-sortable-title-label]");
  if (!label) return;

  const type = item.getAttribute("data-type") || item.querySelector('input[name*="[type]"]')?.value || "link";

  if (type === "product_group") {
    const subCount = item.querySelectorAll(".sub-product-item").length;
    label.textContent = `${_scT("sortable_type_product_group", "Grupo de productos")} - ${_scT("sortable_products_count", `${subCount} productos`, { count: subCount })}`;
    return;
  }

  if (type === "banner") {
    const urlInput = item.querySelector('input[name*="[url]"]');
    const rawUrl = urlInput ? urlInput.value.trim() : "";
    const bannerLabel = _scT("sortable_type_banner", "Banner");
    label.textContent = rawUrl ? `${bannerLabel} - ${rawUrl}` : `${bannerLabel} - ${_scT("sortable_no_link", "(Sin enlace)")}`;
    return;
  }

  if (type === "text") {
    const textInput = item.querySelector('textarea[name*="[text]"], input[name*="[text]"]');
    const rawVal = textInput ? textInput.value.trim() : "";
    const displayVal = rawVal.length > 35 ? `${rawVal.substring(0, 35)}...` : rawVal;
    const textLabel = _scT("sortable_type_text", "Texto");
    label.textContent = displayVal ? `${textLabel} - ${displayVal}` : `${textLabel} - ${_scT("sortable_no_text", "(Sin texto)")}`;
    return;
  }

  if (type === "separator") {
    const sepLabel = _scT("sortable_type_separator", "Separador");
    const selectedIconRadio = item.querySelector('input[name*="[separator_icon]"]:checked');
    const iconVal = selectedIconRadio ? selectedIconRadio.value : "none";
    if (iconVal === "none" || iconVal === "ban") {
      const sizeRadio = item.querySelector('input[name*="[space_size]"]:checked');
      const size = sizeRadio ? sizeRadio.value : "40";
      const sizeName = size === "20" ? "Pequeño (20px)" : (size === "60" ? "Grande (60px)" : "Medio (40px)");
      label.textContent = `${sepLabel} - Espacio ${sizeName}`;
    } else {
      const sepSizeRadio = item.querySelector('input[name*="[separator_size]"]:checked');
      const sepSize = sepSizeRadio ? sepSizeRadio.value : "large";
      const sizeName = sepSize === "small" ? " (1 figura)" : (sepSize === "medium" ? " (60%)" : " (Completo)");
      label.textContent = `${sepLabel} - Figuras${sizeName}`;
    }
    return;
  }

  const titleInput = item.querySelector('input[name*="[title]"], [data-sortable-title-input]');
  if (!titleInput) return;

  const prefixMap = {
    product: _scT("sortable_type_product", "Producto"),
    campaign: _scT("sortable_type_campaign", "Campaña"),
    title: _scT("sortable_type_title", "Título"),
    video: _scT("sortable_type_video", "Enlace de video")
  };
  const prefix = prefixMap[type] || _scT("sortable_type_link", "Enlace");
  const rawVal = titleInput.value.trim();
  const emptyPlaceholder = type === "title"
    ? _scT("sortable_no_text", "(Sin texto)")
    : _scT("sortable_no_title", "(Sin título)");

  label.textContent = rawVal ? `${prefix} - ${rawVal}` : `${prefix} - ${emptyPlaceholder}`;
}

/**
 * Cancela los temporizadores pendientes de ocultación/eliminación de un badge de estado.
 *
 * @param {HTMLElement} badge Elemento `.sortable-sync-badge`.
 */
function _scClearBadgeTimers(badge) {
  const timers = _scBadgeTimers.get(badge);
  if (!timers) return;
  if (timers.leave) clearTimeout(timers.leave);
  if (timers.remove) clearTimeout(timers.remove);
  _scBadgeTimers.delete(badge);
}

/**
 * Muestra o actualiza el badge flotante de estado de sincronización usando manipulación DOM segura (sin XSS).
 *
 * @param {HTMLElement} container Contenedor sortable.
 * @param {HTMLElement|null} targetItem Ítem movido.
 * @param {'syncing'|'success'|'error'} state Estado de la operación.
 * @param {string} [customText=""] Mensaje opcional.
 */
function _scShowSyncIndicator(container, targetItem, state, customText = "") {
  if (!container || typeof document === "undefined") return;

  let badge = container.querySelector(".sortable-sync-badge") || container.parentElement?.querySelector(".sortable-sync-badge");
  if (!badge && state === "syncing") {
    badge = document.createElement("div");
    badge.className = "sortable-sync-badge";
    if (container.parentElement) {
      container.parentElement.insertBefore(badge, container);
    } else {
      container.prepend(badge);
    }
  }

  if (!badge) return;

  _scClearBadgeTimers(badge);
  badge.classList.remove("is-leaving");

  const setSafeBadgeContent = (withSpinner, message) => {
    badge.textContent = "";
    if (withSpinner) {
      const spinner = document.createElement("span");
      spinner.className = "save-btn-spinner-dark";
      badge.appendChild(spinner);
    }
    const textSpan = document.createElement("span");
    textSpan.textContent = message;
    badge.appendChild(textSpan);
  };

  if (state === "syncing") {
    badge.classList.remove("is-done", "is-error");
    setSafeBadgeContent(true, customText || _scT("sortable_saving", "Guardando nuevo orden..."));
    if (targetItem) {
      targetItem.classList.add("item-syncing");
    }
  } else if (state === "success" || state === "error") {
    const isSuccess = state === "success";
    badge.classList.remove(isSuccess ? "is-error" : "is-done");
    badge.classList.add(isSuccess ? "is-done" : "is-error");
    const defaultMsg = isSuccess
      ? _scT("sortable_saved", "✓ Orden guardado")
      : _scT("sortable_error", "⚠ Error al guardar orden");
    setSafeBadgeContent(false, customText || defaultMsg);
    if (targetItem) {
      targetItem.classList.remove("item-syncing");
    }

    const leaveDelay = isSuccess ? 700 : 1500;
    const removeDelay = isSuccess ? 300 : 1500;
    const timers = { leave: null, remove: null };

    timers.leave = setTimeout(() => {
      badge.classList.add("is-leaving");
      timers.remove = setTimeout(() => {
        if (badge.parentNode) badge.parentNode.removeChild(badge);
        _scBadgeTimers.delete(badge);
      }, removeDelay);
    }, leaveDelay);

    _scBadgeTimers.set(badge, timers);
  }
}

/**
 * Reordena optimísticamente los nodos equivalentes en las vistas previas activas.
 *
 * @param {HTMLElement} container Contenedor sortable reordenado.
 * @param {Array<number|null>} oldIndices Índices previos antes del movimiento.
 */
function _scReorderPreviewOptimistically(container, oldIndices) {
  if (!container || typeof document === "undefined") return;

  const isContent = container.id === "sortable-content-list";
  const isRRSS = container.id === "sortable-rrss-list";

  if (isContent) {
    const items = _scGetDirectItems(container);
    document.querySelectorAll(".preview-widget-container, #preview-widget-container").forEach((widgetWrapper) => {
      const scroller =
        widgetWrapper.closest(".overflow-y-scroll") ||
        document.querySelector(".user-profile-preview [data-scroll-memory='user-preview'], .user-profile-preview .overflow-y-scroll");
      const prevScroll = scroller ? scroller.scrollTop : 0;

      const targetNodes = [];
      items.forEach((item, newIdx) => {
        const blkId = item.getAttribute("data-block-id");
        let elements = blkId ? Array.from(widgetWrapper.querySelectorAll(`[data-block-id="${blkId}"]`)) : [];
        if (!elements.length) {
          const oldIdx = oldIndices && oldIndices[newIdx] !== null ? oldIndices[newIdx] : newIdx;
          elements = Array.from(widgetWrapper.querySelectorAll(`[data-content-index="${oldIdx}"]`));
        }
        elements.forEach((el) => {
          el.setAttribute("data-content-index", String(newIdx));
          targetNodes.push(el);
        });
      });

      targetNodes.forEach((node, i) => {
        if (widgetWrapper.children[i] !== node) {
          widgetWrapper.insertBefore(node, widgetWrapper.children[i] || null);
        }
      });

      if (scroller && prevScroll > 0) {
        scroller.scrollTop = prevScroll;
      }
    });
  } else if (isRRSS) {
    document.querySelectorAll(".user-profile-preview").forEach((preview) => {
      const scroller = preview.querySelector("[data-scroll-memory='user-preview'], .overflow-y-scroll");
      const prevScroll = scroller ? scroller.scrollTop : 0;

      const allRrssLinks = Array.from(preview.querySelectorAll('[data-link-id^="rrss_"]'));
      const wrappers = new Set(allRrssLinks.map((l) => l.parentElement).filter(Boolean));
      const allItems = _scGetDirectItems(container);

      wrappers.forEach((rrssWrapper) => {
        const previewLinks = Array.from(rrssWrapper.querySelectorAll('[data-link-id^="rrss_"]'));
        const targetNodes = [];
        allItems.forEach((item) => {
          const name = (
            item.getAttribute("data-rrss-name") ||
            item.querySelector('input[name$="[0]"]')?.value ||
            item.querySelector('input[type="hidden"][name*="[0]"]')?.value ||
            ""
          ).trim().toLowerCase();
          if (name) {
            const previewLink = previewLinks.find((link) => {
              const linkId = (link.getAttribute("data-link-id") || "").toLowerCase();
              return linkId === `rrss_${name}`;
            });
            if (previewLink) {
              targetNodes.push(previewLink);
            }
          }
        });

        targetNodes.forEach((node, i) => {
          if (rrssWrapper.children[i] !== node) {
            rrssWrapper.insertBefore(node, rrssWrapper.children[i] || null);
          }
        });
      });

      if (scroller && prevScroll > 0) {
        scroller.scrollTop = prevScroll;
      }
    });
  }
}

/**
 * Re-indexa únicamente los campos con atributos de formulario/indexación dentro de `container`
 * sin alterar nodos de layout ni disparar eventos innecesarios.
 *
 * @param {HTMLElement} container Contenedor sortable.
 * @param {HTMLElement|null} [draggedItem=null] Elemento arrastrado.
 */
function _scUpdateIndicesAndSubmit(container, draggedItem = null) {
  const items = _scGetDirectItems(container);

  const oldIndices = items.map((item) => {
    if (item.id && item.id.startsWith("content-item-")) {
      const val = parseInt(item.id.replace("content-item-", ""), 10);
      return Number.isNaN(val) ? null : val;
    }
    return null;
  });

  if (typeof window !== "undefined" && window.__saveButtonController && typeof window.__saveButtonController.enableSaveButton === "function") {
    window.__saveButtonController.enableSaveButton();
  }
  if (typeof document !== "undefined") {
    document.dispatchEvent(new CustomEvent("designDraftStateChanged", { detail: { hasDraft: true } }));
  }

  if (oldIndices.some((idx) => idx !== null)) {
    _scReorderPreviewOptimistically(container, oldIndices);
  } else if (container.id === "sortable-rrss-list") {
    _scReorderPreviewOptimistically(container, []);
  }

  _scShowSyncIndicator(container, draggedItem, "syncing");

  const reindexAttrSelector = "[name], [id], [for], [data-target], [data-val-target], [data-index], [data-trigger-color]";

  items.forEach((item, index) => {
    if (item.id && item.id.startsWith("content-item-")) {
      item.id = `content-item-${index}`;
      if (item.classList.contains("is-open") && typeof sessionStorage !== "undefined") {
        try {
          sessionStorage.setItem("active_content_block_id", item.id);
        } catch (_) {}
      }
    }
    if (item.id && item.id.startsWith("rrss-item-")) {
      item.id = `rrss-item-${index}`;
    }

    _scSyncHeaderTitle(item);

    item.querySelectorAll(reindexAttrSelector).forEach((element) => {
      if (element.closest(_SC_CONTAINER_SELECTOR) !== container) return;

      const oldName = element.getAttribute("name");
      if (oldName) {
        if (oldName.startsWith("content[")) {
          element.setAttribute("name", oldName.replace(/^content\[\d+\]/, `content[${index}]`));
        } else if (oldName.startsWith("rrss[")) {
          element.setAttribute("name", oldName.replace(/^rrss\[\d+\]/, `rrss[${index}]`));
        } else if (oldName.startsWith("content_img_")) {
          const matchSub = oldName.match(/^content_img_\d+_(\d+)$/);
          element.setAttribute("name", matchSub ? `content_img_${index}_${matchSub[1]}` : `content_img_${index}`);
        }
      }

      const oldId = element.getAttribute("id");
      if (oldId) {
        if (/^offer-switch-\d+-\d+$/.test(oldId)) {
          element.setAttribute("id", oldId.replace(/^offer-switch-\d+-/, `offer-switch-${index}-`));
        } else if (/-\d+$/.test(oldId)) {
          element.setAttribute("id", oldId.replace(/-\d+$/, `-${index}`));
        }
      }

      const oldFor = element.getAttribute("for");
      if (oldFor) {
        if (/^offer-switch-\d+-\d+$/.test(oldFor)) {
          element.setAttribute("for", oldFor.replace(/^offer-switch-\d+-/, `offer-switch-${index}-`));
        } else if (/-\d+$/.test(oldFor)) {
          element.setAttribute("for", oldFor.replace(/-\d+$/, `-${index}`));
        }
      }

      const oldDataTarget = element.getAttribute("data-target");
      if (oldDataTarget && /-\d+$/.test(oldDataTarget)) {
        element.setAttribute("data-target", oldDataTarget.replace(/-\d+$/, `-${index}`));
      }

      const oldValTarget = element.getAttribute("data-val-target");
      if (oldValTarget && /-\d+$/.test(oldValTarget)) {
        element.setAttribute("data-val-target", oldValTarget.replace(/-\d+$/, `-${index}`));
      }

      if (element.hasAttribute("data-index")) {
        element.setAttribute("data-index", String(index));
      }

      const oldTriggerColor = element.getAttribute("data-trigger-color");
      if (oldTriggerColor && /-\d+$/.test(oldTriggerColor)) {
        element.setAttribute("data-trigger-color", oldTriggerColor.replace(/-\d+$/, `-${index}`));
      }
    });
  });

  container.dispatchEvent(
    new CustomEvent("sortableChange", { bubbles: true, detail: { item: draggedItem, container, oldIndices } })
  );
  if (typeof document !== "undefined") {
    document.dispatchEvent(
      new CustomEvent("sortableUpdated", { bubbles: true, detail: { item: draggedItem, container, oldIndices } })
    );
  }

  setTimeout(() => {
    _scShowSyncIndicator(container, draggedItem, "success", _scT("sortable_saved_local", "✓ Orden guardado localmente"));
  }, 50);
}

/**
 * Calcula el ítem directo situado justo debajo de la coordenada vertical `y`.
 *
 * @param {HTMLElement} container Contenedor sortable.
 * @param {number} y Coordenada Y del puntero.
 * @returns {HTMLElement|null}
 */
function _scGetDragAfterElement(container, y) {
  const draggableElements = _scGetDirectItems(container, ":not(.dragging)");
  let closest = { offset: Number.NEGATIVE_INFINITY, element: null };

  for (let i = 0; i < draggableElements.length; i += 1) {
    const child = draggableElements[i];
    const box = child.getBoundingClientRect();
    const offset = y - box.top - box.height / 2;
    if (offset < 0 && offset > closest.offset) {
      closest = { offset, element: child };
    }
  }

  return closest.element;
}

/**
 * Inicializa drag & drop (ratón y táctil con retraso anti-scroll) en un contenedor específico.
 *
 * @param {HTMLElement} container Contenedor sortable.
 * @returns {Function} Función de limpieza del contenedor.
 */
function _scInitContainer(container) {
  if (!container) return () => {};
  if (container.__scDestroy) return container.__scDestroy;

  let activeItem = null;
  let floatingAvatar = null;
  let initialIndex = null;
  let startX = 0;
  let startY = 0;
  let currentX = 0;
  let currentY = 0;
  let startRect = null;
  let isPointerDragging = false;
  let autoScrollRaf = null;
  let touchDelayTimeout = null;
  let pointerMode = null;
  let lastTouchTime = 0;

  function getScrollParent(element) {
    let parent = element ? element.parentElement : null;
    while (parent && parent !== document.body && parent !== document.documentElement) {
      const style = window.getComputedStyle(parent);
      const overflowY = style.overflowY;
      if ((overflowY === "auto" || overflowY === "scroll") && parent.scrollHeight > parent.clientHeight) {
        return parent;
      }
      parent = parent.parentElement;
    }
    return window;
  }

  function stopAutoScroll() {
    if (autoScrollRaf) {
      cancelAnimationFrame(autoScrollRaf);
      autoScrollRaf = null;
    }
  }

  function activateFloatingDrag(item) {
    if (!item || isPointerDragging) return;
    isPointerDragging = true;
    _scIsDragging = true;

    if (window.getSelection) {
      window.getSelection().removeAllRanges();
    }

    startRect = item.getBoundingClientRect();
    floatingAvatar = item.cloneNode(true);
    floatingAvatar.removeAttribute("id");
    floatingAvatar.querySelectorAll("[id]").forEach((el) => el.removeAttribute("id"));

    const origInputs = item.querySelectorAll("input, textarea, select");
    const cloneInputs = floatingAvatar.querySelectorAll("input, textarea, select");
    origInputs.forEach((inp, idx) => {
      const cInp = cloneInputs[idx];
      if (!cInp) return;
      if (inp.type === "checkbox" || inp.type === "radio") {
        cInp.checked = inp.checked;
      } else if (inp.type !== "file") {
        cInp.value = inp.value;
      }
    });

    floatingAvatar.classList.remove("dragging", "is-drop-placeholder");
    floatingAvatar.classList.add("sortable-floating-avatar");
    floatingAvatar.style.top = `${startRect.top}px`;
    floatingAvatar.style.left = `${startRect.left}px`;
    floatingAvatar.style.width = `${startRect.width}px`;
    floatingAvatar.style.height = `${startRect.height}px`;
    floatingAvatar.style.transform = "translate3d(0px, 0px, 0px) scale(1.025)";
    document.body.appendChild(floatingAvatar);
    document.body.classList.add("is-sorting-items");

    item.style.height = `${startRect.height}px`;
    item.classList.add("dragging", "is-drop-placeholder");
  }

  function updateSlotPositionWithFlip(clientY) {
    if (!activeItem || !isPointerDragging) return;

    const afterElement = _scGetDragAfterElement(container, clientY);
    const directItems = _scGetDirectItems(container);
    let shouldMove = false;

    if (afterElement == null) {
      const lastSortable = directItems[directItems.length - 1] || null;
      if ((lastSortable && lastSortable !== activeItem) || (!lastSortable && container.lastElementChild !== activeItem)) {
        shouldMove = true;
      }
    } else if (activeItem.nextElementSibling !== afterElement && activeItem !== afterElement) {
      shouldMove = true;
    }

    if (!shouldMove) return;

    // 1. Lectura previa agrupada
    const siblings = _scGetDirectItems(container, ":not(.dragging)");
    const prevTops = new Map();
    siblings.forEach((sib) => {
      prevTops.set(sib, sib.getBoundingClientRect().top);
    });

    // 2. Inserción DOM
    if (afterElement == null) {
      const lastSortable = directItems[directItems.length - 1] || null;
      if (lastSortable && lastSortable !== activeItem) {
        lastSortable.after(activeItem);
      } else if (!lastSortable && container.lastElementChild !== activeItem) {
        container.appendChild(activeItem);
      }
    } else {
      container.insertBefore(activeItem, afterElement);
    }

    // 3. Lectura posterior agrupada + inversión + un único reflow
    const movedSiblings = [];
    siblings.forEach((sib) => {
      const oldTop = prevTops.get(sib);
      const newTop = sib.getBoundingClientRect().top;
      const deltaY = oldTop - newTop;
      if (Math.abs(deltaY) > 1) {
        movedSiblings.push({ sib, deltaY });
      }
    });

    if (movedSiblings.length === 0) return;

    movedSiblings.forEach(({ sib, deltaY }) => {
      sib.style.transition = "none";
      sib.style.transform = `translate3d(0, ${deltaY}px, 0)`;
    });

    void container.offsetHeight;

    movedSiblings.forEach(({ sib }) => {
      sib.style.transition = "transform 220ms cubic-bezier(0.2, 1, 0.2, 1)";
      sib.style.transform = "";
      const clearTransition = () => {
        if (sib.style) sib.style.removeProperty("transition");
      };
      sib.addEventListener("transitionend", clearTransition, { once: true });
      setTimeout(clearTransition, 260);
    });
  }

  function updateAvatarTransform(clientX, clientY) {
    if (!floatingAvatar || !startRect) return;
    const dx = (clientX - startX) * 0.08;
    const dy = clientY - startY;
    floatingAvatar.style.transform = `translate3d(${dx}px, ${dy}px, 0) scale(1.025)`;
  }

  function checkAutoScroll(clientY) {
    stopAutoScroll();
    if (!isPointerDragging || !activeItem) return;

    const viewportHeight = window.innerHeight;
    const edgeThreshold = 75;
    let speed = 0;

    if (clientY < edgeThreshold) {
      speed = -Math.min(14, Math.max(4, Math.round((edgeThreshold - clientY) / 3)));
    } else if (clientY > viewportHeight - edgeThreshold) {
      speed = Math.min(14, Math.max(4, Math.round((clientY - (viewportHeight - edgeThreshold)) / 3)));
    }

    if (speed !== 0) {
      const scrollParent = getScrollParent(container);
      const scrollStep = () => {
        if (!isPointerDragging || !activeItem) return;

        if (scrollParent === window || scrollParent === document.body || scrollParent === document.documentElement) {
          window.scrollBy(0, speed);
        } else {
          const prevTop = scrollParent.scrollTop;
          scrollParent.scrollTop += speed;
          if (scrollParent.scrollTop === prevTop) {
            window.scrollBy(0, speed);
          }
        }

        updateSlotPositionWithFlip(currentY);
        autoScrollRaf = requestAnimationFrame(scrollStep);
      };
      autoScrollRaf = requestAnimationFrame(scrollStep);
    }
  }

  function finishDragSession(aborted = false) {
    stopAutoScroll();
    if (touchDelayTimeout) {
      clearTimeout(touchDelayTimeout);
      touchDelayTimeout = null;
    }

    window.removeEventListener("mousemove", onMouseMove);
    window.removeEventListener("mouseup", onMouseUp);
    window.removeEventListener("touchmove", onTouchMove, { passive: false });
    window.removeEventListener("touchend", onTouchEnd);
    window.removeEventListener("touchcancel", onTouchCancel);

    if (_scActiveSessionFinish === finishDragSession) {
      _scActiveSessionFinish = null;
    }

    const item = activeItem;
    const avatar = floatingAvatar;
    const sRect = startRect;
    const initIdx = initialIndex;

    activeItem = null;
    floatingAvatar = null;
    startRect = null;
    initialIndex = null;
    pointerMode = null;
    document.body.classList.remove("is-sorting-items");

    if (!isPointerDragging || !item) {
      isPointerDragging = false;
      _scIsDragging = false;
      if (avatar) avatar.remove();
      return;
    }

    isPointerDragging = false;

    const allItems = _scGetDirectItems(container);
    const newIndex = allItems.indexOf(item);
    const orderChanged = !aborted && initIdx !== null && newIndex !== -1 && initIdx !== newIndex;

    if (orderChanged) {
      _scUpdateIndicesAndSubmit(container, item);
    }

    if (!aborted && avatar && sRect) {
      const targetRect = item.getBoundingClientRect();
      const targetDx = targetRect.left - sRect.left;
      const targetDy = targetRect.top - sRect.top;
      avatar.style.transition = "transform 165ms cubic-bezier(0.2, 1, 0.3, 1), box-shadow 165ms ease";
      avatar.style.transform = `translate3d(${targetDx}px, ${targetDy}px, 0) scale(1)`;
      avatar.style.boxShadow = "0 4px 12px rgba(0, 0, 0, 0.08)";

      setTimeout(() => {
        avatar.remove();
        item.classList.remove("dragging", "is-drop-placeholder");
        item.style.removeProperty("height");
        item.style.removeProperty("opacity");
      }, 165);
    } else {
      if (avatar) avatar.remove();
      item.classList.remove("dragging", "is-drop-placeholder");
      item.style.removeProperty("height");
      item.style.removeProperty("opacity");
    }

    if (aborted) {
      _scBlockNextClick = false;
      _scIsDragging = false;
    } else {
      _scBlockNextClick = true;
      if (_scBlockClickTimer) clearTimeout(_scBlockClickTimer);
      _scBlockClickTimer = setTimeout(() => {
        _scBlockNextClick = false;
        _scIsDragging = false;
        _scBlockClickTimer = null;
      }, 180);
    }
  }

  const onDragStart = (e) => {
    e.preventDefault();
  };

  const onMouseMove = (e) => {
    if (!activeItem || pointerMode !== "mouse") return;
    currentX = e.clientX;
    currentY = e.clientY;

    if (!isPointerDragging) {
      const dist = Math.hypot(currentX - startX, currentY - startY);
      if (dist < 4) return;
      activateFloatingDrag(activeItem);
    }

    e.preventDefault();
    updateAvatarTransform(currentX, currentY);
    updateSlotPositionWithFlip(currentY);
    checkAutoScroll(currentY);
  };

  const onMouseUp = () => {
    if (pointerMode !== "mouse") return;
    finishDragSession(false);
  };

  const onMouseDown = (e) => {
    if (e.button !== 0) return;
    if (Date.now() - lastTouchTime < 800) return;
    if (!(e.target instanceof Element)) return;

    const handle = e.target.closest(".drag-handle, [data-drag-handle]");
    if (!handle) return;

    if (e.target.closest("input, textarea, select, button, label, .modal-btn, .content-modal-menu, .checkbox-switch, a, [contenteditable]")) {
      return;
    }

    const item = handle.closest(".sortable-item");
    if (!item || item.parentElement?.closest(_SC_CONTAINER_SELECTOR) !== container) return;

    pointerMode = "mouse";
    activeItem = item;
    startX = e.clientX;
    startY = e.clientY;
    currentX = e.clientX;
    currentY = e.clientY;
    initialIndex = _scGetDirectItems(container).indexOf(item);
    isPointerDragging = false;
    _scActiveSessionFinish = () => finishDragSession(true);

    window.addEventListener("mousemove", onMouseMove);
    window.addEventListener("mouseup", onMouseUp);
  };

  const onTouchMove = (e) => {
    if (!activeItem || pointerMode !== "touch" || !e.touches || e.touches.length !== 1) return;

    const touch = e.touches[0];
    currentX = touch.clientX;
    currentY = touch.clientY;
    const deltaX = Math.abs(currentX - startX);
    const deltaY = Math.abs(currentY - startY);

    if (!isPointerDragging) {
      if (deltaX > 8 || deltaY > 8) {
        finishDragSession(true);
        return;
      }
    }

    if (isPointerDragging) {
      if (e.cancelable) {
        e.preventDefault();
      }
      updateAvatarTransform(currentX, currentY);
      updateSlotPositionWithFlip(currentY);
      checkAutoScroll(currentY);
    }
  };

  const onTouchEnd = (e) => {
    lastTouchTime = Date.now();
    if (pointerMode !== "touch") return;
    if (isPointerDragging && e && e.cancelable) {
      e.preventDefault();
    }
    finishDragSession(false);
  };

  const onTouchCancel = () => {
    lastTouchTime = Date.now();
    if (pointerMode !== "touch") return;
    finishDragSession(true);
  };

  const onTouchStart = (e) => {
    lastTouchTime = Date.now();
    if (!e.touches || e.touches.length !== 1) return;
    if (!(e.target instanceof Element)) return;

    const handle = e.target.closest(".drag-handle, [data-drag-handle]");
    if (!handle) return;

    if (e.target.closest("input, textarea, select, button, label, .modal-btn, .content-modal-menu, .checkbox-switch, a, [contenteditable]")) {
      return;
    }

    const item = handle.closest(".sortable-item");
    if (!item || item.parentElement?.closest(_SC_CONTAINER_SELECTOR) !== container) return;

    pointerMode = "touch";
    activeItem = item;
    startX = e.touches[0].clientX;
    startY = e.touches[0].clientY;
    currentX = startX;
    currentY = startY;
    initialIndex = _scGetDirectItems(container).indexOf(item);
    isPointerDragging = false;
    _scActiveSessionFinish = () => finishDragSession(true);

    touchDelayTimeout = setTimeout(() => {
      activateFloatingDrag(activeItem);
      if (typeof navigator !== "undefined" && navigator.vibrate) navigator.vibrate(50);
    }, 500);

    window.addEventListener("touchmove", onTouchMove, { passive: false });
    window.addEventListener("touchend", onTouchEnd, { passive: true });
    window.addEventListener("touchcancel", onTouchCancel, { passive: true });
  };

  container.addEventListener("dragstart", onDragStart);
  container.addEventListener("mousedown", onMouseDown);
  container.addEventListener("touchstart", onTouchStart, { passive: true });

  const destroyContainer = () => {
    finishDragSession(true);
    container.removeEventListener("dragstart", onDragStart);
    container.removeEventListener("mousedown", onMouseDown);
    container.removeEventListener("touchstart", onTouchStart);
    delete container.dataset.sortableBound;
    delete container.__scDestroy;
    _scContainerDestroyers.delete(destroyContainer);
  };

  container.__scDestroy = destroyContainer;
  _scContainerDestroyers.add(destroyContainer);
  return destroyContainer;
}

/**
 * Registra los listeners interactivos globales únicamente cuando existen
 * contenedores sortables activos en el DOM.
 */
function _scEnsureInteractiveListeners() {
  if (_scInteractiveState || typeof document === "undefined" || typeof window === "undefined") return;

  const onInput = (e) => {
    const target = e.target;
    if (!target) return;

    if (target.matches(".campaign-opacity-slider")) {
      const val = Math.max(0, Math.min(100, parseInt(target.value, 10) || 0));
      target.style.setProperty("--range-progress", `${val}%`);
      const targetId = target.dataset ? target.dataset.valTarget : null;
      if (targetId) {
        const label = document.getElementById(targetId);
        if (label) label.textContent = `${val}%`;
      }

      const bannerItem = target.closest('.sortable-item[data-type="banner"]');
      const campItem = target.closest('.sortable-item[data-type="campaign"]');
      const contentList = document.getElementById("sortable-content-list");

      if (bannerItem && contentList) {
        const bannerItems = Array.from(contentList.querySelectorAll('.sortable-item[data-type="banner"]'));
        const idx = bannerItems.indexOf(bannerItem);
        if (idx !== -1) {
          document.querySelectorAll(".user-profile-preview").forEach((preview) => {
            const bannerWrappers = preview.querySelectorAll(".banner-block-wrapper");
            if (bannerWrappers[idx]) {
              const img = bannerWrappers[idx].querySelector("img");
              if (img) img.style.opacity = String(val / 100);
            }
          });
        }
      } else if (campItem && contentList) {
        const campItems = Array.from(contentList.querySelectorAll('.sortable-item[data-type="campaign"]'));
        const idx = campItems.indexOf(campItem);
        if (idx !== -1) {
          document.querySelectorAll(".user-profile-preview").forEach((preview) => {
            const campWrappers = preview.querySelectorAll(".campaign-block-wrapper");
            if (campWrappers[idx]) {
              const overlay = campWrappers[idx].querySelector(".campaign-bg-overlay");
              if (overlay) overlay.style.opacity = String(val / 100);
            }
          });
        }
      }
      return;
    }

    if (
      target.matches('input[name*="[title]"], textarea[name*="[text]"], input[name*="[text]"], [data-sortable-title-input]') ||
      target.matches('.sortable-item[data-type="banner"] input[name*="[url]"]')
    ) {
      const item = target.closest(".sortable-item.content-block, .sortable-item[data-collapsible]");
      if (item) {
        _scSyncHeaderTitle(item);
      }
    }
  };

  const onChange = (e) => {
    const target = e.target;
    if (!target) return;

    if (target.matches(".banner-size-radio")) {
      const item = target.closest(".sortable-item.content-block, .sortable-item[data-collapsible]");
      if (item) {
        const cropInput = item.querySelector(".banner-crop-input");
        if (cropInput) {
          cropInput.setAttribute("cropping-size", target.value);
          cropInput.removeAttribute("disabled");
        }
        const cropWrap = item.querySelector(".banner-crop-btn-wrapper");
        if (cropWrap) {
          cropWrap.classList.remove("opacity-40", "pointer-events-none");
          cropWrap.removeAttribute("title");
        }
        const hint = item.querySelector(".banner-size-hint");
        if (hint) {
          hint.classList.add("hidden");
        }

        const contentList = document.getElementById("sortable-content-list");
        if (contentList) {
          const bannerItems = Array.from(contentList.querySelectorAll('.sortable-item[data-type="banner"]'));
          const idx = bannerItems.indexOf(item);
          if (idx !== -1) {
            let aspect = "720 / 1024";
            if (target.value === "720x720") aspect = "720 / 720";
            else if (target.value === "1024x720") aspect = "1024 / 720";

            document.querySelectorAll(".user-profile-preview").forEach((preview) => {
              const bannerWrappers = preview.querySelectorAll(".banner-block-wrapper");
              if (bannerWrappers[idx]) {
                bannerWrappers[idx].style.aspectRatio = aspect;
              }
            });
          }
        }
      }
    }

    if (target.matches('.separator-icon-radio, input[name*="[space_size]"], .separator-size-radio')) {
      const item = target.closest(".sortable-item.content-block, .sortable-item[data-collapsible]");
      if (item) {
        if (target.matches(".separator-icon-radio")) {
          const spaceOptions = item.querySelector(".separator-space-options");
          const sizeOptions = item.querySelector(".separator-size-options");
          const isBan = target.value === "none" || target.value === "ban";
          if (spaceOptions) {
            spaceOptions.hidden = !isBan;
            spaceOptions.classList.toggle("hidden", !isBan);
          }
          if (sizeOptions) {
            sizeOptions.hidden = isBan;
            sizeOptions.classList.toggle("hidden", isBan);
          }
        }
        _scSyncHeaderTitle(item);
      }
    }
  };

  const onCaptureClick = (e) => {
    if (_scBlockNextClick || _scIsDragging) {
      e.preventDefault();
      e.stopPropagation();
      _scBlockNextClick = false;
    }
  };

  const onContextMenu = (e) => {
    if (_scIsDragging) {
      e.preventDefault();
    }
  };

  const onBubbleClick = (e) => {
    if (!(e.target instanceof Element)) return;
    const addBtn = e.target.closest('button[name="add_content_type"], [data-sortable-add-btn]');
    if (addBtn && typeof sessionStorage !== "undefined") {
      try {
        sessionStorage.setItem("open_new_block_on_load", "true");
      } catch (_) {}
      return;
    }

    if (_scIsDragging || _scBlockNextClick) return;

    const target = e.target;
    if (!target) return;

    const contentItem = target.closest(".sortable-item.content-block, .sortable-item[data-collapsible]");
    if (!contentItem) return;

    if (target.closest(".checkbox-switch, .modal-btn, .modal-overlay, .modal-close-button, input, select, textarea, button, label")) {
      return;
    }

    const header = target.closest(".content-item-header, [data-sortable-header]");
    if (header) {
      if (contentItem.classList.contains("is-open")) {
        _scCollapseBlock(contentItem, true, true);
      } else {
        _scExpandBlock(contentItem, false, true);
      }
      return;
    }

    if (contentItem.classList.contains("is-collapsed")) {
      _scExpandBlock(contentItem, false, true);
    }
  };

  const onBlur = () => {
    if (typeof _scActiveSessionFinish === "function") {
      _scActiveSessionFinish();
    }
    document.querySelectorAll(".sortable-floating-avatar").forEach((el) => el.remove());
    document.querySelectorAll(".sortable-item.dragging, .sortable-item.is-drop-placeholder").forEach((el) => {
      el.classList.remove("dragging", "is-drop-placeholder");
      el.style.removeProperty("height");
      el.style.removeProperty("opacity");
    });
    document.body.classList.remove("is-sorting-items");
    _scIsDragging = false;
    _scBlockNextClick = false;
  };

  document.addEventListener("input", onInput);
  document.addEventListener("change", onChange);
  document.addEventListener("click", onCaptureClick, true);
  window.addEventListener("contextmenu", onContextMenu);
  document.addEventListener("click", onBubbleClick);
  window.addEventListener("blur", onBlur);

  _scInteractiveState = {
    destroy() {
      document.removeEventListener("input", onInput);
      document.removeEventListener("change", onChange);
      document.removeEventListener("click", onCaptureClick, true);
      window.removeEventListener("contextmenu", onContextMenu);
      document.removeEventListener("click", onBubbleClick);
      window.removeEventListener("blur", onBlur);
      _scInteractiveState = null;
    }
  };
}

/**
 * Inicializa todos los contenedores `.sortable-container` / `[data-sortable]` presentes
 * y restaura el bloque acordeón activo cuando corresponde.
 */
function _scInitAllContainers() {
  if (typeof document === "undefined") return;
  const containers = document.querySelectorAll(_SC_CONTAINER_SELECTOR);
  if (!containers.length) return;

  _scEnsureInteractiveListeners();

  containers.forEach((container) => {
    if (!container.dataset.sortableBound) {
      container.dataset.sortableBound = "true";
      _scInitContainer(container);
    }
  });

  const contentList = document.getElementById("sortable-content-list") || document.querySelector("[data-sortable-accordion]");
  if (contentList && typeof sessionStorage !== "undefined") {
    const allItems = _scGetDirectItems(contentList).filter(
      (it) => it.classList.contains("content-block") || it.hasAttribute("data-collapsible")
    );
    let openNew = null;
    let savedActiveId = null;
    try {
      openNew = sessionStorage.getItem("open_new_block_on_load");
      savedActiveId = sessionStorage.getItem("active_content_block_id");
    } catch (_) {}

    if (openNew === "true" && allItems.length > 0) {
      try {
        sessionStorage.removeItem("open_new_block_on_load");
      } catch (_) {}
      const lastItem = allItems[allItems.length - 1];
      allItems.forEach((it) => {
        if (it === lastItem) {
          _scExpandBlock(it, true, false);
        } else {
          _scCollapseBlock(it, false, false);
        }
      });
    } else if (savedActiveId) {
      const targetItem = document.getElementById(savedActiveId);
      if (targetItem) {
        allItems.forEach((it) => {
          if (it === targetItem) {
            _scExpandBlock(it, false, false);
          } else {
            _scCollapseBlock(it, false, false);
          }
        });
      }
    }
  }
}

/**
 * Inicializa el sistema de listas ordenables y bloques colapsables.
 *
 * @returns {{ init: Function, initContainer: Function, expand: Function, collapse: Function, refresh: Function, destroy: Function }|undefined}
 */
export function sortableContent() {
  if (typeof window === "undefined" || typeof document === "undefined") return undefined;

  const refresh = () => _scInitAllContainers();

  const destroy = () => {
    _scContainerDestroyers.forEach((fn) => fn());
    _scContainerDestroyers.clear();
    if (_scInteractiveState) {
      _scInteractiveState.destroy();
    }
    if (_scBootState) {
      document.removeEventListener("previewUpdated", _scBootState.onRebind);
      document.removeEventListener("remoteContentUpdated", _scBootState.onRebind);
      document.removeEventListener("designDraftDiscarded", _scBootState.onRebind);
      window.removeEventListener("pageshow", _scBootState.onRebind);
      _scBootState = null;
    }
    if (_scBlockClickTimer) {
      clearTimeout(_scBlockClickTimer);
      _scBlockClickTimer = null;
    }
    _scIsDragging = false;
    _scBlockNextClick = false;
    _scActiveSessionFinish = null;
    window.__fmeSortableBound = false;
  };

  refresh();

  if (!window.__fmeSortableBound) {
    window.__fmeSortableBound = true;

    const onRebind = () => {
      try {
        _scInitAllContainers();
      } catch (err) {
        console.warn("sortableContent rebind warning:", err);
      }
    };

    document.addEventListener("previewUpdated", onRebind);
    document.addEventListener("remoteContentUpdated", onRebind);
    document.addEventListener("designDraftDiscarded", onRebind);
    window.addEventListener("pageshow", onRebind);

    _scBootState = { onRebind };
  }

  const api = {
    init: sortableContent,
    initContainer: _scInitContainer,
    expand: _scExpandBlock,
    collapse: _scCollapseBlock,
    refresh,
    destroy
  };

  window.SortableContent = api;
  return api;
}
