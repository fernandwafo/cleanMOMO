<?php

namespace CleanMOMO\Ocr;

/**
 * OcrManager — Orchestre plusieurs providers OCR avec fallback automatique.
 *
 * Essaie chaque provider dans l'ordre défini par 'ocr_providers' dans la config.
 * Passe au suivant si un provider n'est pas configuré ou retourne false.
 *
 * Compatible PHP ≥ 7.4. Aucune dépendance framework.
 *
 * ── Usage ─────────────────────────────────────────────────────────────────────
 *
 *   $mgr    = new OcrManager($config);
 *   $result = $mgr->extract('/path/to/receipt.jpg');
 *
 *   // $result['text']     — texte extrait (string) ou null si tous échouent
 *   // $result['provider'] — nom du provider ayant réussi, ou null
 *   // $result['tried']    — log de chaque tentative (pour debug)
 *
 * ── Providers disponibles ─────────────────────────────────────────────────────
 *
 *   'mistral'       → MistralOcr       (mistral_api_key)
 *   'ocr_space'     → OcrSpaceOcr      (ocr_space_api_key)
 *   'google_vision' → GoogleVisionOcr  (google_vision_api_key)
 *   'claude'        → ClaudeOcr        (claude_api_key)
 *   'tesseract'     → TesseractOcr     (tesseract_bin — binaire local, pas d'API)
 */
class OcrManager
{
    /** Map nom → FQCN provider */
    private static $registry = [
        'tesseract'     => TesseractOcr::class,
        'mistral'       => MistralOcr::class,
        'ocr_space'     => OcrSpaceOcr::class,
        'google_vision' => GoogleVisionOcr::class,
        'claude'        => ClaudeOcr::class,
    ];

    /** @var OcrInterface[] Providers instanciés dans l'ordre de priorité */
    private $providers = [];

    /**
     * @param array $config  Doit contenir 'ocr_providers' (array) et les clés API des providers
     */
    public function __construct(array $config)
    {
        $priority = $config['ocr_providers'] ?? array_keys(self::$registry);

        foreach ($priority as $name) {
            $name = (string)$name;
            if (!isset(self::$registry[$name])) {
                continue; // provider inconnu, on ignore
            }
            $class = self::$registry[$name];
            $this->providers[] = new $class($config);
        }
    }

    /**
     * Extrait le texte d'une image en essayant les providers dans l'ordre.
     *
     * @param  string $image_path  Chemin absolu vers l'image
     * @return array  {
     *   text: string|null,
     *   provider: string|null,
     *   tried: array<{provider, status, reason?}>
     * }
     */
    public function extract(string $image_path): array
    {
        $tried = [];

        foreach ($this->providers as $provider) {
            $name = $provider->getName();

            if (!$provider->isConfigured()) {
                $tried[] = ['provider' => $name, 'status' => 'skipped', 'reason' => 'not configured'];
                continue;
            }

            $text = $provider->extractFromFile($image_path);

            if ($text !== false && trim($text) !== '') {
                $tried[] = ['provider' => $name, 'status' => 'success'];
                return [
                    'text'     => $text,
                    'provider' => $name,
                    'tried'    => $tried,
                ];
            }

            $tried[] = ['provider' => $name, 'status' => 'failed'];
        }

        return [
            'text'     => null,
            'provider' => null,
            'tried'    => $tried,
        ];
    }

    /**
     * Enregistre un provider personnalisé.
     * La classe doit étendre AbstractOcr et implémenter OcrInterface.
     *
     * @param  string $name   Clé à utiliser dans 'ocr_providers'
     * @param  string $class  FQCN de la classe (ex: App\Ocr\MyCustomOcr::class)
     */
    public static function register(string $name, string $class): void
    {
        self::$registry[$name] = $class;
    }
}
