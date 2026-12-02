<?php

namespace Base\Studio\Controllers;

use Base\Control\Control;
use Base\Studio\Services\SeoStudioService;
use Base\Studio\StudioKernel;

/**
 * Controlador de Frame Studio para el panel SEO Global, robots.txt, sitemap.xml y controladores.
 */
class SeoController extends Control
{
  /**
   * Devuelve el estado actual de SEO para local o producción.
   */
  public function state(): void
  {
    if (!StudioKernel::guardRequest($this, false)) {
      return;
    }

    $target = (($_GET['target'] ?? 'local') === 'remote') ? 'remote' : 'local';
    $res = SeoStudioService::getState($target);
    $this->json($res, 200);
  }

  /**
   * Guarda la configuración SEO global en `App/Config/seo.json` (y `.env` si aplica) o en producción.
   */
  public function save(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = $this->jsonInput();
    if (!is_array($data) || !is_array($data['config'] ?? null)) {
      $this->json(['success' => false, 'message' => 'Payload JSON inválido.'], 400);
      return;
    }

    $target = (($data['target'] ?? 'local') === 'remote') ? 'remote' : 'local';
    $syncEnv = array_key_exists('sync_env', $data) ? (bool)$data['sync_env'] : true;
    $res = SeoStudioService::saveConfig($target, $data['config'], $syncEnv);
    $this->json($res, !empty($res['success']) ? 200 : 422);
  }

  /**
   * Genera previsualizaciones en vivo de `robots.txt`, `sitemap.xml` y `<head>` HTML.
   */
  public function preview(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = $this->jsonInput();
    if (!is_array($data) || !is_array($data['config'] ?? null)) {
      $this->json(['success' => false, 'message' => 'Payload JSON inválido.'], 400);
      return;
    }

    $routes = is_array($data['routes'] ?? null) ? $data['routes'] : [];
    $previews = SeoStudioService::buildPreviews($data['config'], $routes);
    $this->json(['success' => true, 'previews' => $previews]);
  }
}
