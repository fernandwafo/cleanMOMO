<?php

/**
 * Configuration CleanMOMO SDK
 * ============================
 *
 * Laravel  : publier avec `php artisan vendor:publish --tag=clean-momo-config`
 *            puis modifier config/clean_momo.php dans votre projet.
 *
 * CodeIgniter 4 / Vanilla PHP :
 *            $config = require '/path/to/vendor/cleanhoster/clean-momo/config/clean_momo.php';
 *            $v = new \CleanMOMO\MomoVerifier($config);
 */

return [

    // =========================================================================
    // OCR — Providers et priorités
    // =========================================================================
    //
    // Liste des providers à essayer dans l'ordre.
    // Si un provider n'a pas de clé API configurée, il est ignoré automatiquement.
    // Si le premier échoue, le suivant est essayé (fallback automatique).
    //
    // Providers disponibles : 'mistral' | 'ocr_space' | 'google_vision' | 'claude' | 'tesseract'
    //
    'ocr_providers' => ['mistral', 'ocr_space', 'google_vision', 'claude', 'tesseract'],

    // ── Mistral OCR ───────────────────────────────────────────────────────────
    'mistral_api_key'  => env('MISTRAL_API_KEY', ''),
    'mistral_model'    => env('MISTRAL_OCR_MODEL', 'mistral-ocr-latest'),
    'mistral_endpoint' => 'https://api.mistral.ai/v1/ocr',

    // ── OCR.space ─────────────────────────────────────────────────────────────
    // Clé gratuite pour tests : 'helloworld' (1 req/s, 25k/mois)
    'ocr_space_api_key'  => env('OCR_SPACE_API_KEY', ''),
    'ocr_space_language' => 'fre',
    'ocr_space_endpoint' => 'https://api.ocr.space/parse/image',

    // ── Google Cloud Vision ───────────────────────────────────────────────────
    'google_vision_api_key'  => env('GOOGLE_VISION_API_KEY', ''),
    'google_vision_endpoint' => 'https://vision.googleapis.com/v1/images:annotate',

    // ── Claude (Anthropic) ────────────────────────────────────────────────────
    // Haiku recommandé : rapide, économique, vision incluse
    'claude_api_key'  => env('ANTHROPIC_API_KEY', ''),
    'claude_model'    => env('CLAUDE_OCR_MODEL', 'claude-haiku-4-5-20251001'),
    'claude_endpoint' => 'https://api.anthropic.com/v1/messages',

    // ── Tesseract OCR (moteur local, aucune API externe) ──────────────────────
    // Windows : télécharger l'installeur UB Mannheim (cocher "French")
    // Linux   : apt install tesseract-ocr tesseract-ocr-fra
    'tesseract_bin'  => env('TESSERACT_BIN', 'tesseract'),
    'tesseract_lang' => 'fra',

    // =========================================================================
    // Compte Mobile Money destinataire (VOTRE compte qui reçoit les paiements)
    // =========================================================================

    // Nom complet tel qu'il apparaît dans les SMS Orange Money (MAJUSCULES)
    // Ex: 'FOADJO WAFO FERNAND'
    'account_owner_name' => env('MOMO_ACCOUNT_OWNER_NAME', ''),

    // Numéro MTN MoMo — format 12 chiffres avec indicatif (ex: '237671234567')
    'account_phone_mtn' => env('MOMO_ACCOUNT_PHONE_MTN', ''),

    // Numéro Orange Money — format 9 chiffres SANS indicatif (ex: '693456789')
    'account_phone_orange' => env('MOMO_ACCOUNT_PHONE_ORANGE', ''),

    // =========================================================================
    // Anti-rejeu — Derniers TXN IDs validés en base de données
    // =========================================================================
    // Ces valeurs doivent être chargées dynamiquement depuis votre BDD.
    // Exemple dans un controller Laravel :
    //
    //   $config = config('clean_momo');
    //   $config['last_mtn_txn_id'] = Payment::max('mtn_txn_id') ?? 0;
    //   $v = new \CleanMOMO\MomoVerifier($config);

    'last_mtn_txn_id'    => 0,   // int, 11 chiffres  — 0 si aucun
    'last_orange_txn_id' => '',  // string             — '' si aucun

    // =========================================================================
    // Date de référence
    // =========================================================================
    'today_date' => date('Y-m-d'),

];
