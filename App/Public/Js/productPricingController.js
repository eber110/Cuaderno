/**
 * @module productPricingController
 * @function productPricingController
 * @description Controlador reactivo por delegación de eventos para precios y descuentos en bloques de producto.
 *              Sincroniza la visibilidad de `.product-discount-wrapper` según el switch `.product-offer-switch` y
 *              mantiene consistentes en tiempo real `.product-price-input` (precio original), `.product-discount-input`
 *              (precio rebajado redondeado, nunca mayor al precio base) y `.product-porcentage-input` (porcentaje entero
 *              `0-100`).
 *
 * @note Utiliza delegación global en `document` (bandera `__productPricingControllerInitialized`) y se re-inicializa
 *       automáticamente tras el evento `previewUpdated`, por lo que funciona también en sub-productos agregados por JS/AJAX.
 *
 * @example
 * // @title Ítem de producto con switch de oferta y cálculo bidireccional
 * // @desc Al editar precio, rebaja o porcentaje dentro de `.sub-product-item` recalcula los demás al instante.
 * <div class="sub-product-item">
 *   <input type="number" class="product-price-input" value="100">
 *   <input type="checkbox" class="product-offer-switch">
 *   <div class="product-discount-wrapper" style="display:none;">
 *     <input type="number" class="product-discount-input" placeholder="Precio oferta">
 *     <input type="number" class="product-porcentage-input" placeholder="%">
 *   </div>
 * </div>
 *
 * @example
 * // @title Activación desde jsConfig.json o bloque .sortable-item
 * // @desc También soporta ítems contenidos dentro de `.sortable-item` sin configuración JS extra.
 * import { productPricingController } from './productPricingController.js';
 * productPricingController();
 *
 * @css .sub-product-item - Contenedor de un sub-producto dentro de un catálogo o grupo de productos
 * @css .sortable-item - Contenedor alternativo compatible para productos individuales
 * @css .product-offer-switch - Checkbox/switch que muestra u oculta `.product-discount-wrapper`
 * @css .product-discount-wrapper - Bloque con inputs de descuento alternado entre `flex` y `none`
 * @css .product-price-input - Input numérico del precio regular base
 * @css .product-discount-input - Input numérico del precio con descuento aplicado
 * @css .product-porcentage-input - Input entero (`0` a `100`) del porcentaje de descuento
 *
 * @event previewUpdated - Escuchado en `document` para resincronizar la visibilidad inicial de `.product-discount-wrapper`
 *
 * @returns {void}
 */
export function productPricingController() {
  /**
   * Sincroniza la visibilidad de la sección de descuento de un contenedor de producto o sub-producto.
   *
   * @param {HTMLElement} container Contenedor (.sub-product-item o .sortable-item)
   */
  function syncDiscountVisibility(container) {
    if (!container) return;
    const switchInput = container.querySelector('.product-offer-switch');
    const discountWrapper = container.querySelector('.product-discount-wrapper');
    if (!switchInput || !discountWrapper) return;

    const isChecked = switchInput.checked || switchInput.getAttribute('active') === '1';
    discountWrapper.style.display = isChecked ? 'flex' : 'none';
  }

  /**
   * Inicializa la visibilidad de descuentos en todos los productos y sub-productos.
   */
  function initProductPricing() {
    document.querySelectorAll('.sub-product-item, .sortable-item').forEach((container) => {
      syncDiscountVisibility(container);
    });
  }

  // Inicializar al cargar
  initProductPricing();

  if (!window.__productPricingControllerInitialized) {
    window.__productPricingControllerInitialized = true;

    // Reinicializar cuando la vista previa se actualice por Fetch
    document.addEventListener('previewUpdated', () => {
      initProductPricing();
    });

    // Escuchar cambios en los switches de oferta
    document.addEventListener('change', (e) => {
      const target = e.target;
      if (!target) return;

      if (target.classList.contains('product-offer-switch') || target.closest('.product-offer-switch')) {
        const container = target.closest('.sub-product-item') || target.closest('.sortable-item');
        if (container) {
          syncDiscountVisibility(container);
        }
      }
    });

    let isSyncingPricing = false;

    // Sincronización en tiempo real al escribir en los inputs de precios y descuentos
    document.addEventListener('input', (e) => {
      const target = e.target;
      if (!target || isSyncingPricing) return;

      const container = target.closest('.sub-product-item') || target.closest('.sortable-item');
      if (!container) return;

      const priceInput = container.querySelector('.product-price-input');
      const discountInput = container.querySelector('.product-discount-input');
      const percentageInput = container.querySelector('.product-porcentage-input');

      if (!priceInput || !discountInput || !percentageInput) return;

      const priceVal = parseFloat(priceInput.value) || 0;

      // 1. El usuario modificó el porcentaje de descuento
      if (target === percentageInput) {
        let pct = parseInt(percentageInput.value, 10);
        if (isNaN(pct) || pct < 0) {
          pct = 0;
        } else if (pct > 100) {
          pct = 100;
        }

        percentageInput.value = pct;

        if (priceVal > 0) {
          const calculatedDiscount = Math.round(priceVal * (1 - (pct / 100)));
          discountInput.value = calculatedDiscount;
        } else {
          discountInput.value = '';
        }

        isSyncingPricing = true;
        discountInput.dispatchEvent(new Event('input', { bubbles: true }));
        isSyncingPricing = false;
      }

      // 2. El usuario modificó el precio rebajado directamente
      else if (target === discountInput) {
        let discountVal = parseFloat(discountInput.value);

        if (isNaN(discountVal) || discountVal < 0) {
          discountVal = 0;
          discountInput.value = '';
          percentageInput.value = 0;
          isSyncingPricing = true;
          percentageInput.dispatchEvent(new Event('input', { bubbles: true }));
          isSyncingPricing = false;
          return;
        }

        if (priceVal > 0) {
          // El precio rebajado no debe ser mayor al precio original
          if (discountVal > priceVal) {
            discountVal = priceVal;
            discountInput.value = priceVal;
          }

          const calculatedPct = Math.round(((priceVal - discountVal) / priceVal) * 100);
          percentageInput.value = Math.max(0, Math.min(100, calculatedPct));
        } else {
          percentageInput.value = 0;
        }

        isSyncingPricing = true;
        percentageInput.dispatchEvent(new Event('input', { bubbles: true }));
        isSyncingPricing = false;
      }

      // 3. El usuario modificó el precio original
      else if (target === priceInput) {
        if (priceVal > 0) {
          const currentPct = parseInt(percentageInput.value, 10) || 0;
          if (currentPct > 0) {
            const calculatedDiscount = Math.round(priceVal * (1 - (currentPct / 100)));
            discountInput.value = calculatedDiscount;
            isSyncingPricing = true;
            discountInput.dispatchEvent(new Event('input', { bubbles: true }));
            isSyncingPricing = false;
          } else {
            const currentDiscount = parseFloat(discountInput.value) || 0;
            if (currentDiscount > priceVal) {
              discountInput.value = priceVal;
              percentageInput.value = 0;
              isSyncingPricing = true;
              discountInput.dispatchEvent(new Event('input', { bubbles: true }));
              percentageInput.dispatchEvent(new Event('input', { bubbles: true }));
              isSyncingPricing = false;
            } else if (currentDiscount > 0) {
              const calculatedPct = Math.round(((priceVal - currentDiscount) / priceVal) * 100);
              percentageInput.value = Math.max(0, Math.min(100, calculatedPct));
              isSyncingPricing = true;
              percentageInput.dispatchEvent(new Event('input', { bubbles: true }));
              isSyncingPricing = false;
            }
          }
        }
      }
    });
  }
}
