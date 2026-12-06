/**
 * 🧭 floatingScroll.js
 *
 * Barra de scroll flotante (overlay) que no interactúa ni afecta el ancho (`width`) de la página
 * ni de contenedores HTML internos (popovers, modales, selects, listas y textareas).
 * Reproduce el funcionamiento nativo completo (tamaño proporcional del thumb, arrastre 1:1 sin lag,
 * salto al hacer clic en el carril, auto-ocultación si no hay contenido desplazable y actualización
 * reactiva ante cambios de DOM/tamaño).
 *
 * Compatible nativamente con las clases responsivas `no-desk`, `no-tablet`, `no-phone` (y `querie.js`)
 * así como con todas las clases de color compiladas por JIT (`color1`, `color2`, `color3`... `colorN`).
 *
 * @function floatingScroll
 * @description Inicializa la barra de scroll flotante en la ventana principal o en contenedores específicos.
 *
 * @param {number|string} [width=8] - Ancho de la barra en px (ej. `8` o `"8px"`).
 * @param {string} [color='color2'] - Clase de color (`'color1'`, `'color2'`, ...) o valor CSS directo.
 * @param {string|string[]} [responsive=''] - Clases responsivas (`'no-desk'`, `'no-tablet'`, `'no-phone'`).
 * @param {Object} [options={}] - Opciones adicionales:
 * @param {HTMLElement|null} [options.container=null] - Elemento HTML contenedor para modo local.
 * @param {boolean} [options.hidden=false] - Oculta visualmente el track/thumb manteniendo oculta la scrollbar nativa.
 * @param {number} [options.hoverExpand=4] - Píxeles extra de ancho al hacer hover o arrastrar.
 * @param {number} [options.minThumbHeight=36] - Altura mínima del thumb en píxeles.
 * @param {number} [options.offsetRight=3] - Separación desde el borde derecho en píxeles.
 * @param {number} [options.offsetY=4] - Margen vertical superior/inferior del carril en píxeles.
 * @param {number} [options.opacity=0.65] - Opacidad base del thumb.
 * @param {boolean} [options.autoHide=false] - Atenúa la barra tras inactividad de scroll.
 *
 * @example
 * // HTML - Contenedor interno con scroll flotante automático
 * <div class="floating-scroll h300 overflow-y-auto">
 *   <p>Contenido largo desplazable sin afectar el ancho del contenedor...</p>
 * </div>
 *
 * @example
 * // JavaScript - Adjuntar scroll flotante a un contenedor específico
 * window.FloatingScroll.attach(document.getElementById('miPanel'), {
 *   width: 7,
 *   color: 'color2',
 *   hoverExpand: 3,
 *   minThumbHeight: 36
 * });
 *
 * @example
 * // Configuración en jsConfig.json (barra global en la página)
 * {
 *   "floatingScroll": [8, "color2", "no-phone"]
 * }
 *
 * @css .floating-scroll - Clase para inicializar automáticamente el scroll flotante en contenedores
 *
 * @returns {FloatingScroll}
 */

const _fsResponsiveSet = new Set([
  "no-desk",
  "no-tablet",
  "no-phone",
  "no-desk-css",
  "no-tablet-css",
  "no-phone-css",
  "no-dark-mode",
  "no-light-mode"
]);

const _fsContainerInstances = new Set();
let _fsGlobalCaptureWin = null;
let _fsGlobalCaptureHandler = null;
let _fsBoxIdCounter = 0;

/**
 * Resuelve un token de color reutilizando `window.FmeUi.resolveColorValue` cuando está disponible.
 * Distingue entre clases utilitarias (`color2`, `texto`, ...) y valores CSS directos (`#hex`, `rgb(...)`, `var(...)`).
 *
 * @param {string} token Clase o valor de color.
 * @returns {{ className: string, cssColor: string }}
 */
function _fsResolveColorToken(token) {
  if (!token || typeof token !== "string") {
    return { className: "color2", cssColor: "" };
  }

  const trimmed = token.trim();
  if (!trimmed) {
    return { className: "color2", cssColor: "" };
  }

  const semanticMap = {
    texto: "texto",
    textc: "textc",
    textw: "textw",
    textb: "textb",
    "color-success": "color-success",
    "color-caution": "color-caution",
    "color-danger": "color-danger"
  };

  if (semanticMap[trimmed]) {
    return { className: semanticMap[trimmed], cssColor: "" };
  }

  const matchColor = trimmed.match(/^(?:color|back)(\d+)(?:-hover)?$/i);
  if (matchColor) {
    return { className: `color${parseInt(matchColor[1], 10)}`, cssColor: "" };
  }

  if (
    trimmed.startsWith("#") ||
    trimmed.startsWith("rgb") ||
    trimmed.startsWith("hsl") ||
    trimmed.startsWith("oklch") ||
    trimmed.startsWith("oklab") ||
    trimmed.startsWith("color-mix(") ||
    trimmed.startsWith("var(")
  ) {
    return { className: "", cssColor: trimmed };
  }

  const uiUtils = typeof window !== "undefined" ? window.FmeUi : null;
  if (uiUtils && typeof uiUtils.resolveColorValue === "function") {
    const resolved = uiUtils.resolveColorValue(trimmed);
    if (resolved && resolved !== trimmed) {
      return { className: trimmed, cssColor: "" };
    }
  }

  return { className: trimmed, cssColor: "" };
}

/**
 * Determina si un token corresponde a una clase responsiva o de tema del framework.
 *
 * @param {string} token Token de clase CSS.
 * @returns {boolean}
 */
function _fsIsResponsiveOrThemeClass(token) {
  return _fsResponsiveSet.has(token) || /^no-[a-z0-9_-]+(-css)?$/.test(token);
}

/**
 * Extrae y separa la clase/valor de color y las clases responsivas.
 *
 * @param {string} colorArg Segundo parámetro (`color`).
 * @param {string|string[]} responsiveArg Tercer parámetro (`responsive`).
 * @returns {{ colorInfo: { className: string, cssColor: string }, responsiveList: string[] }}
 */
function _fsParseColorAndResponsive(colorArg, responsiveArg) {
  const tokens = [];

  if (typeof colorArg === "string" && colorArg.trim() !== "") {
    tokens.push(...colorArg.trim().split(/\s+/));
  }

  if (Array.isArray(responsiveArg)) {
    responsiveArg.forEach((item) => {
      if (typeof item === "string" && item.trim() !== "") {
        tokens.push(...item.trim().split(/\s+/));
      }
    });
  } else if (typeof responsiveArg === "string" && responsiveArg.trim() !== "") {
    tokens.push(...responsiveArg.trim().split(/\s+/));
  }

  const responsiveSet = new Set();
  let chosenColorToken = "";

  for (const tk of tokens) {
    if (_fsIsResponsiveOrThemeClass(tk)) {
      responsiveSet.add(tk);
    } else if (!chosenColorToken) {
      chosenColorToken = tk;
    }
  }

  return {
    colorInfo: _fsResolveColorToken(chosenColorToken || "color2"),
    responsiveList: Array.from(responsiveSet)
  };
}

/**
 * Registra una instancia en modo contenedor y comparte un único listener `scroll` en captura
 * sobre `window` para evitar N listeners globales simultáneos.
 *
 * @param {FloatingScroll} instance Instancia activa en modo contenedor.
 */
function _fsRegisterContainerInstance(instance) {
  _fsContainerInstances.add(instance);
  const win = instance.win || (typeof window !== "undefined" ? window : null);
  if (!win || _fsGlobalCaptureHandler) return;

  _fsGlobalCaptureWin = win;
  _fsGlobalCaptureHandler = (e) => {
    const scrollTarget = e ? e.target : null;
    for (const inst of _fsContainerInstances) {
      if (inst.isDestroyed || !inst.container) continue;
      if (scrollTarget === inst.container) continue;
      if (
        !scrollTarget ||
        scrollTarget === inst.doc ||
        scrollTarget === inst.doc?.documentElement ||
        scrollTarget === inst.win ||
        (typeof scrollTarget.contains === "function" && scrollTarget.contains(inst.container))
      ) {
        inst._scheduleUpdate();
      }
    }
  };
  win.addEventListener("scroll", _fsGlobalCaptureHandler, { passive: true, capture: true });
}

/**
 * Elimina una instancia en modo contenedor del registro compartido y libera el listener
 * global si no quedan contenedores activos.
 *
 * @param {FloatingScroll} instance Instancia a desregistrar.
 */
function _fsUnregisterContainerInstance(instance) {
  _fsContainerInstances.delete(instance);
  if (_fsContainerInstances.size === 0 && _fsGlobalCaptureWin && _fsGlobalCaptureHandler) {
    _fsGlobalCaptureWin.removeEventListener("scroll", _fsGlobalCaptureHandler, { capture: true });
    _fsGlobalCaptureWin = null;
    _fsGlobalCaptureHandler = null;
  }
}

/**
 * Clase principal para la barra de scroll flotante de alto rendimiento.
 */
export class FloatingScroll {
  /**
   * @param {number|string|HTMLElement|Object} [width=8] Ancho en px, o contenedor/opciones en uso abreviado.
   * @param {string|Object} [color='color2'] Clase de color o valor CSS.
   * @param {string|string[]} [responsive=''] Clases responsivas.
   * @param {Object} [options={}] Configuración adicional (`container`, `hidden`, etc.).
   */
  constructor(width = 8, color = "color2", responsive = "", options = {}) {
    if (typeof HTMLElement !== "undefined" && width instanceof HTMLElement) {
      const containerOpts = (typeof color === "object" && color !== null) ? color : {};
      options = Object.assign({}, containerOpts, { container: width });
      width = options.width ?? 6;
      color = options.color ?? "color2";
      responsive = options.responsive ?? "";
    } else if (typeof width === "object" && width !== null) {
      options = width;
      width = options.width ?? 8;
      color = options.color ?? "color2";
      responsive = options.responsive ?? "";
    } else if (typeof width === "string" && isNaN(parseFloat(width)) && typeof color === "number") {
      const temp = width;
      width = color;
      color = temp;
    }

    const rawOpts = options && typeof options === "object" ? options : {};
    this.container = (typeof HTMLElement !== "undefined" && rawOpts.container instanceof HTMLElement)
      ? rawOpts.container
      : null;
    this.isContainerMode = !!this.container;

    const parsedWidth = parseFloat(width);
    this.width = Number.isFinite(parsedWidth) && parsedWidth > 0 ? parsedWidth : (this.isContainerMode ? 6 : 8);

    const { colorInfo, responsiveList } = _fsParseColorAndResponsive(color, responsive);
    this.colorInfo = colorInfo;
    this.responsiveClasses = responsiveList;

    this.doc = this.container
      ? (this.container.ownerDocument || (typeof document !== "undefined" ? document : null))
      : (rawOpts.targetDocument || (rawOpts.targetWindow ? rawOpts.targetWindow.document : (typeof document !== "undefined" ? document : null)));
    this.win = rawOpts.targetWindow || (this.doc && this.doc.defaultView ? this.doc.defaultView : (typeof window !== "undefined" ? window : null));

    this.options = {
      hoverExpand: rawOpts.hoverExpand !== undefined ? Number(rawOpts.hoverExpand) : (this.isContainerMode ? 2 : 4),
      minThumbHeight: rawOpts.minThumbHeight !== undefined ? Number(rawOpts.minThumbHeight) : (this.isContainerMode ? 24 : 36),
      offsetRight: rawOpts.offsetRight !== undefined ? Number(rawOpts.offsetRight) : (this.isContainerMode ? 2 : 3),
      offsetY: rawOpts.offsetY !== undefined ? Number(rawOpts.offsetY) : 4,
      opacity: rawOpts.opacity !== undefined ? Number(rawOpts.opacity) : 0.65,
      autoHide: Boolean(rawOpts.autoHide),
      zIndex: rawOpts.zIndex !== undefined ? rawOpts.zIndex : undefined
    };

    this.hidden = Boolean(rawOpts.hidden);

    if (this.isContainerMode) {
      if (this.container.__floatingScrollInstance && this.container.__floatingScrollInstance !== this) {
        this.container.__floatingScrollInstance.destroy();
      }
      this.container.__floatingScrollInstance = this;
    } else {
      if (this.win && this.win.__floatingScrollInstance && this.win.__floatingScrollInstance !== this) {
        this.win.__floatingScrollInstance.destroy();
      }
      if (this.win) {
        this.win.__floatingScrollInstance = this;
      }
    }

    this.isDragging = false;
    this.isHovered = false;
    this.dragStartY = 0;
    this.dragStartScrollTop = 0;
    this.thumbHeight = 0;
    this.thumbTop = 0;
    this.maxScrollTop = 0;
    this.maxThumbTop = 0;
    this.rafId = null;
    this.hideTimer = null;
    this.isDestroyed = false;
    this._isUpdatingTrack = false;
    this._managedClasses = [];
    this._lastTrackBox = null;
    this._hitAreaWidth = Math.max(12, this.width + this.options.hoverExpand + this.options.offsetRight * 2);

    this._initDOM();
    this._bindEvents();
    this.refresh();
  }

  /**
   * Adjunta o actualiza una instancia de FloatingScroll sobre un contenedor HTML.
   *
   * @param {HTMLElement} containerEl Contenedor con scroll vertical.
   * @param {Object} [options={}] Opciones (`width`, `color`, `responsive`, `hidden`, `hoverExpand`, etc.).
   * @returns {FloatingScroll|null}
   */
  static attach(containerEl, options = {}) {
    if (!containerEl || !(containerEl instanceof HTMLElement)) {
      return null;
    }
    const existing = containerEl.__floatingScrollInstance;
    if (existing && !existing.isDestroyed) {
      if (options.width !== undefined) existing.setWidth(options.width);
      if (options.color !== undefined) existing.setColor(options.color);
      if (options.responsive !== undefined) existing.setResponsive(options.responsive);
      if (options.hidden !== undefined) existing.setHidden(options.hidden);
      if (options.zIndex !== undefined) {
        existing.options.zIndex = options.zIndex;
        if (existing.track) existing.track.style.zIndex = String(options.zIndex);
      }
      existing.refresh();
      return existing;
    }

    const width = options.width ?? 6;
    const color = options.color ?? "color2";
    const responsive = options.responsive ?? "";
    return new FloatingScroll(width, color, responsive, Object.assign({}, options, { container: containerEl }));
  }

  /**
   * Desvincula y destruye la instancia de FloatingScroll asociada a un contenedor HTML.
   *
   * @param {HTMLElement} containerEl Contenedor objetivo.
   * @returns {void}
   */
  static detach(containerEl) {
    if (containerEl && containerEl.__floatingScrollInstance) {
      containerEl.__floatingScrollInstance.destroy();
    }
  }

  /**
   * Inicializa declarativamente todos los contenedores marcados con `.floating-scroll`
   * dentro del subárbol indicado.
   *
   * @param {ParentNode} [root=document] Nodo raíz de búsqueda.
   * @returns {FloatingScroll[]} Instancias creadas.
   */
  static initAll(root = typeof document !== "undefined" ? document : null) {
    if (!root || typeof root.querySelectorAll !== "function") return [];
    const created = [];
    const targets = [];
    if (typeof HTMLElement !== "undefined" && root instanceof HTMLElement && root.classList.contains("floating-scroll")) {
      targets.push(root);
    }
    root.querySelectorAll(".floating-scroll").forEach((el) => targets.push(el));

    targets.forEach((el) => {
      if (el.__floatingScrollInstance && !el.__floatingScrollInstance.isDestroyed) return;
      const ds = el.dataset || {};
      const opts = {};
      if (ds.fsWidth !== undefined) opts.width = parseFloat(ds.fsWidth);
      if (ds.fsColor !== undefined) opts.color = ds.fsColor;
      if (ds.fsResponsive !== undefined) opts.responsive = ds.fsResponsive;
      if (ds.fsAutohide !== undefined) opts.autoHide = ds.fsAutohide === "true" || ds.fsAutohide === "1";
      if (ds.fsHidden !== undefined) opts.hidden = ds.fsHidden === "true" || ds.fsHidden === "1";
      const instance = FloatingScroll.attach(el, opts);
      if (instance) created.push(instance);
    });

    return created;
  }

  /**
   * Ejecuta una mutación interna del track evitando reentrancias en `_trackObserver`.
   *
   * @param {Function} fn Callback de actualización.
   * @private
   */
  _withTrackUpdate(fn) {
    this._isUpdatingTrack = true;
    try {
      fn();
    } finally {
      this._isUpdatingTrack = false;
    }
  }

  /**
   * Construye la estructura DOM flotante y aplica la clase correspondiente para ocultar
   * la barra nativa sin alterar el `width` del viewport o contenedor.
   *
   * @private
   */
  _initDOM() {
    if (!this.doc || !this.doc.documentElement) return;

    if (this.isContainerMode) {
      this.container.classList.add("has-floating-scroll-box");
      if (!this.container.id) {
        _fsBoxIdCounter += 1;
        this.container.id = `fme-fs-box-${_fsBoxIdCounter}`;
      }
    } else {
      this.doc.documentElement.classList.add("has-floating-scroll");
    }

    this.track = this.doc.createElement("div");
    if (this.isContainerMode) {
      this.track.setAttribute("aria-controls", this.container.id);
    } else {
      this.track.id = "floating-scroll-track";
      this.track.setAttribute("aria-controls", (this.doc.body && this.doc.body.id) ? this.doc.body.id : "body");
    }
    this.track.setAttribute("role", "scrollbar");
    this.track.setAttribute("aria-orientation", "vertical");
    this.track.setAttribute("aria-valuemin", "0");
    this.track.setAttribute("aria-valuemax", "100");
    this.track.setAttribute("aria-valuenow", "0");

    this._applyClassesAndStyles();
    this._ensureThumbElement();

    if (this.doc.body) {
      this.doc.body.appendChild(this.track);
    } else {
      this.doc.documentElement.appendChild(this.track);
    }
  }

  /**
   * Garantiza que el elemento hijo `.floating-scroll-thumb` exista dentro del track.
   *
   * @private
   */
  _ensureThumbElement() {
    if (!this.track) return;

    let thumb = (this.thumb && this.thumb.parentNode === this.track)
      ? this.thumb
      : this.track.querySelector(".floating-scroll-thumb");

    if (!thumb) {
      thumb = this.doc.createElement("div");
      thumb.className = "floating-scroll-thumb";
      this._withTrackUpdate(() => {
        this.track.appendChild(thumb);
      });
    }

    this.thumb = thumb;
  }

  /**
   * Aplica las clases de color, responsivas y variables CSS mínimas al track
   * preservando clases personalizadas añadidas por el usuario.
   *
   * @private
   */
  _applyClassesAndStyles() {
    if (!this.track) return;

    this._hitAreaWidth = Math.max(12, this.width + this.options.hoverExpand + this.options.offsetRight * 2);

    this._withTrackUpdate(() => {
      if (this._managedClasses.length > 0) {
        this.track.classList.remove(...this._managedClasses);
      }

      const nextClasses = ["floating-scroll-track"];
      if (this.isContainerMode) {
        nextClasses.push("is-container-scroll");
      }
      if (this.colorInfo.className) {
        nextClasses.push(this.colorInfo.className);
      }
      for (const rc of this.responsiveClasses) {
        nextClasses.push(rc);
      }

      this.track.classList.add(...nextClasses);
      this._managedClasses = nextClasses;

      const s = this.track.style;
      s.setProperty("--fs-width", `${this.width}px`);
      s.setProperty("--fs-hover-expand", `${this.options.hoverExpand}px`);
      s.setProperty("--fs-offset-right", `${this.options.offsetRight}px`);
      s.setProperty("--fs-opacity", String(this.options.opacity));

      if (this.options.zIndex !== undefined) {
        s.zIndex = String(this.options.zIndex);
      } else {
        s.removeProperty("z-index");
      }

      if (!this.isContainerMode) {
        s.top = `${this.options.offsetY}px`;
        s.bottom = `${this.options.offsetY}px`;
        s.left = "auto";
        s.height = "auto";
      }

      this.track.hidden = this.hidden;

      if (this.colorInfo.cssColor) {
        s.color = this.colorInfo.cssColor;
      } else {
        s.removeProperty("color");
      }

      this._lastTrackBox = null;
    });
  }

  /**
   * Actualiza las clases de estado visual del track (`is-hovered`, `is-dragging`).
   *
   * @private
   */
  _syncTrackStateClasses() {
    if (!this.track) return;
    this._withTrackUpdate(() => {
      this.track.classList.toggle("is-hovered", this.isHovered);
      this.track.classList.toggle("is-dragging", this.isDragging);
      if (this.isHovered || this.isDragging) {
        this.track.classList.remove("is-idle-hidden");
      }
    });
  }

  /**
   * Restaura propiedades modificadas al iniciar el arrastre del thumb.
   *
   * @param {PointerEvent} [e] Evento opcional de cierre.
   * @private
   */
  _endDrag(e) {
    if (!this.isDragging) return;
    this.isDragging = false;

    if (this.isContainerMode && this.container) {
      this.container.style.scrollBehavior = this._prevContainerScrollBehavior || "";
    } else if (this.doc) {
      if (this.doc.documentElement) {
        this.doc.documentElement.style.scrollBehavior = this._prevHtmlScrollBehavior || "";
      }
      if (this.doc.body) {
        this.doc.body.style.scrollBehavior = this._prevBodyScrollBehavior || "";
        this.doc.body.classList.remove("floating-scroll-dragging");
      }
    }

    if (this.track && this.track.releasePointerCapture && e && e.pointerId !== undefined) {
      try {
        this.track.releasePointerCapture(e.pointerId);
      } catch (_) {}
    }

    if (typeof window !== "undefined" && window !== this.win) {
      window.removeEventListener("pointermove", this._onPointerMove);
      window.removeEventListener("pointerup", this._onPointerUp);
      window.removeEventListener("pointercancel", this._onPointerUp);
    }

    this._syncTrackStateClasses();
  }

  /**
   * Vincula los eventos de scroll, resize, mutación de contenido y arrastre 1:1.
   *
   * @private
   */
  _bindEvents() {
    if (!this.win || !this.doc) return;

    this._onScroll = () => {
      if (this.isDestroyed) return;
      if (this.options.autoHide && this.track && !this.isDragging && !this.isHovered) {
        this._withTrackUpdate(() => this.track.classList.remove("is-idle-hidden"));
        clearTimeout(this.hideTimer);
        this.hideTimer = setTimeout(() => {
          if (!this.isDestroyed && !this.isDragging && !this.isHovered && this.track) {
            this._withTrackUpdate(() => this.track.classList.add("is-idle-hidden"));
          }
        }, 1200);
      }
      this._scheduleUpdate();
    };

    this._onResize = () => {
      if (this.isDestroyed) return;
      this._scheduleUpdate();
    };

    if (this.isContainerMode) {
      this.container.addEventListener("scroll", this._onScroll, { passive: true });
      if (this.container.tagName === "TEXTAREA") {
        this._onTextareaInput = () => this._scheduleUpdate();
        this.container.addEventListener("input", this._onTextareaInput, { passive: true });
      }
      _fsRegisterContainerInstance(this);
    } else {
      this.win.addEventListener("scroll", this._onScroll, { passive: true });
    }

    this.win.addEventListener("resize", this._onResize, { passive: true });

    if (typeof ResizeObserver !== "undefined") {
      this._resizeObserver = new ResizeObserver(this._onResize);
      if (this.isContainerMode) {
        this._resizeObserver.observe(this.container);
        Array.from(this.container.children).forEach((child) => {
          this._resizeObserver.observe(child);
        });
      } else {
        this._resizeObserver.observe(this.doc.documentElement);
        if (this.doc.body) {
          this._resizeObserver.observe(this.doc.body);
        }
      }
    }

    if (this.isContainerMode && typeof MutationObserver !== "undefined" && this.container.tagName !== "TEXTAREA") {
      this._containerMutationObserver = new MutationObserver(() => {
        if (this.isDestroyed) return;
        if (this._resizeObserver) {
          Array.from(this.container.children).forEach((child) => {
            try { this._resizeObserver.observe(child); } catch (_) {}
          });
        }
        this._scheduleUpdate();
      });
      this._containerMutationObserver.observe(this.container, {
        childList: true,
        subtree: true,
        attributes: true,
        attributeFilter: ["style", "class", "hidden"]
      });
    }

    this._onMouseEnter = () => {
      this.isHovered = true;
      clearTimeout(this.hideTimer);
      this._syncTrackStateClasses();
    };

    this._onMouseLeave = () => {
      this.isHovered = false;
      if (!this.isDragging) {
        this._syncTrackStateClasses();
      }
    };

    this.track.addEventListener("mouseenter", this._onMouseEnter);
    this.track.addEventListener("mouseleave", this._onMouseLeave);

    this._onPointerDown = (e) => {
      if (e.button !== undefined && e.button !== 0) return;
      this._ensureThumbElement();

      const clickedThumb = e.target && typeof e.target.closest === "function"
        ? e.target.closest(".floating-scroll-thumb")
        : null;

      if (!clickedThumb) {
        const trackRect = this.track.getBoundingClientRect();
        const clickY = e.clientY - trackRect.top;
        const targetThumbTop = Math.max(
          0,
          Math.min(this.maxThumbTop, clickY - this.thumbHeight * 0.5)
        );
        const ratio = this.maxThumbTop > 0 ? targetThumbTop / this.maxThumbTop : 0;
        if (this.isContainerMode) {
          if (typeof this.container.scrollTo === "function") {
            this.container.scrollTo({ top: ratio * this.maxScrollTop, behavior: "smooth" });
          } else {
            this.container.scrollTop = ratio * this.maxScrollTop;
          }
        } else {
          this.win.scrollTo({ top: ratio * this.maxScrollTop, behavior: "smooth" });
        }
        return;
      }

      e.preventDefault();
      e.stopPropagation();

      this.isDragging = true;
      this.dragStartY = e.clientY;
      this.dragStartScrollTop = this.isContainerMode
        ? (this.container.scrollTop || 0)
        : (this.win.scrollY || this.doc.documentElement.scrollTop || 0);

      if (this.isContainerMode) {
        this._prevContainerScrollBehavior = this.container.style.scrollBehavior;
        this.container.style.scrollBehavior = "auto";
      } else {
        this._prevHtmlScrollBehavior = this.doc.documentElement.style.scrollBehavior;
        this._prevBodyScrollBehavior = this.doc.body ? this.doc.body.style.scrollBehavior : "";
        this.doc.documentElement.style.scrollBehavior = "auto";
        if (this.doc.body) {
          this.doc.body.style.scrollBehavior = "auto";
          this.doc.body.classList.add("floating-scroll-dragging");
        }
      }

      if (this.track.setPointerCapture && e.pointerId !== undefined) {
        try {
          this.track.setPointerCapture(e.pointerId);
        } catch (_) {}
      }

      if (typeof window !== "undefined" && window !== this.win) {
        window.addEventListener("pointermove", this._onPointerMove, { passive: false });
        window.addEventListener("pointerup", this._onPointerUp);
        window.addEventListener("pointercancel", this._onPointerUp);
      }

      this._syncTrackStateClasses();
    };

    this._onPointerMove = (e) => {
      if (!this.isDragging) return;
      e.preventDefault();

      const deltaY = e.clientY - this.dragStartY;
      const scrollRatio = this.maxThumbTop > 0 ? this.maxScrollTop / this.maxThumbTop : 0;
      const nextScrollTop = Math.max(
        0,
        Math.min(this.maxScrollTop, this.dragStartScrollTop + deltaY * scrollRatio)
      );

      if (this.isContainerMode) {
        this.container.scrollTop = nextScrollTop;
      } else {
        this.win.scrollTo(0, nextScrollTop);
      }

      if (this.thumb) {
        const progress = this.maxScrollTop > 0 ? nextScrollTop / this.maxScrollTop : 0;
        this.thumbTop = Math.round(progress * this.maxThumbTop);
        this.thumb.style.transform = `translate3d(0, ${this.thumbTop}px, 0)`;
        this._withTrackUpdate(() => {
          this.track.setAttribute("aria-valuenow", String(Math.round(progress * 100)));
        });
      }
    };

    this._onPointerUp = (e) => {
      this._endDrag(e);
    };

    this.track.addEventListener("pointerdown", this._onPointerDown);
    this.win.addEventListener("pointermove", this._onPointerMove, { passive: false });
    this.win.addEventListener("pointerup", this._onPointerUp);
    this.win.addEventListener("pointercancel", this._onPointerUp);

    if (typeof MutationObserver !== "undefined") {
      this._trackObserver = new MutationObserver(() => {
        if (this.isDestroyed || this._isUpdatingTrack) return;
        const isHiddenByResponsive =
          this.hidden ||
          this.track.hidden ||
          this.track.style.display === "none" ||
          this.track.getAttribute("aria-hidden") === "true";

        if (!isHiddenByResponsive) {
          this._ensureThumbElement();
          this._scheduleUpdate();
        }
      });
      this._trackObserver.observe(this.track, {
        childList: true,
        attributes: true,
        attributeFilter: ["style", "aria-hidden", "hidden"]
      });
    }
  }

  /**
   * Agenda un único cálculo por cuadro de animación (`requestAnimationFrame`).
   *
   * @private
   */
  _scheduleUpdate() {
    if (this.rafId) return;
    const reqAnim = (this.win && this.win.requestAnimationFrame) ? this.win.requestAnimationFrame : requestAnimationFrame;
    this.rafId = reqAnim(() => {
      this.rafId = null;
      this._updateMetricsAndPosition();
    });
  }

  /**
   * Calcula dimensiones proporcionales leyendo todo el layout primero y escribiendo
   * cambios de estilo agrupados para evitar reflujos múltiples.
   *
   * @private
   */
  _updateMetricsAndPosition() {
    if (this.isDestroyed || !this.track || !this.win || !this.doc) return;

    if (this.isContainerMode && !this.container.isConnected) {
      this.destroy();
      return;
    }

    const trackHiddenByAttr = this.hidden ||
      this.track.hidden ||
      this.track.style.display === "none" ||
      this.track.getAttribute("aria-hidden") === "true";

    if (trackHiddenByAttr) return;

    const getCS = this.win.getComputedStyle;
    const trackCS = getCS ? getCS(this.track) : null;
    if (trackCS && trackCS.display === "none") return;

    if (!this.thumb || this.thumb.parentNode !== this.track) {
      this._ensureThumbElement();
    }
    if (!this.thumb) return;

    // 1) FASE DE LECTURA DE LAYOUT
    let viewportHeight = 0;
    let scrollHeight = 0;
    let currentScrollTop = 0;
    let nextTrackBox = null;
    let trackHeight = 0;
    let shouldHide = false;

    if (this.isContainerMode) {
      const rect = this.container.getBoundingClientRect();
      const cs = getCS ? getCS(this.container) : null;
      if (rect.width <= 0 || rect.height <= 0 || (cs && (cs.display === "none" || cs.visibility === "hidden"))) {
        shouldHide = true;
      } else {
        viewportHeight = this.container.clientHeight || rect.height;
        scrollHeight = this.container.scrollHeight;
        currentScrollTop = this.container.scrollTop || 0;

        const safeOffsetY = Math.min(this.options.offsetY, Math.floor(rect.height / 6));
        trackHeight = Math.max(1, Math.round(rect.height - safeOffsetY * 2));
        nextTrackBox = {
          top: Math.round(rect.top + safeOffsetY),
          left: Math.round(rect.right - this._hitAreaWidth),
          height: trackHeight
        };
      }
    } else {
      const docEl = this.doc.documentElement;
      const body = this.doc.body;
      viewportHeight = this.win.innerHeight || docEl.clientHeight;
      scrollHeight = Math.max(
        docEl.scrollHeight,
        body ? body.scrollHeight : 0,
        docEl.offsetHeight,
        body ? body.offsetHeight : 0
      );
      currentScrollTop = this.win.scrollY || docEl.scrollTop || 0;
      trackHeight = Math.max(1, viewportHeight - this.options.offsetY * 2);
    }

    // 2) FASE DE CÁLCULO
    if (shouldHide) {
      this._withTrackUpdate(() => {
        this.track.style.visibility = "hidden";
        this.track.style.pointerEvents = "none";
      });
      return;
    }

    this.maxScrollTop = Math.max(0, scrollHeight - viewportHeight);
    if (this.maxScrollTop <= 1) {
      this._withTrackUpdate(() => {
        this.track.style.visibility = "hidden";
        this.track.style.pointerEvents = "none";
      });
      return;
    }

    const proportionalHeight = (viewportHeight / Math.max(1, scrollHeight)) * trackHeight;
    const clampedMinThumb = Math.min(this.options.minThumbHeight, trackHeight);
    this.thumbHeight = Math.max(clampedMinThumb, Math.min(trackHeight, Math.round(proportionalHeight)));
    this.maxThumbTop = Math.max(0, trackHeight - this.thumbHeight);

    const clampedScroll = Math.max(0, Math.min(this.maxScrollTop, currentScrollTop));
    const scrollProgress = this.maxScrollTop > 0 ? clampedScroll / this.maxScrollTop : 0;
    this.thumbTop = Math.round(scrollProgress * this.maxThumbTop);
    const progressPct = String(Math.round(scrollProgress * 100));

    // 3) FASE DE ESCRITURA AGRUPADA
    this._withTrackUpdate(() => {
      if (this.isContainerMode && nextTrackBox) {
        const prev = this._lastTrackBox;
        if (!prev || prev.top !== nextTrackBox.top || prev.left !== nextTrackBox.left || prev.height !== nextTrackBox.height) {
          this.track.style.top = `${nextTrackBox.top}px`;
          this.track.style.left = `${nextTrackBox.left}px`;
          this.track.style.height = `${nextTrackBox.height}px`;
          this._lastTrackBox = nextTrackBox;
        }
      }

      this.track.style.visibility = "visible";
      this.track.style.pointerEvents = "auto";
      this.track.setAttribute("aria-valuenow", progressPct);
    });

    this.thumb.style.height = `${this.thumbHeight}px`;
    this.thumb.style.transform = `translate3d(0, ${this.thumbTop}px, 0)`;
  }

  /**
   * Oculta o muestra visualmente el carril flotante manteniendo oculta la barra nativa del navegador.
   *
   * @param {boolean} hidden True para ocultar visualmente la barra flotante.
   * @returns {this}
   */
  setHidden(hidden) {
    this.hidden = Boolean(hidden);
    if (this.track) {
      this._withTrackUpdate(() => {
        this.track.hidden = this.hidden;
      });
    }
    if (!this.hidden) {
      this.refresh();
    }
    return this;
  }

  /**
   * Cambia dinámicamente el ancho de la barra en píxeles.
   *
   * @param {number} width Nuevo ancho en px.
   * @returns {this}
   */
  setWidth(width) {
    const parsed = parseFloat(width);
    if (Number.isFinite(parsed) && parsed > 0) {
      this.width = parsed;
      this._applyClassesAndStyles();
      this.refresh();
    }
    return this;
  }

  /**
   * Cambia dinámicamente la clase o color CSS (`color1`, `color2`, `#hex`, `var(--...)`).
   *
   * @param {string} color Nueva clase de color o valor CSS.
   * @returns {this}
   */
  setColor(color) {
    this.colorInfo = _fsResolveColorToken(color);
    this._applyClassesAndStyles();
    return this;
  }

  /**
   * Actualiza las clases responsivas (`no-desk`, `no-tablet`, `no-phone`).
   *
   * @param {string|string[]} responsive Clases responsivas separadas por espacio o array.
   * @returns {this}
   */
  setResponsive(responsive) {
    const { responsiveList } = _fsParseColorAndResponsive("", responsive);
    this.responsiveClasses = responsiveList;
    this._applyClassesAndStyles();
    this.refresh();
    return this;
  }

  /**
   * Fuerza el recálculo inmediato de altura y posición de la barra.
   *
   * @returns {this}
   */
  refresh() {
    this._updateMetricsAndPosition();
    return this;
  }

  /**
   * Elimina la barra de scroll flotante, restaura la barra nativa (si aplica) y limpia todos los listeners.
   */
  destroy() {
    if (this.isDestroyed) return;
    if (this.isDragging) {
      this._endDrag();
    }
    this.isDestroyed = true;
    clearTimeout(this.hideTimer);

    if (this.rafId) {
      const cancelAnim = (this.win && this.win.cancelAnimationFrame) ? this.win.cancelAnimationFrame : cancelAnimationFrame;
      cancelAnim(this.rafId);
      this.rafId = null;
    }

    if (this.isContainerMode && this.container) {
      this.container.removeEventListener("scroll", this._onScroll);
      if (this._onTextareaInput) {
        this.container.removeEventListener("input", this._onTextareaInput);
      }
      this.container.classList.remove("has-floating-scroll-box");
      if (this.container.__floatingScrollInstance === this) {
        delete this.container.__floatingScrollInstance;
      }
      _fsUnregisterContainerInstance(this);
    }

    if (this.track) {
      this.track.removeEventListener("mouseenter", this._onMouseEnter);
      this.track.removeEventListener("mouseleave", this._onMouseLeave);
      this.track.removeEventListener("pointerdown", this._onPointerDown);
    }

    if (this.win) {
      if (!this.isContainerMode) {
        this.win.removeEventListener("scroll", this._onScroll);
      }
      this.win.removeEventListener("resize", this._onResize);
      this.win.removeEventListener("pointermove", this._onPointerMove);
      this.win.removeEventListener("pointerup", this._onPointerUp);
      this.win.removeEventListener("pointercancel", this._onPointerUp);
    }

    if (typeof window !== "undefined" && window !== this.win) {
      window.removeEventListener("pointermove", this._onPointerMove);
      window.removeEventListener("pointerup", this._onPointerUp);
      window.removeEventListener("pointercancel", this._onPointerUp);
    }

    if (this._resizeObserver) {
      this._resizeObserver.disconnect();
      this._resizeObserver = null;
    }

    if (this._containerMutationObserver) {
      this._containerMutationObserver.disconnect();
      this._containerMutationObserver = null;
    }

    if (this._trackObserver) {
      this._trackObserver.disconnect();
      this._trackObserver = null;
    }

    if (this.track && this.track.parentNode) {
      this.track.parentNode.removeChild(this.track);
    }

    if (!this.isContainerMode) {
      if (this.doc && this.doc.documentElement) {
        this.doc.documentElement.classList.remove("has-floating-scroll");
      }
      if (this.doc && this.doc.body) {
        this.doc.body.classList.remove("floating-scroll-dragging");
      }
      if (this.win && this.win.__floatingScrollInstance === this) {
        delete this.win.__floatingScrollInstance;
      }
    }
  }
}

/**
 * Inicializa la barra de scroll flotante con los parámetros indicados.
 *
 * @param {number|string|HTMLElement|Object} [width=8] - Ancho de la barra en px o contenedor HTML.
 * @param {string|Object} [color='color2'] - Clase de color `color1`, `color2`, ... o configuración.
 * @param {string|string[]} [responsive=''] - Clases `no-desk`, `no-tablet`, `no-phone`.
 * @param {Object} [options={}] - Opciones adicionales.
 * @returns {FloatingScroll}
 */
export function floatingScroll(width = 8, color = "color2", responsive = "", options = {}) {
  if (typeof window !== "undefined" && !window.__fmeFloatingScrollBound) {
    window.__fmeFloatingScrollBound = true;
    const uiUtils = window.FmeUi;
    if (uiUtils && typeof uiUtils.observeDynamic === "function") {
      uiUtils.observeDynamic((root) => FloatingScroll.initAll(root));
    } else if (typeof document !== "undefined") {
      if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", () => FloatingScroll.initAll(document), { once: true });
      } else {
        FloatingScroll.initAll(document);
      }
    }
  }
  return new FloatingScroll(width, color, responsive, options);
}

if (typeof window !== "undefined") {
  window.FloatingScroll = FloatingScroll;
  window.floatingScroll = floatingScroll;
  if (!window.__fmeFloatingScrollBound) {
    window.__fmeFloatingScrollBound = true;
    const _fsAutoBoot = () => {
      if (window.FmeUi && typeof window.FmeUi.observeDynamic === "function") {
        window.FmeUi.observeDynamic((root) => FloatingScroll.initAll(root));
      } else if (typeof document !== "undefined") {
        FloatingScroll.initAll(document);
      }
    };
    if (typeof document !== "undefined" && document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", _fsAutoBoot, { once: true });
    } else if (typeof document !== "undefined") {
      _fsAutoBoot();
    }
  }
}
