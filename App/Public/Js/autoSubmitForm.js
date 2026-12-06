/**
 * @module autoSubmitForm
 * @function autoSubmitForm
 * @description En este proyecto (Cuaderno), este archivo en `App/Public/Js/autoSubmitForm.js` sobrescribe al módulo
 *              homónimo del framework para inicializar automáticamente los contadores regresivos en tiempo real
 *              de los bloques de campaña (`[data-countdown]`) tanto en la vista previa del panel como en el perfil público.
 *
 *              Actualiza cada segundo los contadores de días, horas, minutos y segundos (`.countdown-days`,
 *              `.countdown-hours`, `.countdown-minutes`, `.countdown-seconds`) y oculta automáticamente `.campaign-block-wrapper`
 *              cuando la fecha objetivo expira (`diff <= 0`).
 *
 * @note Sobre envíos automáticos de formularios (`.auto-submit`): en Cuaderno la edición del perfil funciona
 *       en modo Local-First mediante `designDraftManager` y `saveButtonController` (sin recargas por campo),
 *       por lo que NO se requiere agregar `.auto-submit` a los `<input>` del editor. En proyectos estándar que
 *       usen el `autoSubmitForm.js` original del framework, la clase `.auto-submit` va en `<form class="auto-submit">`
 *       (manteniendo activos todos sus inputs internos automáticamente).
 * @note Este módulo marca los elementos procesados con `data-countdown-active="true"` para evitar intervalos duplicados
 *       al refrescar la vista previa con `LivePreviewManager` o `previewUpdated`.
 *
 * @example
 * // @title Bloque de campaña con cuenta regresiva activa
 * // @desc Estructura detectada automáticamente para mostrar Días, Horas, Minutos y Segundos hasta la fecha objetivo.
 * <div class="campaign-block-wrapper">
 *   <div class="campaign-countdown-box" data-countdown="2026-12-31T23:59:59">
 *     <span class="countdown-days">00</span>d
 *     <span class="countdown-hours">00</span>h
 *     <span class="countdown-minutes">00</span>m
 *     <span class="countdown-seconds">00</span>s
 *   </div>
 * </div>
 *
 * @example
 * // @title Reinicialización manual tras insertar bloques dinámicos
 * // @desc Invoca initCampaignCountdowns() después de inyectar nuevos bloques de campaña vía AJAX.
 * import { autoSubmitForm, initCampaignCountdowns } from './autoSubmitForm.js';
 * autoSubmitForm();
 * initCampaignCountdowns();
 *
 * @example
 * // @title Configuración activa en jsConfig.json
 * // @desc Al mantenerse listado en defer, ejecuta initCampaignCountdowns() automáticamente al cargar la página.
 * // En jsConfig.json -> functions.defer:
 * // "autoSubmitForm": []
 *
 * @css .campaign-block-wrapper - Contenedor envolvente de la campaña ocultado (`display: none`) cuando el contador llega a cero
 * @css .countdown-days - Nodo donde se escribe el número de días restantes con formato `00`
 * @css .countdown-hours - Nodo donde se escribe el número de horas restantes con formato `00`
 * @css .countdown-minutes - Nodo donde se escribe el número de minutos restantes con formato `00`
 * @css .countdown-seconds - Nodo donde se escribe el número de segundos restantes con formato `00`
 *
 * @attribute data-countdown - Fecha/hora objetivo parseable por `new Date(...)` (ej. `2026-12-31T23:59:59` o ISO-8601)
 * @attribute data-countdown-active - Bandera interna `'true'` asignada al iniciar el `setInterval` para evitar duplicados (opcional)
 *
 * @method initCampaignCountdowns() - Escanea `[data-countdown]` en el DOM e inicia sus temporizadores de 1 segundo
 *
 * @returns {void}
 */
export function autoSubmitForm() {
  initCampaignCountdowns();
}

/**
 * Inicializa contadores regresivos dinámicos en los bloques de campaña
 * para que funcionen tanto en carga inicial como en actualizaciones de vista previa.
 *
 * @function initCampaignCountdowns
 * @returns {void}
 */
export function initCampaignCountdowns() {
  document.querySelectorAll('[data-countdown]').forEach((box) => {
    if (box.dataset.countdownActive === 'true') return;
    box.dataset.countdownActive = 'true';

    const targetStr = box.getAttribute('data-countdown');
    if (!targetStr) return;
    const target = new Date(targetStr).getTime();
    if (isNaN(target)) return;

    const wrapper = box.closest('.campaign-block-wrapper');

    function updateCountdown() {
      const now = new Date().getTime();
      const diff = target - now;

      if (diff <= 0) {
        if (box.__countdownTimer) clearInterval(box.__countdownTimer);
        if (wrapper) wrapper.style.display = 'none';
        return;
      }

      const days = Math.floor(diff / (1000 * 60 * 60 * 24));
      const hours = Math.floor((diff % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
      const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
      const seconds = Math.floor((diff % (1000 * 60)) / 1000);

      const dEl = box.querySelector('.countdown-days');
      const hEl = box.querySelector('.countdown-hours');
      const mEl = box.querySelector('.countdown-minutes');
      const sEl = box.querySelector('.countdown-seconds');

      if (dEl) dEl.textContent = String(days).padStart(2, '0');
      if (hEl) hEl.textContent = String(hours).padStart(2, '0');
      if (mEl) mEl.textContent = String(minutes).padStart(2, '0');
      if (sEl) sEl.textContent = String(seconds).padStart(2, '0');
    }

    updateCountdown();
    box.__countdownTimer = setInterval(updateCountdown, 1000);
  });
}
