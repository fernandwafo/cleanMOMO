<?php

namespace CleanMOMO;

use CleanMOMO\Ocr\OcrManager;

/**
 * MomoVerifier — SDK Mobile Money Cameroun
 * =========================================
 *
 * Façade principale. Orchestre 3 composants :
 *   OcrManager        — sélectionne et enchaîne les providers OCR (fallback auto)
 *   MomoParser        — parsing regex SMS MTN MoMo / Orange Money
 *   MomoAuthChecker   — scoring AUTH-1..AUTH-7 → décision VALID/SUSPICIOUS/REJECTED
 *
 * Providers OCR supportés (priorité configurable via 'ocr_providers') :
 *   'mistral'       → Mistral OCR API
 *   'ocr_space'     → OCR.space API
 *   'google_vision' → Google Cloud Vision
 *   'claude'        → Claude (Anthropic) vision
 *   'tesseract'     → Tesseract (local, aucune API)
 *
 * Compatible PHP ≥ 7.4. Aucune dépendance framework.
 * Compatible CodeIgniter 3/4, Laravel, Symfony, ou tout projet PHP via Composer.
 *
 * ──────────────────────────────────────────────────────────────
 * INSTALLATION — Composer
 * ──────────────────────────────────────────────────────────────
 *
 *   composer require cleanhoster/clean-momo
 *
 * ──────────────────────────────────────────────────────────────
 * USAGE — Laravel (auto-discovery)
 * ──────────────────────────────────────────────────────────────
 *
 *   // Publier la config :
 *   php artisan vendor:publish --tag=clean-momo-config
 *
 *   // Dans config/clean_momo.php, renseigner les valeurs.
 *
 *   // Via injection de dépendances ou Facade :
 *   use CleanMOMO\Laravel\Facades\MomoAuth;
 *   $result = MomoAuth::verifyScreenshot('/path/to/receipt.jpg');
 *
 * ──────────────────────────────────────────────────────────────
 * USAGE — CodeIgniter 4
 * ──────────────────────────────────────────────────────────────
 *
 *   use CleanMOMO\MomoVerifier;
 *
 *   $config = [...]; // voir config.example.php
 *   $v      = new MomoVerifier($config);
 *   $result = $v->verifyScreenshot('/path/to/receipt.jpg');
 *
 * ──────────────────────────────────────────────────────────────
 * USAGE — depuis un texte SMS copié-collé
 * ──────────────────────────────────────────────────────────────
 *
 *   $result = $v->verifyText('Vous avez recu 5000 XAF de NOM ...');
 *
 * ──────────────────────────────────────────────────────────────
 * FORMAT DE RETOUR (array)
 * ──────────────────────────────────────────────────────────────
 *
 *   [
 *     'decision'     => 'VALID' | 'SUSPICIOUS' | 'REJECTED' | 'UNREADABLE' | 'ERROR',
 *     'authentic'    => true | false,
 *     'operator'     => 'MTN' | 'ORANGE' | 'UNKNOWN',
 *     'final_score'  => <int>,
 *     'source_type'  => 'screenshot' | 'text_copy',
 *     'ocr_provider' => 'mistral' | 'ocr_space' | 'google_vision' | 'claude' | null,
 *     'txn_type'     => 'credit' | 'debit' | 'unknown',
 *     'extracted'    => [txn_id, amount, fees, commission, net_amount, ...],
 *     'checks'       => [date_match, identity_match, txn_id_format, ...],
 *     'flags'        => [],
 *     'message'      => '<string>',
 *     'ocr_tried'    => [{provider, status, reason?}, ...],
 *   ]
 *
 * ──────────────────────────────────────────────────────────────
 * SCORING
 * ──────────────────────────────────────────────────────────────
 *   base_score  : 100 (screenshot) | 70 (text_copy, plafonné à 75)
 *   CRITICAL    : -50 pts  (date, identité, txn_id format/séquence)
 *   Structure   : -20 pts
 *   Téléphone   : -15 pts
 *   Net amount  : -15 pts (Orange seulement)
 *   Sanité      : -10 pts
 *   Bonus       : +10 pts (screenshot + tous checks ok)
 *
 *   VALID      : score ≥ 80 ET source_type = screenshot
 *   SUSPICIOUS : score 50–79 OU source_type = text_copy
 *   REJECTED   : score < 50 OU au moins un check CRITICAL fail
 */
class MomoVerifier
{
    /** @var array */
    private $config;

    /**
     * @param array $config  Voir config.example.php pour toutes les clés acceptées.
     */
    public function __construct(array $config)
    {
        $this->config = array_merge([
            // OCR
            'ocr_providers'        => ['mistral', 'ocr_space', 'google_vision', 'claude', 'tesseract'],
            'mistral_api_key'      => '',
            'mistral_model'        => 'mistral-ocr-latest',
            'mistral_endpoint'     => 'https://api.mistral.ai/v1/ocr',
            'ocr_space_api_key'    => '',
            'ocr_space_language'   => 'fre',
            'google_vision_api_key'=> '',
            'claude_api_key'       => '',
            'claude_model'         => 'claude-haiku-4-5-20251001',
            // Compte MoMo
            'account_owner_name'   => '',
            'account_phone_mtn'    => '',
            'account_phone_orange' => '',
            // Anti-rejeu
            'last_mtn_txn_id'      => 0,
            'last_orange_txn_id'   => '',
            // Date
            'today_date'           => date('Y-m-d'),
        ], $config);
    }

    // -------------------------------------------------------------------------
    // API publique
    // -------------------------------------------------------------------------

    /**
     * Vérifie un reçu depuis un fichier image.
     * Pipeline : OcrManager (fallback multi-providers) → parsing → scoring.
     *
     * @param  string $image_path  Chemin absolu vers l'image (JPEG/PNG/WEBP/GIF)
     * @return array
     */
    public function verifyScreenshot(string $image_path): array
    {
        if (!file_exists($image_path) || !is_readable($image_path)) {
            return $this->_error("Fichier introuvable ou illisible : {$image_path}");
        }

        $ocr_manager = new OcrManager($this->config);
        $ocr_result  = $ocr_manager->extract($image_path);

        if ($ocr_result['text'] === null || trim($ocr_result['text']) === '') {
            $providers_tried = array_column($ocr_result['tried'], 'provider');
            return $this->_error(
                'OCR échoué sur tous les providers essayés : ' . implode(', ', $providers_tried),
                $ocr_result['tried']
            );
        }

        $result = $this->_runChecks($ocr_result['text'], 'screenshot');
        $result['ocr_provider'] = $ocr_result['provider'];
        $result['ocr_tried']    = $ocr_result['tried'];
        $result['message']      = $this->_humanMessage($result['decision'], $result['final_score']);
        return $result;
    }

    /**
     * Vérifie un reçu depuis un texte SMS brut (copié-collé).
     * Pipeline : parsing → scoring (pas d'OCR).
     *
     * @param  string $text  Texte brut du SMS
     * @return array
     */
    public function verifyText(string $text): array
    {
        $text = trim($text);
        if (empty($text)) {
            return $this->_error('Texte vide fourni.');
        }
        $result = $this->_runChecks($text, 'text_copy');
        $result['ocr_provider'] = null;
        $result['ocr_tried']    = [];
        $result['message']      = $this->_humanMessage($result['decision'], $result['final_score']);
        return $result;
    }

    // -------------------------------------------------------------------------
    // Interne
    // -------------------------------------------------------------------------

    private function _runChecks(string $text, string $source_type): array
    {
        $parser  = new MomoParser();
        $parsed  = $parser->parse($text);

        $checker = new MomoAuthChecker($this->config);
        return $checker->check($parsed, $source_type);
    }

    private function _error(string $message, array $ocr_tried = []): array
    {
        return [
            'decision'     => 'ERROR',
            'authentic'    => false,
            'operator'     => 'UNKNOWN',
            'final_score'  => 0,
            'source_type'  => 'unknown',
            'ocr_provider' => null,
            'txn_type'     => 'unknown',
            'extracted'    => [],
            'checks'       => [],
            'flags'        => [],
            'message'      => $message,
            'ocr_tried'    => $ocr_tried,
        ];
    }

    private function _humanMessage(string $decision, int $score): string
    {
        switch ($decision) {
            case 'VALID':      return "Reçu authentifié (score {$score}/100).";
            case 'SUSPICIOUS': return "Reçu suspect (score {$score}/100) — vérification manuelle requise.";
            case 'REJECTED':   return "Reçu rejeté (score {$score}/100).";
            case 'UNREADABLE': return "Reçu illisible ou incomplet.";
            default:           return "Erreur lors de la vérification.";
        }
    }
}
